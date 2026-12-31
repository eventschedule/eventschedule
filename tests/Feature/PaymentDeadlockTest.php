<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\Sale;
use App\Models\SaleInstallmentPlan;
use App\Services\Admin\AuditService;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\PaymentIntent;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\LosesTransactions;
use Tests\TestCase;

/**
 * Bookkeeping beside a payment must not lose the payment.
 *
 * The usage counter and the audit trail both drop whatever error they meet, so that neither can
 * disturb what it counts. Inside a transaction that is wrong for one error: MySQL answers a deadlock
 * by rolling the WHOLE transaction back, so the payment's own rows are gone, and a dropped error
 * lets the code carry on to say it was settled, mail the ticket and answer the gateway 200. The
 * buyer has paid, nothing records it, and the gateway does not ask again.
 *
 * So the counters run after the commit, and the two droppers let a deadlock through while a
 * transaction is open (App\Support\LostTransaction): the payment is made again, and when it is lost
 * for the third time it fails out loud, the gateway retries, and the retry is booked. The tries are
 * TicketDoorsTryAgainTest's: here every payment is inside the test's own transaction, where there is
 * one, so what is lost once here is what was lost three times.
 */
class PaymentDeadlockTest extends TestCase
{
    use CreatesScheduleData;
    use LosesTransactions;
    use RefreshDatabase;

    private const SECRET = 'whsec_test_payment_deadlock';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true,
            'services.stripe.webhook_secret' => null,
            'services.stripe_platform.webhook_secret' => self::SECRET,
        ]);
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function sale(array $attrs = []): Sale
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['tickets_enabled' => true, 'payment_method' => 'stripe', 'ticket_currency_code' => 'USD', 'starts_at' => now()->addMonths(6)->format('Y-m-d H:i:s')]);

        return $this->createSale($event, $role, $attrs + [
            'status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 1000, 'email' => 'buyer@gmail.com',
        ], $this->createTicket($event, ['price' => 1000, 'quantity' => 10]))->fresh();
    }

    /** A four-part plan on an unpaid sale: 250.00 is due now. */
    private function plan(array $saleAttrs = []): SaleInstallmentPlan
    {
        $sale = $this->sale($saleAttrs);
        $sale->event->forceFill(['installments_enabled' => true, 'installment_count' => 4])->save();

        return app(InstallmentService::class)->createPlan($sale, $sale->event->fresh(), 1000.00, 'USD')->fresh('installments');
    }

    private function giftCard(): GiftCard
    {
        $owner = $this->createOwner();
        $owner->forceFill(['payment_url' => 'https://pay.example.org/organizer', 'payment_secret' => 'test-payment-secret'])->save();
        $card = new GiftCard;
        $card->forceFill([
            'role_id' => $this->createRole($owner)->id, 'code' => GiftCard::generateCode(), 'secret' => strtolower(Str::random(32)),
            'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'unpaid', 'payment_method' => 'stripe',
            'purchaser_name' => 'Alice Buyer', 'purchaser_email' => 'alice@test.dev', 'recipient_name' => 'Bob Recipient', 'recipient_email' => 'bob@test.dev',
        ])->save();

        return $card->fresh();
    }

    /** A signed payment_intent.succeeded, as Stripe delivers it, and again when it is not answered 2xx. */
    private function stripeSays(array $metadata, int $amount): TestResponse
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'payment_intent.succeeded', 'data' => ['object' => [
            // One payment for each thing paid for: a sale is found by its payment first.
            'id' => 'pi_'.md5(json_encode($metadata)), 'object' => 'payment_intent', 'amount' => $amount, 'currency' => 'usd', 'metadata' => $metadata,
        ]]]);
        $time = time();

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function usage(): int
    {
        return (int) DB::table('usage_daily')->where('operation', UsageTrackingService::STRIPE_PAYMENT)->sum('count');
    }

    private function assertPartPaid(SaleInstallmentPlan $plan): void
    {
        $this->assertSame(
            ['paid', 250.0, 'paid'],
            [$plan->installments->first()->fresh()->status, (float) $plan->fresh()->amount_paid, $plan->sale->fresh()->status],
        );
    }

    private function assertNothingPaid(SaleInstallmentPlan $plan): void
    {
        $this->assertSame(1, $this->deadlocks);
        $this->assertSame(
            ['processing', 0.0, 'unpaid'],
            [$plan->installments->first()->fresh()->status, (float) $plan->fresh()->amount_paid, $plan->sale->fresh()->status],
        );
        $this->assertNothingMailed();
    }

    private function assertNothingMailed(): void
    {
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    // The usage counter

    public function test_counting_an_installment_cannot_lose_it(): void
    {
        $plan = $this->plan();
        $this->deadlockOn('usage_daily');

        $this->stripeSays(['installment_id' => UrlUtils::encodeId($plan->installments->first()->id)], 25000)->assertOk();

        $this->assertPartPaid($plan);
        $this->assertSame(1, $this->usage());
    }

    public function test_counting_a_gift_card_cannot_lose_it(): void
    {
        $card = $this->giftCard();
        $this->deadlockOn('usage_daily');

        $this->stripeSays(['gift_card_id' => UrlUtils::encodeId($card->id)], 5000)->assertOk();

        $this->assertSame('active', $card->fresh()->status);
        $this->assertSame(1, $this->usage());
    }

    public function test_only_a_payment_that_was_credited_is_counted(): void
    {
        $plan = $this->plan();
        $part = UrlUtils::encodeId($plan->installments->first()->id);
        $card = $this->giftCard();

        $this->stripeSays(['installment_id' => $part], 100)->assertOk();
        $this->stripeSays(['gift_card_id' => UrlUtils::encodeId($card->id)], 100)->assertOk();
        $this->assertSame(0, $this->usage(), 'the wrong amount');

        $this->stripeSays(['installment_id' => $part], 25000)->assertOk();
        $this->stripeSays(['installment_id' => $part], 25000)->assertOk();
        $paid = $this->giftCard();
        $this->stripeSays(['gift_card_id' => UrlUtils::encodeId($paid->id)], 5000)->assertOk();
        $this->stripeSays(['gift_card_id' => UrlUtils::encodeId($paid->id)], 5000)->assertOk();
        $this->assertSame(2, $this->usage(), 'one each, however often Stripe says so');
    }

    // The audit trail

    public function test_a_lost_installment_is_not_said_to_be_paid_and_the_retry_books_it(): void
    {
        $plan = $this->plan();
        $metadata = ['installment_id' => UrlUtils::encodeId($plan->installments->first()->id)];
        $this->deadlockOn('audit_logs');

        $this->stripeSays($metadata, 25000)->assertServerError();
        $this->assertNothingPaid($plan);

        $this->stripeSays($metadata, 25000)->assertOk();
        $this->assertPartPaid($plan);
        $this->assertSame(1, $this->usage());
    }

    public function test_a_lost_sale_is_not_said_to_be_paid_and_the_retry_books_it(): void
    {
        $sale = $this->sale();
        $metadata = ['sale_id' => UrlUtils::encodeId($sale->id)];
        $this->deadlockOn('audit_logs');

        $this->stripeSays($metadata, 100000)->assertServerError();
        $this->assertSame([1, 'unpaid', 0], [$this->deadlocks, $sale->fresh()->status, $this->usage()]);
        $this->assertNothingMailed();

        $this->stripeSays($metadata, 100000)->assertOk();
        $this->assertSame('paid', $sale->fresh()->status);
    }

    public function test_a_lost_flag_is_not_said_to_be_set(): void
    {
        $sale = $this->sale();
        $this->deadlockOn('audit_logs');

        try {
            $this->assertNotSame('amount_mismatch', app(SaleSettlementService::class)->settle($sale, 'pi_1', 1.0, 'test'));
        } catch (\PDOException $e) {
            $this->assertStringContainsString('Deadlock found', $e->getMessage());
        }

        $this->assertSame([1, 'unpaid'], [$this->deadlocks, $sale->fresh()->status]);
    }

    public function test_a_lost_gift_card_is_not_said_to_be_paid_and_the_retry_books_it(): void
    {
        $card = $this->giftCard();
        $metadata = ['gift_card_id' => UrlUtils::encodeId($card->id)];
        $this->deadlockOn('audit_logs');

        $this->stripeSays($metadata, 5000)->assertServerError();
        $this->assertSame([1, 'unpaid', 0], [$this->deadlocks, $card->fresh()->status, $this->usage()]);
        $this->assertNothingMailed();

        $this->stripeSays($metadata, 5000)->assertOk();
        $this->assertSame('active', $card->fresh()->status);
    }

    public function test_a_lost_gift_card_is_not_said_to_be_paid_by_invoice_ninja(): void
    {
        $card = $this->giftCard();
        $card->update(['payment_method' => 'invoiceninja', 'transaction_reference' => 'inv_1']);
        $card->role->user->forceFill(['invoiceninja_webhook_secret' => 'ninja-secret'])->save();
        $says = fn () => $this->postJson(route('invoiceninja.webhook'), ['paymentables' => [['invoice_id' => 'inv_1', 'amount' => 50]]], ['X-Webhook-Secret' => 'ninja-secret']);
        $this->deadlockOn('audit_logs');

        $says()->assertServerError();
        $this->assertSame([1, 'unpaid'], [$this->deadlocks, $card->fresh()->status]);
        $this->assertNothingMailed();

        $says()->assertOk();
        $this->assertSame('active', $card->fresh()->status);
    }

    public function test_a_lost_gift_card_is_not_said_to_be_paid_by_a_payment_link(): void
    {
        $card = $this->giftCard();
        $address = route('gift_card.payment_url.success', ['subdomain' => $card->role->subdomain, 'gift_card_id' => UrlUtils::encodeId($card->id)]).'?secret=test-payment-secret';
        $this->deadlockOn('audit_logs');

        $this->get($address)->assertServerError();
        $this->assertSame([1, 'unpaid'], [$this->deadlocks, $card->fresh()->status]);
        $this->assertNothingMailed();

        $this->get($address)->assertRedirect();
        $this->assertSame('active', $card->fresh()->status);
    }

    /** The cron has charged the card itself, so the charge is parked for a person, never left to be taken again. */
    public function test_a_charge_the_cron_made_and_lost_is_parked_and_the_webhook_still_books_it(): void
    {
        $plan = $this->plan(['status' => 'paid']);
        $plan->update(['amount_paid' => 250, 'stripe_customer_id' => 'cus_x', 'stripe_payment_method_id' => 'pm_x']);
        $plan->installments->first()->update(['status' => 'paid', 'paid_at' => now()]);
        $due = $plan->installments->firstWhere('sequence', 2);
        $due->update(['due_at' => now()->subHour()]);
        $this->partialMock(InstallmentService::class)->shouldReceive('chargeOffSession')->once()->andReturn(
            PaymentIntent::constructFrom(['id' => 'pi_1', 'status' => 'succeeded', 'customer' => 'cus_x', 'payment_method' => 'pm_x'])
        );
        $this->deadlockOn('audit_logs');

        $this->artisan('app:charge-installments')->assertSuccessful();
        $this->assertSame([1, 'awaiting_reconciliation', 250.0], [$this->deadlocks, $due->fresh()->status, (float) $plan->fresh()->amount_paid]);

        // Long after a charge left mid-flight would have been tried again.
        $this->travel(3)->days();
        $this->artisan('app:charge-installments')->assertSuccessful();

        $this->stripeSays(['installment_id' => UrlUtils::encodeId($due->id)], 25000)->assertOk();
        $this->assertSame(['paid', 500.0], [$due->fresh()->status, (float) $plan->fresh()->amount_paid]);
    }

    // The rule itself

    public static function droppers(): array
    {
        return [
            'the audit trail' => ['audit_logs', fn () => AuditService::log(AuditService::SALE_PAID, null, 'Sale', 1)],
            'the usage counter' => ['usage_daily', fn () => UsageTrackingService::track(UsageTrackingService::STRIPE_PAYMENT)],
        ];
    }

    #[DataProvider('droppers')]
    public function test_a_deadlock_reaches_whoever_opened_the_transaction(string $table, \Closure $record): void
    {
        $this->deadlockOn($table);

        $this->expectException(\PDOException::class);
        $this->expectExceptionMessage('Deadlock found');

        DB::transaction($record);
    }

    public function test_any_other_failure_of_the_bookkeeping_is_dropped_as_it_was(): void
    {
        DB::connection()->beforeExecuting(function (string $sql) {
            if (preg_match('/^\s*insert into `?(audit_logs|usage_daily)\b/i', $sql)) {
                throw new \RuntimeException('the disk is full');
            }
        });

        $this->assertNull(AuditService::log(AuditService::SALE_PAID, null, 'Sale', 1));
        UsageTrackingService::track(UsageTrackingService::STRIPE_PAYMENT);

        DB::transaction(function () {
            $this->assertNull(AuditService::log(AuditService::SALE_PAID, null, 'Sale', 1));
            UsageTrackingService::track(UsageTrackingService::STRIPE_PAYMENT);
        });
    }
}
