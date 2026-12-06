<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\Sale;
use App\Models\SaleInstallmentPlan;
use App\Services\InstallmentService;
use App\Services\UsageTrackingService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\LosesTransactions;
use Tests\TestCase;

/**
 * Bookkeeping beside a payment must not lose the payment.
 *
 * The usage counter drops whatever error it meets, so that it cannot disturb what it counts. Inside
 * a transaction that is wrong for one error: MySQL answers a deadlock by rolling the WHOLE
 * transaction back, so the payment's own rows are gone, and a dropped error lets the code carry on to
 * say it was settled and answer the gateway 200. So the counters run after the commit.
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
}
