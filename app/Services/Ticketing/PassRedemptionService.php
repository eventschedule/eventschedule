<?php

namespace App\Services\Ticketing;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\Ticket;
use App\Queries\Events\EventStock;
use App\Services\Events\Occurrences;
use App\Services\Outbound\WebhookService;
use App\Support\LostTransaction;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Validates and records redemption of a pass / subscription at a given event.
 *
 * A pass (`Ticket.is_pass`) may cover one recurring event (legacy season pass)
 * or multiple distinct events (a cross-event subscription). It is redeemed at
 * most once per event per day; the configurable limit governs how many distinct
 * event-days it allows. Outcomes are returned as a neutral `pass_status` the
 * scanner styles - only payment problems are returned as a red `error`.
 */
class PassRedemptionService
{
    /**
     * @param  Sale  $sale  The pass sale (resolved from the scanned QR secret).
     * @param  Event  $scanningEvent  The event the operator is physically scanning at (Y).
     * @param  Carbon  $now  Current time.
     */
    public function redeem(Sale $sale, Event $scanningEvent, Carbon $now): \stdClass
    {
        $sale->loadMissing(['saleTickets.ticket', 'event.creatorRole']);

        $passSaleTicket = $sale->saleTickets->first(fn ($st) => $st->ticket?->is_pass);
        $ticket = $passSaleTicket?->ticket;

        // Payment problems are the only hard errors (red); a valid pass must
        // never read as fraud. The same allowlist as a single ticket: this used to refuse only
        // unpaid, cancelled and refunded, so an expired sale (a checkout that lapsed unpaid - not
        // the pass's own validity window, which is the neutral `expired` pass_status below) and
        // an amount_mismatch one awaiting review were redeemed like paid passes.
        //
        // No installment-arrears check, unlike the single-ticket scanner: a pass sale cannot
        // carry an installment plan. TicketCheckoutController's checkout, the only createPlan() caller,
        // refuses installments when any ticket in the order is a pass.
        if ($error = $sale->scanRefusalMessage()) {
            return $this->refusal($sale, $scanningEvent, $error);
        }

        if (! $ticket || ! $passSaleTicket) {
            return $this->refusal($sale, $scanningEvent, __('messages.this_ticket_is_not_valid'));
        }

        $data = $this->whose($sale, $scanningEvent);

        // Coverage resolves within the pass's own schedule (cross-tenant safe). creator_role_id is
        // nullable, so fall back to the first schedule listing the home event - Ticket::covers()
        // denies everything when handed no schedule.
        $schedule = $sale->event->creatorRole ?? $sale->event?->roles->first();

        // Dates resolve at the venue the operator is standing in, which is the event being
        // scanned - not the pass's home schedule. `covers()` allows a cross-schedule pass (a
        // curator's pass over an imported venue event), and every other surface keys pass dates
        // by the event's own venue: PassBookingService, EventStock::passReservedSeats(), and the
        // check-in dashboard. Using the home schedule here would hide the holder's advance
        // booking and re-consume it as a walk-up. Identical for the default `this_event` scope.
        $tz = $scanningEvent->scheduleTimezone();

        $todayCarbon = $now->copy()->setTimezone($tz)->startOfDay();
        $today = $todayCarbon->format('Y-m-d');
        $nowUtc = $now->copy()->setTimezone('UTC');
        $at = new DoorMoment($scanningEvent, $tz, $todayCarbon, $today, $now, $nowUtc);

        $this->describePass($data, $ticket, $passSaleTicket, $at);

        if ($refused = $this->notNow($data, $ticket, $passSaleTicket, $schedule, $at)) {
            return $refused;
        }

        // The pass_usages read-modify-write must be atomic against concurrent
        // book()/cancel()/scan, which also mutate the array. Do it under a row lock
        // and re-read the latest array (mirrors PassBookingService::book/cancel). The sale first,
        // as a refund takes them: a scan that waited for one is of a pass nobody holds any more.
        // Each try answers on a copy of what is known of the pass, so a lost one leaves nothing.
        $refused = null;
        $data = DB::transaction(function () use ($sale, $passSaleTicket, $ticket, $at, $data, &$refused) {
            $refused = Sale::sharedLock()->find($sale->id)?->scanRefusalMessage();

            return $refused ? $data : $this->recordVisit($passSaleTicket, $ticket, $at, clone $data);
        }, LostTransaction::TRIES);

        if ($refused) {
            return $this->refusal($sale, $scanningEvent, $refused);
        }

        // Dispatch outside the transaction so the lock isn't held during delivery.
        if ($data->pass_status === 'valid') {
            WebhookService::dispatch('ticket.scanned', $sale, null, [
                'scanned_event_id' => UrlUtils::encodeId($scanningEvent->id),
                'scanned_event_date' => $today,
            ]);
        }

        return $data;
    }

    /** Whose pass it is and where it was scanned, which every answer says. */
    private function whose(Sale $sale, Event $scanningEvent): \stdClass
    {
        $data = new \stdClass;
        $data->is_pass = true;
        $data->attendee = $sale->name;
        $data->event = $scanningEvent->name;

        return $data;
    }

    private function refusal(Sale $sale, Event $scanningEvent, string $error): \stdClass
    {
        $data = $this->whose($sale, $scanningEvent);
        $data->error = $error;

        return $data;
    }

    /** What the scanner shows of the pass itself, whatever the answer. */
    private function describePass(\stdClass $data, Ticket $ticket, SaleTicket $passSaleTicket, DoorMoment $at): void
    {
        $usages = $passSaleTicket->pass_usages ?? [];

        $data->pass_name = $ticket->type;
        $data->pass_usage_type = $ticket->pass_usage_type;
        $data->pass_max_uses = $ticket->pass_max_uses ?: null;
        $data->pass_usage_count = count($usages);
        // How many people this pass admits per event (1 = holder only). Surfaced
        // so the scanner can show "Admitted 1 of 2" and prompt to scan the guest.
        $data->admits_per_event = $ticket->admitsPerEvent();
        if ($passSaleTicket->pass_expires_at) {
            $data->valid_until = $passSaleTicket->pass_expires_at->copy()->setTimezone($at->tz)->format('M j, Y');
        }
    }

    /**
     * The pass is not good here and now: another event's, past its date, or the event is not on
     * at this moment. Returns the answer, or null to go on.
     */
    private function notNow(\stdClass $data, Ticket $ticket, SaleTicket $passSaleTicket, ?Role $schedule, DoorMoment $at): ?\stdClass
    {
        // Does this pass cover the event being scanned?
        if (! $ticket->covers($at->event, $schedule)) {
            $data->pass_status = 'not_covered';

            return $data;
        }

        // Has the pass expired? (both are Carbon instants - compare directly)
        if ($passSaleTicket->pass_expires_at
            && $at->now->greaterThan($passSaleTicket->pass_expires_at)) {
            $data->pass_status = 'expired';

            return $data;
        }

        // Is the scanning event actually happening today? Resolve the occurrence in the
        // schedule's timezone - $at->today already is, and matchesDate() would otherwise use the
        // scanning operator's, which flips the day for a late-evening one-time event.
        if (! $at->event->starts_at || ! $at->event->matchesDate($at->day->copy(), $at->tz)) {
            $next = $this->nextOccurrenceDate($at->event, $at->today, $at->tz);
            $data->pass_status = 'no_event_today';
            // Show the venue's local time - the operator is standing at the door, and their
            // own profile timezone is irrelevant to when the doors open.
            $data->date = $next ? $at->event->localStartsAt(true, $next, false, $at->tz) : null;
            $data->next_event = $data->date;

            return $data;
        }

        $data->date = $at->event->localStartsAt(true, $at->today, false, $at->tz);

        // Today's occurrence window for the scanning event: the same one an ordinary ticket has.
        $window = (new Occurrences($at->event))->checkInWindow($at->today, $at->tz);

        if ($at->nowUtc->lt($window['opens'])) {
            $data->pass_status = 'too_early';
            $data->check_in_opens = (new Occurrences($at->event))->doorClockLabel($window['opens'], $at->now);

            return $data;
        }

        if ($at->nowUtc->gt($window['end'])) {
            $data->pass_status = 'event_over';

            return $data;
        }

        return null;
    }

    /**
     * The visit, under the pass's row lock: the repeat scan, the limits, the booking it upgrades,
     * or a new walk-up. Returns the answer.
     */
    private function recordVisit(SaleTicket $passSaleTicket, Ticket $ticket, DoorMoment $at, \stdClass $data): \stdClass
    {
        $locked = SaleTicket::lockForUpdate()->find($passSaleTicket->id);
        $usages = $locked->pass_usages ?? [];
        $admitsPerEvent = $ticket->admitsPerEvent();

        // A committed visit is one pass_usages entry per event-day. It may already
        // exist because the holder reserved this occurrence in advance (kind
        // 'booking'); scanning in then upgrades that entry to a redemption rather
        // than consuming a second use. An entry already redeemed today is a
        // genuine repeat scan. Legacy entries (no kind) are treated as redemptions.
        // A 'forfeited' entry is a dead late-cancellation whose seat may have been
        // resold - it never revives; showing up anyway is a brand-new walk-up
        // visit that consumes another use (subject to the limits below).
        $existingIndex = collect($usages)->search(fn ($u) => (int) ($u['event_id'] ?? 0) === (int) $at->event->id
            && ($u['date'] ?? null) === $at->today
            && SaleTicket::usageKind($u) !== 'forfeited');

        if ($existingIndex !== false && ($usages[$existingIndex]['kind'] ?? 'redemption') === 'redemption') {
            return $this->admitAgain($locked, $usages, $existingIndex, $admitsPerEvent, $ticket, $at, $data);
        }

        if ($existingIndex === false) {
            // Brand new walk-up visit: enforce the visit limits, then record it.
            if ($ticket->pass_usage_type === 'total'
                && $ticket->pass_max_uses
                && count($usages) >= $ticket->pass_max_uses) {
                $data->pass_status = 'limit_reached';

                return $data;
            }

            if ($ticket->pass_usage_type === 'per_event'
                && collect($usages)->contains(fn ($u) => (int) ($u['event_id'] ?? 0) === (int) $at->event->id)) {
                $data->pass_status = 'limit_reached';

                return $data;
            }

            $usages[] = [
                'event_id' => (int) $at->event->id,
                'date' => $at->today,
                'at' => $at->nowUtc->timestamp,
                'kind' => 'redemption',
                'admits' => 1,
            ];
        } else {
            // Redeem the seat booked in advance for today (no new use consumed).
            $usages[$existingIndex]['kind'] = 'redemption';
            $usages[$existingIndex]['at'] = $at->nowUtc->timestamp;
            $usages[$existingIndex]['admits'] = max(1, (int) ($usages[$existingIndex]['admits'] ?? 1));
        }

        $locked->pass_usages = $usages;
        $locked->save();

        $data->pass_status = 'valid';
        $data->admits_used = 1;
        $data->pass_usage_count = count($usages);
        if ($ticket->pass_usage_type === 'total' && $ticket->pass_max_uses) {
            $data->pass_remaining = max(0, $ticket->pass_max_uses - count($usages));
        }

        return $data;
    }

    /** Scanned again on a visit already redeemed: one more of the people it admits, or a repeat. */
    private function admitAgain(SaleTicket $locked, array $usages, int $existingIndex, int $admitsPerEvent, Ticket $ticket, DoorMoment $at, \stdClass $data): \stdClass
    {
        // Already redeemed today. A multi-admit pass (e.g. holder + guest)
        // may still have admissions left, in which case this scan admits
        // the next person on the SAME visit - it does not consume another
        // use. Only when every admission is spent is it a repeat scan.
        $admitsUsed = max(1, (int) ($usages[$existingIndex]['admits'] ?? 1));

        // Gate the extra admit on the occurrence still having a free seat. A booking reserves
        // only ONE seat up front (computePassReservedSeats counts max(1, admits)), but admits
        // can climb to admitsPerEvent at the door - so an unchecked bump lets a walk-in guest
        // retroactively oversell a full room.
        //
        // An allocated event needs its own question. occurrenceSeatsRemaining() returns null
        // for one BY DESIGN - its inventory is seat rows in a map, not a counter - and that
        // null used to fall into the "unlimited house, fail open" branch below. It is the
        // first thing that method returns, so the gate was a permanent no-op on the one
        // house type whose capacity is definitionally finite: every remaining admission on
        // a multi-admit pass read green at a sold-out door.
        if ($at->event->hasAllocatedSeating()) {
            $roomForGuest = ! (new EventStock($at->event))->allTicketsSoldOut($at->today);
        } else {
            // null here really does mean an unlimited house, so fail open.
            $seatsRemaining = (new EventStock($at->event))->occurrenceSeatsRemaining($at->today);
            $roomForGuest = $seatsRemaining === null || $seatsRemaining > 0;
        }

        if ($admitsUsed < $admitsPerEvent && $roomForGuest) {
            $usages[$existingIndex]['admits'] = $admitsUsed + 1;
            $locked->pass_usages = $usages;
            $locked->save();

            $data->pass_status = 'valid';
            $data->admits_used = $admitsUsed + 1;
            $data->pass_usage_count = count($usages);
            if ($ticket->pass_usage_type === 'total' && $ticket->pass_max_uses) {
                $data->pass_remaining = max(0, $ticket->pass_max_uses - count($usages));
            }

            return $data;
        }

        $data->pass_status = 'already_today';
        $data->admits_used = $admitsUsed;
        // Distinguish "all admissions spent" from "room is full", so the operator knows why an
        // extra guest was not admitted.
        $data->seats_full = $admitsUsed < $admitsPerEvent && ! $roomForGuest;
        $data->checked_in_at = (new Occurrences($at->event))->doorClockLabel(Carbon::createFromTimestamp($usages[$existingIndex]['at'] ?? $at->nowUtc->timestamp), $at->nowUtc);

        return $data;
    }

    /**
     * Next occurrence date (Y-m-d) on/after $fromDate for $event, scanning
     * forward up to a year. Null if none. Dates resolve in $timezone (the schedule's).
     */
    protected function nextOccurrenceDate(Event $event, string $fromDate, ?string $timezone = null): ?string
    {
        if (! $event->starts_at) {
            return null;
        }

        $date = Carbon::createFromFormat('Y-m-d', $fromDate)->startOfDay();
        for ($i = 0; $i < 366; $i++) {
            if ($event->matchesDate($date->copy(), $timezone)) {
                return $date->format('Y-m-d');
            }
            $date->addDay();
        }

        return null;
    }
}
