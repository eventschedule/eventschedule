<?php

namespace Tests\Feature\Characterization;

use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\SaleRefund;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\SaleRefundResult;
use App\Services\Ticketing\SaleRefundService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\FakesStripeRefunds;
use Tests\TestCase;

/**
 * App\Services\Ticketing\SaleRefundService::claim(), pinned before the method is shaped into named steps
 * (docs/REFACTOR_PLAN.md, lane 14l): which sales may be refunded, the key that makes a second
 * request the first one again, the amount a claim holds and what of it the gateway is told, for an
 * ordinary sale, for one part of a payment plan and for a sale that was paid the wrong amount. The
 * gateway is FakesStripeRefunds' own; SaleRefundTest and PayPalRefundTest hold the reasons, and the
 * second the gateway that reads "no amount" differently.
 */
class RefundClaimCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use FakesStripeRefunds;
    use RefreshDatabase;

    private object $gateway;

    /** Each claim as it was made, before the gateway answered. */
    private array $claims = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = $this->fakeStripeRefunds();

        SaleRefund::created(function (SaleRefund $claim) {
            $this->claims[] = $claim->only([
                'sale_id', 'sale_installment_id', 'currency_code', 'gateway', 'status', 'idempotency_key', 'user_id', 'reason',
            ]) + ['amount' => (float) $claim->amount, 'level' => DB::transactionLevel()];
        });
    }

    private function sale(float $amount = 100.0, array $attrs = [], string $currency = 'USD'): Sale
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['tickets_enabled' => true, 'ticket_currency_code' => $currency]);

        return $this->createSale($event, $role, $attrs + [
            'payment_amount' => $amount, 'payment_method' => 'stripe', 'status' => 'paid', 'transaction_reference' => 'pi_claim',
        ], $this->createTicket($event, ['price' => $amount, 'quantity' => 50]))->fresh();
    }

    /** A 1000.00 sale on a four-part plan. */
    private function partOfAPlan(array $saleAttrs = []): SaleInstallment
    {
        $sale = $this->sale(1000.0, $saleAttrs);
        $sale->event->forceFill(['installments_enabled' => true, 'installment_count' => 4, 'starts_at' => now()->addMonths(6)])->save();
        $part = app(InstallmentService::class)->createPlan($sale, $sale->event->fresh(), 1000.00, 'USD')->installments->firstWhere('sequence', 1);
        $part->update(['status' => 'paid', 'paid_at' => now(), 'transaction_reference' => 'pi_part_1']);

        return $part->fresh();
    }

    private function refund(Sale $sale, ?float $amount = null, ?SaleInstallment $leg = null, ?string $key = null): SaleRefundResult
    {
        return app(SaleRefundService::class)->refund($sale->fresh(), $amount, null, null, $leg, $key);
    }

    private function refundPart(SaleInstallment $part, ?float $amount = null): SaleRefundResult
    {
        return $this->refund($part->plan->sale, $amount, $part);
    }

    /** What the gateway was told each time: the amount, or null for "what you hold". */
    private function told(): array
    {
        return array_column($this->gateway->calls, 'amount');
    }

    private function held(): array
    {
        return array_column($this->claims, 'amount');
    }

    private function assertRefused(string $status, SaleRefundResult $result, int $calls = 0): void
    {
        $this->assertSame($status, $result->status);
        $this->assertNull($result->refund);
        $this->assertCount($calls, $this->gateway->calls);
        $this->assertCount($calls, $this->claims);
    }

    public function test_a_claim_is_written_under_the_sales_lock_before_the_gateway_is_called(): void
    {
        $sale = $this->sale();
        $user = $this->createOwner();
        $locks = [];
        DB::listen(function (QueryExecuted $query) use (&$locks) {
            if (str_contains($query->sql, 'from `sales`') && str_contains($query->sql, 'for update')) {
                $locks[] = [DB::transactionLevel(), count($this->claims), count($this->gateway->calls)];
            }
        });

        app(SaleRefundService::class)->refund($sale, 30.0, $user->id, 'They asked', null, 'request-1');

        // Level 1 is RefreshDatabase's own transaction: the lock and the claim share one, the
        // gateway is called in none, and nothing else locks the sale for a partial refund.
        $this->assertSame([[2, 0, 0]], $locks);
        $this->assertSame([1], $this->gateway->transactionLevels);
        $this->assertSame([[
            'sale_id' => $sale->id, 'sale_installment_id' => null, 'currency_code' => 'USD', 'gateway' => 'stripe',
            'status' => 'pending', 'idempotency_key' => 'sale_refund_'.$sale->id.'_request-1', 'user_id' => $user->id,
            'reason' => 'They asked', 'amount' => 30.0, 'level' => 2,
        ]], $this->claims);
        $this->assertSame([['sale_id' => $sale->id, 'amount' => 30.0, 'key' => 'sale_refund_'.$sale->id.'_request-1', 'currency' => 'USD']], $this->gateway->calls);
    }

    public static function notRefundable(): array
    {
        return [['unpaid'], ['cancelled'], ['expired'], ['refunded']];
    }

    #[DataProvider('notRefundable')]
    public function test_a_sale_that_holds_no_money_is_refused(string $status): void
    {
        $this->assertRefused(SaleRefundResult::NOT_REFUNDABLE, $this->refund($this->sale(100.0, ['status' => $status])));
    }

    public function test_a_sale_that_is_gone_by_the_lock_is_refused(): void
    {
        $sale = $this->sale();
        $stale = $sale->fresh();
        DB::table('sales')->where('id', $sale->id)->delete();

        $this->assertRefused(SaleRefundResult::NOT_REFUNDABLE, app(SaleRefundService::class)->refund($stale));
    }

    public function test_the_row_under_the_lock_decides_and_not_the_one_the_caller_read(): void
    {
        $sale = $this->sale();
        DB::table('sales')->where('id', $sale->id)->update(['status' => 'cancelled']);

        $this->assertRefused(SaleRefundResult::NOT_REFUNDABLE, app(SaleRefundService::class)->refund($sale));
    }

    public function test_a_request_with_a_key_is_that_request_once(): void
    {
        $sale = $this->sale();

        $first = $this->refund($sale, 20.0, key: 'same');
        $again = $this->refund($sale, 55.0, key: 'same');

        $this->assertSame([20.0], $this->told());
        $this->assertTrue($again->refund->is($first->refund));
        $this->assertSame(SaleRefundResult::PARTIALLY_REFUNDED, $again->status);

        // Another key is another request, and so is the same key on another sale.
        $this->refund($sale, 20.0, key: 'other');
        $this->refund($this->sale(), 20.0, key: 'same');
        $this->assertCount(3, $this->gateway->calls);
    }

    public function test_a_replay_is_answered_whatever_the_amount_and_only_while_the_sale_is_refundable(): void
    {
        $sale = $this->sale();

        $this->assertSame(SaleRefundResult::PARTIALLY_REFUNDED, $this->refund($sale, 20.0, key: 'same')->status);
        $this->assertSame(SaleRefundResult::PARTIALLY_REFUNDED, $this->refund($sale, 5000.0, key: 'same')->status, 'the key is asked about before the amount');

        $this->refund($sale, 80.0, key: 'rest');
        $this->assertSame(SaleRefundResult::NOT_REFUNDABLE, $this->refund($sale, 80.0, key: 'rest')->status, 'and the status before the key');
        $this->assertCount(2, $this->gateway->calls);
    }

    public function test_requests_without_a_key_are_separate(): void
    {
        $sale = $this->sale();

        $this->refund($sale, 20.0);
        $this->refund($sale, 20.0);

        $keys = array_column($this->claims, 'idempotency_key');
        $this->assertCount(2, array_unique($keys));
        foreach ($keys as $key) {
            $this->assertMatchesRegularExpression('/^sale_refund_'.$sale->id.'_[0-9a-f]{8}-[0-9a-f-]{27}$/', $key);
        }
    }

    public static function amounts(): array
    {
        // Asked for, then what the claim holds and what the gateway is told; null is a refusal.
        return [
            'everything, unsaid' => [null, 100.0, null],
            'everything, said' => [100.0, 100.0, null],
            'a fraction over' => [100.004, 100.0, null],
            'a fraction short' => [99.996, 100.0, null],
            'a cent short' => [99.99, 99.99, 99.99],
            'a cent over' => [100.01, null, null],
            'a part' => [40.0, 40.0, 40.0],
            'a part with a long tail' => [33.33349, 33.333, 33.333],
            'a thousandth' => [0.001, 0.001, 0.001],
            'nothing' => [0.0, null, null],
            'less than nothing' => [-5.0, null, null],
        ];
    }

    #[DataProvider('amounts')]
    public function test_what_a_claim_holds_and_what_the_gateway_is_told(?float $asked, ?float $holds, ?float $told): void
    {
        $result = $this->refund($this->sale(), $asked);

        if ($holds === null) {
            $this->assertRefused(SaleRefundResult::INVALID_AMOUNT, $result);

            return;
        }

        $this->assertSame([$holds], $this->held());
        $this->assertSame([$told], $this->told());
        $this->assertSame($told === null ? SaleRefundResult::REFUNDED : SaleRefundResult::PARTIALLY_REFUNDED, $result->status);
    }

    public function test_a_currency_without_cents_is_measured_in_its_own_unit(): void
    {
        $this->refund($this->sale(1000.0, [], 'JPY'), 1000.4);
        $this->assertSame([[1000.0], [null]], [$this->held(), $this->told()]);

        $this->assertSame(SaleRefundResult::INVALID_AMOUNT, $this->refund($this->sale(1000.0, [], 'JPY'), 1000.6)->status);
    }

    public function test_the_rest_after_a_part_is_everything_that_is_left(): void
    {
        $sale = $this->sale();

        $this->refund($sale, 30.0);
        $this->assertSame(SaleRefundResult::INVALID_AMOUNT, $this->refund($sale, 70.01)->status);
        $this->assertSame(SaleRefundResult::REFUNDED, $this->refund($sale, 70.0)->status);

        // Stripe reads "no amount" as what it still holds, so the rest is not named to it.
        $this->assertSame([[30.0, 70.0], [30.0, null]], [$this->held(), $this->told()]);
    }

    #[DataProvider('refundable')]
    public function test_a_group_is_refunded_by_its_whole(string $status): void
    {
        $primary = $this->sale(40.0, ['status' => $status]);
        $guest = $this->createSale($primary->event, $primary->event->roles->first(), ['status' => $status, 'payment_method' => 'stripe', 'payment_amount' => 35]);
        foreach ([$primary, $guest] as $sale) {
            $sale->group_id = $primary->id;
            $sale->saveQuietly();
        }

        $this->refund($primary);

        $this->assertSame([[75.0], [null]], [$this->held(), $this->told()]);
    }

    public static function refundable(): array
    {
        return [['paid'], ['amount_mismatch']];
    }

    public function test_a_part_of_a_plan_is_its_own_charge_and_is_always_named(): void
    {
        $part = $this->partOfAPlan();

        $this->refundPart($part);

        $this->assertSame([$part->id], array_column($this->claims, 'sale_installment_id'));
        $this->assertSame([[250.0], [250.0]], [$this->held(), $this->told()]);
    }

    public function test_a_part_of_a_plan_is_held_to_its_own_amount(): void
    {
        $part = $this->partOfAPlan();

        // 1000.00 is what the sale took; this charge was 250.00 of it.
        $this->assertRefused(SaleRefundResult::INVALID_AMOUNT, $this->refundPart($part, 250.01));
        $this->assertSame([], $this->told());

        $this->refundPart($part, 100.0);
        $this->assertSame([[100.0], [100.0]], [$this->held(), $this->told()]);
    }

    public static function claimStatuses(): array
    {
        return [['pending', false], ['succeeded', false], ['awaiting_reconciliation', false], ['failed', true]];
    }

    #[DataProvider('claimStatuses')]
    public function test_a_part_of_a_plan_is_refunded_once(string $earlier, bool $mayTryAgain): void
    {
        $part = $this->partOfAPlan();
        $this->refundPart($part, 100.0);
        SaleRefund::query()->update(['status' => $earlier]);

        $again = $this->refundPart($part, 50.0);

        $this->assertSame($mayTryAgain, $again->status !== SaleRefundResult::INVALID_AMOUNT);
        $this->assertCount($mayTryAgain ? 2 : 1, $this->gateway->calls);
    }

    public function test_another_part_of_the_same_plan_is_its_own_claim(): void
    {
        $part = $this->partOfAPlan();
        $this->refundPart($part);

        $next = $part->plan->installments->firstWhere('sequence', 2);
        $next->update(['status' => 'paid', 'paid_at' => now(), 'transaction_reference' => 'pi_part_2']);
        $this->refundPart($next->fresh());

        $this->assertSame([$part->id, $next->id], array_column($this->claims, 'sale_installment_id'));
    }

    public static function mismatchAmounts(): array
    {
        return [[null], [10.0], [100.0], [5000.0], [0.0], [-1.0]];
    }

    #[DataProvider('mismatchAmounts')]
    public function test_a_sale_paid_the_wrong_amount_goes_back_whole_whatever_is_asked(?float $asked): void
    {
        $sale = $this->sale(100.0, ['status' => 'amount_mismatch']);

        $this->assertSame(SaleRefundResult::REFUNDED, $this->refund($sale, $asked)->status);

        $this->assertSame([[100.0], [null]], [$this->held(), $this->told()]);
        $this->assertSame('refunded', $sale->fresh()->status);
    }

    #[DataProvider('claimStatuses')]
    public function test_a_sale_paid_the_wrong_amount_goes_back_once(string $earlier, bool $mayTryAgain): void
    {
        $sale = $this->sale(100.0, ['status' => 'amount_mismatch']);
        $this->refund($sale);
        SaleRefund::query()->update(['status' => $earlier]);
        DB::table('sales')->where('id', $sale->id)->update(['status' => 'amount_mismatch']);

        $again = $this->refund($sale);

        $this->assertSame($mayTryAgain, $again->status !== SaleRefundResult::INVALID_AMOUNT);
        $this->assertCount($mayTryAgain ? 2 : 1, $this->gateway->calls);
    }

    public function test_a_part_of_a_plan_is_not_refunded_on_a_sale_paid_the_wrong_amount(): void
    {
        $part = $this->partOfAPlan();
        DB::table('sales')->where('id', $part->plan->sale_id)->update(['status' => 'amount_mismatch']);

        $this->assertRefused(SaleRefundResult::INVALID_AMOUNT, $this->refundPart($part));
    }
}
