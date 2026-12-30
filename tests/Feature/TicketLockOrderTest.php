<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Ticketing\PassBookingService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The order in which whatever changes an event's stock takes its rows: every ticket of the event in
 * one statement, and only then the event's own row, which a new sale locks through its foreign key.
 * Two that take them in another order each hold what the other waits for, and the database ends one
 * of the two: a buyer is told that the order failed, or a pass holder that the booking did.
 */
class TicketLockOrderTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    private Event $event;

    private Sale $holder;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = $this->createRole($this->createOwner());
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'payment_method' => 'cash']);
        $this->date = $this->event->saleEventDateFromStartsAt();
        $this->createTicket($this->event, ['type' => 'General', 'quantity' => 50, 'price' => 10]);
        $pass = $this->createTicket($this->event, [
            'type' => 'Season Pass', 'quantity' => 100, 'price' => 50, 'is_pass' => true, 'pass_usage_type' => 'unlimited', 'pass_scope' => 'this_event', 'pass_allow_booking' => true,
        ]);
        $this->holder = $this->createSale($this->event, $this->role, ['email' => 'holder@gmail.com'], $pass);
    }

    /** @return list<string> the rows taken, in order: every ticket of the event, one of them, or the event */
    private function locks(callable $work): array
    {
        $locks = [];
        DB::listen(function ($query) use (&$locks) {
            if (str_starts_with($query->sql, 'insert into `sales`')) {
                $locks[] = 'the event';
            } elseif (str_ends_with($query->sql, 'for update') && preg_match('/from `(tickets|events)`/', $query->sql, $match)) {
                $locks[] = match (true) {
                    $match[1] === 'events' => 'the event',
                    str_contains($query->sql, '`tickets`.`id` =') => 'one ticket',
                    default => 'every ticket',
                };
            }
        });
        $work();

        return $locks;
    }

    private function assertTicketsThenEvent(array $locks): void
    {
        $this->assertSame('every ticket', $locks[0] ?? null, implode(', ', $locks));
        $this->assertContains('the event', $locks);
    }

    public function test_a_pass_booking_takes_every_ticket_and_then_the_event(): void
    {
        $this->assertTicketsThenEvent($this->locks(function () {
            $this->assertTrue(app(PassBookingService::class)->book($this->holder->fresh(), $this->event->id, $this->date)->ok);
        }));
    }

    public function test_a_cancelled_booking_takes_every_ticket_first(): void
    {
        app(PassBookingService::class)->book($this->holder->fresh(), $this->event->id, $this->date);

        $this->assertSame(['every ticket'], $this->locks(function () {
            $this->assertTrue(app(PassBookingService::class)->cancel($this->holder->fresh(), $this->event->id, $this->date)->ok);
        }));
    }

    public function test_a_checkout_takes_every_ticket_and_then_the_event(): void
    {
        foreach ($this->event->tickets as $ticket) {
            $this->assertTicketsThenEvent($this->locks(function () use ($ticket) {
                $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), [
                    'event_id' => UrlUtils::encodeId($this->event->id), 'event_date' => $this->date, 'name' => 'Buyer', 'email' => "buyer{$ticket->id}@gmail.com",
                    'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
                ]);
                $this->assertSame(1, Sale::where('email', "buyer{$ticket->id}@gmail.com")->count());
            }));
        }
    }
}
