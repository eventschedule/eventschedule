<?php

namespace Tests\Feature;

use App\Actions\Appointments\BookingCancelledBy;
use App\Actions\Appointments\CancelBooking;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What an event counts beside its sales (tickets.sold, events.rsvp_sold, analytics_events_daily)
 * goes back by what went in: the same money, on the same day, for the same date of the event.
 * app:check-data compares the two every night, and each of these was a difference it found.
 */
class SalesCountersFollowTheSaleTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $this->event = $this->createEvent($this->role, [
            'tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id,
            'starts_at' => '2027-01-20 18:00:00',
        ]);
    }

    private function sale(array $attrs = [], int $quantity = 1): Sale
    {
        $ticket = $this->event->tickets()->first() ?? $this->createTicket($this->event, ['price' => 40, 'quantity' => 50]);
        $sale = $this->createSale($this->event, $this->role, $attrs + ['status' => 'unpaid', 'payment_method' => 'cash', 'payment_amount' => 40 * $quantity], $ticket, $quantity);

        return $sale;
    }

    private function act(Sale $sale, string $action): void
    {
        $this->actingAs($this->owner)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($sale->id)]), ['action' => $action]);
    }

    /** @return array<string, array{0: int, 1: float}> the sales and the money booked, by day */
    private function booked(): array
    {
        return DB::table('analytics_events_daily')->where('event_id', $this->event->id)->orderBy('date')->get()
            ->mapWithKeys(fn ($row) => [$row->date => [(int) $row->sales_count, (float) $row->revenue]])->all();
    }

    private function ticketsSold(): array
    {
        return json_decode((string) $this->event->tickets()->first()->sold, true) ?? [];
    }

    // ---------------------------------------------------------------- the day

    /** A cash order made on Thursday and paid on Friday was booked on Friday. */
    public function test_a_cancelled_sale_leaves_the_day_it_was_paid_and_not_the_day_it_was_ordered(): void
    {
        $sale = $this->sale(['discount_amount' => 5]);
        $this->travelTo(Carbon::parse('2026-12-11 15:00:00'));
        $this->act($sale, 'mark_paid');
        $this->assertSame(['2026-12-11' => [1, 40.0]], $this->booked());

        $this->travelTo(Carbon::parse('2026-12-14 15:00:00'));
        $this->act($sale, 'cancel');

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame(['2026-12-11' => [0, 0.0]], $this->booked());
        $this->assertSame(0, (int) DB::table('analytics_events_daily')->sum('promo_sales_count'));
        $this->assertSame(0.0, (float) DB::table('analytics_events_daily')->sum('promo_discount_total'));
    }

    /** And another order of the day the first was made keeps its money. */
    public function test_a_refund_takes_nothing_from_another_buyers_day(): void
    {
        $sale = $this->sale();
        app(SaleSettlementService::class)->settle($this->sale(), 'other', 40.0, 'stripe');
        $this->travelTo(Carbon::parse('2026-12-11 15:00:00'));
        $this->act($sale, 'mark_paid');

        $this->act($sale, 'refund');

        $this->assertSame('refunded', $sale->fresh()->status);
        $this->assertSame(['2026-12-10' => [1, 40.0], '2026-12-11' => [0, 0.0]], $this->booked());
    }

    public function test_a_cancelled_booking_leaves_the_day_it_was_paid(): void
    {
        $sale = $this->sale();
        $this->travelTo(Carbon::parse('2026-12-12 15:00:00'));
        $this->act($sale, 'mark_paid');

        app(CancelBooking::class)->handle($sale->fresh(), BookingCancelledBy::Guest);

        $this->assertSame(['2026-12-12' => [0, 0.0]], $this->booked());
    }

    // ---------------------------------------------------------------- what was never booked

    /** An import and a box office sale are entered paid, and no revenue is booked for either. */
    public function test_a_sale_that_was_never_booked_takes_nothing_with_it(): void
    {
        app(SaleSettlementService::class)->settle($this->sale(), 'real', 40.0, 'stripe');

        foreach (['import', 'box_office'] as $method) {
            $sale = $this->sale(['status' => 'paid', 'payment_method' => $method]);
            $this->act($sale, 'cancel');

            $this->assertSame('cancelled', $sale->fresh()->status);
            $this->assertSame(['2026-12-10' => [1, 40.0]], $this->booked(), $method);
        }
    }

    /** One entered unpaid and marked paid later was booked then, and goes back. */
    public function test_an_import_that_was_paid_later_goes_back(): void
    {
        $sale = $this->sale(['payment_method' => 'import']);
        $this->travelTo(Carbon::parse('2026-12-11 15:00:00'));
        $this->act($sale, 'mark_paid');
        $this->assertSame(['2026-12-11' => [1, 40.0]], $this->booked());

        $this->act($sale, 'cancel');

        $this->assertSame(['2026-12-11' => [0, 0.0]], $this->booked());
    }
}
