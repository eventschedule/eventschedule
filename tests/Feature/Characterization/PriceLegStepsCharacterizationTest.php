<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Ticket;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * App\Services\Ticketing\Checkout\PriceLeg::priceSaleLeg(), the cases PriceSaleLegCharacterizationTest
 * does not reach, pinned before the method is shaped into named steps (docs/REFACTOR_PLAN.md, lane 14).
 *
 * Each case was found by planting a break in the method and watching every checkout test pass
 * (123 plants, 83 caught before this file, 110 with it): answers whose fields carry no index or
 * the tenth, tags in an answer, a guest list one short of the seats, an add-on left at zero or
 * posted where add-ons are not sold, a code that gives nothing, a card on a free order, a donation
 * beside one sale per attendee or refused in euros, and every value an attendee's own sale copies
 * from the order. Rows are read back whole, as in PriceSaleLegCharacterizationTest.
 *
 * Not held, because no request can tell the planted code from the real one:
 * - a ticket type at quantity zero: TicketCheckoutRequest drops those rows (prepareForValidation()
 *   and the cart's legs) and the API asks for at least one, so the `$quantity > 0` tests in the
 *   ticket loops never see a zero;
 * - the standard flow's two early writes of payment_amount (after the ticket lines and after the
 *   add-ons), which the final `max(0, $subtotalAfterVolume - ...)` overwrites before anything
 *   reads the sale;
 * - `LOWER(code) = ?` against a plain `code = ?`: the column's collation already ignores case;
 * - the promo code's `lockForUpdate()`, which one test connection cannot race;
 * - the `max(0, ...)` floors on the order total the card is drawn against, on the standard sale's
 *   payment and on a seat's net in the card's waterfall: PromoCode::calculateDiscount() never gives
 *   more than the tickets it applies to, the card never pays more than what is left, and only the
 *   last seat (never the first) takes rounding, after which nothing is drawn;
 * - `if ($giftCardApplied > 0)` before the waterfall: with nothing applied it hands out zeros;
 * - an attendee's email, which arrives trimmed (TrimStrings) and validated as an address, so
 *   strip_tags(trim()) changes nothing;
 * - `$sale->status ?? 'unpaid'` on an attendee's sale: CheckOut sets the order's sale to unpaid
 *   just before it is priced.
 */
class PriceLegStepsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function ticketedEvent(Role $role, array $attrs = []): Event
    {
        return $this->createEvent($role, array_merge([
            'tickets_enabled' => true,
            'ticket_currency_code' => 'USD',
            'payment_method' => 'cash',
            'creator_role_id' => $role->id,
        ], $attrs));
    }

    private function checkout(Role $role, array $data)
    {
        return $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), $data);
    }

    private function dateOf(Event $event): string
    {
        return Carbon::parse($event->starts_at)->format('Y-m-d');
    }

    private function money($value): ?float
    {
        return $value === null ? null : round((float) $value, 3);
    }

    private function giftCard(Role $role, float $amount): GiftCard
    {
        $card = new GiftCard;
        $card->role_id = $role->id;
        $card->code = GiftCard::generateCode();
        $card->secret = strtolower(Str::random(32));
        $card->amount = $amount;
        $card->remaining_amount = $amount;
        $card->currency_code = 'USD';
        $card->status = 'active';
        $card->payment_method = 'cash';
        $card->purchaser_name = 'Alice';
        $card->purchaser_email = 'alice@test.dev';
        $card->recipient_name = 'Bob';
        $card->recipient_email = 'bob@test.dev';
        $card->activated_at = now();
        $card->save();

        return $card->fresh();
    }

    /** Every sale row of the events, in id order, as plain values (PriceSaleLegCharacterizationTest's shape). */
    private function rows(array $eventIds): array
    {
        $sales = Sale::whereIn('event_id', $eventIds)->orderBy('id')->with('saleTickets.ticket')->get();
        $position = $sales->pluck('id')->flip();

        return $sales->map(fn (Sale $sale) => [
            'email' => $sale->email,
            'name' => $sale->name,
            'payment_amount' => $this->money($sale->payment_amount),
            'discount_amount' => $this->money($sale->discount_amount),
            'volume_discount_amount' => $this->money($sale->volume_discount_amount),
            'gift_card_amount' => $this->money($sale->gift_card_amount),
            'donation_amount' => $this->money($sale->donation_amount),
            'group' => $sale->group_id === null ? null : $position[$sale->group_id] ?? 'elsewhere',
            'lines' => $sale->saleTickets->sortBy('id')->map(fn ($line) => [
                'ticket' => $line->ticket->type,
                'quantity' => (int) $line->quantity,
                'seats' => $line->seats,
                'custom' => array_filter(array_combine(range(1, 10), array_map(fn ($i) => $line->{"custom_value{$i}"}, range(1, 10))), fn ($v) => $v !== null),
            ])->values()->all(),
        ])->all();
    }

    private function row(array $values): array
    {
        return array_merge([
            'email' => null, 'name' => null, 'payment_amount' => 0.0, 'discount_amount' => null,
            'volume_discount_amount' => null, 'gift_card_amount' => null, 'donation_amount' => null,
            'group' => null, 'lines' => [],
        ], $values);
    }

    /** Fields with no index take their place in the list, the tenth index is kept, and tags are dropped. */
    private function answeredTicket(Event $event, string $type, float $price): Ticket
    {
        return $this->createTicket($event, [
            'type' => $type, 'price' => $price, 'quantity' => 20,
            'custom_fields' => [
                'size' => ['name' => 'Size', 'type' => 'string'],
                'diet' => ['name' => 'Diet', 'type' => 'string'],
                'last' => ['name' => 'Last', 'type' => 'string', 'index' => 10],
            ],
        ]);
    }

    public function test_answers_in_one_sale_are_kept_by_place_up_to_the_tenth(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role);
        $ticket = $this->answeredTicket($event, 'Seat', 10);
        $other = $this->createTicket($event, ['type' => 'Other', 'price' => 4, 'quantity' => 20]);
        $id = UrlUtils::encodeId($ticket->id);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [$id => 2, UrlUtils::encodeId($other->id) => 0],
            'ticket_custom_values' => [$id => ['size' => ' <b>L</b> ', 'diet' => 'None', 'last' => 'Ten']],
        ]);

        $this->assertSame([
            $this->row([
                'email' => 'ann@guests.org', 'name' => 'Ann', 'payment_amount' => 20.0,
                'lines' => [['ticket' => 'Seat', 'quantity' => 2, 'seats' => '{"1":null,"2":null}', 'custom' => [1 => 'L', 2 => 'None', 10 => 'Ten']]],
            ]),
        ], $this->rows([$event->id]));
    }

    /**
     * The same with one sale per attendee: each guest's answers by place, the tenth kept, tags
     * dropped; a ticket type left at zero (another event's, which the order cannot buy) is passed by.
     */
    public function test_answers_per_attendee_are_kept_by_place_up_to_the_tenth(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role, ['individual_tickets' => true, 'individual_ticket_fields' => true]);
        $ticket = $this->answeredTicket($event, 'Seat', 10);
        $elsewhere = $this->createTicket($this->ticketedEvent($role), ['type' => 'Elsewhere', 'price' => 3, 'quantity' => 20]);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 2, UrlUtils::encodeId($elsewhere->id) => 0],
            'guests' => [
                ['name' => 'Ann', 'email' => 'ann@guests.org'],
                ['name' => 'Bo', 'email' => 'bo@guests.org'],
            ],
            'guest_ticket_custom_values' => [
                0 => ['size' => ' <b>M</b> ', 'diet' => 'Vegan', 'last' => 'First ten'],
                1 => ['size' => '<i>S</i>', 'diet' => 'Halal', 'last' => 'Second ten'],
            ],
        ]);

        $this->assertSame([
            $this->row([
                'email' => 'ann@guests.org', 'name' => 'Ann', 'payment_amount' => 10.0, 'group' => 0,
                'lines' => [['ticket' => 'Seat', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => [1 => 'M', 2 => 'Vegan', 10 => 'First ten']]],
            ]),
            $this->row([
                'email' => 'bo@guests.org', 'name' => 'Bo', 'payment_amount' => 10.0, 'group' => 0,
                'lines' => [['ticket' => 'Seat', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => [1 => 'S', 2 => 'Halal', 10 => 'Second ten']]],
            ]),
        ], $this->rows([$event->id]));
    }

    /** A guest list one short of the seats is refused, and nothing is written or spent. */
    public function test_two_guests_for_three_seats_is_refused(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role, ['individual_tickets' => true]);
        $ticket = $this->createTicket($event, ['type' => 'Seat', 'price' => 10, 'quantity' => 10]);
        $promo = PromoCode::create(['event_id' => $event->id, 'code' => 'OFF', 'type' => 'fixed', 'value' => 2, 'is_active' => true]);
        $card = $this->giftCard($role, 15);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Lead', 'email' => 'lead@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 3],
            'promo_code' => 'OFF', 'gift_card_code' => $card->code,
            'guests' => [
                ['name' => 'Lead', 'email' => 'lead@guests.org'],
                ['name' => 'Two', 'email' => 'two@guests.org'],
            ],
        ])->assertSessionHas('error', __('messages.error'));

        $this->assertSame([], $this->rows([$event->id]));
        $this->assertSame(15.0, $this->money($card->fresh()->remaining_amount));
        $this->assertSame(0, (int) $promo->fresh()->times_used);
    }

    /** An add-on left at zero writes no line. */
    public function test_an_add_on_left_at_zero_writes_no_line(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'Seat', 'price' => 10, 'quantity' => 10]);
        $parking = $this->createTicket($event, ['type' => 'Parking', 'price' => 5, 'quantity' => 10, 'is_addon' => true]);
        $shirt = $this->createTicket($event, ['type' => 'Shirt', 'price' => 7, 'quantity' => 10, 'is_addon' => true]);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'addons' => [UrlUtils::encodeId($parking->id) => 1, UrlUtils::encodeId($shirt->id) => 0],
        ]);

        $this->assertSame([
            $this->row([
                'email' => 'ann@guests.org', 'name' => 'Ann', 'payment_amount' => 15.0,
                'lines' => [
                    ['ticket' => 'Seat', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []],
                    ['ticket' => 'Parking', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []],
                ],
            ]),
        ], $this->rows([$event->id]));
    }

    /**
     * A code that is switched off gives nothing and is not counted; one that gives nothing because
     * it is kept to a ticket type not bought is not counted either, and the sale names no code.
     */
    public function test_a_code_that_gives_nothing_is_not_applied_or_counted(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role);
        $seat = $this->createTicket($event, ['type' => 'Seat', 'price' => 10, 'quantity' => 10]);
        $box = $this->createTicket($event, ['type' => 'Box', 'price' => 50, 'quantity' => 10]);
        $off = PromoCode::create(['event_id' => $event->id, 'code' => 'OFF', 'type' => 'fixed', 'value' => 2, 'is_active' => false]);
        $boxOnly = PromoCode::create(['event_id' => $event->id, 'code' => 'BOX', 'type' => 'fixed', 'value' => 5, 'is_active' => true, 'ticket_ids' => [$box->id]]);

        foreach (['OFF' => 'ann@guests.org', 'BOX' => 'bo@guests.org'] as $code => $email) {
            $this->checkout($role, [
                'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
                'name' => 'Buyer', 'email' => $email,
                'tickets' => [UrlUtils::encodeId($seat->id) => 1],
                'promo_code' => $code,
            ]);
        }

        $line = [['ticket' => 'Seat', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []]];
        $this->assertSame([
            $this->row(['email' => 'ann@guests.org', 'name' => 'Buyer', 'payment_amount' => 10.0, 'lines' => $line]),
            $this->row(['email' => 'bo@guests.org', 'name' => 'Buyer', 'payment_amount' => 10.0, 'lines' => $line]),
        ], $this->rows([$event->id]));
        $this->assertSame([null, null], Sale::orderBy('id')->pluck('promo_code_id')->all());
        $this->assertSame(0, (int) $off->fresh()->times_used);
        $this->assertSame(0, (int) $boxOnly->fresh()->times_used);
    }

    /**
     * A code on one sale per attendee across several ticket types is worked out from tickets that
     * already know their event, so the event is not read again for each of them. Counted here,
     * because at three types the extra reads stay under QueryGuard's repeat limit, and at five the
     * ticket lookups already pass it. One of the seven is the order reading its event again once it
     * holds the tickets (LegsNow).
     */
    public function test_a_code_across_ticket_types_per_attendee_reads_the_event_no_more_often(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role, ['individual_tickets' => true]);
        $tickets = [];
        $guests = [];
        foreach (['A', 'B', 'C'] as $i => $type) {
            $ticket = $this->createTicket($event, ['type' => $type, 'price' => 10 + $i, 'quantity' => 10]);
            $tickets[UrlUtils::encodeId($ticket->id)] = 1;
            $guests[] = ['name' => 'Guest '.$type, 'email' => strtolower($type).'@guests.org'];
        }
        $promo = PromoCode::create(['event_id' => $event->id, 'code' => 'TEN', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $eventReads = 0;
        DB::listen(function ($query) use (&$eventReads) {
            if (str_starts_with($query->sql, 'select * from `events`')) {
                $eventReads++;
            }
        });

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Guest A', 'email' => 'a@guests.org',
            'tickets' => $tickets, 'guests' => $guests, 'promo_code' => 'TEN',
        ]);

        // 10% of 33 is 3.30, shared by price: 1, 1.1 and the last seat the rest, 1.2.
        $this->assertSame([9.0, 9.9, 10.8], array_map(fn ($row) => $row['payment_amount'], $this->rows([$event->id])));
        $this->assertSame([1.0, 1.1, 1.2], array_map(fn ($row) => $row['discount_amount'], $this->rows([$event->id])));
        $this->assertSame(1, (int) $promo->fresh()->times_used);
        $this->assertSame(7, $eventReads);
    }

    /** A gift card on an order that costs nothing is not drawn on, and the sale names no card. */
    public function test_a_gift_card_on_a_free_order_is_left_alone(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'Free', 'price' => 0, 'quantity' => 10]);
        $card = $this->giftCard($role, 20);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'gift_card_code' => $card->code,
        ]);

        $sale = Sale::where('email', 'ann@guests.org')->firstOrFail();
        $this->assertNull($sale->gift_card_id);
        $this->assertNull($sale->gift_card_amount);
        $this->assertSame(20.0, $this->money($card->fresh()->remaining_amount));
    }

    /**
     * Where the plan sells no add-ons, what is posted under add-ons is passed by unread, even an id
     * that names no add-on at all.
     */
    public function test_a_plan_without_add_ons_reads_none_of_the_posted_ones(): void
    {
        $role = $this->createFreeRole($this->createOwner());
        $event = $this->ticketedEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'Free', 'price' => 0, 'quantity' => 10]);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'addons' => [UrlUtils::encodeId(999999) => 1],
        ]);

        $this->assertSame([
            $this->row([
                'email' => 'ann@guests.org', 'name' => 'Ann',
                'lines' => [['ticket' => 'Free', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []]],
            ]),
        ], $this->rows([$event->id]));
    }

    /** With one sale per attendee, the donation rides on the first sale, beside its seat. */
    public function test_a_donation_with_one_sale_per_attendee_is_on_the_first(): void
    {
        $this->fakePayPal();
        $owner = $this->createOwner();
        $owner->forceFill(['paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'paypal_sandbox' => true])->save();
        $role = $this->createRole($owner);
        $event = $this->ticketedEvent($role, ['individual_tickets' => true, 'payment_method' => 'paypal', 'donations_enabled' => true]);
        $ticket = $this->createTicket($event, ['type' => 'Seat', 'price' => 10, 'quantity' => 10]);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 2],
            'guests' => [
                ['name' => 'Ann', 'email' => 'ann@guests.org'],
                ['name' => 'Bo', 'email' => 'bo@guests.org'],
            ],
            'donation_amount' => '5',
        ]);

        $line = [['ticket' => 'Seat', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []]];
        $this->assertSame([
            $this->row(['email' => 'ann@guests.org', 'name' => 'Ann', 'payment_amount' => 15.0, 'donation_amount' => 5.0, 'group' => 0, 'lines' => $line]),
            $this->row(['email' => 'bo@guests.org', 'name' => 'Bo', 'payment_amount' => 10.0, 'group' => 0, 'lines' => $line]),
        ], $this->rows([$event->id]));
    }

    /**
     * Each attendee's sale carries the order's schedule, payment method and status, no account (the
     * buyer's is on the first sale only) and a secret of its own in lower case. The last seat takes
     * what rounding leaves of a discount, here a cent on a free seat, and pays nothing, never less.
     */
    public function test_each_attendees_sale_is_its_own(): void
    {
        $this->fakePayPal();
        $buyer = $this->createOwner();
        $owner = $this->createOwner();
        $owner->forceFill(['paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'paypal_sandbox' => true])->save();
        $role = $this->createRole($owner, 'venue', ['language_code' => 'es', 'translation_language_code' => 'en']);
        $event = $this->ticketedEvent($role, [
            'individual_tickets' => true, 'payment_method' => 'paypal',
            'custom_fields' => [
                'near' => ['name' => 'Near', 'type' => 'string', 'index' => 1],
                'far' => ['name' => 'Far', 'type' => 'string', 'index' => 10],
            ],
        ]);
        $link = PromoterLink::create(['role_id' => $role->id, 'name' => 'Sam Rivera', 'code' => 'sam']);
        $seat = $this->createTicket($event, ['type' => 'Seat', 'price' => 10, 'quantity' => 10]);
        $free = $this->createTicket($event, ['type' => 'Free', 'price' => 0, 'quantity' => 10]);
        PromoCode::create(['event_id' => $event->id, 'code' => 'ONE', 'type' => 'fixed', 'value' => 1, 'is_active' => true]);

        $this->actingAs($buyer)->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [UrlUtils::encodeId($seat->id) => 3, UrlUtils::encodeId($free->id) => 1],
            'guests' => [
                ['name' => 'Ann', 'email' => 'ann@guests.org'],
                ['name' => 'Bo', 'email' => 'bo@guests.org'],
                ['name' => 'Cy', 'email' => 'cy@guests.org'],
                ['name' => 'Di', 'email' => 'di@guests.org'],
            ],
            'promo_code' => 'ONE',
            'event_custom_values' => ['near' => 'One', 'far' => 'Ten'],
            'via' => 'sam',
            'lang' => 'es',
        ]);

        $sales = Sale::where('event_id', $event->id)->orderBy('id')->get();
        // 1 off 30 by price: 0.33 to each 10 seat, and the cent left to the free one.
        $this->assertSame([9.67, 9.67, 9.67, 0.0], $sales->map(fn ($sale) => $this->money($sale->payment_amount))->all());
        $this->assertSame([0.33, 0.33, 0.33, 0.01], $sales->map(fn ($sale) => $this->money($sale->discount_amount))->all());
        $this->assertSame([$buyer->id, null, null, null], $sales->pluck('user_id')->all());
        $this->assertSame(array_fill(0, 4, $role->subdomain), $sales->pluck('subdomain')->all());
        $this->assertSame(array_fill(0, 4, 'paypal'), $sales->pluck('payment_method')->all());
        $this->assertSame(array_fill(0, 4, 'unpaid'), $sales->pluck('status')->all());
        $this->assertSame(array_fill(0, 4, 'es'), $sales->pluck('language_code')->all());
        $this->assertSame(array_fill(0, 4, $link->id), $sales->pluck('promoter_link_id')->all());
        $this->assertSame(array_fill(0, 4, 'One'), $sales->pluck('custom_value1')->all());
        $this->assertSame(array_fill(0, 4, 'Ten'), $sales->pluck('custom_value10')->all());
        foreach ($sales as $sale) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $sale->secret);
        }
        $this->assertCount(4, $sales->pluck('secret')->unique());
    }

    private function fakePayPal(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/v1/oauth2/token')) {
                return Http::response(['access_token' => 'fake-token', 'expires_in' => 32400]);
            }
            if (str_contains($request->url(), '/v2/checkout/orders')) {
                return Http::response(['id' => 'ORDER123', 'status' => 'CREATED', 'links' => [['rel' => 'payer-action', 'href' => 'https://paypal.test/approve']]]);
            }

            return Http::response([], 404);
        });
    }

    /** The refusal of a donation the gateway cannot take is worded in the event's own currency. */
    public function test_a_donation_under_the_gateway_minimum_is_refused_in_the_events_currency(): void
    {
        config(['services.stripe_platform.secret' => 'sk_test_donation_minimum']);
        $owner = $this->createOwner();
        $owner->forceFill(['stripe_account_id' => 'acct_donation_minimum', 'stripe_completed_at' => now()])->save();
        $role = $this->createRole($owner);
        $event = $this->ticketedEvent($role, ['payment_method' => 'stripe', 'ticket_currency_code' => 'EUR', 'donations_enabled' => true]);
        $ticket = $this->createTicket($event, ['type' => 'Seat', 'price' => 10, 'quantity' => 10]);
        PromoCode::create(['event_id' => $event->id, 'code' => 'FREE', 'type' => 'percentage', 'value' => 100, 'is_active' => true]);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Ann', 'email' => 'ann@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'promo_code' => 'FREE', 'donation_amount' => '0.25',
        ])->assertSessionHas('error', __('messages.donation_out_of_range', ['min' => '€0.50', 'max' => '€10,000']));

        $this->assertSame([], $this->rows([$event->id]));
    }
}
