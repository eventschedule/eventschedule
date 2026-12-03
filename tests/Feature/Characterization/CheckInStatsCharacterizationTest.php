<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Events\EventStock;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The door's live figures (GET /checkin/{event}/stats, CheckInController::stats()), pinned before
 * its reads become a view-model (docs/REFACTOR_PLAN.md, lane 14j): the date it answers for (the
 * schedule's today, a date asked for, a bogus one), the dates it offers, sold per ticket type from
 * the stock counter (a pass under its one pool), checked in and admitted per type from the seats and
 * the pass redemptions of that date, and the ten latest arrivals.
 *
 * The seat labels of an allocated event are held by SeatingCopySitesTest.
 *
 * Planted but invisible: leaving deleted ticket types in, because Event::tickets() already leaves
 * them out; and a type with no headcount of its own falling back to its check-ins, because the two
 * counters always move together.
 */
class CheckInStatsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);
        // 22:00 in New York on the 15th, already the 16th in UTC.
        $this->travelTo('2026-06-16 02:00:00');
    }

    private function sale(string $name, string $date, array $attrs = []): Sale
    {
        return $this->createSale($this->event, $this->role, $attrs + ['name' => $name, 'email' => strtolower($name).'@gmail.com', 'event_date' => $date, 'status' => 'paid']);
    }

    private function line(Sale $sale, Ticket $ticket, array $seats, array $attrs = []): SaleTicket
    {
        return SaleTicket::create($attrs + ['sale_id' => $sale->id, 'ticket_id' => $ticket->id, 'quantity' => max(1, count($seats)), 'seats' => json_encode($seats)]);
    }

    private function stats(array $query = [])
    {
        return $this->actingAs($this->owner)
            ->getJson(route('checkin.stats', ['event_id' => UrlUtils::encodeId($this->event->id)] + $query))
            ->assertOk();
    }

    private function seedFixture(): array
    {
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['timezone' => 'America/New_York']);
        $this->event = $this->createEvent($this->role, ['name' => 'Weekly Show', 'starts_at' => '2026-06-15 23:00:00', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id]);
        $other = $this->createEvent($this->role, ['name' => 'Elsewhere', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id]);

        $adult = $this->createTicket($this->event, ['type' => 'Adult', 'price' => 20]);
        $gone = $this->createTicket($this->event, ['type' => 'Retired', 'price' => 20, 'is_deleted' => true]);
        $pass = $this->createTicket($this->event, ['type' => 'Season', 'price' => 90, 'is_pass' => true, 'pass_usage_type' => 'unlimited']);

        $base = 1781000000;
        $ann = $this->sale('Ann', '2026-06-15');
        $this->line($ann, $adult, [1 => $base + 10, 2 => null]);
        $bob = $this->sale('Bob', '2026-06-15');
        $this->line($bob, $adult, [1 => $base + 30]);
        $crowd = $this->sale('Crowd', '2026-06-15');
        $this->line($crowd, $adult, array_combine(range(1, 9), array_map(fn ($n) => $base + 100 + $n, range(1, 9))));
        $this->line($this->sale('Unpaid', '2026-06-15', ['status' => 'unpaid']), $adult, [1 => $base + 999]);
        $this->line($this->sale('Deleted', '2026-06-15', ['is_deleted' => true]), $adult, [1 => $base + 998]);
        $this->line($this->sale('Later', '2026-06-22'), $adult, [1 => $base + 997]);
        $this->sale('Twice', '2026-06-22');
        $this->sale('Unpaid later', '2026-06-29', ['status' => 'unpaid']);
        $this->sale('Deleted later', '2026-07-06', ['is_deleted' => true]);

        $dee = $this->sale('Dee', '2026-06-15');
        $this->line($dee, $pass, [], ['pass_usages' => [
            ['event_id' => $this->event->id, 'date' => '2026-06-15', 'kind' => 'redemption', 'admits' => 3, 'at' => $base + 50],
            ['event_id' => $this->event->id, 'date' => '2026-06-15', 'kind' => 'booking', 'admits' => 2, 'at' => $base + 51],
            ['event_id' => $other->id, 'date' => '2026-06-15', 'kind' => 'redemption', 'at' => $base + 52],
            ['event_id' => $this->event->id, 'date' => '2026-06-22', 'kind' => 'redemption', 'at' => $base + 53],
        ]]);
        $eve = $this->sale('Eve', '2026-06-15');
        // A pass line can carry a scanned seat as well as its redemptions: both count.
        $this->line($eve, $pass, [1 => $base + 7], ['pass_usages' => [['event_id' => $this->event->id, 'date' => '2026-06-15', 'at' => $base + 5]]]);

        // Another event's arrival on the same night is not this door's.
        $stray = $this->createSale($other, $this->role, ['name' => 'Stray', 'email' => 'stray@gmail.com', 'event_date' => '2026-06-15', 'status' => 'paid']);
        $this->line($stray, $this->createTicket($other, ['type' => 'Other']), [1 => $base + 500]);

        // The stock counters as the checkout keeps them: per date, a pass under its one pool.
        $adult->forceFill(['sold' => json_encode(['2026-06-15' => 14, '2026-06-22' => 2])])->saveQuietly();
        $gone->forceFill(['sold' => json_encode(['2026-06-15' => 3])])->saveQuietly();
        $pass->forceFill(['sold' => json_encode(['pass' => 4, '2026-06-15' => 99])])->saveQuietly();

        return compact('base');
    }

    public function test_today_in_the_schedules_timezone(): void
    {
        ['base' => $base] = $this->seedFixture();

        $json = $this->stats()->json();

        $reserved = (new EventStock(Event::find($this->event->id)))->passReservedSeats('2026-06-15');
        $this->assertGreaterThan(0, $reserved);
        $this->assertSame([
            'event_name' => 'Weekly Show',
            'date' => '2026-06-15',
            'available_dates' => ['2026-06-22', '2026-06-15'],
            'tickets' => [
                ['type' => 'Season', 'sold' => 4, 'checked_in' => 3, 'admitted' => 5],
                ['type' => 'Adult', 'sold' => 14, 'checked_in' => 11, 'admitted' => 11],
            ],
            'total_sold' => 18,
            'total_checked_in' => 14,
            'total_admitted' => 16,
            'pass_reserved' => $reserved,
            'recent_checkins' => array_merge(
                array_map(fn ($n) => ['name' => 'Crowd', 'ticket_type' => 'Adult', 'seat_label' => null, 'timestamp' => $base + 100 + $n], range(9, 1)),
                [['name' => 'Dee (+2)', 'ticket_type' => 'Season', 'timestamp' => $base + 50]],
            ),
        ], $json);
    }

    public function test_a_date_asked_for_and_a_bogus_one(): void
    {
        ['base' => $base] = $this->seedFixture();

        $json = $this->stats(['date' => '2026-06-22'])->json();
        $this->assertSame('2026-06-22', $json['date']);
        $this->assertSame([
            ['type' => 'Season', 'sold' => 4, 'checked_in' => 0, 'admitted' => 0],
            ['type' => 'Adult', 'sold' => 2, 'checked_in' => 1, 'admitted' => 1],
        ], $json['tickets']);
        $this->assertSame([['name' => 'Later', 'ticket_type' => 'Adult', 'seat_label' => null, 'timestamp' => $base + 997]], $json['recent_checkins']);

        $this->assertSame('2026-06-15', $this->stats(['date' => 'next tuesday'])->json('date'));
    }

    public function test_a_schedule_that_is_not_pro_is_told_to_upgrade(): void
    {
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner);
        $event = $this->createEvent($free, ['tickets_enabled' => true, 'creator_role_id' => $free->id]);

        $this->actingAs($owner)->getJson(route('checkin.stats', ['event_id' => UrlUtils::encodeId($event->id)]))
            ->assertStatus(403)->assertExactJson(['error' => __('messages.upgrade_required')]);
    }

    public function test_a_stranger_and_a_missing_event(): void
    {
        $this->seedFixture();

        $this->actingAs($this->createOwner())->getJson(route('checkin.stats', ['event_id' => UrlUtils::encodeId($this->event->id)]))
            ->assertStatus(403)->assertExactJson(['error' => 'Unauthorized']);
        $this->actingAs($this->owner)->getJson(route('checkin.stats', ['event_id' => UrlUtils::encodeId(999999)]))
            ->assertStatus(404)->assertExactJson(['error' => 'Event not found']);
    }
}
