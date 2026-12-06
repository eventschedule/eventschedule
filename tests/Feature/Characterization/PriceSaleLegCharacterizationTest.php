<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\Sale;
use App\Models\SaleInstallmentPlan;
use App\Models\Ticket;
use App\Services\Ticketing\InstallmentService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The checkout's leg pipeline (ResolveLegs, OpenLegSale and PriceLeg in App\Services\Ticketing\Checkout,
 * and App\Services\Ticketing\AudienceOptIn), pinned before S1.2 moved it out of TicketController verbatim
 * (docs/REFACTOR_PLAN.md, Section 6.1).
 *
 * Every row an order writes is read back whole (sales, their ticket lines, the gift card's balance,
 * the promo's use count, the followers), so a moved line that rounds, orders or copies one value
 * differently fails here. The amounts are the code's own; each is worked out in a comment beside it.
 */
class PriceSaleLegCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** What Stripe was asked, one entry per API call: [method, url, params, headers]. */
    public array $stripeCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->stripeCalls = [];

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private PriceSaleLegCharacterizationTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                $this->test->stripeCalls[] = [$method, $absUrl, $params, $headers];

                return [json_encode([
                    'id' => 'cs_test_legs',
                    'object' => 'checkout.session',
                    'url' => 'https://checkout.stripe.test/cs_test_legs',
                ]), 200, []];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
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

    private function promo(Event $event, string $code, string $type, float $value): PromoCode
    {
        return PromoCode::create([
            'event_id' => $event->id, 'code' => $code, 'type' => $type, 'value' => $value, 'is_active' => true,
        ]);
    }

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

    /**
     * Every sale row of an order, in id order, as plain values: the money, the grouping (as the
     * position of the row it points at, since ids differ run to run), the answers and the lines.
     */
    private function rows(array $eventIds): array
    {
        $sales = Sale::whereIn('event_id', $eventIds)->orderBy('id')->with('saleTickets.ticket')->get();
        $position = $sales->pluck('id')->flip();

        return $sales->map(fn (Sale $sale) => [
            'email' => $sale->email,
            'name' => $sale->name,
            'phone' => $sale->phone,
            'status' => $sale->status,
            'payment_method' => $sale->payment_method,
            'payment_amount' => $this->money($sale->payment_amount),
            'discount_amount' => $this->money($sale->discount_amount),
            'volume_discount_amount' => $this->money($sale->volume_discount_amount),
            'gift_card_amount' => $this->money($sale->gift_card_amount),
            'has_gift_card' => $sale->gift_card_id !== null,
            'has_promo' => $sale->promo_code_id !== null,
            'donation_amount' => $this->money($sale->donation_amount),
            'group' => $sale->group_id === null ? null : $position[$sale->group_id] ?? 'elsewhere',
            'order' => $sale->order_id === null ? null : $position[$sale->order_id] ?? 'elsewhere',
            'event' => array_search($sale->event_id, $eventIds, true),
            'event_date' => $sale->event_date,
            'custom' => array_filter(array_combine(range(1, 10), array_map(fn ($i) => $sale->{"custom_value{$i}"}, range(1, 10))), fn ($v) => $v !== null),
            'lines' => $sale->saleTickets->sortBy('id')->map(fn ($line) => [
                'ticket' => $line->ticket->type,
                'quantity' => (int) $line->quantity,
                'seats' => $line->seats,
                'custom' => array_filter(array_combine(range(1, 10), array_map(fn ($i) => $line->{"custom_value{$i}"}, range(1, 10))), fn ($v) => $v !== null),
            ])->values()->all(),
        ])->all();
    }

    /** Defaults for a row in rows(), so each expectation states only what the case is about. */
    private function row(array $values): array
    {
        return array_merge([
            'email' => null, 'name' => null, 'phone' => null, 'status' => 'unpaid', 'payment_method' => 'cash',
            'payment_amount' => 0.0, 'discount_amount' => null, 'volume_discount_amount' => null,
            'gift_card_amount' => null, 'has_gift_card' => false, 'has_promo' => false, 'donation_amount' => null,
            'group' => null, 'order' => null, 'event' => 0, 'event_date' => null, 'custom' => [], 'lines' => [],
        ], $values);
    }

    /**
     * Individual tickets: one sale per attendee, nested under the first. The seats' volume and promo
     * shares are proportional to their prices with the last seat taking the rounding, the gift card
     * is spent seat by seat from the first, and the primary carries every add-on.
     */
    public function test_individual_tickets_split_the_discounts_and_the_card_seat_by_seat(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role, [
            'individual_tickets' => true,
            'individual_ticket_fields' => true,
            'custom_fields' => ['company' => ['name' => 'Company', 'type' => 'string', 'index' => 3]],
        ]);
        $adult = $this->createTicket($event, [
            'type' => 'Adult', 'price' => 30, 'quantity' => 50,
            'volume_discount' => ['min_quantity' => 2, 'type' => 'percentage', 'value' => 10],
            'custom_fields' => ['shirt' => ['name' => 'Shirt', 'type' => 'string']],
        ]);
        $child = $this->createTicket($event, ['type' => 'Child', 'price' => 20, 'quantity' => 50]);
        $parking = $this->createTicket($event, ['type' => 'Parking', 'price' => 5, 'quantity' => 50, 'is_addon' => true]);
        $promo = $this->promo($event, 'TEN', 'percentage', 10);
        $card = $this->giftCard($role, 40);

        $response = $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => $this->dateOf($event),
            'name' => 'Primary Person',
            'email' => 'primary@guests.org',
            // Tags and spaces go here, and the Sale model writes what is left as a number.
            'phone' => ' <b>555</b> 0100 ',
            'tickets' => [UrlUtils::encodeId($adult->id) => 2, UrlUtils::encodeId($child->id) => 1],
            'addons' => [UrlUtils::encodeId($parking->id) => 1],
            'guests' => [
                ['name' => 'Primary Person', 'email' => 'primary@guests.org'],
                ['name' => ' <i>Second</i> Guest ', 'email' => ' second@guests.org ', 'phone' => '555 0101'],
                ['name' => 'Third Guest', 'email' => 'third@guests.org'],
            ],
            'event_custom_values' => ['company' => ' <b>Acme</b> '],
            'guest_ticket_custom_values' => [
                0 => ['shirt' => ['M ', ' L']],
                1 => ['shirt' => '<i>S</i>'],
                2 => ['shirt' => 'ignored: a Child ticket has no fields'],
            ],
            'promo_code' => 'ten',
            'gift_card_code' => $card->code,
        ]);

        $primary = Sale::where('email', 'primary@guests.org')->firstOrFail();
        $response->assertRedirect(route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $primary->secret]));

        // Seats 30, 30, 20 (80); the add-on 5. Volume: 10% of the two Adults, 6. Promo: 10% of the
        // tickets after volume (54 + 20), 7.40, the add-on never discounted. Shares by price: 0.375,
        // 0.375, and the rest: volume 2.25, 2.25, 1.50; promo 2.78 (2.775), 2.78, 1.84.
        // Nets: the primary 30 - 2.25 - 2.78 + 5 = 29.97, the second 24.97, the third 16.66.
        // The 40 card: 29.97 to the primary, the 10.03 left to the second, none to the third.
        $this->assertSame([
            $this->row([
                'email' => 'primary@guests.org', 'name' => 'Primary Person', 'phone' => '+5550100',
                'payment_amount' => 0.0, 'discount_amount' => 2.78, 'volume_discount_amount' => 2.25,
                'gift_card_amount' => 29.97, 'has_gift_card' => true, 'has_promo' => true, 'group' => 0,
                'event_date' => $this->dateOf($event), 'custom' => [3 => 'Acme'],
                'lines' => [
                    ['ticket' => 'Adult', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => [1 => 'M, L']],
                    ['ticket' => 'Parking', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []],
                ],
            ]),
            $this->row([
                'email' => 'second@guests.org', 'name' => 'Second Guest', 'phone' => '+5550101',
                'payment_amount' => 14.94, 'discount_amount' => 2.78, 'volume_discount_amount' => 2.25,
                'gift_card_amount' => 10.03, 'has_gift_card' => true, 'has_promo' => true, 'group' => 0,
                'event_date' => $this->dateOf($event), 'custom' => [3 => 'Acme'],
                'lines' => [['ticket' => 'Adult', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => [1 => 'S']]],
            ]),
            $this->row([
                'email' => 'third@guests.org', 'name' => 'Third Guest',
                'payment_amount' => 16.66, 'discount_amount' => 1.84, 'volume_discount_amount' => 1.5,
                'has_promo' => true, 'group' => 0,
                'event_date' => $this->dateOf($event), 'custom' => [3 => 'Acme'],
                'lines' => [['ticket' => 'Child', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []]],
            ]),
        ], $this->rows([$event->id]));

        $this->assertSame(0.0, $this->money($card->fresh()->remaining_amount));
        $this->assertSame(1, (int) $promo->fresh()->times_used);
    }

    /** One guest is not a group: an individual-tickets event with a single attendee prices as one sale. */
    public function test_one_attendee_on_an_individual_tickets_event_is_an_ordinary_sale(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role, ['individual_tickets' => true]);
        $ticket = $this->createTicket($event, ['type' => 'Seat', 'price' => 12.5, 'quantity' => 10]);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Solo', 'email' => 'solo@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'guests' => [['name' => 'Solo', 'email' => 'solo@guests.org']],
        ]);

        $this->assertSame([
            $this->row([
                'email' => 'solo@guests.org', 'name' => 'Solo', 'payment_amount' => 12.5,
                'event_date' => $this->dateOf($event),
                'lines' => [['ticket' => 'Seat', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []]],
            ]),
        ], $this->rows([$event->id]));
    }

    /**
     * Two attendees with one address, however it is cased or spaced, are refused, and so is a guest
     * list that does not match the seats bought. Inside the transaction: nothing is written, the card
     * keeps its balance and the promo its count.
     */
    public function test_a_guest_list_that_does_not_fit_the_order_writes_nothing(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role, ['individual_tickets' => true]);
        $ticket = $this->createTicket($event, ['type' => 'Seat', 'price' => 10, 'quantity' => 10]);
        $promo = $this->promo($event, 'OFF', 'fixed', 2);
        $card = $this->giftCard($role, 15);
        $base = [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Lead', 'email' => 'lead@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 2],
            'promo_code' => 'OFF', 'gift_card_code' => $card->code,
        ];

        $this->checkout($role, $base + ['guests' => [
            ['name' => 'Lead', 'email' => 'Lead@Guests.org'],
            ['name' => 'Twin', 'email' => ' lead@guests.org '],
        ]])->assertSessionHas('error', __('messages.duplicate_guest_emails'));

        $this->checkout($role, $base + ['guests' => [
            ['name' => 'Lead', 'email' => 'lead@guests.org'],
            ['name' => 'Two', 'email' => 'two@guests.org'],
            ['name' => 'Three', 'email' => 'three@guests.org'],
        ]])->assertSessionHas('error', __('messages.error'));

        $this->assertSame([], $this->rows([$event->id]));
        $this->assertSame(15.0, $this->money($card->fresh()->remaining_amount));
        $this->assertSame(0, (int) $promo->fresh()->times_used);
    }

    /**
     * The ordinary path: one sale holding every line. Ticket answers are kept by each field's index,
     * a field with none taking its place in the list; the event's are kept the same way, and two of
     * its fields that land on one index leave the later one's answer. Volume, then a fixed promo on the
     * tickets alone, then a card that pays all of it, which settles the order on the spot.
     */
    public function test_one_sale_holds_every_line_and_a_card_that_pays_it_all_settles_it(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role, [
            'custom_fields' => [
                'e1' => ['name' => 'Club', 'type' => 'string', 'index' => 2],
                'e2' => ['name' => 'Town', 'type' => 'string'],
                'e3' => ['name' => 'Far', 'type' => 'string', 'index' => 11],
            ],
        ]);
        $ticket = $this->createTicket($event, [
            'type' => 'Entry', 'price' => 30, 'quantity' => 50,
            'volume_discount' => ['min_quantity' => 3, 'type' => 'percentage', 'value' => 10],
            'custom_fields' => [
                'a' => ['name' => 'Size', 'type' => 'string'],
                'b' => ['name' => 'Note', 'type' => 'string', 'index' => 4],
                'c' => ['name' => 'Over', 'type' => 'string', 'index' => 11],
            ],
        ]);
        $addon = $this->createTicket($event, ['type' => 'Locker', 'price' => 5, 'quantity' => 50, 'is_addon' => true]);
        $promo = $this->promo($event, 'FIVE', 'fixed', 5);
        $card = $this->giftCard($role, 100);
        $hash = UrlUtils::encodeId($ticket->id);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Whole Order', 'email' => 'whole@guests.org',
            'tickets' => [$hash => 3],
            'addons' => [UrlUtils::encodeId($addon->id) => 2],
            'ticket_custom_values' => [$hash => ['a' => ['x ', ' y'], 'b' => '<em>z</em>w', 'c' => 'dropped']],
            'event_custom_values' => ['e1' => 'Chess', 'e2' => ' <b>Leeds</b>', 'e3' => 'dropped'],
            'promo_code' => 'FIVE',
            'gift_card_code' => $card->code,
        ]);

        // 3 x 30 = 90 and 2 x 5 = 10. Volume 10% of 90, 9. Promo 5 (the tickets, 81, are over it).
        // 100 - 9 - 5 = 86, all of it on the card: nothing is owed, and the order is paid.
        $this->assertSame([
            $this->row([
                'email' => 'whole@guests.org', 'name' => 'Whole Order', 'status' => 'paid',
                'payment_amount' => 0.0, 'discount_amount' => 5.0, 'volume_discount_amount' => 9.0,
                'gift_card_amount' => 86.0, 'has_gift_card' => true, 'has_promo' => true,
                'event_date' => $this->dateOf($event), 'custom' => [2 => 'Leeds'],
                'lines' => [
                    ['ticket' => 'Entry', 'quantity' => 3, 'seats' => '{"1":null,"2":null,"3":null}', 'custom' => [1 => 'x, y', 4 => 'zw']],
                    ['ticket' => 'Locker', 'quantity' => 2, 'seats' => '{"1":null,"2":null}', 'custom' => []],
                ],
            ]),
        ], $this->rows([$event->id]));

        $this->assertSame(14.0, $this->money($card->fresh()->remaining_amount));
        $this->assertSame(1, (int) $promo->fresh()->times_used);
    }

    /**
     * In payment-link mode the quantities are chosen on Invoice Ninja's page, so the sale is written
     * with nothing on it: no lines, no attendees, no amount, whatever the form posted.
     */
    public function test_a_payment_link_order_is_written_empty_and_sent_to_the_purchase_page(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['invoiceninja_api_key' => 'in-key', 'invoiceninja_mode' => 'payment_link'])->save();
        $role = $this->createRole($owner);
        $event = $this->ticketedEvent($role, [
            'payment_method' => 'invoiceninja', 'individual_tickets' => true,
            'invoiceninja_subscription_id' => 'sub_legs', 'invoiceninja_subscription_url' => 'https://in.test/purchase',
        ]);
        $ticket = $this->createTicket($event, ['type' => 'Seat', 'price' => 25, 'quantity' => 10]);

        $response = $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->dateOf($event),
            'name' => 'Link Buyer', 'email' => 'link@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 2],
            'guests' => [
                ['name' => 'Link Buyer', 'email' => 'link@guests.org'],
                ['name' => 'Plus One', 'email' => 'plus@guests.org'],
            ],
        ]);

        $response->assertRedirect('https://in.test/purchase/v3');
        $this->assertSame([
            $this->row([
                'email' => 'link@guests.org', 'name' => 'Link Buyer', 'payment_method' => 'invoiceninja',
                'payment_amount' => 0.0, 'event_date' => $this->dateOf($event),
            ]),
        ], $this->rows([$event->id]));
        $this->assertSame('sub:sub_legs', Sale::where('email', 'link@guests.org')->value('transaction_reference'));
    }

    /**
     * A cart across two schedules of one owner, paid by Stripe. The legs are taken in event order
     * whatever order they were posted in, the first is the order's primary, and one card is drawn down
     * leg by leg: what it would leave under Stripe's 50-cent minimum stays on the card. Stripe is asked
     * for that remainder in one session, and the buyer goes to it. "Email me" follows every schedule
     * the basket names, and confirms an address that was waiting on a confirmation link.
     */
    public function test_a_stripe_cart_draws_one_card_down_leg_by_leg_and_follows_each_schedule(): void
    {
        config(['services.stripe_platform.secret' => 'sk_test_price_sale_leg']);
        $owner = $this->createOwner();
        $roleA = $this->createRole($owner, 'venue', ['name' => 'Hall A']);
        $roleB = $this->createRole($owner, 'venue', ['name' => 'Hall B']);
        $eventA = $this->ticketedEvent($roleA, ['name' => 'First Night', 'payment_method' => 'stripe']);
        $eventB = $this->ticketedEvent($roleB, ['name' => 'Second Night', 'payment_method' => 'stripe']);
        $eventB->roles()->attach($roleA->id, ['is_accepted' => true]);
        $ticketA = $this->createTicket($eventA, ['type' => 'Front', 'price' => 30, 'quantity' => 10]);
        $ticketB = $this->createTicket($eventB, ['type' => 'Back', 'price' => 20, 'quantity' => 10]);
        $card = $this->giftCard($roleA, 49.8);
        RoleSubscriber::create([
            'role_id' => $roleB->id, 'email' => 'cara@guests.org', 'name' => 'Earlier Name',
            'source' => 'panel', 'token' => RoleSubscriber::newToken(), 'confirm_token' => 'waiting',
        ]);

        $response = $this->checkout($roleA, [
            'name' => 'Cara Buyer', 'email' => 'Cara@Guests.org',
            'legs' => [
                ['event_id' => UrlUtils::encodeId($eventB->id), 'event_date' => $this->dateOf($eventB), 'tickets' => [UrlUtils::encodeId($ticketB->id) => 1]],
                ['event_id' => UrlUtils::encodeId($eventA->id), 'event_date' => $this->dateOf($eventA), 'tickets' => [UrlUtils::encodeId($ticketA->id) => 1]],
            ],
            'gift_card_code' => $card->code,
            'audience_opt_in' => '1',
        ]);

        $response->assertRedirect('https://checkout.stripe.test/cs_test_legs');

        // Leg A (30) is paid by the card. Leg B (20) would take the 19.80 left and owe 0.20, under
        // the minimum, so the card pays 19.50 and leg B owes 0.50. The card keeps 0.30.
        $this->assertSame([
            $this->row([
                'email' => 'Cara@Guests.org', 'name' => 'Cara Buyer', 'payment_method' => 'stripe',
                'payment_amount' => 0.0, 'gift_card_amount' => 30.0, 'has_gift_card' => true, 'order' => 0,
                'event' => 0, 'event_date' => $this->dateOf($eventA),
                'lines' => [['ticket' => 'Front', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []]],
            ]),
            $this->row([
                'email' => 'Cara@Guests.org', 'name' => 'Cara Buyer', 'payment_method' => 'stripe',
                'payment_amount' => 0.5, 'gift_card_amount' => 19.5, 'has_gift_card' => true, 'order' => 0,
                'event' => 1, 'event_date' => $this->dateOf($eventB),
                'lines' => [['ticket' => 'Back', 'quantity' => 1, 'seats' => '{"1":null}', 'custom' => []]],
            ]),
        ], $this->rows([$eventA->id, $eventB->id]));
        $this->assertSame(0.3, $this->money($card->fresh()->remaining_amount));

        // One session, on the platform account (not hosted), for the order's 50 cents.
        $sessions = array_values(array_filter($this->stripeCalls, fn ($call) => str_ends_with($call[1], '/v1/checkout/sessions')));
        $this->assertCount(1, $sessions);
        $params = $sessions[0][2];
        $primary = Sale::where('event_id', $eventA->id)->firstOrFail();
        $this->assertSame('payment', $params['mode']);
        $this->assertSame('Cara@Guests.org', $params['customer_email']);
        $this->assertSame(['customer_name' => 'Cara Buyer', 'sale_id' => UrlUtils::encodeId($primary->id)], $params['metadata']);
        $this->assertSame(['metadata' => ['sale_id' => UrlUtils::encodeId($primary->id)]], $params['payment_intent_data']);
        $this->assertSame(50, array_sum(array_map(fn ($line) => $line['price_data']['unit_amount'] * $line['quantity'], $params['line_items'])));
        $this->assertStringContainsString('session_id={CHECKOUT_SESSION_ID}&direct=1', $params['success_url']);
        $this->assertStringEndsWith('secret='.$primary->secret, $params['cancel_url']);

        // Followers: one per schedule, the new one confirmed on the spot, the waiting one confirmed
        // and left its own name. The address is kept lowercased.
        $followers = RoleSubscriber::whereIn('role_id', [$roleA->id, $roleB->id])->orderBy('role_id')->get()
            ->map(fn ($s) => [$s->role_id === $roleA->id ? 'A' : 'B', $s->email, $s->name, $s->source, $s->confirmed_at !== null, $s->confirm_token])
            ->all();
        $this->assertSame([
            ['A', 'cara@guests.org', 'Cara Buyer', 'checkout', true, null],
            ['B', 'cara@guests.org', 'Earlier Name', 'panel', true, null],
        ], $followers);
    }

    /** A payment plan is for one event: a cart that asks for one is sent to pay in full (Stage 4 net). */
    public function test_a_cart_never_takes_a_payment_plan(): void
    {
        config(['services.stripe_platform.secret' => 'sk_test_price_sale_leg']);
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $plan = ['payment_method' => 'stripe', 'installments_enabled' => true, 'installment_count' => 2,
            'starts_at' => now()->addMonths(6)->setTime(12, 0)->format('Y-m-d H:i:s')];
        $eventA = $this->ticketedEvent($role, ['name' => 'First Night'] + $plan);
        $eventB = $this->ticketedEvent($role, ['name' => 'Second Night'] + $plan);
        $ticketA = $this->createTicket($eventA, ['price' => 100, 'quantity' => 10]);
        $ticketB = $this->createTicket($eventB, ['price' => 100, 'quantity' => 10]);
        $this->assertNull(app(InstallmentService::class)->ineligibleReason($eventA->fresh(), 200.0, 'USD', $this->dateOf($eventA)), 'fixture: the event offers a plan');

        $this->checkout($role, [
            'name' => 'Cara Buyer', 'email' => 'cara@guests.org', 'installments' => '1', 'installments_consent' => '1',
            'legs' => [
                ['event_id' => UrlUtils::encodeId($eventA->id), 'event_date' => $this->dateOf($eventA), 'tickets' => [UrlUtils::encodeId($ticketA->id) => 1]],
                ['event_id' => UrlUtils::encodeId($eventB->id), 'event_date' => $this->dateOf($eventB), 'tickets' => [UrlUtils::encodeId($ticketB->id) => 1]],
            ],
        ])->assertRedirect('https://checkout.stripe.test/cs_test_legs');

        $this->assertSame(2, Sale::count());
        $this->assertSame(0, SaleInstallmentPlan::count());
    }

    /**
     * The flat form is one leg built from the top-level fields: the date taken as posted, or the
     * event's own when none was, a quantity of nothing dropped, and an empty donation no donation.
     */
    public function test_the_flat_form_is_one_leg_and_a_missing_date_is_the_events_own(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->ticketedEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'Door', 'price' => 8, 'quantity' => 10]);

        $this->checkout($role, [
            'event_id' => UrlUtils::encodeId($event->id),
            'name' => 'No Date', 'email' => 'nodate@guests.org',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 2, 'not-a-ticket' => 0],
            'donation_amount' => '',
        ]);

        $this->assertSame([
            $this->row([
                'email' => 'nodate@guests.org', 'name' => 'No Date', 'payment_amount' => 16.0,
                'event_date' => $event->saleEventDateFromStartsAt(),
                'lines' => [['ticket' => 'Door', 'quantity' => 2, 'seats' => '{"1":null,"2":null}', 'custom' => []]],
            ]),
        ], $this->rows([$event->id]));
    }
}
