<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedEmail;
use App\Models\Event;
use App\Models\EventInterest;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Models\TicketWaitlist;
use App\Services\Events\EventChangeNotifier;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a guest can do on an event that is not public: buy, register, hold a seat, wait for a place
 * and share a ride.
 *
 * Each of those doors asks EventSelling::guestVisibilityFailure(), and that is the event page's own
 * rule. Until 2026-12 it was not: an Unlisted event opened to anybody with its link, buy button and
 * all, and then answered 404 to the order. What an Unlisted event is kept out of is the "Notify me"
 * list, whose mail goes to people the owner did not give the link to.
 *
 * Guests come first in each test: actingAs() sticks for the rest of it.
 */
class UnlistedEventDoorsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        // The senders stop at the log and array mailers, which the suite uses.
        config(['mail.default' => 'smtp']);

        $this->role = $this->createRole($this->createOwner(), 'venue', ['carpool_enabled' => true, 'show_event_interest' => true]);
    }

    /** The states nobody outside the schedule gets past, however they came by the address. */
    private const CLOSED = [
        'draft' => ['is_draft' => true],
        'internal' => ['is_draft' => true, 'is_internal' => true],
        'unlisted with a password' => ['is_private' => true, 'event_password' => 'opensesame'],
        // From before a save kept a password on an unlisted event only.
        'listed with a password' => ['event_password' => 'opensesame'],
    ];

    private function event(array $attrs = []): Event
    {
        return $this->createEvent($this->role, $attrs + [
            'creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD',
        ]);
    }

    private function date(Event $event): string
    {
        return Carbon::parse($event->starts_at)->format('Y-m-d');
    }

    private function person(Event $event): array
    {
        return ['event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->date($event), 'name' => 'Rae', 'email' => 'rae@gmail.com'];
    }

    private function buy(Event $event, Ticket $ticket)
    {
        return $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $this->person($event) + ['tickets' => [UrlUtils::encodeId($ticket->id) => 1]]);
    }

    private function buyInACart(Event $event, Ticket $ticket)
    {
        return $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), ['name' => 'Rae', 'email' => 'rae@gmail.com', 'legs' => [[
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->date($event), 'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ]]]);
    }

    private function register(Event $event)
    {
        return $this->post(route('event.rsvp', ['subdomain' => $this->role->subdomain]), $this->person($event));
    }

    private function wait(Event $event)
    {
        return $this->post(route('waitlist.join', ['subdomain' => $this->role->subdomain]), $this->person($event));
    }

    private function rides(Event $event)
    {
        return $this->get(route('carpool.index', ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id)]));
    }

    private function soldOut(array $attrs = []): Event
    {
        $event = $this->event($attrs);
        $this->createSale($event, $this->role, ['status' => 'paid', 'event_date' => $this->date($event)], $this->createTicket($event, ['price' => 10, 'quantity' => 1]), 1);

        return $event;
    }

    private function seated(array $attrs = []): Event
    {
        $plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'Main House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated', 'position' => 0]);
        SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => '1', 'position' => 1, 'x' => 26]);

        $event = $this->event($attrs + ['seating_plan_id' => $plan->id]);
        $this->createTicket($event, ['type' => 'Stalls', 'price' => 10, 'quantity' => 1, 'seating_band' => 'Stalls']);

        return $event;
    }

    private function seats(Event $event)
    {
        return $this->getJson(route('seating.state', ['subdomain' => $this->role->subdomain, 'event_id' => UrlUtils::encodeId($event->id), 'date' => $event->saleEventDateFromStartsAt()]));
    }

    public function test_a_guest_with_the_link_buys_a_ticket_to_an_unlisted_event(): void
    {
        $event = $this->event(['is_private' => true]);

        $this->buy($event, $this->createTicket($event, ['price' => 0]));

        $sale = Sale::where('event_id', $event->id)->firstOrFail();
        $this->assertSame('rae@gmail.com', $sale->email);

        // And the ticket that came of it opens.
        $this->get(route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]))->assertOk()->assertSee($event->name);
    }

    public function test_a_guest_with_the_link_buys_it_in_a_cart(): void
    {
        $event = $this->event(['is_private' => true]);

        $this->buyInACart($event, $this->createTicket($event, ['price' => 0]));

        $this->assertSame(1, Sale::where('event_id', $event->id)->count());
    }

    public function test_a_guest_with_the_link_registers(): void
    {
        $event = $this->event(['is_private' => true, 'tickets_enabled' => false, 'rsvp_enabled' => true]);

        $this->register($event)->assertRedirect();

        $this->assertSame(1, Sale::where('event_id', $event->id)->count());
    }

    public function test_a_guest_with_the_link_picks_a_seat_waits_and_shares_a_ride(): void
    {
        $this->seats($this->seated(['is_private' => true]))->assertOk();
        $this->rides($this->event(['is_private' => true]))->assertOk();

        $this->wait($this->soldOut(['is_private' => true]))->assertOk()->assertJson(['success' => true]);
        $this->assertSame(1, TicketWaitlist::count());
    }

    public function test_a_draft_an_internal_event_and_a_locked_one_stay_closed_at_every_door(): void
    {
        foreach (self::CLOSED as $state => $attrs) {
            $event = $this->event($attrs);
            $ticket = $this->createTicket($event, ['price' => 0]);

            $this->assertSame(404, $this->buy($event, $ticket)->status(), "{$state}: checkout");
            $this->buyInACart($event, $ticket)->assertSessionHas('cart_invalid_legs');
            $this->assertSame(404, $this->register($this->event($attrs + ['tickets_enabled' => false, 'rsvp_enabled' => true]))->status(), "{$state}: registration");
            $this->assertSame(404, $this->seats($this->seated($attrs))->status(), "{$state}: the seat map");
            $this->assertSame(404, $this->wait($this->soldOut($attrs))->status(), "{$state}: the waitlist");
            $this->assertSame(404, $this->rides($event)->status(), "{$state}: the ride board");
        }

        $this->assertSame(0, Sale::where('email', 'rae@gmail.com')->count());
        $this->assertSame(0, TicketWaitlist::count());
    }

    public function test_the_password_opens_every_door_of_its_own_event_and_no_other(): void
    {
        foreach ([self::CLOSED['unlisted with a password'], self::CLOSED['listed with a password']] as $attrs) {
            $event = $this->event($attrs);
            $other = $this->event($attrs);
            $seated = $this->seated($attrs);
            $gone = $this->soldOut($attrs);
            $this->withSession(collect([$event, $seated, $gone])->mapWithKeys(fn ($e) => ['event_password_'.$e->id => true])->all());

            $this->buy($event, $this->createTicket($event, ['price' => 0]))->assertRedirect();
            $this->assertSame(1, Sale::where('event_id', $event->id)->count());
            $this->rides($event)->assertOk();
            $this->seats($seated)->assertOk();
            $this->wait($gone)->assertOk();

            $this->buy($other, $this->createTicket($other, ['price' => 0]))->assertNotFound();
            $this->rides($other)->assertNotFound();
        }
    }

    public function test_an_event_is_sold_only_by_a_schedule_it_is_on(): void
    {
        $event = $this->event(['is_private' => true]);
        $this->role = $this->createRole($this->createOwner());

        $this->buy($event, $this->createTicket($event, ['price' => 0]))->assertForbidden();
        $this->register($event)->assertForbidden();
        $this->wait($event)->assertForbidden();
    }

    /** People who asked to hear of it while it was public are told nothing once it is not listed. */
    public function test_the_notify_me_list_of_an_event_made_unlisted_is_not_mailed(): void
    {
        foreach (['Hidden Night', 'Open Night'] as $name) {
            $event = $this->createEvent($this->role, ['name' => $name, 'creator_role_id' => $this->role->id]);
            $this->postJson(route('event.interest.join', ['subdomain' => $this->role->subdomain]), [
                'email' => 'fan@fans.test', 'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->date($event),
            ])->assertOk()->assertJson(['success' => true]);
            $event->forceFill(['is_private' => $name === 'Hidden Night', 'tickets_enabled' => true])->save();
            $this->createTicket($event, ['price' => 10]);

            $this->assertSame($name === 'Hidden Night' ? 0 : 1, EventChangeNotifier::interestedNotifiableCount($event->fresh()), $name);
        }
        $this->assertSame(2, EventInterest::count());

        $this->artisan('app:send-event-interest-mail', ['--kind' => 'tickets', '--apply' => true])->assertSuccessful();

        Queue::assertPushedTimes(SendQueuedEmail::class, 1);
        $this->assertNotNull(EventInterest::where('event_id', $event->id)->value('tickets_notified_at'), 'the open one');
    }
}
