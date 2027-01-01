<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\SeatingSeat;
use App\Services\Events\Occurrences;
use App\Utils\UrlUtils;
use App\View\Sales\CheckInStats;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CheckInController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        // Pro only. Until the free plan could sell, this needed no gate: a free schedule produced no
        // paid sales, so the dashboard had nothing to show. Now that it can sell, the gate has to be
        // explicit or check-in becomes a free feature by accident.
        $events = Event::with(['creatorRole', 'roles'])
            ->managedBy($user)
            ->whereNull('appointment_type_id') // appointment bookings are not check-in events
            ->where(fn ($q) => $q->whereHas('tickets')->orWhere('rsvp_enabled', true))
            ->orderBy('starts_at', 'desc')
            ->get()
            ->filter(fn (Event $event) => $event->isPro())
            ->values();

        // Pre-select event with sales for today, else the next one, else the most recent. sales.event_date holds the
        // venue's calendar date, so compare against that rather than the app timezone's date;
        // listed events may sit in different timezones, hence the exact per-venue date set.
        $salesDatesByEvent = Sale::whereIn('event_id', $events->pluck('id'))
            ->whereIn('event_date', Occurrences::scheduleTodayDates($events))
            ->where('status', 'paid')
            ->where('is_deleted', false)
            ->get(['event_id', 'event_date'])
            ->groupBy('event_id')
            ->map(fn ($rows) => $rows->pluck('event_date')->all());

        $selectedEventId = $events->first(
            fn (Event $e) => in_array($e->scheduleToday(), $salesDatesByEvent[$e->id] ?? [], true)
        )->id ?? $this->nextAtTheDoor($events)?->id;

        // A link that names an event (the Realtime tab's door card) opens on it, when it is one
        // of the events listed here. Anything else is ignored, not refused: the page is the same
        // page, opened on its usual event.
        $asked = request()->query('event');
        if (is_string($asked) && $asked !== '') {
            $askedId = (int) UrlUtils::decodeId($asked);
            if ($askedId > 0 && $events->contains('id', $askedId)) {
                $selectedEventId = $askedId;
            }
        }

        $eventsData = $events->map(function ($event) {
            return [
                'id' => UrlUtils::encodeId($event->id),
                'name' => $event->name,
                'starts_at' => $event->starts_at ? $event->getShortDateRangeDisplay('D, M j, Y') : null,
                'image_url' => $event->getImageUrl(),
            ];
        });

        return view('ticket.checkin', [
            'events' => $eventsData,
            'selectedEventId' => $selectedEventId ? UrlUtils::encodeId($selectedEventId) : null,
            // managedBy() above drops any schedule the plan filter closed, so a team member on a
            // non-Enterprise schedule gets an empty picker with no reason given.
            'planBlockedRoles' => $user->planBlockedRoles(),
        ]);
    }

    /**
     * The event whose door opens next, or the last one that did when nothing is ahead.
     *
     * The list runs from the latest date back, so its first event is the one furthest AHEAD: in
     * January the page opened on a night in February, with tonight's four rows down the picker.
     *
     * @param  Collection<int, Event>  $events
     */
    private function nextAtTheDoor(Collection $events): ?Event
    {
        return $events
            ->reject(fn (Event $event) => $event->is_cancelled)
            ->map(fn (Event $event) => ['event' => $event, 'day' => $event->nextOccurrenceFrom()])
            ->filter(fn (array $door) => $door['day'] !== null)
            ->sortBy([['day', 'asc'], fn (array $a, array $b) => $a['event']->starts_at <=> $b['event']->starts_at])
            ->first()['event'] ?? $events->first();
    }

    /**
     * Find an attendee at the door.
     *
     * The check-in screen had no search of ANY kind - not by name, not by seat, not by order - only
     * a rear-view feed of the last ten arrivals. So "is C14 here yet", and "this person says they
     * booked but the scanner will not read their phone", both had no answer on this screen at all.
     *
     * Read-only on purpose: this tells staff what they are looking at. Admitting somebody still
     * goes through the scan, which is the one path that writes.
     */
    public function search(Request $request, $eventId)
    {
        $user = auth()->user();
        $event = Event::with(['tickets', 'creatorRole'])->find(UrlUtils::decodeId($eventId));

        if (! $event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        if (! $user || ! $user->canViewEventData($event)) {
            abort(403);
        }

        // Explicit, like index() and stats(). Attendee lookup is part of check-in, and check-in is
        // Pro - without this line it becomes a free feature by accident.
        if (! $event->isPro()) {
            abort(403);
        }

        $query = trim((string) $request->input('q'));

        if (mb_strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        // Through Carbon like stats() does. input('date') is whatever was sent: an array or a
        // malformed string does not throw - it binds and matches nothing - so the door searched a
        // night that does not exist and got a confident empty list back. Falling back to tonight is
        // the same answer stats() gives, and an empty result here reads as "not on the list".
        $date = $event->scheduleToday();

        try {
            $raw = $request->input('date');
            $date = is_string($raw) && $raw !== ''
                ? Carbon::createFromFormat('Y-m-d', $raw)->format('Y-m-d')
                : $date;
        } catch (\Exception $e) {
            // keep today
        }

        // The backslash first, or escaping the wildcards re-breaks a term that contains one.
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $query).'%';

        // Seat first: "C14" is what somebody at the door is holding. Row and seat are matched
        // separately so "C14", "C 14" and "row C seat 14" all land on the same seat.
        $seatMatch = preg_match('/^\s*([a-z]+)\s*-?\s*(\d+)\s*$/i', $query, $m)
            || preg_match('/row\s+([a-z0-9]+)\s+seat\s+(\d+)/i', $query, $m);

        $seats = SeatingSeat::with(['sale', 'saleTicket.ticket', 'section'])
            ->whereHas('eventSeatingMap', fn ($q) => $q->where('event_id', $event->id)->where('event_date', $date))
            ->where('status', 'sold')
            ->where(function ($q) use ($seatMatch, $m, $like) {
                if ($seatMatch) {
                    $q->where(fn ($sq) => $sq->where('row_label', $m[1])->where('seat_label', $m[2]));
                }

                $q->orWhereHas('sale', fn ($sq) => $sq->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderBy('row_position')->orderBy('position')
            ->limit(30)
            ->get();

        $results = $seats->map(fn (SeatingSeat $seat) => [
            'seat' => $seat->fullLabel(),
            'name' => $seat->sale?->name,
            'ticket_type' => $seat->saleTicket?->ticket?->type,
            'status' => $seat->sale?->status,
            'quantity' => 1,
            'arrived_count' => $seat->checked_in_at !== null ? 1 : 0,
            'arrived' => $seat->checked_in_at !== null,
            'arrived_at' => $seat->checked_in_at?->getTimestamp(),
        ])->values();

        // Then the orders with no seat to their name. The box promises "a name, or an email", and
        // this read the seat map and nothing else: at an event without a seating plan, which is
        // most events, every name answered "nobody matched" about people who had paid. The same
        // orders stats() counts on this page (paid, this date, not deleted), one row a ticket
        // line, saying how many of its tickets are in.
        if ($results->count() < 30) {
            $lines = SaleTicket::with(['sale:id,name,status', 'ticket:id,type'])
                ->whereDoesntHave('seatingSeats')
                ->whereHas('sale', fn ($q) => $q->where('event_id', $event->id)
                    ->where('event_date', $date)
                    ->where('status', 'paid')
                    ->where('is_deleted', false)
                    ->where(fn ($sq) => $sq->where('name', 'like', $like)->orWhere('email', 'like', $like)))
                ->orderBy(Sale::select('name')->whereColumn('sales.id', 'sale_tickets.sale_id'))
                ->orderBy('sale_tickets.id')
                ->limit(30 - $results->count())
                ->get();

            foreach ($lines as $line) {
                $slots = $line->seats ? json_decode($line->seats, true) : [];
                $slots = is_array($slots) ? $slots : [];
                $in = array_filter($slots, fn ($timestamp) => $timestamp !== null);
                $quantity = max((int) $line->quantity, count($slots), 1);

                $results->push([ // @phpstan-ignore argument.type (PHPStan narrows the list's row shape from its first row)
                    'seat' => null,
                    'name' => $line->sale?->name,
                    'ticket_type' => $line->ticket?->type,
                    'status' => $line->sale?->status,
                    'quantity' => $quantity,
                    'arrived_count' => count($in),
                    'arrived' => count($in) >= $quantity,
                    'arrived_at' => $in ? (int) max($in) : null,
                ]);
            }
        }

        return response()->json(['results' => $results->values()]);
    }

    public function stats($eventId)
    {
        $user = auth()->user();
        $event = Event::with(['tickets', 'roles', 'creatorRole'])->find(UrlUtils::decodeId($eventId));

        if (! $event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        if (! $user->canViewEventData($event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // Pro only, same as index(). See the note there on why this is now explicit.
        if (! $event->isPro()) {
            return response()->json(['error' => __('messages.upgrade_required')], 403);
        }

        // Default to the venue's calendar date, which is what sales.event_date and the
        // pass_usages entries are keyed by. Using the app timezone's date instead reports
        // zero check-ins and zero reserved seats all evening for any venue west of UTC.
        $today = $event->scheduleToday();
        $requestedDate = request()->query('date', $today);
        try {
            $requestedDate = Carbon::createFromFormat('Y-m-d', $requestedDate)->format('Y-m-d');
        } catch (\Exception $e) {
            $requestedDate = $today;
        }

        return response()->json(CheckInStats::for($event, $requestedDate));
    }
}
