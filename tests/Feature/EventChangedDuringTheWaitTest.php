<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Ticketing\EventTickets;
use App\Services\Ticketing\PassBookingService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ChangesDuringAWait;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A buyer whose order waits for the event's tickets, because somebody else holds them, buys the event
 * as it is once the wait is over: the organizer's own save is what it may have been waiting for. What
 * the buyer is told is what somebody is told today who comes a minute later.
 */
class EventChangedDuringTheWaitTest extends TestCase
{
    use ChangesDuringAWait;
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    private Ticket $ticket;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        [$this->event, $this->ticket] = $this->selling('First Night');
        $this->date = $this->event->saleEventDateFromStartsAt();
    }

    /** @return array{0: Event, 1: Ticket} */
    private function selling(string $name): array
    {
        $event = $this->createEvent($this->role, ['name' => $name, 'creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD']);

        return [$event, $this->createTicket($event, ['type' => 'General', 'quantity' => 50, 'price' => 10])];
    }

    private function buy(string $door, bool $dated = true)
    {
        $order = ['name' => 'Buyer', 'email' => 'buyer@gmail.com'];
        $one = [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'event_date' => $dated ? $this->date : null,
            'tickets' => [UrlUtils::encodeId($this->ticket->id) => 2],
        ];

        if ($door === 'the API') {
            $raw = 'testapikey_'.Str::random(24);
            $this->owner->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw), 'api_key_expires_at' => now()->addYear()])->save();

            return $this->withHeaders(['X-API-Key' => $raw])->postJson('/api/sales', $order + $one);
        }

        if ($door === 'a cart') {
            [$event, $ticket] = $this->selling('Second Night');
            $order['legs'] = [$one, [
                'event_id' => UrlUtils::encodeId($event->id),
                'event_date' => $event->saleEventDateFromStartsAt(),
                'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            ]];
        } else {
            $order += $one;
        }

        return $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $order);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string, 3: string}> what is stored on the event and on its ticket, and what the form and the API say to it */
    private static function changes(): array
    {
        return [
            'cancelled' => [['is_cancelled' => true], [], 'tickets_not_available', 'Event does not have tickets enabled or is not a Pro account'],
            'taken off sale' => [['tickets_enabled' => false], [], 'tickets_not_available', 'Event does not have tickets enabled or is not a Pro account'],
            'moved into the past' => [['starts_at' => '2020-01-01 12:00:00'], [], 'tickets_not_available', 'Cannot sell tickets for events in the past'],
            'moved to another day' => [['starts_at' => '2090-01-01 12:00:00'], [], 'event_date_has_changed', 'The date of the event has changed. Read the event again.'],
            'its sales over' => [[], ['sales_end_at' => '2020-01-01 12:00:00'], 'tickets_not_available', 'Event does not have tickets enabled or is not a Pro account'],
            'fewer left than asked for' => [[], ['quantity' => 1], 'tickets_not_available', 'Tickets not available for ticket '],
            'its house one pool, with one left' => [['total_tickets_mode' => 'combined'], ['quantity' => 1], 'tickets_not_available', 'Tickets not available'],
            'its ticket type gone' => [[], ['is_deleted' => true], 'ticket_not_found', 'Ticket not found'],
            'deleted' => [['deleted' => true], [], '404', 'Sale could not be created'],
        ];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function doorsAndChanges(): array
    {
        $cases = [];

        foreach (array_keys(self::changes()) as $change) {
            foreach (['the form', 'a cart', 'the API'] as $door) {
                $cases["{$change}, {$door}"] = [$door, $change];
            }
        }

        return $cases;
    }

    #[DataProvider('doorsAndChanges')]
    public function test_an_event_changed_during_the_wait_is_not_sold_as_it_was(string $door, string $change): void
    {
        [$event, $ticket, $form, $api] = self::changes()[$change];

        $this->whileWaitingFor('tickets', function () use ($event, $ticket) {
            $ticket && Ticket::whereKey($this->ticket->id)->update($ticket);
            isset($event['deleted']) ? Event::whereKey($this->event->id)->delete() : ($event && Event::whereKey($this->event->id)->update($event));
        });

        $response = $this->buy($door);

        $this->assertTrue($this->changed, 'fixture: the order waited');
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, SaleTicket::count());

        if ($door === 'the API') {
            $this->assertStringStartsWith($api, $response->assertUnprocessable()->json('error'));

            return;
        }

        if ($form === '404' && $door === 'the form') {
            $response->assertNotFound();

            return;
        }

        // A cart is told which of its events it is, where the gate would have said so.
        $named = $door === 'a cart' && in_array($change, ['cancelled', 'taken off sale', 'moved into the past', 'its sales over', 'deleted'], true);
        $response->assertRedirect()->assertSessionHas('error', $named ? __('messages.cart_event_unavailable', ['event' => 'First Night']) : __('messages.'.$form));
        $named && $response->assertSessionHas('cart_invalid_legs', [UrlUtils::encodeId($this->event->id).'|'.$this->date]);
    }

    /** A caller that left the date to us is not told that the date it sent is wrong. */
    public function test_an_api_caller_that_sent_no_date_is_told_that_the_date_has_changed(): void
    {
        $this->whileWaitingFor('tickets', fn () => Event::whereKey($this->event->id)->update(['starts_at' => '2090-01-01 12:00:00']));

        $this->buy('the API', dated: false)->assertUnprocessable()->assertExactJson(['error' => 'The date of the event has changed. Read the event again.']);

        $this->assertSame(0, Sale::count());
    }

    /** What somebody pays is what the ticket costs when it is sold. */
    #[DataProvider('doors')]
    public function test_a_price_changed_during_the_wait_is_the_price(string $door): void
    {
        $this->whileWaitingFor('tickets', fn () => Ticket::whereKey($this->ticket->id)->update(['price' => 15]));

        $this->buy($door);

        $this->assertSame(30.0, (float) Sale::where('event_id', $this->event->id)->sole()->payment_amount);
    }

    /** @return array<string, array{0: string}> */
    public static function doors(): array
    {
        return ['the form' => ['the form'], 'a cart' => ['a cart'], 'the API' => ['the API']];
    }

    /** The way it is paid comes from the event as well. */
    public function test_a_payment_method_changed_during_the_wait_is_the_one_the_sale_names(): void
    {
        $this->whileWaitingFor('tickets', fn () => Event::whereKey($this->event->id)->update(['payment_method' => 'payment_url']));
        $this->owner->forceFill(['payment_url' => 'https://93.184.216.34/pay'])->save();

        $response = $this->buy('the form');

        $sale = Sale::sole();
        $this->assertSame('payment_url', $sale->payment_method);
        $this->assertStringStartsWith('https://93.184.216.34/pay', (string) $response->headers->get('Location'));
    }

    /** Two carts that hold the same two events, chosen in opposite orders, take them in one. */
    public function test_a_cart_takes_the_tickets_of_all_its_events_in_the_order_of_their_ids(): void
    {
        $taken = [];
        DB::listen(function ($query) use (&$taken) {
            if (str_contains($query->sql, 'from `tickets`') && str_ends_with($query->sql, 'for update')) {
                $taken[] = $query->bindings[0];
            }
        });

        EventTickets::lock(7, 3, 7, 5);

        $this->assertSame([3, 5, 7], $taken);
    }

    private function import()
    {
        return $this->actingAs($this->owner)->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($this->event->id), 'event_date' => $this->date, 'ticket_id' => UrlUtils::encodeId($this->ticket->id), 'default_status' => 'paid',
            'entries' => [['name' => 'One', 'email' => 'one@gmail.com', 'quantity' => 2], ['name' => 'Two', 'email' => 'two@gmail.com', 'quantity' => 1]],
        ]);
    }

    /** A list of five thousand takes its event's tickets for many seconds; nobody else's event may wait for it. */
    public function test_an_import_holds_up_nobody_who_makes_tickets_for_a_newer_event(): void
    {
        config(['database.connections.neighbour' => config('database.connections.'.DB::getDefaultConnection())]);
        $neighbour = DB::connection('neighbour');
        $neighbour->statement('SET SESSION innodb_lock_wait_timeout = 1, SESSION foreign_key_checks = 0');
        $neighbour->beginTransaction();
        $made = null;
        DB::listen(function ($query) use (&$made, $neighbour) {
            if ($made === null && $query->connectionName !== 'neighbour' && str_starts_with($query->sql, 'insert into `sales`')) {
                $made = false;
                $made = $neighbour->table('tickets')->insert(['event_id' => $this->event->id + 1, 'type' => 'First', 'quantity' => 5, 'price' => 1]);
            }
        });

        try {
            $this->import()->assertRedirect()->assertSessionMissing('error');
        } finally {
            $neighbour->rollBack();
            DB::purge('neighbour');
        }

        $this->assertTrue($made, 'the ticket of a newer event did not wait');
        $this->assertSame(2, Sale::where('event_id', $this->event->id)->count());
    }

    public function test_an_import_that_waited_while_a_ticket_type_was_added_begins_again_with_all_of_them(): void
    {
        $this->whileWaitingFor('tickets', fn () => $this->createTicket($this->event, ['type' => 'Late', 'quantity' => 5, 'price' => 1]));
        $locked = [];
        DB::listen(function ($query) use (&$locked) {
            if (str_contains($query->sql, 'force index (PRIMARY)') && str_ends_with($query->sql, 'for update')) {
                $locked[] = preg_match('/in \((.*?)\)/', $query->sql, $ids) ? count(explode(',', $ids[1])) : 0;
            }
        });

        $this->import()->assertRedirect()->assertSessionMissing('error');

        $this->assertSame([1, 2], $locked);
        $this->assertSame(2, Sale::where('event_id', $this->event->id)->count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function registrations(): array
    {
        return [
            'cancelled' => [['is_cancelled' => true], 'rsvp_unavailable'],
            'closed' => [['rsvp_enabled' => false], 'rsvp_unavailable'],
            'moved into the past' => [['starts_at' => '2020-01-01 12:00:00'], 'rsvp_unavailable'],
            'moved to another day' => [['starts_at' => '2090-01-01 12:00:00'], 'event_date_has_changed'],
            'full' => [['rsvp_limit' => 1, 'rsvp_sold' => '{"DATE":1}'], 'rsvp_full'],
        ];
    }

    #[DataProvider('registrations')]
    public function test_a_registration_that_waited_is_for_the_event_as_it_is(array $change, string $words): void
    {
        $this->event->forceFill(['tickets_enabled' => false, 'rsvp_enabled' => true])->save();
        $this->whileWaitingFor('events', fn () => Event::whereKey($this->event->id)->update(array_map(fn ($value) => is_string($value) ? str_replace('DATE', $this->date, $value) : $value, $change)));

        $this->post(route('event.rsvp', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($this->event->id), 'event_date' => $this->date, 'name' => 'Guest', 'email' => 'guest@gmail.com',
        ])->assertRedirect()->assertSessionHas('error', __('messages.'.$words));

        $this->assertTrue($this->changed, 'fixture: the registration waited');
        $this->assertSame(0, Sale::count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: bool}> */
    public static function bookings(): array
    {
        return [
            'cancelled' => [['is_cancelled' => true], false],
            'taken off sale' => [['tickets_enabled' => false], false],
            'moved to another day' => [['starts_at' => '2090-01-01 12:00:00'], false],
            'given a new name' => [['name' => 'Another'], true],
        ];
    }

    #[DataProvider('bookings')]
    public function test_a_pass_booking_that_waited_is_for_the_event_as_it_is(array $change, bool $booked): void
    {
        $pass = $this->createTicket($this->event, [
            'type' => 'Season Pass', 'quantity' => 100, 'price' => 50, 'is_pass' => true, 'pass_usage_type' => 'unlimited', 'pass_scope' => 'this_event', 'pass_allow_booking' => true,
        ]);
        $holder = $this->createSale($this->event, $this->role, ['email' => 'holder@gmail.com'], $pass);
        $this->whileWaitingFor('tickets', fn () => Event::whereKey($this->event->id)->update($change));

        $result = app(PassBookingService::class)->book($holder->fresh(), $this->event->id, $this->date);

        $this->assertTrue($this->changed, 'fixture: the booking waited');
        $this->assertSame([$booked, $booked ? 'valid' : 'invalid_date'], [$result->ok, $result->status]);
        $this->assertCount($booked ? 1 : 0, $holder->saleTickets()->sole()->pass_usages ?? []);
    }

    /** Refunded while its holder was choosing a date, a pass books nothing: the refund has given its seats back already. */
    public function test_a_pass_refunded_during_the_wait_books_nothing(): void
    {
        $pass = $this->createTicket($this->event, [
            'type' => 'Season Pass', 'quantity' => 100, 'price' => 50, 'is_pass' => true, 'pass_usage_type' => 'unlimited', 'pass_scope' => 'this_event', 'pass_allow_booking' => true,
        ]);
        $holder = $this->createSale($this->event, $this->role, ['email' => 'holder@gmail.com'], $pass);
        $read = $holder->fresh();
        $read->load('saleTickets.ticket', 'event');
        Sale::whereKey($holder->id)->update(['status' => 'refunded']);

        $result = app(PassBookingService::class)->book($read, $this->event->id, $this->date);

        $this->assertSame([false, 'not_bookable'], [$result->ok, $result->status]);
        $this->assertEmpty($holder->saleTickets()->sole()->pass_usages);
    }

    /** An import of attendees checks its date before it waits as well. */
    public function test_an_import_that_waited_is_for_the_event_as_it_is(): void
    {
        $moved = Carbon::parse($this->event->starts_at)->addDay()->format('Y-m-d H:i:s');
        $this->whileWaitingFor('tickets', fn () => Event::whereKey($this->event->id)->update(['starts_at' => $moved]));

        $this->actingAs($this->owner)->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($this->event->id), 'ticket_id' => UrlUtils::encodeId($this->ticket->id), 'event_date' => $this->date, 'default_status' => 'paid',
            'entries' => [['name' => 'Guest', 'email' => 'guest@gmail.com', 'quantity' => 1]],
        ])->assertRedirect()->assertSessionHas('error', __('messages.invalid_event_date'));

        $this->assertTrue($this->changed, 'fixture: the import waited');
        $this->assertSame(0, Sale::count());
    }
}
