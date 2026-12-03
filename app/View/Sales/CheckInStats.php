<?php

namespace App\View\Sales;

use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\SeatingSeat;
use App\Queries\Events\EventStock;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The door's live figures for one date of an event (A6: reads): the dates it can be asked for,
 * sold per ticket type from the stock counter (a pass under its one pool), checked in and admitted
 * per type from the seats and the pass redemptions of that date, the ten latest arrivals, and the
 * pass seats reserved. A page view-model of CheckInController::stats(), which keeps the lookup,
 * the gates and the date it answers for; moved from it in named steps (docs/REFACTOR_PLAN.md,
 * lane 14j), held by CheckInStatsCharacterizationTest.
 */
final class CheckInStats
{
    /** @var array<int, int> ticket id => checked in */
    private array $checkedInCounts = [];

    /** @var array<int, int> ticket id => headcount, pass guests included */
    private array $admittedCounts = [];

    /** @var array<int, array<string, mixed>> */
    private array $recentCheckins = [];

    private function __construct(
        private readonly Event $event,
        private readonly string $requestedDate,
    ) {}

    /** @return array<string, mixed> the stats endpoint's JSON */
    public static function for(Event $event, string $requestedDate): array
    {
        return (new self($event, $requestedDate))->build();
    }

    private function build(): array
    {
        $event = $this->event;
        $requestedDate = $this->requestedDate;

        $availableDates = $this->availableDates();

        // Get sold counts from Ticket.sold JSON
        $tickets = [];
        $totalSold = 0;
        $totalCheckedIn = 0;
        $totalAdmitted = 0;

        $activeTickets = $event->tickets->where('is_deleted', false);

        // Get sold counts per ticket
        $ticketSoldCounts = [];
        foreach ($activeTickets as $ticket) {
            $sold = $ticket->sold ? json_decode($ticket->sold, true) : [];
            // Passes track inventory under a single 'pass' key, not per date.
            $ticketSoldCounts[$ticket->id] = $sold[$ticket->soldKey($requestedDate)] ?? 0;
        }

        $this->countArrivals();

        // Build ticket stats
        foreach ($activeTickets as $ticket) {
            $sold = $ticketSoldCounts[$ticket->id];
            $checkedIn = $this->checkedInCounts[$ticket->id] ?? 0;
            $admitted = $this->admittedCounts[$ticket->id] ?? $checkedIn;

            $tickets[] = [
                'type' => $ticket->type,
                'sold' => $sold,
                'checked_in' => $checkedIn,
                'admitted' => $admitted,
            ];

            $totalSold += $sold;
            $totalCheckedIn += $checkedIn;
            $totalAdmitted += $admitted;
        }

        // Sort recent check-ins by timestamp desc, take top 10
        $recentCheckins = $this->recentCheckins;
        usort($recentCheckins, fn ($a, $b) => $b['timestamp'] - $a['timestamp']);
        $recentCheckins = array_slice($recentCheckins, 0, 10);

        return [
            'event_name' => $event->name,
            'date' => $requestedDate,
            'available_dates' => $availableDates,
            'tickets' => $tickets,
            'total_sold' => $totalSold,
            'total_checked_in' => $totalCheckedIn,
            // Headcount including pass guests (>= checked_in). Surfaced as a
            // secondary line; the checked_in / sold ratio stays the primary stat.
            'total_admitted' => $totalAdmitted,
            // Total pass seats reserved for this occurrence (advance bookings plus
            // any already redeemed), so door staff see expected pass attendance.
            'pass_reserved' => (new EventStock($event))->passReservedSeats($requestedDate),
            'recent_checkins' => $recentCheckins,
        ];
    }

    /** The dates of this event with paid sales, newest first. */
    private function availableDates(): Collection
    {
        return Sale::where('event_id', $this->event->id)
            ->where('status', 'paid')
            ->where('is_deleted', false)
            ->select('event_date')
            ->distinct()
            ->orderBy('event_date', 'desc')
            ->pluck('event_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->values();
    }

    /** Check-in counts and recent activity from the paid lines of the date. */
    private function countArrivals(): void
    {
        $event = $this->event;
        $requestedDate = $this->requestedDate;

        $saleTickets = SaleTicket::with('sale:id,name', 'ticket:id,type')
            ->whereHas('sale', function ($q) use ($event, $requestedDate) {
                $q->where('event_id', $event->id)
                    ->where('event_date', $requestedDate)
                    ->where('status', 'paid')
                    ->where('is_deleted', false);
            })
            ->get();

        // On an allocated event the door wants the seat, not the slot ordinal. One batched read
        // rather than seatLabels() per line: this endpoint is polled.
        $seatLabels = [];
        if ($event->hasAllocatedSeating()) {
            $seatLabels = SeatingSeat::with(['section', 'seatingTable'])
                ->whereIn('sale_ticket_id', $saleTickets->pluck('id'))
                ->orderBy('row_position')->orderBy('position')
                ->get()
                ->groupBy('sale_ticket_id')
                ->map(fn ($group) => $group->map(fn ($seat) => $seat->fullLabel())->values()->all())
                ->all();
        }

        foreach ($saleTickets as $saleTicket) {
            $this->countSeats($saleTicket, $seatLabels[$saleTicket->id] ?? []);
            $this->countPassRedemptions($saleTicket);
        }
    }

    /** @param  array<int, string>  $labels */
    private function countSeats(SaleTicket $saleTicket, array $labels): void
    {
        $seats = $saleTicket->seats ? json_decode($saleTicket->seats, true) : [];
        if (! is_array($seats)) {
            $seats = [];
        }
        $slot = -1;

        foreach ($seats as $seatNum => $timestamp) {
            $slot++;
            if ($timestamp !== null) {
                $ticketId = $saleTicket->ticket_id;
                $this->checkedInCounts[$ticketId] = ($this->checkedInCounts[$ticketId] ?? 0) + 1;
                $this->admittedCounts[$ticketId] = ($this->admittedCounts[$ticketId] ?? 0) + 1;

                $this->recentCheckins[] = [
                    'name' => $saleTicket->sale->name,
                    'ticket_type' => $saleTicket->ticket->type,
                    'seat_label' => $labels[$slot] ?? null,
                    'timestamp' => (int) $timestamp,
                ];
            }
        }
    }

    /**
     * Pass / subscription redemptions recorded at this event on this date.
     * Only redemptions count as checked in; an advance booking is a
     * reservation (the holder has not arrived yet) and is surfaced
     * separately via the reserved-seat count.
     * (Cross-event subscriptions sold on another event surface on the
     * Subscriptions tab; here we count passes whose home event is this one.)
     */
    private function countPassRedemptions(SaleTicket $saleTicket): void
    {
        foreach (($saleTicket->pass_usages ?? []) as $usage) {
            if ((int) ($usage['event_id'] ?? 0) === (int) $this->event->id
                && ($usage['date'] ?? null) === $this->requestedDate
                && ($usage['kind'] ?? 'redemption') === 'redemption') {
                $ticketId = $saleTicket->ticket_id;
                // One pass = one check-in (keeps checked-in / sold <= 100%),
                // but a single visit may admit the holder plus guests - track
                // that headcount separately so door staff see true attendance.
                $admits = max(1, (int) ($usage['admits'] ?? 1));
                $this->checkedInCounts[$ticketId] = ($this->checkedInCounts[$ticketId] ?? 0) + 1;
                $this->admittedCounts[$ticketId] = ($this->admittedCounts[$ticketId] ?? 0) + $admits;

                $this->recentCheckins[] = [
                    'name' => $saleTicket->sale->name.($admits > 1 ? ' (+'.($admits - 1).')' : ''),
                    'ticket_type' => $saleTicket->ticket->type,
                    'timestamp' => (int) ($usage['at'] ?? 0),
                ];
            }
        }
    }
}
