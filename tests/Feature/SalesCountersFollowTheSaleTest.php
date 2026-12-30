<?php

namespace Tests\Feature;

use App\Actions\Appointments\BookingCancelledBy;
use App\Actions\Appointments\CancelBooking;
use App\Models\Event;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\FakesStripeRefunds;
use Tests\TestCase;

/**
 * What an event counts beside its sales (tickets.sold, events.rsvp_sold, analytics_events_daily)
 * goes back by what went in: the same money, on the same day, for the same date of the event.
 * app:check-data compares the two every night, and each of these was a difference it found.
 */
class SalesCountersFollowTheSaleTest extends TestCase
{
    use CreatesScheduleData;
    use FakesStripeRefunds;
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

        $this->travelTo(Carbon::parse('2026-12-14 15:00:00'));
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

    // ---------------------------------------------------------------- the date moved

    /** A registration event moved to another day used to forget who had registered: its limit began again. */
    public function test_a_moved_event_keeps_its_registrations(): void
    {
        $event = $this->createEvent($this->role, ['rsvp_enabled' => true, 'rsvp_limit' => 2, 'creator_role_id' => $this->role->id, 'starts_at' => '2027-01-20 18:00:00']);
        $register = fn (string $email) => $this->post(route('event.rsvp', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->fresh()->saleEventDateFromStartsAt(), 'name' => 'A Guest', 'email' => $email,
        ]);
        $register('one@gmail.com');

        // The second while the page that moves the event is open.
        $moved = $event->fresh();
        $register('two@gmail.com');
        $moved->starts_at = '2027-01-27 18:00:00';
        $moved->save();

        $this->assertSame(['2027-01-27' => 2], json_decode($event->fresh()->rsvp_sold, true));
        $register('three@gmail.com');
        $this->assertSame(2, Sale::where('event_id', $event->id)->count(), 'the event was full before it moved, and still is');
    }

    /** Every sale moves with the event, so every ticket sold does too, whichever date it was kept under. */
    public function test_a_moved_event_keeps_the_tickets_of_all_its_dates(): void
    {
        $this->sale(['event_date' => '2027-01-13'], 3);
        $this->sale(['event_date' => '2027-01-20'], 2);
        $this->assertSame(['2027-01-13' => 3, '2027-01-20' => 2], $this->ticketsSold());

        $moved = $this->event->fresh();
        $moved->starts_at = '2027-01-27 18:00:00';
        $moved->save();

        $this->assertSame(['2027-01-27'], Sale::distinct()->pluck('event_date')->all());
        $this->assertSame(['2027-01-27' => 5], $this->ticketsSold());
    }

    // ---------------------------------------------------------------- a mismatch deleted

    /** Its seats on a seating plan were given back, and the number of tickets left was not. */
    public function test_deleting_a_sale_whose_payment_did_not_match_puts_its_tickets_back_on_sale(): void
    {
        $sale = $this->sale(['payment_method' => 'stripe'], 2);
        $this->assertSame('amount_mismatch', app(SaleSettlementService::class)->settle($sale, 'ref', 10.0, 'stripe'));

        $this->act($sale, 'delete');
        $this->assertSame([true, ['2027-01-20' => 0]], [(bool) $sale->fresh()->is_deleted, $this->ticketsSold()]);

        // Again, and it does not give back what somebody else holds.
        $this->sale(['status' => 'paid']);
        $this->act($sale->fresh(), 'delete');
        $this->assertSame(['2027-01-20' => 1], $this->ticketsSold());
    }

    /** Any other sale gave its tickets back when it was released, and gives them back once. */
    public function test_deleting_any_other_sale_gives_its_tickets_back_once(): void
    {
        $this->sale(['status' => 'paid'], 5);

        foreach (['paid', 'unpaid'] as $status) {
            $sale = $this->sale(['status' => $status], 2);
            $this->act($sale, 'delete');
            $this->assertSame(['2027-01-20' => 5], $this->ticketsSold(), $status);

            $sale = $this->sale(['status' => $status], 2);
            $this->act($sale, 'cancel');
            $this->act($sale, 'delete');
            $this->assertSame(['2027-01-20' => 5], $this->ticketsSold(), $status.', cancelled first');
        }
    }

    /** The others of a party that paid the wrong sum hold a ticket each. */
    public function test_a_party_whose_payment_did_not_match_gives_back_every_ticket(): void
    {
        $sale = $this->sale(['payment_method' => 'stripe']);
        $guest = $this->sale(['payment_method' => 'stripe']);
        Sale::whereIn('id', [$sale->id, $guest->id])->update(['group_id' => $sale->id]);
        app(SaleSettlementService::class)->settle($sale->fresh(), 'ref', 10.0, 'stripe');
        $this->assertSame(['2027-01-20' => 2], $this->ticketsSold());

        $this->act($sale, 'delete');

        $this->assertSame(['2027-01-20' => 0], $this->ticketsSold());
        $this->assertSame(2, Sale::where('is_deleted', true)->count());
    }

    /** What a site admin does with a payment that did not match: the platform's page, not the owner's. */
    private function decide(Sale $sale, string $decision): TestResponse
    {
        return $this->actingAs($this->createOwner(true))->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->post(route('admin.sale.'.$decision, ['sale' => $sale->id]));
    }

    /**
     * Eight tickets of other buyers, and an order whose payment did not match: one sale of two
     * tickets, a party of two, or a cart of two legs.
     */
    private function mismatched(string $shape, array $attrs = []): Sale
    {
        $this->sale(['status' => 'paid'], 8);
        $sale = $this->sale($attrs + ['payment_method' => 'stripe'], $shape === 'single' ? 2 : 1);

        if ($shape !== 'single') {
            $other = $this->sale(['payment_method' => 'stripe']);
            Sale::whereIn('id', [$sale->id, $other->id])->update([$shape === 'party' ? 'group_id' : 'order_id' => $sale->id]);
        }

        $this->assertSame('amount_mismatch', app(SaleSettlementService::class)->settle($sale->fresh(), 'pi_short', 10.0, 'stripe'));
        $this->assertSame(['2027-01-20' => 10], $this->ticketsSold());

        return $sale->fresh();
    }

    public static function shapes(): array
    {
        return ['a single sale' => ['single'], 'a party' => ['party'], 'a cart' => ['cart']];
    }

    /** The gateway still holds the money of a deleted one, so it is refunded; its tickets are back already. */
    #[DataProvider('shapes')]
    public function test_refunding_a_deleted_mismatch_gives_its_tickets_back_no_second_time(string $shape): void
    {
        $refunds = $this->fakeStripeRefunds();
        $sale = $this->mismatched($shape);

        $this->act($sale, 'delete');
        $this->assertSame(['2027-01-20' => 8], $this->ticketsSold());
        $this->act($sale, 'delete');
        $this->assertSame(['2027-01-20' => 8], $this->ticketsSold(), 'deleted twice');

        $this->decide($sale, 'refund')->assertSessionHas('success');

        $this->assertSame(['refunded', 1], [$sale->fresh()->status, count($refunds->calls)]);
        $this->assertSame(['2027-01-20' => 8], $this->ticketsSold(), 'the other buyers hold eight');
    }

    #[DataProvider('shapes')]
    public function test_refunding_a_mismatch_nobody_deleted_gives_its_tickets_back_once(string $shape): void
    {
        $this->fakeStripeRefunds();
        $sale = $this->mismatched($shape);

        $this->decide($sale, 'refund')->assertSessionHas('success');
        $this->assertSame(['refunded', ['2027-01-20' => 8]], [$sale->fresh()->status, $this->ticketsSold()]);

        $this->act($sale, 'delete');
        $this->assertSame(['2027-01-20' => 8], $this->ticketsSold(), 'deleted after its refund');
    }

    /** Deleting left the promo code and the gift card alone, so the refund is what gives those back. */
    public function test_refunding_a_deleted_mismatch_gives_back_its_promo_code_and_gift_card(): void
    {
        $this->fakeStripeRefunds();
        $code = PromoCode::create(['event_id' => $this->event->id, 'code' => 'EARLY', 'type' => 'fixed', 'value' => 5, 'is_active' => true, 'times_used' => 3]);
        $card = new GiftCard;
        $card->forceFill([
            'role_id' => $this->role->id, 'code' => 'GIFT-1', 'secret' => 'secret-1', 'recipient_name' => 'A Guest', 'recipient_email' => 'guest@gmail.com', 'amount' => 50, 'remaining_amount' => 30, 'currency_code' => 'USD', 'status' => 'active',
            'purchaser_name' => 'A Friend', 'purchaser_email' => 'friend@gmail.com', 'payment_method' => 'cash',
        ])->save();
        $held = fn (): array => [(int) $code->fresh()->times_used, (float) $card->fresh()->remaining_amount];
        $sale = $this->mismatched('single', ['promo_code_id' => $code->id, 'gift_card_id' => $card->id, 'gift_card_amount' => 20]);

        $this->act($sale, 'delete');
        $this->assertSame([3, 30.0], $held());

        $this->decide($sale, 'refund')->assertSessionHas('success');
        $this->assertSame([2, 50.0], $held());
    }

    /** Its tickets are on sale again, so nobody is told they hold them. */
    public function test_a_deleted_mismatch_cannot_be_approved(): void
    {
        $sale = $this->mismatched('single');
        $this->act($sale, 'delete');

        $this->decide($sale, 'approve')->assertSessionHas('error', __('messages.sale_not_found'));

        $this->assertSame(['amount_mismatch', ['2027-01-20' => 8]], [$sale->fresh()->status, $this->ticketsSold()]);
        $this->assertSame(0.0, (float) array_sum(array_column($this->booked(), 1)));
    }

    /** Nor one the owner deletes while the admin's click is on its way. */
    public function test_a_mismatch_deleted_under_the_admins_click_is_not_approved(): void
    {
        $sale = $this->mismatched('single');
        $raced = false;
        Sale::retrieved(function (Sale $read) use ($sale, &$raced) {
            if (! $raced && $read->id === $sale->id) {
                $raced = true;
                DB::table('sales')->where('id', $sale->id)->update(['is_deleted' => true]);
            }
        });

        $this->decide($sale, 'approve')->assertSessionHas('error', __('messages.sale_not_found'));

        $this->assertSame([true, 'amount_mismatch'], [$raced, $sale->fresh()->status]);
    }

    /** A payment that arrives late, or in full, does not bring one back either; nor does the owner. */
    public function test_nothing_else_makes_a_deleted_mismatch_paid(): void
    {
        $sale = $this->mismatched('single');
        $this->act($sale, 'delete');

        $this->assertSame('deleted', app(SaleSettlementService::class)->settle($sale->fresh(), 'pi_full', 80.0, 'stripe'));
        $this->act($sale, 'mark_paid');

        $this->assertSame(['amount_mismatch', ['2027-01-20' => 8]], [$sale->fresh()->status, $this->ticketsSold()]);
    }
}
