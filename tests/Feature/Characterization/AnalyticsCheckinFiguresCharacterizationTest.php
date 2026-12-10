<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins every figure the analytics page's check-in tab is given (AnalyticsService::getCheckinStats()),
 * ahead of its read and its figures becoming steps of their own: which sale tickets count (paid,
 * for an event date inside the range at both ends), the totals and rates over the nights that have
 * begun, the events by date and the ticket types by tickets sold with their own rates, and the
 * arrival hours on the schedule's clock.
 */
class AnalyticsCheckinFiguresCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'UTC'));
    }

    private function sold(Event $event, Role $role, Ticket $ticket, string $date, int $quantity, array $scannedAt = [], string $status = 'paid'): void
    {
        $sale = $this->createSale($event, $role, ['status' => $status, 'event_date' => $date, 'payment_amount' => 10 * $quantity]);
        $seats = [];
        for ($i = 1; $i <= $quantity; $i++) {
            $seats[$i] = isset($scannedAt[$i - 1]) ? Carbon::parse($scannedAt[$i - 1], 'UTC')->getTimestamp() : null;
        }
        $sale->saleTickets()->create(['ticket_id' => $ticket->id, 'quantity' => $quantity, 'seats' => json_encode($seats)]);
    }

    /** @return array{0: User, 1: Role} */
    private function fixture(): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['timezone' => 'Asia/Jerusalem']);

        $first = $this->createEvent($role, ['name' => 'First Night', 'starts_at' => '2026-06-05 17:00:00', 'creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $general = $this->createTicket($first, ['type' => 'General', 'price' => 10, 'quantity' => 100]);
        // Two of four scanned, at 09:30 and 21:10 UTC (12 and 0 in Jerusalem).
        $this->sold($first, $role, $general, '2026-06-05', 4, ['2026-06-05 09:30:00', '2026-06-05 21:10:00']);
        // Two more of its dates, still to come (the second on the last day of the range): sold, never a no-show.
        $this->sold($first, $role, $general, '2026-06-20', 2);
        $this->sold($first, $role, $general, '2026-06-25', 1);
        // Not paid, and out of the range on either side: not counted.
        $this->sold($first, $role, $general, '2026-06-05', 7, [], 'unpaid');
        $this->sold($first, $role, $general, '2026-05-31', 9);
        $this->sold($first, $role, $general, '2026-06-26', 9);

        $second = $this->createEvent($role, ['name' => 'Second Night', 'starts_at' => '2026-06-10 17:00:00', 'creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $balcony = $this->createTicket($second, ['type' => 'Balcony', 'price' => 10, 'quantity' => 100]);
        // On the first day of the range.
        $this->sold($second, $role, $balcony, '2026-06-01', 3);

        return [$owner, $role];
    }

    public function test_every_figure_of_the_tab(): void
    {
        [$owner, $role] = $this->fixture();

        $stats = app(AnalyticsService::class)->getCheckinStats($owner, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-15'), $role->id, null, Carbon::parse('2026-06-25'));

        $hours = array_fill(0, 24, 0);
        $hours[12] = 1;
        $hours[0] = 1;

        // An event's row carries the date of whichever of its sale tickets the read returned first,
        // and the read has no order: MySQL gave the 5th locally and the 20th on CI. Any of the
        // dates it sold for in the range is what it does today.
        $this->assertContains($stats['events_breakdown'][0]['event_date'] ?? null, ['2026-06-05', '2026-06-20', '2026-06-25']);
        $stats['events_breakdown'][0]['event_date'] = '2026-06-05';

        $this->assertSame([
            'has_data' => true,
            'total_sold' => 10,
            'past_sold' => 7,
            'upcoming_sold' => 3,
            'total_checked_in' => 2,
            'attendance_rate' => 28.6,
            'no_shows' => 5,
            'no_show_rate' => 71.4,
            'events_breakdown' => [
                ['event_name' => 'First Night', 'event_date' => '2026-06-05', 'sold' => 7, 'checked_in' => 2, 'is_upcoming' => false, 'past_sold' => 4, 'attendance_rate' => 50.0],
                ['event_name' => 'Second Night', 'event_date' => '2026-06-01', 'sold' => 3, 'checked_in' => 0, 'is_upcoming' => false, 'past_sold' => 3, 'attendance_rate' => 0.0],
            ],
            'ticket_types' => [
                ['name' => 'General', 'sold' => 4, 'checked_in' => 2, 'attendance_rate' => 50.0],
                ['name' => 'Balcony', 'sold' => 3, 'checked_in' => 0, 'attendance_rate' => 0.0],
            ],
            'arrival_hours' => $hours,
        ], $stats);
    }

    public function test_a_third_is_written_to_one_place(): void
    {
        [$owner, $role] = $this->fixture();
        $third = Event::where('name', 'Second Night')->sole();
        $ticket = Ticket::where('event_id', $third->id)->sole();
        $this->sold($third, $role, $ticket, '2026-06-02', 1, ['2026-06-02 08:00:00']);

        $stats = app(AnalyticsService::class)->getCheckinStats($owner, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-15'), $role->id, null, Carbon::parse('2026-06-25'));

        // Three of eight: 37.5; the Balcony one of four: 25.0.
        $this->assertSame(37.5, $stats['attendance_rate']);
        $this->assertSame(['General' => 50.0, 'Balcony' => 25.0], array_column($stats['ticket_types'], 'attendance_rate', 'name'));
        $this->assertSame(33.3, round(1 / 3 * 100, 1), 'fixture arithmetic');
    }
}
