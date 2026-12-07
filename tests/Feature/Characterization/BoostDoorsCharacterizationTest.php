<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Promotions\PromotionService;
use App\Services\Schedules\ScheduleLimits;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * BoostController's three addresses that move money or a running campaign: the card payment a boost
 * form opens, pause and resume, and cancel with its refund. Meta and Stripe answer from here.
 */
class BoostDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const BACK = 'https://app.eventschedule.test/boost';

    /** @var list<array{0: string, 1: array}> "METHOD path" and its parameters */
    public array $stripe = [];

    /** @var array<string, array{0: int, 1: array}> what Stripe answers, by the start of "METHOD path" */
    public array $answers = [];

    private User $owner;

    private Role $role;

    private Event $event;

    /** Whether Meta takes what it is asked. */
    private bool $metaTakesIt = true;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true, 'app.is_testing' => false,
            'services.meta.access_token' => 'meta-token', 'services.meta.markup_rate' => 0.2,
            'services.meta.default_currency' => 'USD', 'services.meta.min_budget' => 10, 'services.meta.max_budget' => 1000,
            'services.stripe_platform.secret' => 'sk_test_boost_doors',
        ]);
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => fn ($request) => $this->metaTakesIt
            ? Http::response(['success' => true, 'data' => [['spend' => '4.00']]])
            : Http::response(['error' => ['message' => 'no']], 400)]);

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private BoostDoorsCharacterizationTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                $call = strtoupper($method).' '.parse_url($absUrl, PHP_URL_PATH);
                $this->test->stripe[] = [$call, $params];
                foreach ($this->test->answers as $start => [$status, $body]) {
                    if (str_starts_with($call, $start)) {
                        return [json_encode($body), $status, []];
                    }
                }

                return [json_encode(['id' => 'x_1', 'object' => 'thing', 'status' => 'succeeded']), 200, []];
            }
        });

        $this->owner = $this->createOwner();
        $this->owner->forceFill(['phone' => '+15550001111', 'phone_verified_at' => now()])->save();
        $this->role = $this->createRole($this->owner, 'talent');
        $this->event = $this->createEvent($this->role, ['name' => 'Meta Show', 'creator_role_id' => $this->role->id, 'starts_at' => now()->addDays(20)]);
        // Two boosts behind it, so a budget of fifty is within what the schedule is trusted with.
        $this->role->forceFill(['boost_max_budget' => 200])->save();
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    /** On the app's own host, where a hosted install sends anybody who asks elsewhere. */
    private function door(string $name, array $parameters = []): string
    {
        return 'https://app.eventschedule.test'.route('boost.'.$name, $parameters, false);
    }

    private function campaign(array $attrs = []): BoostCampaign
    {
        return BoostCampaign::create($attrs + [
            'event_id' => $this->event->id,
            'role_id' => $this->role->id,
            'user_id' => $this->owner->id,
            'name' => 'Boost',
            'status' => 'active',
            'billing_status' => 'charged',
            'user_budget' => 50,
            'markup_rate' => 0.2,
            'total_charged' => 60,
        ])->fresh();
    }

    private function audit(string $action): int
    {
        return AuditLog::where('action', $action)->count();
    }

    private function calls(): array
    {
        return array_column($this->stripe, 0);
    }

    // The card payment a boost form opens.

    private function pay(array $data = [])
    {
        return $this->actingAs($this->owner)->postJson($this->door('payment_intent'), $data + [
            'event_id' => UrlUtils::encodeId($this->event->id), 'role_id' => UrlUtils::encodeId($this->role->id), 'budget' => 50,
        ]);
    }

    public function test_the_schedules_credit_pays_first(): void
    {
        $this->role->forceFill(['boost_credit' => 60])->save();
        $this->pay()->assertOk()->assertJson(['use_credit' => true, 'credit_balance' => 60, 'total_amount' => 60]);
        $this->assertSame([], $this->stripe);

        // Not a cent less than the whole, markup included.
        $this->role->forceFill(['boost_credit' => 59.99])->save();
        $this->answers['POST /v1/payment_intents'] = [200, ['id' => 'pi_1', 'object' => 'payment_intent', 'client_secret' => 'secret_1']];
        $this->pay()->assertOk()->assertJsonMissing(['use_credit' => true]);
    }

    public function test_a_payment_is_opened_for_the_budget_and_our_share(): void
    {
        $this->answers['POST /v1/payment_intents'] = [200, ['id' => 'pi_1', 'object' => 'payment_intent', 'client_secret' => 'secret_1']];

        $this->pay()->assertOk()->assertExactJson([
            'client_secret' => 'secret_1', 'payment_intent_id' => 'pi_1', 'total_amount' => 60,
            'has_saved_card' => false, 'pm_last_four' => null, 'customer_session_client_secret' => null,
        ]);

        [[$call, $params]] = $this->stripe;
        $this->assertSame('POST /v1/payment_intents', $call);
        $this->assertSame([
            'amount' => 6000,
            'currency' => 'usd',
            'payment_method_types' => ['card'],
            'metadata' => ['type' => 'boost', 'event_id' => $this->event->id, 'user_id' => (string) $this->owner->id, 'user_budget' => 50.0, 'markup_rate' => 0.2],
            'description' => 'Boost: Meta Show',
        ], $params);
    }

    /** A selfhost install adds no share of its own. */
    public function test_a_selfhost_install_adds_nothing(): void
    {
        config(['app.hosted' => false, 'app.is_testing' => true]);

        $answer = $this->pay()->assertOk()->json();
        $this->assertEquals(50, $answer['total_amount']);
        $this->assertStringStartsWith('test_pi_', $answer['payment_intent_id']);
        $this->assertSame($answer['payment_intent_id'].'_secret_test', $answer['client_secret']);
        $this->assertSame([], $this->stripe);
    }

    public function test_a_saved_card_is_offered_and_is_not_needed(): void
    {
        $this->role->forceFill(['stripe_id' => 'cus_1', 'pm_last_four' => '4242'])->save();
        $this->answers['POST /v1/payment_intents'] = [200, ['id' => 'pi_1', 'object' => 'payment_intent', 'client_secret' => 'secret_1']];
        $this->answers['POST /v1/customer_sessions'] = [200, ['object' => 'customer_session', 'client_secret' => 'session_1']];

        $this->pay()->assertOk()->assertJson(['has_saved_card' => true, 'pm_last_four' => '4242', 'customer_session_client_secret' => 'session_1']);
        $this->assertSame(['POST /v1/customer_sessions', 'POST /v1/payment_intents'], $this->calls());
        $this->assertSame('cus_1', $this->stripe[0][1]['customer']);
        $this->assertSame('enabled', $this->stripe[0][1]['components']['payment_element']['features']['payment_method_redisplay']);
        $this->assertSame('cus_1', $this->stripe[1][1]['customer']);

        $this->answers['POST /v1/customer_sessions'] = [400, ['error' => ['message' => 'no']]];
        $this->pay()->assertOk()->assertJson(['payment_intent_id' => 'pi_1', 'customer_session_client_secret' => null]);
    }

    /** The payment the form opened before this one is let go, when it is this form's and still open. */
    public function test_the_forms_earlier_payment_is_let_go(): void
    {
        $this->answers['POST /v1/payment_intents/pi_0/cancel'] = [200, ['id' => 'pi_0', 'object' => 'payment_intent', 'status' => 'canceled']];
        $this->answers['POST /v1/payment_intents'] = [200, ['id' => 'pi_1', 'object' => 'payment_intent', 'client_secret' => 'secret_1']];
        $mine = ['type' => 'boost', 'event_id' => (string) $this->event->id, 'user_id' => (string) $this->owner->id];
        $ask = function (array $answer, int $status = 200) {
            $this->stripe = [];
            $this->answers['GET /v1/payment_intents/pi_0'] = [$status, $answer + ['id' => 'pi_0', 'object' => 'payment_intent']];
            $this->pay(['previous_payment_intent_id' => 'pi_0'])->assertOk()->assertJson(['payment_intent_id' => 'pi_1']);

            return in_array('POST /v1/payment_intents/pi_0/cancel', $this->calls(), true);
        };

        foreach (['requires_payment_method', 'requires_confirmation', 'requires_action'] as $status) {
            $this->assertTrue($ask(['status' => $status, 'metadata' => $mine]), $status);
        }
        $this->assertFalse($ask(['status' => 'succeeded', 'metadata' => $mine]));
        $this->assertFalse($ask(['status' => 'requires_action', 'metadata' => ['user_id' => '1'] + $mine]));
        $this->assertFalse($ask(['status' => 'requires_action', 'metadata' => ['event_id' => '1'] + $mine]));
        $this->assertFalse($ask(['status' => 'requires_action', 'metadata' => []]));
        $this->assertFalse($ask(['error' => ['message' => 'no such intent']], 404));
    }

    public function test_a_payment_that_cannot_be_opened_says_so(): void
    {
        $this->answers['POST /v1/payment_intents'] = [402, ['error' => ['message' => 'card refused, in words for a developer']]];

        $this->pay()->assertStatus(500)->assertExactJson(['error' => __('messages.payment_error')]);
    }

    public function test_what_a_payment_is_refused_for(): void
    {
        $this->role->forceFill(['boost_max_budget' => 40])->save();
        $this->pay()->assertStatus(422)->assertExactJson(['error' => __('messages.boost_exceeds_limit', ['limit' => MoneyUtils::format((new ScheduleLimits($this->role->fresh()))->getBoostMaxBudget(), 'USD')])]);
        $this->pay(['budget' => 5])->assertStatus(422)->assertJsonValidationErrors('budget');
        $this->actingAs($this->createOwner())->postJson($this->door('payment_intent'), ['event_id' => UrlUtils::encodeId($this->event->id), 'budget' => 20])->assertForbidden();
        $this->event->forceFill(['is_draft' => true])->save();
        $this->pay(['budget' => 20])->assertForbidden();
        $this->assertSame([], $this->stripe);
    }

    // Pause and resume.

    private function toggle(BoostCampaign $campaign, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->owner)->from(self::BACK)->post($this->door('toggle_pause', ['hash' => $campaign->hashedId()]))->assertRedirect(self::BACK);
    }

    public function test_a_meta_campaign_is_paused_and_resumed(): void
    {
        $campaign = $this->campaign(['meta_campaign_id' => 'm_1', 'meta_status' => 'ACTIVE', 'budget_alert_sent_at' => now()]);

        $this->toggle($campaign)->assertSessionHas('success', __('messages.boost_paused'));
        $this->assertSame(['paused', 'PAUSED'], [$campaign->fresh()->status, $campaign->fresh()->meta_status]);
        $this->assertNotNull($campaign->fresh()->budget_alert_sent_at);

        $this->toggle($campaign)->assertSessionHas('success', __('messages.boost_resumed'));
        $this->assertSame(['active', 'ACTIVE'], [$campaign->fresh()->status, $campaign->fresh()->meta_status]);
        $this->assertNull($campaign->fresh()->budget_alert_sent_at);

        $this->assertSame([1, 1], [$this->audit(AuditService::BOOST_PAUSE), $this->audit(AuditService::BOOST_RESUME)]);
        Http::assertSentCount(2);
    }

    public function test_a_campaign_meta_does_not_pause_is_not_paused(): void
    {
        $this->metaTakesIt = false;
        $campaign = $this->campaign(['meta_campaign_id' => 'm_1']);

        $this->toggle($campaign)->assertSessionHas('error', __('messages.boost_pause_failed'));
        $this->assertSame('active', $campaign->fresh()->status);
        $campaign->update(['status' => 'paused']);
        $this->toggle($campaign)->assertSessionHas('error', __('messages.boost_resume_failed'));
        $this->assertSame('paused', $campaign->fresh()->status);
        $this->assertSame([0, 0], [$this->audit(AuditService::BOOST_PAUSE), $this->audit(AuditService::BOOST_RESUME)]);
    }

    /** A promotion on this site's own pages is paused here, with nobody else to tell. */
    public function test_a_network_promotion_is_paused_and_resumed(): void
    {
        $campaign = $this->campaign(['channel' => 'network', 'budget_alert_sent_at' => now()]);
        $forgotten = 0;
        $this->mock(PromotionService::class, function ($mock) use (&$forgotten) {
            $mock->shouldReceive('forgetCandidates')->andReturnUsing(function () use (&$forgotten) {
                $forgotten++;
            });
        });

        $this->toggle($campaign)->assertSessionHas('success', __('messages.boost_paused'));
        $this->assertSame('paused', $campaign->fresh()->status);
        $this->assertNotNull($campaign->fresh()->budget_alert_sent_at);
        $this->toggle($campaign)->assertSessionHas('success', __('messages.boost_resumed'));
        $this->assertSame('active', $campaign->fresh()->status);
        $this->assertNull($campaign->fresh()->budget_alert_sent_at);
        $this->assertSame([1, 1], [$this->audit(AuditService::BOOST_PAUSE), $this->audit(AuditService::BOOST_RESUME)]);
        $this->assertGreaterThanOrEqual(2, $forgotten);

        $campaign->update(['status' => 'completed']);
        $this->toggle($campaign)->assertSessionHas('error', __('messages.boost_cannot_toggle'));
        Http::assertSentCount(0);
    }

    public function test_what_cannot_be_paused(): void
    {
        $this->toggle($this->campaign())->assertSessionHas('error', __('messages.boost_not_ready'));
        $this->toggle($this->campaign(['meta_campaign_id' => 'm_1', 'status' => 'completed']))->assertSessionHas('error', __('messages.boost_cannot_toggle'));

        $this->actingAs($this->createOwner())->post($this->door('toggle_pause', ['hash' => $this->campaign()->hashedId()]))->assertForbidden();
        // Somebody else's campaign for an event this person edits is theirs to pause.
        $theirs = $this->campaign(['user_id' => $this->createOwner()->id, 'meta_campaign_id' => 'm_2']);
        $this->toggle($theirs)->assertSessionHas('success', __('messages.boost_paused'));
    }

    // Cancel.

    private function cancel(BoostCampaign $campaign)
    {
        return $this->actingAs($this->owner)->from(self::BACK)->post($this->door('cancel', ['hash' => $campaign->hashedId()]))->assertRedirect(self::BACK);
    }

    public function test_a_campaign_paid_with_credit_gives_back_what_was_not_spent(): void
    {
        $this->role->forceFill(['boost_credit' => 0])->save();
        $campaign = $this->campaign(['meta_campaign_id' => 'm_1', 'actual_spend' => 10]);

        $this->cancel($campaign)->assertSessionHas('success', __('messages.boost_cancelled'));
        $campaign = $campaign->fresh();
        $this->assertSame(['cancelled', 'DELETED'], [$campaign->status, $campaign->meta_status]);
        $this->assertSame(48.0, (float) $this->role->fresh()->boost_credit);
        $this->assertSame(1, $this->audit(AuditService::BOOST_CANCEL));
        $this->assertSame([], $this->stripe);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_contains($request->url(), 'm_1'));
        Http::assertSentCount(1);

        $this->cancel($campaign)->assertSessionHas('error', __('messages.boost_cannot_cancel'));
        $this->assertSame(48.0, (float) $this->role->fresh()->boost_credit);
    }

    /** Off hosted too: the wallet is the schedule's own. */
    public function test_a_campaign_paid_with_credit_gives_it_back_on_a_selfhost_install(): void
    {
        config(['app.hosted' => false]);
        $this->role->forceFill(['boost_credit' => 0])->save();

        $this->cancel($this->campaign(['actual_spend' => 10]))->assertSessionHas('success');
        $this->assertSame(48.0, (float) $this->role->fresh()->boost_credit);
    }

    private function paidByCard(array $attrs = []): BoostCampaign
    {
        $campaign = $this->campaign($attrs + ['stripe_payment_intent_id' => 'pi_card']);
        $this->answers['GET /v1/payment_intents/pi_card'] = [200, ['id' => 'pi_card', 'object' => 'payment_intent', 'status' => 'requires_action', 'metadata' => ['type' => 'boost', 'event_id' => (string) $this->event->id, 'user_id' => (string) $this->owner->id]]];
        $this->answers['POST /v1/refunds'] = [200, ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => 1]];

        return $campaign;
    }

    private function refunded(): ?int
    {
        foreach ($this->stripe as [$call, $params]) {
            if ($call === 'POST /v1/refunds') {
                return $params['amount'] ?? -1;
            }
        }

        return null;
    }

    public function test_a_card_is_given_back_what_meta_did_not_spend(): void
    {
        $campaign = $this->paidByCard(['meta_campaign_id' => 'm_1']);

        $this->cancel($campaign)->assertSessionHas('success', __('messages.boost_cancelled'));
        // Four of the fifty spent, asked of Meta on the way, and our share of the rest with it.
        $this->assertSame(4.0, (float) $campaign->fresh()->actual_spend);
        $this->assertNotNull($campaign->fresh()->analytics_synced_at);
        $this->assertSame(5520, $this->refunded());
    }

    public function test_what_meta_spent_is_not_asked_again_when_it_is_known(): void
    {
        $campaign = $this->paidByCard(['meta_campaign_id' => 'm_1', 'actual_spend' => 20]);

        $this->cancel($campaign)->assertSessionHas('success');
        $this->assertSame(20.0, (float) $campaign->fresh()->actual_spend);
        $this->assertSame(3600, $this->refunded());
        Http::assertSentCount(1);
    }

    /** Meta refusing to delete the campaign, or to say what it spent, does not keep the money. */
    public function test_meta_refusing_does_not_keep_the_money(): void
    {
        $this->metaTakesIt = false;
        $campaign = $this->paidByCard(['meta_campaign_id' => 'm_1']);

        $this->cancel($campaign)->assertSessionHas('success');
        $this->assertSame('cancelled', $campaign->fresh()->status);
        $this->assertNull($campaign->fresh()->actual_spend);
        $this->assertNotNull($this->refunded());
    }

    public function test_a_payment_still_open_is_let_go(): void
    {
        $campaign = $this->paidByCard(['billing_status' => 'pending', 'status' => 'pending_payment']);

        $this->cancel($campaign)->assertSessionHas('success');
        $this->assertContains('POST /v1/payment_intents/pi_card/cancel', $this->calls());
        $this->assertNull($this->refunded());
        $this->assertNull($campaign->fresh()->meta_status);
        $this->assertSame('cancelled', $campaign->fresh()->billing_status);
    }

    public function test_stripe_is_not_asked_where_there_is_nothing_to_give_back(): void
    {
        $this->cancel($this->paidByCard(['billing_status' => 'refunded', 'stripe_payment_intent_id' => 'pi_a']))->assertSessionHas('success');
        $this->cancel($this->paidByCard(['billing_status' => 'partially_refunded', 'stripe_payment_intent_id' => 'pi_b']))->assertSessionHas('success');
        $this->cancel($this->campaign(['billing_status' => 'pending']))->assertSessionHas('success');
        config(['app.hosted' => false]);
        $this->cancel($this->paidByCard())->assertSessionHas('success');
        $this->assertSame([], $this->stripe);
    }

    public function test_what_cannot_be_cancelled(): void
    {
        $done = $this->campaign(['status' => 'completed']);
        $this->cancel($done)->assertSessionHas('error', __('messages.boost_cannot_cancel'));
        $this->assertSame('completed', $done->fresh()->status);

        $this->actingAs($this->createOwner())->post($this->door('cancel', ['hash' => $this->campaign()->hashedId()]))->assertForbidden();
        $theirs = $this->campaign(['user_id' => $this->createOwner()->id]);
        $this->cancel($theirs)->assertSessionHas('success');
    }
}
