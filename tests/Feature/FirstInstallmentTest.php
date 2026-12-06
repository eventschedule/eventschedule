<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\SaleInstallmentPlan;
use App\Services\Scheduler\WorkBacklog;
use App\Services\Ticketing\InstallmentService;
use App\Utils\UrlUtils;
use App\View\Sales\InstallmentsTab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The first part of a payment plan is paid in Stripe Checkout, by the buyer, and is never charged by
 * the cron.
 *
 * It used to be. It is created `processing`, and when its webhook was lost (or the install has none)
 * the cron took it for a charge of its own left mid-flight: after six hours it was put back in the
 * ladder and the card Checkout had saved was charged for it again, under an idempotency key Stripe
 * had never seen. Every buyer on an install with no webhook paid the first part twice.
 *
 * So the cron asks Stripe instead, about the payment Checkout made, and settles that.
 *
 * Nothing here reaches Stripe: its HTTP client is stood in for, which is also what proves which
 * account was asked and that no charge was made.
 */
class FirstInstallmentTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const SECRET = 'whsec_test_first_installment';

    /** Stripe's side: what each address answers with, as [status, body]. */
    public array $stripe = [];

    /** What happens here while Stripe is being asked. */
    public ?\Closure $meanwhile = null;

    /** Every request made of it, as "GET /v1/... account". */
    public array $asked = [];

    /** Every off-session charge, by the idempotency key it carried. */
    public array $charged = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true,
            'services.stripe.key' => 'sk_test_connect',
            'services.stripe_platform.secret' => 'sk_test_platform',
            'services.stripe.webhook_secret' => self::SECRET,
        ]);
        Http::preventStrayRequests();
        Mail::fake();

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private FirstInstallmentTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                $path = parse_url($absUrl, PHP_URL_PATH);
                $headers = collect($headers)->mapWithKeys(fn ($line) => [strtolower(explode(': ', $line, 2)[0]) => explode(': ', $line, 2)[1] ?? '']);
                $this->test->asked[] = trim(strtoupper($method).' '.$path.' '.$headers->get('stripe-account', ''));

                if ($method === 'post' && $path === '/v1/payment_intents') {
                    $this->test->charged[$headers['idempotency-key']] = $params['amount'];

                    return [json_encode(['id' => 'pi_offsession', 'object' => 'payment_intent', 'status' => 'succeeded', 'customer' => 'cus_x', 'payment_method' => 'pm_x']), 200, []];
                }

                $this->test->meanwhile && ($this->test->meanwhile)();

                [$status, $body] = $this->test->stripe[$path] ?? [404, ['error' => ['message' => 'No such object', 'type' => 'invalid_request_error']]];

                return [json_encode($body), $status, []];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    /** A four-part plan of 1000.00, bought just now: the buyer is on Stripe's page. */
    private function bought(string $currency = 'USD'): SaleInstallment
    {
        $owner = $this->createOwner();
        $owner->forceFill(['stripe_account_id' => 'acct_merchant', 'stripe_completed_at' => now()])->save();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, [
            'tickets_enabled' => true, 'payment_method' => 'stripe', 'ticket_currency_code' => $currency,
            'installments_enabled' => true, 'installment_count' => 4, 'starts_at' => now()->addMonths(8)->setTime(12, 0)->format('Y-m-d H:i:s'),
        ]);
        $sale = $this->createSale($event, $role, [
            'status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 1000, 'email' => 'buyer@gmail.com',
        ], $this->createTicket($event, ['price' => 1000, 'quantity' => 10]));

        return app(InstallmentService::class)->createPlan($sale, $event, 1000.00, $currency)->installments->first()->fresh();
    }

    /** ...and has come back from it, which stamps the payment and saves the card (TicketCheckoutController::success()). */
    private function cameBack(SaleInstallment $part): SaleInstallment
    {
        $part->plan->sale->forceFill(['transaction_reference' => 'pi_checkout'])->saveQuietly();
        $part->plan->forceFill(['stripe_customer_id' => 'cus_x', 'stripe_payment_method_id' => 'pm_x', 'card_brand' => 'visa', 'card_last4' => '4242'])->save();

        return $part->fresh();
    }

    /** The payment Checkout made for it, as Stripe has it. */
    private function atStripe(SaleInstallment $part, array $more = [], string $id = 'pi_checkout'): void
    {
        $this->stripe['/v1/payment_intents/'.$id] = [200, $more + [
            'id' => $id, 'object' => 'payment_intent', 'status' => 'succeeded', 'amount' => 25000, 'amount_received' => 25000, 'currency' => 'usd',
            'customer' => 'cus_x', 'payment_method' => 'pm_x',
            'metadata' => ['installment_id' => UrlUtils::encodeId($part->id), 'sale_id' => UrlUtils::encodeId($part->plan->sale_id)],
            'latest_charge' => ['id' => 'ch_1', 'object' => 'charge', 'amount_refunded' => 0, 'refunded' => false],
        ]];
    }

    private function cron(int $hoursLater = 0): void
    {
        $this->travel($hoursLater)->hours();
        $this->artisan('app:charge-installments')->assertSuccessful();
    }

    private function webhook(SaleInstallment $part): TestResponse
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'payment_intent.succeeded', 'account' => 'acct_merchant', 'data' => ['object' => [
            'id' => 'pi_checkout', 'object' => 'payment_intent', 'amount' => 25000, 'currency' => 'usd', 'customer' => 'cus_x', 'payment_method' => 'pm_x',
            'metadata' => ['installment_id' => UrlUtils::encodeId($part->id), 'sale_id' => UrlUtils::encodeId($part->plan->sale_id)],
        ]]]);

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1='.hash_hmac('sha256', time().'.'.$payload, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function asks(string $path): int
    {
        return count(array_filter($this->asked, fn ($line) => str_contains($line, $path)));
    }

    private function assertSettledOnce(SaleInstallment $part): void
    {
        $part = $part->fresh();
        $this->assertSame(['paid', 'pi_checkout'], [$part->status, $part->transaction_reference]);
        $this->assertSame([250.0, 0.0, 'active'], [(float) $part->plan->amount_paid, (float) $part->plan->unmatched_amount, $part->plan->status]);
        $this->assertSame(['paid', 'pi_checkout'], array_values($part->plan->sale->only(['status', 'transaction_reference'])));
        $this->assertSame([], $this->charged, 'and the card was not charged for it');
    }

    private function assertLeft(SaleInstallment $part, string $status = 'processing'): void
    {
        $part = $part->fresh();
        $this->assertSame([$status, 0.0, 'active', 'unpaid'], [$part->status, (float) $part->plan->amount_paid, $part->plan->status, $part->plan->sale->status]);
        $this->assertSame([], $this->charged);
    }

    // What the cron does about it

    public function test_a_payment_whose_webhook_never_came_is_found_and_not_taken_again(): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part);

        $this->cron(5);
        $this->assertLeft($part);
        $this->assertSame([], $this->asked, 'its webhook is given six hours');

        $this->cron(2);
        $this->assertSettledOnce($part);
        $this->assertSame(1, $this->asks('GET /v1/payment_intents/pi_checkout acct_merchant'), 'on the account the plan is on');

        $this->cron(24);
        $this->assertSettledOnce($part);
    }

    public function test_the_webhook_that_comes_after_is_the_same_payment(): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part);
        $this->cron(7);

        $this->webhook($part)->assertOk();

        $this->assertSettledOnce($part);
    }

    public function test_a_webhook_that_came_leaves_nothing_to_ask(): void
    {
        $part = $this->cameBack($this->bought());
        $this->webhook($part)->assertOk();
        $this->asked = [];

        $this->cron(7);

        $this->assertSettledOnce($part);
        $this->assertSame([], $this->asked);
    }

    public function test_one_an_older_version_put_back_in_the_ladder_is_found_and_not_charged(): void
    {
        $part = $this->cameBack($this->bought());
        $part->update(['status' => 'scheduled']);
        $this->atStripe($part);

        $this->cron(7);

        $this->assertSettledOnce($part);
    }

    public function test_one_an_older_version_put_back_in_the_ladder_is_not_charged_before_it_is_asked_about(): void
    {
        $part = $this->cameBack($this->bought());
        $part->update(['status' => 'scheduled']);

        $this->cron(1);

        $this->assertLeft($part, 'scheduled');
    }

    public static function notPaid(): array
    {
        return [['requires_payment_method'], ['requires_action'], ['processing'], ['canceled']];
    }

    #[DataProvider('notPaid')]
    public function test_one_that_was_not_paid_is_left_as_it_is(string $atStripe): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part, ['status' => $atStripe, 'amount_received' => 0]);

        $this->cron(7);
        $this->assertLeft($part);

        $part->update(['status' => 'scheduled']);
        $this->cron(24);
        $this->assertLeft($part, 'scheduled');
    }

    public function test_one_that_was_not_paid_is_asked_about_less_and_less(): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part, ['status' => 'requires_payment_method', 'amount_received' => 0]);

        for ($hour = 0; $hour < 72; $hour++) {
            $this->cron(1);
        }
        $this->assertLessThanOrEqual(5, $this->asks('pi_checkout'));
        $this->assertGreaterThanOrEqual(3, $this->asks('pi_checkout'));

        for ($day = 0; $day < 40; $day++) {
            $this->cron(24);
        }
        $this->assertLessThanOrEqual(10, $this->asks('pi_checkout'));

        $asked = count($this->asked);
        $part->fresh()->update(['next_attempt_at' => null]);
        $this->cron(1);
        $this->assertCount($asked, $this->asked, 'and after a month not at all');
        $this->assertSame('processing', $part->fresh()->status);
    }

    public function test_one_that_cannot_be_read_is_asked_about_again_and_found(): void
    {
        $part = $this->cameBack($this->bought());
        $this->stripe['/v1/payment_intents/pi_checkout'] = [500, ['error' => ['message' => 'Stripe is down']]];

        $this->cron(7);
        $this->cron(1);
        $this->assertLeft($part);
        $this->assertSame(2, $this->asks('pi_checkout'), 'each run');

        $this->atStripe($part);
        $this->cron(1);
        $this->assertSettledOnce($part);
    }

    public function test_a_checkout_that_cannot_be_read_is_asked_about_again(): void
    {
        $part = $this->bought();
        $part->update(['transaction_reference' => 'cs_1']);

        $this->cron(7);
        $this->cron(1);

        $this->assertLeft($part);
        $this->assertSame(2, $this->asks('/v1/checkout/sessions/cs_1 acct_merchant'));
        $this->pay($part->plan)->assertSessionHas('error', __('messages.installment_payment_in_progress'));
    }

    public function test_a_buyer_who_paid_is_not_put_on_hold_because_stripe_could_not_be_read(): void
    {
        $part = $this->cameBack($this->bought());

        for ($day = 0; $day < 12; $day++) {
            $this->cron(24);
        }

        $this->assertLeft($part);
        $this->assertNull($part->plan->fresh()->delinquent_at);
    }

    public function test_a_checkout_nobody_finished_costs_nothing(): void
    {
        $part = $this->bought();

        $this->cron(7);
        $this->cron(24);

        $this->assertLeft($part);
        $this->assertSame([], $this->asked);
    }

    public function test_a_buyer_who_paid_and_never_came_back_is_found_by_the_checkout(): void
    {
        $part = $this->bought();
        $part->update(['transaction_reference' => 'cs_1']);
        $this->stripe['/v1/checkout/sessions/cs_1'] = [200, ['id' => 'cs_1', 'object' => 'checkout.session', 'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null]];

        $this->cron(7);
        $this->assertLeft($part);

        $this->stripe['/v1/checkout/sessions/cs_1'] = [200, ['id' => 'cs_1', 'object' => 'checkout.session', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_checkout']];
        $this->atStripe($part);
        $this->cron(24);

        $this->assertSettledOnce($part);
        $this->assertSame('pm_x', $part->plan->fresh()->stripe_payment_method_id, 'with the card the rest is charged to');
    }

    public static function contradictions(): array
    {
        return [
            'less than the part' => [['amount' => 10000, 'amount_received' => 10000]],
            'more than the part' => [['amount' => 99900, 'amount_received' => 99900]],
            'another currency' => [['currency' => 'eur']],
            'given back' => [['latest_charge' => ['id' => 'ch_1', 'object' => 'charge', 'amount_refunded' => 25000, 'refunded' => true]]],
            'given back in part' => [['latest_charge' => ['id' => 'ch_1', 'object' => 'charge', 'amount_refunded' => 100, 'refunded' => false]]],
        ];
    }

    #[DataProvider('contradictions')]
    public function test_a_payment_that_contradicts_the_plan_is_put_before_a_person(array $atStripe): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part, $atStripe);

        $this->cron(7);
        $this->assertLeft($part, 'awaiting_reconciliation');
        $this->assertTrue($this->onTheInstallmentsTab($part)['needs_check'], 'who can see it');

        $this->cron(24);
        $this->assertLeft($part, 'awaiting_reconciliation');
        $this->assertSame(1, $this->asks('pi_checkout'));
    }

    public function test_one_the_webhook_settles_meanwhile_is_not_parked(): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part, ['latest_charge' => ['id' => 'ch_1', 'object' => 'charge', 'amount_refunded' => 25000, 'refunded' => true]]);
        $this->meanwhile = function () use ($part) {
            $this->meanwhile = null;
            $this->webhook($part)->assertOk();
        };

        $this->cron(7);

        $this->assertSettledOnce($part);
    }

    /** Its row on the organizer's Installments tab, if it has one. */
    private function onTheInstallmentsTab(SaleInstallment $part): ?array
    {
        return (new InstallmentsTab)->load($part->plan->sale->event->user)['installments']->first();
    }

    public function test_a_first_part_that_is_only_waiting_is_not_the_organizers_to_see(): void
    {
        $part = $this->cameBack($this->bought());
        $this->cron(7);
        $this->assertNull($this->onTheInstallmentsTab($part));

        $this->atStripe($part);
        $this->cron(1);
        $row = $this->onTheInstallmentsTab($part);
        $this->assertSame(['1 / 4', 250.0, false], [$row['progress'], $row['collected'], $row['needs_check']]);
    }

    public function test_a_payment_for_something_else_is_not_its_payment(): void
    {
        $part = $this->cameBack($this->bought());
        $other = $this->bought();
        $this->atStripe($part, ['metadata' => ['installment_id' => UrlUtils::encodeId($other->id)]]);

        $this->cron(7);

        $this->assertLeft($part);
    }

    public function test_the_part_is_read_in_the_plans_currency(): void
    {
        $part = $this->cameBack($this->bought('JPY'));
        $this->atStripe($part, ['amount' => 250, 'amount_received' => 250, 'currency' => 'jpy']);

        $this->cron(7);

        $this->assertSettledOnce($part);
    }

    public function test_a_selfhost_install_asks_its_own_account(): void
    {
        $part = $this->cameBack($this->bought());
        config(['app.hosted' => false]);
        $this->atStripe($part);

        $this->cron(7);

        $this->assertSettledOnce($part);
        $this->assertContains('GET /v1/payment_intents/pi_checkout', $this->asked);
    }

    public function test_a_sale_that_has_expired_is_not_asked_about(): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part);
        $sale = Sale::find($part->plan->sale_id);
        $sale->status = 'expired';
        $sale->save();

        $this->cron(7);

        $this->assertSame(['cancelled', 'cancelled', 'expired'], [$part->fresh()->status, $part->plan->fresh()->status, $sale->fresh()->status]);
        $this->assertSame([[], []], [$this->asked, $this->charged]);
    }

    public function test_a_plan_that_is_over_is_not_asked_about(): void
    {
        $part = $this->cameBack($this->bought());
        $part->plan->update(['status' => 'cancelled']);

        $this->cron(7);

        $this->assertSame([], $this->asked);
    }

    public function test_a_dry_run_asks_nothing(): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part);
        $this->travel(7)->hours();

        $this->artisan('app:charge-installments', ['--dry-run' => true])->assertSuccessful();

        $this->assertLeft($part);
        $this->assertSame([], $this->asked);
    }

    public function test_a_run_with_no_time_left_asks_nothing(): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part);
        $this->travel(7)->hours();

        $this->artisan('app:charge-installments', ['--max-seconds' => 0])->assertSuccessful();

        $this->assertLeft($part);
        $this->assertSame([], $this->asked);
    }

    public function test_a_part_the_cron_does_not_charge_is_not_counted_as_waiting_for_it(): void
    {
        $part = $this->cameBack($this->bought());
        $part->update(['status' => 'scheduled']);
        $this->travel(7)->hours();
        $waiting = function () {
            WorkBacklog::flush();

            return collect(WorkBacklog::snapshot()['entries'])->firstWhere('key', 'installments')['count'];
        };

        $this->assertSame(0, $waiting());

        $part->plan->installments()->where('sequence', 2)->update(['due_at' => now()->subHour()]);
        $this->assertSame(1, $waiting());
    }

    // The parts after it

    public function test_a_later_part_is_charged_as_it_was(): void
    {
        $part = $this->cameBack($this->bought());
        $this->webhook($part)->assertOk();
        $second = $part->plan->installments()->where('sequence', 2)->first();
        $second->update(['due_at' => now()->subMinute()]);

        $this->cron();

        $this->assertSame([app(InstallmentService::class)->idempotencyKeyFor($second->fresh()) => 25000], $this->charged);
        $this->assertSame(['paid', 'pi_offsession'], array_values($second->fresh()->only(['status', 'transaction_reference'])));
    }

    public function test_a_later_part_left_mid_flight_is_tried_again_under_its_own_key(): void
    {
        $part = $this->cameBack($this->bought());
        $this->webhook($part)->assertOk();
        $second = $part->plan->installments()->where('sequence', 2)->first();
        $second->update(['due_at' => now()->subMinute(), 'status' => 'processing']);

        $this->cron(5);
        $this->assertSame([], $this->charged);

        $this->cron(2);
        $this->assertSame([app(InstallmentService::class)->idempotencyKeyFor($second->fresh()) => 25000], $this->charged);
        $this->assertSame('paid', $second->fresh()->status);
    }

    // The buyer's own page

    private function pay(SaleInstallmentPlan $plan, string $mode = 'next'): TestResponse
    {
        $this->stripe['/v1/checkout/sessions'] = [200, ['id' => 'cs_new', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_new']];

        return $this->from('http://localhost/plan')->post(route('installment.pay', ['plan_id' => UrlUtils::encodeId($plan->id), 'secret' => $plan->secret]), ['mode' => $mode]);
    }

    public static function modes(): array
    {
        return [['next'], ['payoff']];
    }

    #[DataProvider('modes')]
    public function test_the_buyer_waits_while_the_first_payment_may_be_on_its_way(string $mode): void
    {
        $part = $this->cameBack($this->bought());
        $this->travel(5)->hours();

        $this->pay($part->plan, $mode)->assertRedirect('http://localhost/plan')->assertSessionHas('error', __('messages.installment_payment_in_progress'));

        $this->assertSame([], $this->asked);
    }

    #[DataProvider('modes')]
    public function test_the_buyer_may_pay_a_first_part_that_was_not_paid(string $mode): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part, ['status' => 'requires_payment_method', 'amount_received' => 0]);
        $this->travel(7)->hours();

        $this->pay($part->plan, $mode)->assertRedirect('https://checkout.stripe.test/cs_new');
    }

    public function test_the_buyer_may_pay_a_first_part_whose_checkout_was_never_finished(): void
    {
        $part = $this->bought();
        $this->travel(7)->hours();

        $this->pay($part->plan)->assertRedirect('https://checkout.stripe.test/cs_new');
    }

    #[DataProvider('modes')]
    public function test_the_buyer_may_pay_a_first_part_a_person_is_looking_into(string $mode): void
    {
        $part = $this->cameBack($this->bought());
        $this->atStripe($part, ['latest_charge' => ['id' => 'ch_1', 'object' => 'charge', 'amount_refunded' => 25000, 'refunded' => true]]);
        $this->cron(7);
        $this->asked = [];

        $this->pay($part->plan, $mode)->assertRedirect('https://checkout.stripe.test/cs_new');
        $this->assertSame(['POST /v1/checkout/sessions acct_merchant'], $this->asked);
    }

    public static function unsettled(): array
    {
        return [['next', 'processing'], ['payoff', 'processing'], ['next', 'scheduled'], ['payoff', 'scheduled']];
    }

    #[DataProvider('unsettled')]
    public function test_the_buyer_is_not_asked_for_a_first_part_they_have_paid(string $mode, string $status): void
    {
        $part = $this->cameBack($this->bought());
        $part->update(['status' => $status]);
        $this->atStripe($part);
        $this->travel(7)->hours();

        $this->pay($part->plan, $mode)->assertRedirect(route('installment.view', ['plan_id' => UrlUtils::encodeId($part->plan->id), 'secret' => $part->plan->secret, 'paid' => 1]));

        $this->assertSettledOnce($part);
        $this->assertNotContains('POST /v1/checkout/sessions acct_merchant', $this->asked);
    }

    #[DataProvider('unsettled')]
    public function test_the_buyer_waits_while_stripe_cannot_be_read(string $mode, string $status): void
    {
        $part = $this->cameBack($this->bought());
        $part->update(['status' => $status]);
        $this->travel(7)->hours();

        $this->pay($part->plan, $mode)->assertRedirect('http://localhost/plan')->assertSessionHas('error', __('messages.installment_payment_in_progress'));

        $this->assertLeft($part, $status);
    }

    #[DataProvider('modes')]
    public function test_a_later_part_is_paid_without_asking_about_the_first(string $mode): void
    {
        $part = $this->cameBack($this->bought());
        $this->webhook($part)->assertOk();
        $this->asked = [];

        $this->pay($part->plan, $mode)->assertRedirect('https://checkout.stripe.test/cs_new');
        $this->assertSame(['POST /v1/checkout/sessions acct_merchant'], $this->asked);

        $part->plan->installments()->where('sequence', 2)->update(['status' => 'processing']);
        $this->pay($part->plan, $mode)->assertSessionHas('error', __('messages.installment_payment_in_progress'));
    }

    // The checkout that begins it

    public function test_the_checkout_is_remembered_so_that_it_can_be_asked_about(): void
    {
        $part = $this->bought();
        $event = $part->plan->sale->event;
        $this->stripe['/v1/checkout/sessions'] = [200, ['id' => 'cs_new', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_new']];

        $this->post(route('event.checkout', ['subdomain' => $event->roles->first()->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt(), 'name' => 'Second Buyer', 'email' => 'second@gmail.com',
            'tickets' => [UrlUtils::encodeId($event->tickets->first()->id) => 1], 'installments' => '1', 'installments_consent' => '1',
        ])->assertRedirect('https://checkout.stripe.test/cs_new');

        $plan = SaleInstallmentPlan::latest('id')->first();
        $this->assertNotSame($part->plan->id, $plan->id);
        $this->assertSame(['cs_new', null, null, null], $plan->installments()->pluck('transaction_reference')->all());
        $this->assertNull($plan->sale->transaction_reference);
    }
}
