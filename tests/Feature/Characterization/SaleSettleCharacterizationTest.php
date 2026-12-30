<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendWebhook;
use App\Models\AnalyticsEventsDaily;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Webhook;
use App\Services\Admin\UsageTrackingService;
use App\Services\Promotions\MetaAdsService;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * App\Services\Ticketing\SaleSettlementService::settle(), pinned before the method is shaped into named steps
 * (docs/REFACTOR_PLAN.md, lane 14l): what runs under the sale's lock and what waits for the commit,
 * in order, every refusal with what it logs and what it leaves alone, the amount the sale is held
 * to and the row a payment leaves. SaleSettlementServiceTest holds the reasons.
 */
class SaleSettleCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    private Event $event;

    /** Everything that happened, as `what@transaction level`, repeats in a row folded. */
    private array $trace = [];

    /** Warnings and errors, as [level, message, context]. */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
        Bus::fake([SendWebhook::class]);
        Mail::fake();
    }

    private function sale(array $attrs = [], float $price = 100): Sale
    {
        $owner = $this->createOwner();
        $this->role = $this->createRole($owner);
        Webhook::create([
            'user_id' => $owner->id, 'url' => 'https://example.test/hook', 'secret' => 'shh',
            'event_types' => ['sale.paid'], 'is_active' => true,
        ]);

        return $this->leg($attrs, $price);
    }

    /** One more sale on the same schedule, at an event of its own. */
    private function leg(array $attrs = [], float $price = 100): Sale
    {
        $this->event = $this->createEvent($this->role, ['tickets_enabled' => true, 'payment_method' => 'stripe', 'ticket_currency_code' => 'USD']);

        return $this->createSale($this->event, $this->role, $attrs + [
            'status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => $price, 'email' => 'buyer@gmail.com',
        ], $this->createTicket($this->event, ['price' => $price, 'quantity' => 50]))->fresh();
    }

    private function watch(): void
    {
        DB::listen(function (QueryExecuted $query) {
            $sql = strtolower($query->sql);
            $what = match (true) {
                str_contains($sql, 'from `sales`') && str_contains($sql, 'for update') => 'lock the sale',
                str_starts_with($sql, 'update `sales`') => 'write the sale',
                str_starts_with($sql, 'insert into `audit_logs`') => 'audit',
                str_starts_with($sql, 'insert into analytics_events_daily') => 'revenue',
                // The gateway's own count, and the one the confirmation mail makes as it is sent.
                str_starts_with($sql, 'insert into usage_daily') => 'usage '.$query->bindings[1],
                str_contains($sql, 'from `webhooks`') => 'webhooks',
                default => null,
            };

            if ($what) {
                $this->note($what);
            }
        });

        Events::listen(MessageLogged::class, function (MessageLogged $log) {
            if (in_array($log->level, ['warning', 'error'], true)) {
                $this->logged[] = [$log->level, $log->message, $log->context];
            }
        });

        $meta = \Mockery::mock(MetaAdsService::class);
        $meta->shouldReceive('sendSaleConversion')->andReturnUsing(function (Sale $leg, float $amount) {
            $this->note('conversion '.$leg->id.' '.$amount);
        });
        $this->app->instance(MetaAdsService::class, $meta);
    }

    private function note(string $what): void
    {
        $entry = $what.'@'.DB::transactionLevel();

        if (end($this->trace) !== $entry) {
            $this->trace[] = $entry;
        }
    }

    private function settle(Sale $sale, ?string $reference = 'ref-1', ?float $amount = 100.0, ?string $metric = null, bool $strict = false): string
    {
        return app(SaleSettlementService::class)->settle($sale, $reference, $amount, 'test', $metric, $strict);
    }

    /** The sale.paid webhooks sent, as the ids of their sales. */
    private function webhooks(): array
    {
        $ids = [];
        Bus::assertDispatchedAfterResponse(SendWebhook::class, function ($job) use (&$ids) {
            $payload = (new \ReflectionProperty($job, 'payload'))->getValue($job);
            $this->assertSame('sale.paid', $payload['event']);
            $ids[] = UrlUtils::decodeId(((array) $payload['data'])['id']);

            return true;
        });

        return $ids;
    }

    private function mailCount(): int
    {
        $fake = Mail::getFacadeRoot();

        return count((new \ReflectionProperty($fake, 'mailables'))->getValue($fake))
            + count((new \ReflectionProperty($fake, 'queuedMailables'))->getValue($fake));
    }

    private function revenue(Sale $sale): float
    {
        return (float) AnalyticsEventsDaily::where('event_id', $sale->event_id)->sum('revenue');
    }

    private function assertNobodyTold(): void
    {
        Bus::assertNotDispatchedAfterResponse(SendWebhook::class);
        $this->assertSame(0, $this->mailCount());
    }

    /** A refusal: what it answers and logs, the row as it was, and nobody told. */
    private function assertRefused(string $outcome, Sale $sale, ?array $logged, bool $strict = false): void
    {
        $before = DB::table('sales')->where('id', $sale->id)->first();
        $this->watch();

        $this->assertSame($outcome, $this->settle($sale, 'ref-refused', 100.0, UsageTrackingService::STRIPE_PAYMENT, $strict));

        $this->assertSame(['lock the sale@2'], $this->trace);
        $this->assertSame($logged === null ? [] : [$logged], $this->logged);
        $this->assertEquals($before, DB::table('sales')->where('id', $sale->id)->first());
        $this->assertNobodyTold();
    }

    public function test_a_payment_is_booked_under_the_lock_and_told_after_the_commit(): void
    {
        $sale = $this->sale();
        $this->watch();

        $this->assertSame('paid', $this->settle($sale, 'ref-1', 100.0, UsageTrackingService::STRIPE_PAYMENT));

        // Level 1 is RefreshDatabase's own transaction, so @2 is inside settle()'s and @1 after it.
        // The buyer's mail is the first thing told (PaidSaleNews), and Meta, another server, the last.
        $this->assertSame([
            'lock the sale@2',
            'write the sale@2',
            'audit@2',
            'revenue@2',
            'usage '.UsageTrackingService::EMAIL_TICKET.'@1',
            'webhooks@1',
            'usage '.UsageTrackingService::STRIPE_PAYMENT.'@1',
            'conversion '.$sale->id.' 100@1',
        ], $this->trace);
        $this->assertSame([], $this->logged);
        $this->assertSame([$sale->id], $this->webhooks());
        $this->assertGreaterThan(0, $this->mailCount());

        // The caller's own copy is the row as it now stands.
        $this->assertSame('paid', $sale->status);
        $this->assertSame('ref-1', $sale->transaction_reference);
    }

    public function test_the_row_and_the_audit_a_payment_leaves(): void
    {
        $buyer = $this->createOwner();
        $sale = $this->sale(['user_id' => $buyer->id]);

        $this->settle($sale, 'ref-9', 100.005);

        $sale = $sale->fresh();
        $this->assertSame('paid', $sale->status);
        $this->assertSame('ref-9', $sale->transaction_reference);
        $this->assertNotNull($sale->paid_at);
        $this->assertSame(100.005, (float) $sale->payment_amount, 'what the gateway took is what the sale holds');
        $this->assertSame(100.005, $this->revenue($sale), 'and what its event is credited');

        $audit = AuditLog::where('action', 'sale.paid')->sole();
        $this->assertSame($buyer->id, $audit->user_id);
        $this->assertSame(['Sale', $sale->id], [$audit->model_type, $audit->model_id]);
        $this->assertSame([['status' => 'unpaid'], ['status' => 'paid']], [$audit->old_values, $audit->new_values]);
        $this->assertSame('test:event_id:'.$sale->event_id, $audit->metadata);
    }

    public function test_a_rail_that_is_not_metered_counts_no_usage(): void
    {
        $sale = $this->sale();
        $this->watch();

        $this->settle($sale, null, null);

        $this->assertSame([
            'lock the sale@2', 'write the sale@2', 'audit@2', 'revenue@2',
            'usage '.UsageTrackingService::EMAIL_TICKET.'@1', 'webhooks@1', 'conversion '.$sale->id.' 100@1',
        ], $this->trace);
        $this->assertNull($sale->transaction_reference);
        $this->assertSame(100.0, (float) $sale->payment_amount);
    }

    public function test_the_same_payment_again_does_nothing(): void
    {
        $this->assertRefused('already_paid', $this->sale(['status' => 'paid', 'transaction_reference' => 'ref-1']), null);
    }

    public function test_a_paid_sale_is_paid_to_the_strict_gate_too(): void
    {
        $this->assertRefused('already_paid', $this->sale(['status' => 'paid']), null, strict: true);
    }

    public function test_a_deleted_sale_is_refused_and_logged(): void
    {
        $sale = $this->sale(['status' => 'amount_mismatch', 'is_deleted' => true]);

        $this->assertRefused('deleted', $sale, ['warning', 'Payment callback for a deleted sale - not marking paid', [
            'sale_id' => $sale->id, 'status' => 'amount_mismatch', 'gateway' => 'test',
        ]]);
    }

    public function test_a_deleted_sale_that_was_released_is_called_deleted(): void
    {
        $sale = $this->sale(['status' => 'cancelled', 'is_deleted' => true]);

        $this->assertRefused('deleted', $sale, ['warning', 'Payment callback for a deleted sale - not marking paid', [
            'sale_id' => $sale->id, 'status' => 'cancelled', 'gateway' => 'test',
        ]], strict: true);
    }

    public static function releasedStatuses(): array
    {
        return [['expired', false], ['cancelled', false], ['refunded', false], ['expired', true]];
    }

    #[DataProvider('releasedStatuses')]
    public function test_a_released_sale_is_refused_and_logged(string $status, bool $strict): void
    {
        $sale = $this->sale(['status' => $status]);

        $this->assertRefused('released', $sale, ['warning', 'Payment callback for a released sale - not marking paid', [
            'sale_id' => $sale->id, 'status' => $status, 'gateway' => 'test',
        ]], $strict);
    }

    public function test_the_strict_gate_refuses_a_flagged_sale_and_logs_it(): void
    {
        $sale = $this->sale(['status' => 'amount_mismatch']);

        $this->assertRefused('not_settleable', $sale, ['warning', 'Payment callback for a sale that is not unpaid - not marking paid', [
            'sale_id' => $sale->id, 'status' => 'amount_mismatch', 'gateway' => 'test',
        ]], strict: true);
    }

    public function test_the_strict_gate_settles_an_unpaid_sale(): void
    {
        $this->assertSame('paid', $this->settle($this->sale(), strict: true));
    }

    public function test_a_wrong_amount_parks_the_sale_and_tells_nobody(): void
    {
        $buyer = $this->createOwner();
        $sale = $this->sale(['transaction_reference' => 'stamped', 'user_id' => $buyer->id]);
        $this->watch();

        $this->assertSame('amount_mismatch', $this->settle($sale, 'ref-short', 60.0, UsageTrackingService::STRIPE_PAYMENT));

        $this->assertSame(['lock the sale@2', 'write the sale@2', 'audit@2'], $this->trace);
        $this->assertEquals([['error', 'Payment amount mismatch - sale NOT marked as paid', [
            'sale_id' => $sale->id, 'gateway' => 'test', 'expected_amount' => 100.0, 'received_amount' => 60.0, 'reference' => 'ref-short',
        ]]], $this->logged);
        $this->assertNobodyTold();

        $stored = $sale->fresh();
        $this->assertSame('amount_mismatch', $stored->status);
        $this->assertSame('ref-short', $stored->transaction_reference);
        $this->assertSame(100.0, (float) $stored->payment_amount);

        $audit = AuditLog::where('action', 'sale.paid')->sole();
        $this->assertSame($buyer->id, $audit->user_id);
        $this->assertSame(['Sale', $sale->id], [$audit->model_type, $audit->model_id]);
        $this->assertSame([['status' => 'unpaid'], ['status' => 'amount_mismatch']], [$audit->old_values, $audit->new_values]);
        $this->assertSame('test_amount_mismatch:event_id:'.$sale->event_id, $audit->metadata);

        // Again, with no reference of its own: parked still, from what it was, keeping the one it has.
        $this->assertSame('amount_mismatch', $this->settle($sale, null, 150.0));
        $this->assertSame('ref-short', $sale->fresh()->transaction_reference);
        $this->assertSame(['status' => 'amount_mismatch'], AuditLog::where('action', 'sale.paid')->latest('id')->first()->old_values);
    }

    public static function amounts(): array
    {
        return [
            'two cents over' => [100.02, 'amount_mismatch'],
            'two cents short' => [99.98, 'amount_mismatch'],
            'half a cent over' => [100.005, 'paid'],
            'half a cent short' => [99.995, 'paid'],
            'nothing' => [0.0, 'amount_mismatch'],
            'not said' => [null, 'paid'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_the_amount_is_held_to_within_a_cent(?float $amount, string $outcome): void
    {
        $this->assertSame($outcome, $this->settle($this->sale(), 'ref-1', $amount));
    }

    public function test_a_flagged_sale_is_settled_by_the_right_amount_and_says_what_it_was(): void
    {
        $sale = $this->sale(['status' => 'amount_mismatch']);

        $this->assertSame('paid', $this->settle($sale));

        $audit = AuditLog::where('action', 'sale.paid')->sole();
        $this->assertSame([['status' => 'amount_mismatch'], ['status' => 'paid']], [$audit->old_values, $audit->new_values]);
    }

    public function test_a_grouped_order_is_held_to_its_whole_and_keeps_each_seats_share(): void
    {
        $primary = $this->sale(['payment_amount' => 40]);
        $guest = $this->createSale($this->event, $this->role, ['status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 35, 'email' => 'buyer@gmail.com']);
        foreach ([$primary, $guest] as $sale) {
            $sale->group_id = $primary->id;
            $sale->saveQuietly();
        }
        $primary = $primary->fresh();

        $this->assertSame('amount_mismatch', $this->settle($primary, 'ref-1', 40.0), 'one seat is not the order');
        $this->watch();
        $this->assertSame('paid', $this->settle($primary, 'ref-1', 75.0));

        $this->assertSame([40.0, 35.0], [(float) $primary->fresh()->payment_amount, (float) $guest->fresh()->payment_amount]);
        $this->assertSame(75.0, $this->revenue($primary));
        $this->assertContains('conversion '.$primary->id.' 75@1', $this->trace);
        $this->assertEqualsCanonicalizing([$primary->id, $guest->id], $this->webhooks());
    }

    public function test_an_order_over_several_events_is_held_to_its_whole_and_told_once_per_leg(): void
    {
        $anchor = $this->sale(price: 50);
        $paidByHand = $this->leg(['status' => 'paid'], 20);
        $released = $this->leg(['status' => 'cancelled'], 10);
        $other = $this->leg([], 30);
        $legs = [$anchor, $paidByHand, $released, $other];
        foreach ($legs as $sale) {
            $sale->order_id = $anchor->id;
            $sale->saveQuietly();
        }
        $anchor = $anchor->fresh();

        $this->assertSame('amount_mismatch', $this->settle($anchor, 'ref-1', 50.0), 'one leg is not the order');
        $this->watch();
        $this->assertSame('paid', $this->settle($anchor, 'ref-1', 110.0));

        $this->assertSame(['paid', 'paid', 'cancelled', 'paid'], array_map(fn ($sale) => $sale->fresh()->status, $legs));
        $this->assertSame([50.0, 20.0, 10.0, 30.0], array_map(fn ($sale) => (float) $sale->fresh()->payment_amount, $legs));
        $this->assertSame([50.0, 0.0, 0.0, 30.0], array_map(fn ($sale) => $this->revenue($sale), $legs));
        $this->assertSame(
            ['conversion '.$anchor->id.' 50@1', 'conversion '.$other->id.' 30@1'],
            array_values(array_filter($this->trace, fn ($entry) => str_starts_with($entry, 'conversion'))),
        );
        $this->assertNotContains($released->id, $this->webhooks());
    }

    public function test_a_payment_that_cannot_be_booked_is_not_told(): void
    {
        $sale = $this->sale();
        $this->watch();
        Sale::updated(function () {
            throw new \RuntimeException('the cascade failed');
        });

        try {
            $this->settle($sale, 'ref-1', 100.0, UsageTrackingService::STRIPE_PAYMENT);
            $this->fail('settle() swallowed it');
        } catch (\RuntimeException $e) {
            $this->assertSame('the cascade failed', $e->getMessage());
        }

        $this->assertSame('unpaid', $sale->fresh()->status);
        $this->assertNull($sale->fresh()->transaction_reference);
        $this->assertSame(['lock the sale@2', 'write the sale@2'], $this->trace);
        $this->assertNobodyTold();
    }
}
