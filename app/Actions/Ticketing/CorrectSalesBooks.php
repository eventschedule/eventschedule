<?php

namespace App\Actions\Ticketing;

use App\Models\Event;
use App\Models\Ticket;
use App\Queries\Ticketing\SalesBooks;
use Illuminate\Support\Facades\DB;

/**
 * A count that differs is written again from the sales behind it: one ticket type's, one event's
 * registrations, or one event's revenue by day. Asked for by hand (app:check-data --fix), never by the
 * nightly look. Worked out under the row's lock, so a sale made meanwhile waits and is added to it.
 */
final class CorrectSalesBooks
{
    public function __construct(private readonly SalesBooks $books) {}

    /**
     * @param  string  $check  one of SalesBooks::CHECKS
     * @param  int  $id  the ticket type, or for the other two the event
     */
    public function handle(string $check, int $id): void
    {
        DB::transaction(fn () => match ($check) {
            SalesBooks::TICKETS => $this->tickets($id),
            SalesBooks::REGISTRATIONS => $this->registrations($id),
            SalesBooks::REVENUE => $this->revenue($id),
            default => throw new \InvalidArgumentException("No such check: {$check}"),
        });
    }

    private function tickets(int $id): void
    {
        if ($ticket = Ticket::lockForUpdate()->find($id)) {
            $held = $this->books->ticketsHeld($ticket->newCollection([$ticket]))[$id] ?? [];
            $ticket->sold = $held ? json_encode($held) : null;
            $ticket->save();
        }
    }

    private function registrations(int $id): void
    {
        if ($event = Event::lockForUpdate()->find($id)) {
            $registered = $this->books->registered([$id])[$id] ?? [];
            $event->rsvp_sold = $registered ? json_encode($registered) : null;
            $event->save();
        }
    }

    /** Only the days that are compared: what came before the counting began is left as it stands. */
    private function revenue(int $id): void
    {
        foreach (['sales_count' => 'revenue', 'promo_sales_count' => 'promo_discount_total'] as $count => $amount) {
            if (($after = $this->books->comparedAfter($count)) === null) {
                continue;
            }

            DB::table('analytics_events_daily')->where('event_id', $id)->where('date', '>', $after)->update([$count => 0, $amount => 0]);

            foreach ($this->books->salesByDay([$id], $after) as $day) {
                DB::table('analytics_events_daily')->upsert(
                    [['event_id' => $id, 'date' => $day->day, $count => $day->{$count}, $amount => $day->{$amount}]],
                    ['event_id', 'date'],
                    [$count, $amount],
                );
            }
        }
    }
}
