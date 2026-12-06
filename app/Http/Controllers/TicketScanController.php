<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Sale;
use App\Services\Events\EventRights;
use App\Services\Events\Occurrences;
use App\Services\Ticketing\PassRedemptionService;
use App\Services\Ticketing\TicketScanService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class TicketScanController extends Controller
{
    /**
     * Generate a per-sale HMAC token for payment URL callbacks.
     * This produces a unique token per sale without requiring schema changes.
     */
    public function scan()
    {
        $user = auth()->user();

        // Event context for the scanner: the operator picks which event they're
        // scanning at (needed for cross-event subscriptions). List the user's
        // events without a tickets-only filter, since a subscription may cover
        // free / ticketless events.
        // Available on every plan: you cannot sell somebody a ticket and then refuse to let the
        // organizer admit them at the door. The Pro feature is the check-in DASHBOARD (live stats,
        // per-ticket breakdown), not scanning itself.
        $base = fn () => Event::with(['creatorRole', 'roles'])
            ->scannableBy($user)
            ->whereNotNull('starts_at')
            ->whereNull('appointment_type_id'); // appointment bookings are not scannable events

        // What is on now or coming first, then the past. One list by start date, newest first, lost
        // both ends: past a hundred future events tonight's was cut off, and a long-running series
        // sorted under its first date, months back, and dropped out.
        $current = $base()->hasUpcomingOccurrence(now('UTC')->subDay())->orderBy('starts_at')->limit(100)->get();
        $past = $current->count() < 100
            ? $base()->whereNotIn('events.id', $current->pluck('id'))->orderByDesc('starts_at')->limit(100 - $current->count())->get()
            : collect();

        // Where each one stands at the door: on today (its occurrence today, or the one in progress),
        // coming up (its next occurrence), or over.
        $now = now();
        $placed = $current->concat($past)->map(function (Event $event) use ($now) {
            $tz = $event->scheduleTimezone();
            $today = $event->scheduleToday($now);

            if ($event->days_of_week) {
                $date = (new Occurrences($event))->doorOccurrenceDates($now)[0] ?? ($event->matchesDate($today, $tz) ? $today : null);
                if ($date) {
                    return ['event' => $event, 'when' => 'today', 'date' => $date, 'start' => $event->occurrenceStartUtc($date, $tz)];
                }

                $next = $event->nextOccurrenceFrom(Carbon::parse($today)->addDay(), 120);

                return $next
                    ? ['event' => $event, 'when' => 'upcoming', 'date' => $next, 'start' => $event->occurrenceStartUtc($next, $tz)]
                    : ['event' => $event, 'when' => 'past', 'date' => null, 'start' => $event->occurrenceStartUtc((string) $event->saleEventDateFromStartsAt(), $tz)];
            }

            $start = $event->occurrenceStartUtc((string) $event->saleEventDateFromStartsAt(), $tz);
            $when = $event->matchesDate($today, $tz) ? 'today' : ($start->gt($now) ? 'upcoming' : 'past');

            return ['event' => $event, 'when' => $when, 'date' => null, 'start' => $start];
        });

        $rank = ['today' => 0, 'upcoming' => 1, 'past' => 2];
        $placed = $placed->sort(function ($a, $b) use ($rank) {
            if ($a['when'] !== $b['when']) {
                return $rank[$a['when']] <=> $rank[$b['when']];
            }

            return $a['when'] === 'past'
                ? $b['start']->timestamp <=> $a['start']->timestamp
                : $a['start']->timestamp <=> $b['start']->timestamp;
        })->values();

        $events = $placed->pluck('event');

        // "Today" is each event's own calendar day at its venue, which is what
        // sales.event_date holds. Listed events may sit in different timezones, so query the
        // exact set of venue dates and match per event.
        $salesDatesByEvent = Sale::whereIn('event_id', $events->pluck('id'))
            ->whereIn('event_date', Occurrences::scheduleTodayDates($events))
            ->where('status', 'paid')
            ->where('is_deleted', false)
            ->get(['event_id', 'event_date'])
            ->groupBy('event_id')
            ->map(fn ($rows) => $rows->pluck('event_date')->all());

        $hasSalesToday = fn (array $p) => in_array($p['event']->scheduleToday(), $salesDatesByEvent[$p['event']->id] ?? [], true);
        $occursToday = fn (array $p) => $p['when'] === 'today';
        // Within each rule, an event whose door is still open beats one that is over (the matinee
        // ends, the evening show is the one being scanned).
        $doorOpen = fn (array $p) => $p['when'] === 'today'
            && $now->lte((new Occurrences($p['event']))->checkInWindow($p['date'] ?? (string) $p['event']->saleEventDateFromStartsAt())['end']);
        $pick = fn (callable $rule) => $placed->first(fn ($p) => $rule($p) && $doorOpen($p)) ?? $placed->first($rule);

        // Prefer an event with sales today, then any event occurring today, else the first listed
        // (the next one coming up).
        $selectedEventId = $pick($hasSalesToday)['event']->id
            ?? $pick($occursToday)['event']->id
            ?? $placed->first()['event']->id
            ?? null;

        // A series is labelled with the occurrence the door is on, or its next one: its first date
        // can be months back.
        $eventsData = $placed->map(fn (array $p) => [
            'id' => UrlUtils::encodeId($p['event']->id),
            'name' => $p['event']->name,
            'starts_at' => $p['event']->getShortDateRangeDisplay('D, M j, Y', $p['date']),
            'image_url' => $p['event']->getImageUrl(),
            'when' => $p['when'],
        ]);

        return view('ticket.scan', [
            'events' => $eventsData,
            // The check-in DASHBOARD is Pro (CheckInController::index() lists Pro events only), so
            // its button is hidden below Pro, the same test the Sales page uses for it.
            'hasPro' => $user->manageableRoles()->contains(fn ($role) => $role->isPro()),
            'selectedEventId' => $selectedEventId ? UrlUtils::encodeId($selectedEventId) : null,
            // scannableBy() above drops any schedule the plan filter closed. Scanning itself is
            // available on every plan, so an empty picker here reads as "you have no events"
            // rather than "this schedule's plan no longer covers you".
            'planBlockedRoles' => $user->planBlockedRoles(),
            // The scanner rebuilds its POST target from this rather than from the scanned
            // QR's origin, so a base-path install (/public/...) and the hosted app subdomain
            // both resolve correctly, and a foreign QR can't redirect the POST off-site.
            'scanUrlTemplate' => route('ticket.scanned', [
                'event_id' => '__EVENT_ID__',
                'secret' => '__SECRET__',
            ]),
        ]);
    }

    public function scanned($eventId, $secret)
    {
        $user = auth()->user();
        $event = Event::with('creatorRole')->find(UrlUtils::decodeId($eventId));

        if (! $event) {
            // Both "not valid" branches look identical to the operator; log which one fired
            // so a failing install can be diagnosed without guessing.
            Log::info('Ticket scan rejected: event not found', ['event_id' => $eventId]);

            return response()->json(['error' => __('messages.this_ticket_is_not_valid')], 200);
        }

        $sale = Sale::with('saleTickets.ticket')
            ->where('event_id', $event->id)
            ->where('is_deleted', false)
            ->where('secret', $secret)
            ->first();

        if (! $sale) {
            Log::info('Ticket scan rejected: no matching sale for event', ['event_id' => $event->id]);

            return response()->json(['error' => __('messages.this_ticket_is_not_valid')], 200);
        }

        // Passes / subscriptions are valid across one or more events and are
        // redeemed once per event per day, so they bypass the single-date window
        // and per-seat logic below. For a cross-event subscription the operator
        // may be scanning at a covered event other than the one the pass was
        // bought on; `scan_event_id` identifies that event (default: the pass's
        // home event). All validation + the neutral `pass_status` contract live
        // in PassRedemptionService.
        if ($sale->isPass()) {
            $scanningEvent = $this->scannerEvent() ?? $event;

            if (! (new EventRights($user))->canScanEvent($scanningEvent)) {
                return response()->json(['error' => __('messages.you_are_not_authorized_to_scan_this_ticket')], 200);
            }

            return response()->json(app(PassRedemptionService::class)->redeem($sale, $scanningEvent, now()));
        }

        if (! (new EventRights($user))->canScanEvent($event)) {
            return response()->json(['error' => __('messages.you_are_not_authorized_to_scan_this_ticket'), 'verdict' => 'error', 'reason' => 'unauthorized'], 200);
        }

        // The event the scanner is set to. For an ordinary ticket it only ever STOPS a scan (a ticket
        // for another event or another night of the series), so one this operator may not scan, or
        // one that does not exist, is as good as none.
        $doorEvent = $this->scannerEvent();
        if ($doorEvent && ! (new EventRights($user))->canScanEvent($doorEvent)) {
            $doorEvent = null;
        }

        $overrides = collect(Arr::wrap(request()->input('overrides')))
            ->filter(fn ($override) => is_string($override))
            ->intersect(TicketScanService::OVERRIDES)
            ->values()
            ->all();

        return response()->json(app(TicketScanService::class)->scan($sale, $event, $doorEvent, $overrides));
    }

    /**
     * The event the door scanner is set to (`scan_event_id`), or null. Passes are redeemed at it;
     * an ordinary ticket is checked against it.
     */
    private function scannerEvent(): ?Event
    {
        $id = request()->input('scan_event_id');

        return is_string($id) && $id !== ''
            ? Event::with(['creatorRole', 'roles'])->find(UrlUtils::decodeId($id))
            : null;
    }
}
