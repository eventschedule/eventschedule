<?php

namespace Tests\Feature\Characterization;

use App\Jobs\CreateBoostCampaign;
use App\Models\AuditLog;
use App\Models\BoostAd;
use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Utils\UrlUtils;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PDOException;
use RuntimeException;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Meta boost purchase (BoostController::store()), held before it becomes an Action: what the
 * campaign and its ad are made of from the form, the answers a buyer is given, and the refusals
 * BoostStoreCharacterizationTest did not reach when a break was planted in them.
 *
 * Two plants no test can see, on purpose: the lock on the schedule's row that serialises two
 * purchases at once (one connection cannot race itself), and the refusal when the card payment
 * is not confirmed, which only Stripe can give (the card branch needs a live client).
 */
class BoostBuyCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['app.hosted' => false, 'app.is_testing' => true]);
    }

    private function advertiser(array $roleAttrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        if ($roleAttrs !== []) {
            $role->forceFill($roleAttrs)->save();
            $role = $role->fresh();
        }

        $event = $this->createEvent($role, ['name' => 'Meta Show', 'starts_at' => now()->addDays(20)]);

        return [$owner, $role, $event];
    }

    private function payload(Role $role, $event, array $overrides = []): array
    {
        return array_merge([
            'event_id' => UrlUtils::encodeId($event->id),
            'role_id' => UrlUtils::encodeId($role->id),
            'budget' => 25,
            'budget_type' => 'lifetime',
        ], $overrides);
    }

    private function campaign(Role $role, $event, int $userId, array $attrs = []): BoostCampaign
    {
        return BoostCampaign::create($attrs + [
            'event_id' => $event->id,
            'role_id' => $role->id,
            'user_id' => $userId,
            'name' => 'Earlier',
            'status' => 'active',
            'billing_status' => 'charged',
            'user_budget' => 25,
        ]);
    }

    /** Every field the form sends reaches the campaign or its ad, and the buyer lands on it. */
    public function test_the_campaign_and_its_ad_carry_what_the_form_sent(): void
    {
        [$owner, $role, $event] = $this->advertiser();

        $response = $this->actingAs($owner)->post(route('boost.store'), $this->payload($role, $event, [
            'budget_type' => 'daily',
            'objective' => 'OUTCOME_TRAFFIC',
            'targeting' => json_encode(['age_min' => 30]),
            'placements' => json_encode(['facebook']),
            'headline' => 'Come along',
            'call_to_action' => 'BOOK_NOW',
            'payment_intent_id' => 'pi_from_the_form',
        ]));

        $campaign = BoostCampaign::firstOrFail();
        $response->assertRedirect(route('boost.show', ['hash' => $campaign->hashedId()]))
            ->assertSessionHas('success', __('messages.boost_created'));

        $this->assertSame('Boost: Meta Show', $campaign->name);
        $this->assertSame('OUTCOME_TRAFFIC', $campaign->objective);
        $this->assertSame('daily', $campaign->budget_type);
        $this->assertSame(25.0, (float) $campaign->daily_budget);
        $this->assertNull($campaign->lifetime_budget);
        $this->assertSame(['age_min' => 30], $campaign->targeting);
        $this->assertSame(['facebook'], $campaign->placements);
        $this->assertSame('pi_from_the_form', $campaign->stripe_payment_intent_id);
        $this->assertSame('active', $campaign->status);

        $ad = $campaign->ads()->firstOrFail();
        $this->assertSame('Come along', $ad->headline);
        $this->assertSame('BOOK_NOW', $ad->call_to_action);
        $this->assertStringContainsString('utm_campaign='.$campaign->hashedId(), $ad->destination_url);

        $this->assertSame(1, AuditLog::where('action', AuditService::BOOST_CREATE)->where('model_id', $campaign->id)->count());
        Queue::assertPushed(CreateBoostCampaign::class, 1);
    }

    /** The answers to a request that wants JSON: the address of the new campaign, or the reason. */
    public function test_a_json_request_is_answered_in_json(): void
    {
        [$owner, $role, $event] = $this->advertiser();

        $this->actingAs($owner)->postJson(route('boost.store'), $this->payload($role, $event))
            ->assertOk()
            ->assertExactJson(['redirect' => route('boost.show', ['hash' => BoostCampaign::firstOrFail()->hashedId()])]);
    }

    /** A campaign waiting for its payment counts against the limit, and the refusal says so. */
    public function test_a_campaign_waiting_for_payment_takes_a_place(): void
    {
        config(['services.meta.max_concurrent_boosts' => 1]);
        [$owner, $role, $event] = $this->advertiser();
        $this->campaign($role, $event, $owner->id, ['status' => 'pending_payment']);

        $this->actingAs($owner)->postJson(route('boost.store'), $this->payload($role, $event))
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.boost_max_concurrent')]);

        $this->assertSame(1, BoostCampaign::count());
    }

    /** Somebody else's payment is refused in words, and makes nothing. */
    public function test_somebody_elses_payment_is_refused(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $this->campaign($role, $event, $this->createOwner()->id, ['stripe_payment_intent_id' => 'pi_theirs']);

        $this->actingAs($owner)->from('/boost')->post(route('boost.store'), $this->payload($role, $event, ['payment_intent_id' => 'pi_theirs']))
            ->assertRedirect('/boost')
            ->assertSessionHas('error', __('messages.boost_payment_failed'));

        $this->assertSame(1, BoostCampaign::count());
    }

    /**
     * Two submits of one payment that both pass the first check: the second's insert meets the
     * unique index, and the buyer's own campaign is where they land. The race is played here by
     * failing the insert and putting the winner's row in place as the purchase rolls back.
     */
    public function test_a_payment_that_won_the_race_lands_the_buyer_on_its_campaign(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $winner = null;
        $raced = false;
        BoostCampaign::creating(function (BoostCampaign $campaign) use (&$raced) {
            if (! $raced && $campaign->stripe_payment_intent_id === 'pi_raced') {
                $raced = true;

                throw new QueryException('mysql', 'insert into boost_campaigns', [], new PDOException('Duplicate entry'));
            }
        });
        Event::listen(TransactionRolledBack::class, function () use (&$winner, &$raced, $role, $event, $owner) {
            if ($raced && $winner === null) {
                $winner = DB::table('boost_campaigns')->insertGetId([
                    'event_id' => $event->id, 'role_id' => $role->id, 'user_id' => $owner->id, 'name' => 'Winner',
                    'status' => 'active', 'billing_status' => 'charged', 'user_budget' => 25,
                    'stripe_payment_intent_id' => 'pi_raced', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->actingAs($owner)->post(route('boost.store'), $this->payload($role, $event, ['payment_intent_id' => 'pi_raced']))
            ->assertRedirect(route('boost.show', ['hash' => BoostCampaign::findOrFail($winner)->hashedId()]))
            ->assertSessionHas('success', __('messages.boost_created'));

        $this->assertSame(1, BoostCampaign::count());
    }

    /** An ad that cannot be made fails the campaign, as it was billed, and the buyer is told. */
    public function test_an_ad_that_cannot_be_made_fails_the_campaign(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        BoostAd::creating(fn () => throw new RuntimeException('no ad'));

        $this->actingAs($owner)->from('/boost')->post(route('boost.store'), $this->payload($role, $event))
            ->assertRedirect('/boost')
            ->assertSessionHas('error', __('messages.boost_payment_failed'));

        $campaign = BoostCampaign::firstOrFail();
        $this->assertSame('failed', $campaign->status);
        $this->assertSame('charged', $campaign->billing_status, 'selfhost has nothing to bill');
        Queue::assertNotPushed(CreateBoostCampaign::class);
    }

    /** Boost credit pays, and the billing record says so. */
    public function test_a_credit_payment_is_recorded_as_one(): void
    {
        [$owner, $role, $event] = $this->advertiser(['boost_credit' => 100]);

        $this->actingAs($owner)->post(route('boost.store'), $this->payload($role, $event));

        $record = BoostBillingRecord::where('boost_campaign_id', BoostCampaign::firstOrFail()->id)->firstOrFail();
        $this->assertSame('Paid with boost credit', $record->notes);
    }
}
