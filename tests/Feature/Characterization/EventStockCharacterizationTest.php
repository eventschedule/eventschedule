<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Services\SeatingMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What an event has left to sell, called directly, where the planted breaks of the nets for
 * moving the stock reads out of the model found nothing holding them (REFACTOR_PLAN.md P-B).
 * The house is built in memory where it can be; the seat maps and pass bookings are held by the
 * seating and pass tests.
 */
class EventStockCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const NIGHT = '2026-07-10';

    /** @param  array<int, array<string, mixed>>  $tickets */
    private function event(array $tickets = [], array $attributes = []): Event
    {
        $event = new Event;
        $event->forceFill($attributes + ['starts_at' => '2026-07-10 21:00:00', 'duration' => 2, 'tickets_enabled' => true]);
        $event->setRelation('creatorRole', new Role(['timezone' => 'UTC']));
        $event->setRelation('roles', collect());
        $event->setRelation('tickets', collect(array_map(function ($attributes) use ($event) {
            $ticket = new Ticket;
            $ticket->forceFill($attributes + ['price' => 0, 'quantity' => 0, 'is_addon' => false, 'is_pass' => false]);
            $ticket->setRelation('event', $event);

            return $ticket;
        }, $tickets)));

        return $event;
    }

    private function sold(int $count, string $date = self::NIGHT): string
    {
        return json_encode([$date => $count]);
    }

    public function test_the_house_is_the_seat_tickets_together(): void
    {
        $this->assertSame(30, $this->event([['quantity' => 10], ['quantity' => 20], ['quantity' => 99, 'is_pass' => true]])->seatCapacity());
        $this->assertNull($this->event([['quantity' => 10], ['quantity' => 0]])->seatCapacity(), 'one unlimited ticket');
        $this->assertNull($this->event()->seatCapacity(), 'no tickets');
        $this->assertNull($this->event([['quantity' => 5, 'is_pass' => true]])->seatCapacity(), 'passes only');
        $this->assertNull($this->event([['quantity' => 10]], ['seating_plan_id' => 1])->seatCapacity(), 'a seat map');
        $this->assertSame(10, $this->event([['quantity' => 10], ['quantity' => 10]], ['total_tickets_mode' => 'combined'])->seatCapacity(), 'one shared pool');
        $this->assertSame(30, $this->event([['quantity' => 10], ['quantity' => 20]], ['total_tickets_mode' => 'combined'])->seatCapacity(), 'unequal: not combined');

        $this->assertCount(2, $this->event([['quantity' => 10], ['quantity' => 20], ['is_pass' => true]])->seatTickets());
        $this->assertSame([0, 1], $this->event([['quantity' => 10], ['is_pass' => true], ['quantity' => 20]])->seatTickets()->keys()->all());
    }

    public function test_one_shared_pool_needs_two_seat_tickets_of_one_size(): void
    {
        $this->assertTrue($this->event([['quantity' => 10], ['quantity' => 10]])->hasSameTicketQuantities());
        $this->assertFalse($this->event([['quantity' => 10]])->hasSameTicketQuantities(), 'one ticket');
        $this->assertFalse($this->event([['quantity' => 10], ['quantity' => 20]])->hasSameTicketQuantities());
        $this->assertFalse($this->event([['quantity' => 0], ['quantity' => 0]])->hasSameTicketQuantities(), 'unlimited');
        $this->assertFalse($this->event([['quantity' => 10], ['quantity' => 10]], ['seating_plan_id' => 1])->hasSameTicketQuantities(), 'a seat map');

        $this->assertSame(10, $this->event([['quantity' => 10], ['quantity' => 10]])->getSameTicketQuantity());
        $this->assertNull($this->event([['quantity' => 10], ['quantity' => 20]])->getSameTicketQuantity());

        $this->assertSame(10, $this->event([['quantity' => 10], ['quantity' => 10]], ['total_tickets_mode' => 'combined'])->getTotalTicketQuantity());
        $this->assertSame(20, $this->event([['quantity' => 10], ['quantity' => 10]])->getTotalTicketQuantity());
        $this->assertSame(20, $this->event([['quantity' => 10], ['quantity' => 10], ['quantity' => 7, 'is_pass' => true]])->getTotalTicketQuantity(), 'passes are not seats');
    }

    public function test_seats_left_on_a_night(): void
    {
        $event = $this->event([['quantity' => 10, 'sold' => $this->sold(4)], ['quantity' => 5, 'sold' => $this->sold(1)]]);
        $this->assertSame(10, $event->occurrenceSeatsRemaining(self::NIGHT));
        $this->assertSame(15, $event->occurrenceSeatsRemaining('2026-07-11'));
        $this->assertNull($event->occurrenceSeatsRemaining(null), 'no night: no ceiling');
        $this->assertSame(10, $event->seatsRemainingForSale(null), 'the form\'s night is the anchor');
        $this->assertSame(0, $this->event([['quantity' => 2, 'sold' => $this->sold(5)]])->occurrenceSeatsRemaining(self::NIGHT), 'never below nothing');
        $this->assertNull($this->event([['quantity' => 2]], ['seating_plan_id' => 1])->occurrenceSeatsRemaining(self::NIGHT), 'a seat map has no house');

        $this->assertTrue($this->event([['quantity' => 2, 'sold' => $this->sold(2)]])->allTicketsSoldOut(self::NIGHT));
        $this->assertFalse($this->event([['quantity' => 2, 'sold' => $this->sold(1)]])->allTicketsSoldOut(self::NIGHT));
        $this->assertFalse($this->event([['quantity' => 0, 'sold' => $this->sold(9)]])->allTicketsSoldOut(self::NIGHT), 'unlimited');

        $this->assertTrue($this->event([['quantity' => 2, 'sold' => $this->sold(2)]])->rowsSoldOutOn(self::NIGHT));
        $this->assertFalse($this->event([['quantity' => 2, 'sold' => $this->sold(1)]])->rowsSoldOutOn(self::NIGHT));
        $this->assertFalse($this->event([['quantity' => 2, 'sold' => $this->sold(2)]], ['tickets_enabled' => false])->rowsSoldOutOn(self::NIGHT), 'tickets off');
        $this->assertFalse($this->event([['quantity' => 0, 'sold' => $this->sold(2)]])->rowsSoldOutOn(self::NIGHT), 'unlimited');
    }

    public function test_the_rsvp_count_per_night(): void
    {
        $event = $this->event([], ['rsvp_limit' => 3, 'rsvp_sold' => json_encode([self::NIGHT => 3, '2026-07-11' => 1])]);
        $this->assertSame(3, $event->rsvpSoldCount(self::NIGHT));
        $this->assertSame(0, $event->rsvpSoldCount('2026-07-12'));
        $this->assertSame(0, $event->rsvpRemaining(self::NIGHT));
        $this->assertSame(2, $event->rsvpRemaining('2026-07-11'));
        $this->assertTrue($event->isRsvpFull(self::NIGHT));
        $this->assertFalse($event->isRsvpFull('2026-07-11'));

        $over = $this->event([], ['rsvp_limit' => 3, 'rsvp_sold' => json_encode([self::NIGHT => 5])]);
        $this->assertSame(0, $over->rsvpRemaining(self::NIGHT));
        $this->assertTrue($over->isRsvpFull(self::NIGHT));

        $open = $this->event([], ['rsvp_limit' => null, 'rsvp_sold' => json_encode([self::NIGHT => 5])]);
        $this->assertNull($open->rsvpRemaining(self::NIGHT));
        $this->assertFalse($open->isRsvpFull(self::NIGHT));
        $this->assertSame(0, $this->event()->rsvpSoldCount(self::NIGHT));
    }

    /** Stalls (3 seats) and Circle (2) are seated; Floor stands; Empty has no seats; Gone was deleted. */
    private function seatedEvent(): Event
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $plan = SeatingPlan::create(['role_id' => $role->id, 'name' => 'House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        foreach ([['Stalls', 'seated', 3, false], ['Circle', 'seated', 2, false], ['Floor', 'standing', 2, false], ['Empty', 'seated', 0, false], ['Gone', 'seated', 2, true]] as $i => [$band, $kind, $seats, $deleted]) {
            $section = SeatingSection::create([
                'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
                'name' => $band, 'band' => $band, 'kind' => $kind, 'position' => $i,
            ]);
            $section->forceFill(['is_deleted' => $deleted])->save();
            for ($n = 1; $n <= $seats; $n++) {
                SeatingSeat::create([
                    'seating_plan_id' => $plan->id, 'seating_section_id' => $section->id,
                    'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n, 'x' => $n * 26,
                ]);
            }
        }
        $event = $this->createEvent($role, ['seating_plan_id' => $plan->id, 'tickets_enabled' => true, 'creator_role_id' => $role->id]);
        $this->createTicket($event, ['type' => 'Stalls', 'quantity' => 999, 'seating_band' => 'Stalls']);

        return $event->fresh();
    }

    private function queriesFor(callable $ask): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $ask();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_the_seated_bands_are_the_snapshots_once_there_is_one(): void
    {
        $event = $this->seatedEvent();
        $date = $event->saleEventDateFromStartsAt();
        $stalls = $event->tickets->first();

        $this->assertEqualsCanonicalizing(['Stalls', 'Circle'], $event->seatedBands(), 'the plan: seated, with seats, not deleted');
        $this->assertSame(0, $this->queriesFor(fn () => $event->seatedBands()), 'remembered');
        $this->assertSame(3, $event->allocatedSeatsRemaining($date, $stalls), 'no snapshot yet: the plan\'s own count');
        $this->assertTrue($event->seatingPlanModel()->is(SeatingPlan::find($event->seating_plan_id)));
        $this->assertSame(0, $this->queriesFor(fn () => $event->seatingPlanModel()), 'remembered');

        $map = app(SeatingMapService::class)->materialize($event, $date);
        SeatingSection::where('event_seating_map_id', $map->id)->where('band', 'Circle')->update(['is_deleted' => true]);
        $event = $event->fresh();

        $this->assertTrue($event->seatingMapFor($date)->is($map));
        $this->assertSame(0, $this->queriesFor(fn () => $event->seatingMapFor($date)), 'remembered');
        $this->assertNull($event->seatingMapFor('2026-01-01'), 'another night has none');
        $this->assertSame(['Stalls'], $event->seatedBands($date), 'the snapshot: seated, with seats, not deleted');
        $this->assertSame(0, $this->queriesFor(fn () => $event->seatedBands($date)), 'remembered');
        $this->assertSame(3, $event->allocatedSeatsRemaining($date, $event->tickets->first()));

        $this->assertNull($this->event()->seatingMapFor($date), 'no plan, no map');
        $this->assertSame(0, $this->queriesFor(fn () => $this->event()->seatingMapFor($date)), 'and no query for it');
        $this->assertSame([], $this->event()->seatedBands(), 'no plan, no bands');

        SeatingPlan::whereKey($event->seating_plan_id)->update(['is_deleted' => true]);
        $event = $event->fresh();
        $this->assertNull($event->seatingPlanModel(), 'a deleted plan');
        $this->assertSame(0, $event->allocatedSeatsRemaining('2026-01-01', $event->tickets->first()), 'no snapshot and no plan');
    }

    public function test_an_allocated_events_other_tickets_keep_their_own_count(): void
    {
        $seated = $this->seatedEvent();
        $date = $seated->saleEventDateFromStartsAt();
        $event = $this->createEvent($seated->creatorRole, ['seating_plan_id' => $seated->seating_plan_id, 'tickets_enabled' => true]);

        $this->assertFalse($event->fresh()->allTicketsSoldOut($date), 'no tickets');
        $general = $this->createTicket($event, ['type' => 'General', 'quantity' => 0, 'sold' => json_encode([$date => 40])]);
        $this->assertFalse($event->fresh()->allTicketsSoldOut($date), 'unlimited');
        $general->forceFill(['quantity' => 2, 'sold' => json_encode([$date => 1])])->save();
        $this->assertFalse($event->fresh()->allTicketsSoldOut($date), 'one left');
        $general->forceFill(['sold' => json_encode([$date => 2])])->save();
        $this->assertTrue($event->fresh()->allTicketsSoldOut($date));
    }

    public function test_pass_bookings_hold_seats_from_every_schedule_that_lists_the_night(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $creator = $this->createRole($owner, 'venue');
        $elsewhere = $this->createRole($owner, 'venue');
        $date = '2026-07-10';

        // The night: listed on the curator, owned by a venue it is not listed on.
        $night = $this->createEvent($curator, ['creator_role_id' => $creator->id, 'starts_at' => $date.' 21:00:00']);
        // A pass whose home event is on the curator by the listing only, and one owned by the venue.
        $listedHome = $this->createEvent($curator, ['creator_role_id' => $elsewhere->id]);
        $ownedHome = $this->createEvent($elsewhere, ['creator_role_id' => $creator->id]);
        $listedPass = $this->createTicket($listedHome, ['is_pass' => true, 'quantity' => 100]);
        $ownedPass = $this->createTicket($ownedHome, ['is_pass' => true, 'quantity' => 100]);
        $regular = $this->createTicket($listedHome, ['quantity' => 100]);
        $visit = fn (array $usage) => $usage + ['event_id' => $night->id, 'date' => $date];
        $sold = function (Ticket $ticket, array $usages, string $status = 'paid') use ($listedHome, $curator) {
            $sale = $this->createSale($ticket->event_id === $listedHome->id ? $listedHome : Event::find($ticket->event_id), $curator, ['status' => $status], $ticket);
            $sale->saleTickets()->update(['pass_usages' => json_encode($usages)]);
        };

        $sold($listedPass, [
            $visit(['admits' => 2]),
            $visit(['admits' => 5, 'kind' => 'forfeited']),
            $visit(['admits' => 7, 'date' => '2026-07-11']),
            $visit(['admits' => 11, 'event_id' => $listedHome->id]),
            $visit(['admits' => 0]),
        ]);
        $sold($ownedPass, [$visit([])]);
        $sold($listedPass, [$visit(['admits' => 13])], 'unpaid');
        $sold($regular, [$visit(['admits' => 17])]);

        $night = $night->fresh();
        $this->assertSame(4, $night->passReservedSeats($date));
        $this->assertSame(0, $this->queriesFor(fn () => $night->passReservedSeats($date)), 'remembered');
        $this->assertSame(0, $night->passReservedSeats('2026-07-12'));

        $other = $this->createRole($owner, 'venue');
        $quiet = $this->createEvent($other, ['creator_role_id' => $other->id])->fresh()->load('roles', 'creatorRole');
        $this->assertSame(1, $this->queriesFor(fn () => $quiet->passReservedSeats($date)), 'no pass on any of its schedules: one question');
        $this->assertSame(0, $this->queriesFor(fn () => $this->event()->passReservedSeats($date)), 'no schedule: none');
    }

    public function test_settled_money_is_paid_mismatched_or_refunded(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($venue);

        foreach (['unpaid' => false, 'cancelled' => false, 'expired' => false, 'paid' => true, 'amount_mismatch' => true, 'refunded' => true] as $status => $settled) {
            $sale = $this->createSale($event, $venue, ['status' => $status]);
            $this->assertSame($settled, $event->hasSettledMoney(), $status);
            $sale->forceFill(['is_deleted' => true])->save();
            $this->assertFalse($event->hasSettledMoney(), $status.', deleted');
        }
    }
}
