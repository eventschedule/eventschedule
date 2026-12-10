<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Services\Analytics\AnalyticsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The check-in tab lists an event once, with one date beside it. For a series sold for several
 * dates in the range that date was whichever sale ticket the read returned first, and the read had
 * no order: the same data showed the 5th on one MySQL and the 20th on another. The row shows the
 * first of its dates in the range, whatever order the sales were made in.
 */
class AnalyticsCheckinEventDateTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function sold(Event $event, Role $role, Ticket $ticket, string $date, int $quantity): void
    {
        $sale = $this->createSale($event, $role, ['status' => 'paid', 'event_date' => $date, 'payment_amount' => 10 * $quantity]);
        $sale->saleTickets()->create(['ticket_id' => $ticket->id, 'quantity' => $quantity, 'seats' => json_encode(array_fill(1, $quantity, null))]);
    }

    public function test_a_series_row_shows_its_first_date_in_the_range(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'UTC'));
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['timezone' => 'Asia/Jerusalem']);
        $event = $this->createEvent($role, ['name' => 'Weekly Night', 'starts_at' => '2026-06-05 17:00:00', 'creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 100]);

        // Sold latest date first, so the rows sit in the table in the opposite order to the dates.
        $this->sold($event, $role, $ticket, '2026-06-20', 2);
        $this->sold($event, $role, $ticket, '2026-06-12', 1);
        $this->sold($event, $role, $ticket, '2026-06-05', 3);

        $stats = app(AnalyticsService::class)->getCheckinStats($owner, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-15'), $role->id, null, Carbon::parse('2026-06-25'));

        $this->assertCount(1, $stats['events_breakdown']);
        $this->assertSame('2026-06-05', $stats['events_breakdown'][0]['event_date']);
        $this->assertSame(6, $stats['events_breakdown'][0]['sold']);
    }
}
