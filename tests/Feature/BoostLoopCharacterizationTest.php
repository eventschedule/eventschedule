<?php

namespace Tests\Feature;

use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Promotions\PromotionBillingService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The boosts a deletion or a cancellation stops, through each door that stops them: deleting a
 * schedule (DeleteSchedule, then Role's deleting hook), deleting an account (DeleteAccount, no
 * hook: the rows go by cascade), and cancelling an event (EventLifecycleService::cancel(), no
 * hook either, so it is the one door that shows the loop's own rules alone). Each runs the same
 * loop: an open boost is cancelled under a lock, deleted at Meta, and refunded where the platform
 * holds money; a boost already refunded, or one that has finished, is left to the reconcile.
 */
class BoostLoopCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @var array<int, array{method: string, url: string, params: mixed}> */
    public array $stripeRequests = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        config([
            'mail.default' => 'array',
            'app.hosted' => false,
            'services.meta.access_token' => 'meta-token',
            'services.stripe_platform.secret' => 'sk_test_boost_loop',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private BoostLoopCharacterizationTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                $this->test->stripeRequests[] = ['method' => $method, 'url' => $absUrl, 'params' => $params];

                return [json_encode(['id' => 're_loop_'.count($this->test->stripeRequests), 'object' => 'refund', 'status' => 'succeeded']), 200, []];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    /** A credit-funded promotion, refunded to the schedule's wallet. */
    private function credit(Role $role, User $user, Event $event, array $attrs = []): BoostCampaign
    {
        $campaign = BoostCampaign::create(array_merge([
            'event_id' => $event->id,
            'role_id' => $role->id,
            'user_id' => $user->id,
            'channel' => 'network',
            'name' => 'Promo',
            'status' => 'active',
            'moderation_status' => 'approved',
            'billing_status' => 'charged',
            'user_budget' => 100,
            'total_charged' => 100,
            'pricing_model' => 'cpm',
            'unit_rate_micros' => PromotionBillingService::toMicros(2.00),
            'budget_micros' => PromotionBillingService::toMicros(100),
        ], $attrs));
        $campaign->markup_rate = 0;
        $campaign->save();

        return $campaign;
    }

    /** A Meta boost: running at Meta, or paid by card for a price it did not match. */
    private function meta(Role $role, User $user, Event $event, array $forced): BoostCampaign
    {
        $campaign = BoostCampaign::create([
            'event_id' => $event->id,
            'role_id' => $role->id,
            'user_id' => $user->id,
            'name' => 'Meta boost',
            'status' => 'active',
            'user_budget' => 40,
        ]);
        $campaign->forceFill($forced)->save();

        return $campaign;
    }

    /** @return array{0: User, 1: Role, 2: Event, 3: array<string, BoostCampaign>} */
    private function boosted(string $type = 'venue'): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, $type);
        $role->forceFill(['boost_credit' => 0])->save();
        $event = $this->createEvent($role);

        $campaigns = [
            'running' => $this->credit($role, $owner, $event),
            'refunded' => $this->credit($role, $owner, $event, ['billing_status' => 'partially_refunded']),
            'at_meta' => $this->meta($role, $owner, $event, ['meta_campaign_id' => 'mc-loop', 'billing_status' => 'pending']),
            'mismatch' => $this->meta($role, $owner, $event, [
                'status' => 'pending_payment',
                'billing_status' => 'amount_mismatch',
                'stripe_payment_intent_id' => 'pi_loop_mismatch',
                'total_charged' => 12,
            ]),
        ];

        return [$owner, $role, $event, $campaigns];
    }

    /** @param  array<string, BoostCampaign>  $campaigns */
    private function assertStopped(array $campaigns): void
    {
        $running = $campaigns['running']->fresh();
        $this->assertSame('cancelled', $running->status, 'an open boost is cancelled');
        $this->assertSame('refunded', $running->billing_status, 'and its unspent credit given back');
        $this->assertNull($running->meta_status, 'never at Meta, so not marked deleted there');

        $refunded = $campaigns['refunded']->fresh();
        $this->assertSame('active', $refunded->status, 'a boost already refunded is not one the loop selects');
        $this->assertSame('partially_refunded', $refunded->billing_status);

        $atMeta = $campaigns['at_meta']->fresh();
        $this->assertSame('cancelled', $atMeta->status);
        $this->assertSame('DELETED', $atMeta->meta_status);
        $this->assertSame('pending', $atMeta->billing_status, 'nothing charged, nothing given back (off hosted)');
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/mc-loop'));
        Http::assertSentCount(1);

        // A card payment that did not match the price is neither charged nor pending: it is
        // refunded in full through Stripe.
        $mismatch = $campaigns['mismatch']->fresh();
        $this->assertSame('cancelled', $mismatch->status);
        $this->assertSame('refunded', $mismatch->billing_status);
        $refunds = array_values(array_filter($this->stripeRequests, fn ($r) => str_ends_with($r['url'], '/v1/refunds')));
        $this->assertCount(1, $refunds);
        $this->assertSame('pi_loop_mismatch', $refunds[0]['params']['payment_intent']);
        $this->assertCount(1, $this->stripeRequests, 'Stripe is asked for one refund and nothing else');
    }

    public function test_deleting_a_schedule_stops_its_boosts(): void
    {
        [$owner, $role, , $campaigns] = $this->boosted();

        $this->actingAs($owner)->delete(route('role.delete', ['subdomain' => $role->subdomain]))->assertRedirect(route('home'));

        $this->assertStopped($campaigns);
    }

    public function test_deleting_an_account_stops_the_persons_boosts(): void
    {
        [$owner, , , $campaigns] = $this->boosted();
        // On a schedule somebody else owns, so the campaigns outlive the account's cascade.
        $theirs = $this->createRole($this->createOwner(), 'venue');
        $theirs->users()->attach($owner->id, ['level' => 'admin']);
        BoostCampaign::whereKey(collect($campaigns)->pluck('id'))->update(['role_id' => $theirs->id]);

        $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

        $this->assertStopped($campaigns);
    }

    public function test_cancelling_an_event_stops_its_boosts_and_leaves_a_finished_one_to_the_reconcile(): void
    {
        [$owner, $role, $event, $campaigns] = $this->boosted();
        $finished = $this->credit($role, $owner, $event, ['status' => 'completed']);

        Bus::fake();
        $this->actingAs($owner)
            ->post(route('event.cancel', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertRedirect();

        $this->assertStopped($campaigns);
        $this->assertSame('completed', $finished->fresh()->status, 'a finished boost cannot be cancelled');
        $this->assertSame('charged', $finished->fresh()->billing_status, 'and is refunded by the reconcile, not here');
        $this->assertSame(100.0, (float) $role->fresh()->boost_credit, 'the running boost\'s 100 came back, nothing else');
    }

    public function test_deleting_an_event_stops_its_boosts(): void
    {
        [$owner, $role, $event, $campaigns] = $this->boosted();

        Bus::fake();
        $this->actingAs($owner)
            ->delete(route('event.delete', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertRedirect();

        $this->assertNull(Event::find($event->id));
        $this->assertStopped($campaigns);
    }

    // Role's and Event's deleting hooks: the rows a hook reaches before any door's loop does.

    /** A performer's own event goes with its schedule (DeleteSchedule), so Event's hook stops its boosts first. */
    public function test_a_performers_own_event_deleted_with_its_schedule_stops_its_boosts_the_same_way(): void
    {
        [$owner, $role, $event, $campaigns] = $this->boosted('talent');

        $this->actingAs($owner)->delete(route('role.delete', ['subdomain' => $role->subdomain]))->assertRedirect(route('home'));

        $this->assertNull(Event::find($event->id));
        $this->assertStopped($campaigns);
    }

    public function test_a_schedule_deleted_without_its_door_stops_its_boosts_the_same_way(): void
    {
        [, $role, , $campaigns] = $this->boosted();

        $role->delete();

        $this->assertStopped($campaigns);
    }

    public function test_an_event_deleted_without_its_door_stops_its_boosts_the_same_way(): void
    {
        [, , $event, $campaigns] = $this->boosted();

        $event->delete();

        $this->assertStopped($campaigns);
    }

    /**
     * The hooks settle a finished boost at once, before its event or schedule is gone
     * (PromotionRefundRoutingTest holds the event's case): cancelled, its unspent credit back.
     */
    public function test_a_schedule_deleted_without_its_door_settles_a_finished_boost(): void
    {
        [$owner, $role, $event] = $this->boosted();
        $finished = $this->credit($role, $owner, $event, ['status' => 'completed']);

        $role->delete();

        $this->assertSame('cancelled', $finished->fresh()->status);
        $this->assertSame('refunded', $finished->fresh()->billing_status);
    }

    /** With no Meta token on the install, nothing is sent to Meta, by a door or by a hook. */
    public function test_a_boost_at_meta_is_not_sent_for_when_meta_is_not_configured(): void
    {
        config(['services.meta.access_token' => '']);

        [$owner, $role, $event, $campaigns] = $this->boosted();
        Bus::fake();
        $this->actingAs($owner)
            ->post(route('event.cancel', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertRedirect();
        $this->assertSame('cancelled', $campaigns['at_meta']->fresh()->status);
        $this->assertSame('DELETED', $campaigns['at_meta']->fresh()->meta_status);

        $other = $this->createRole($owner, 'venue');
        $atMeta = $this->meta($other, $owner, $this->createEvent($other), ['meta_campaign_id' => 'mc-loop-2', 'billing_status' => 'pending']);
        $other->delete();
        $this->assertSame('cancelled', $atMeta->fresh()->status);

        Http::assertNothingSent();
    }
}
