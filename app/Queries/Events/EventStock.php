<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\SaleTicket;
use App\Models\SeatingPlan;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Services\Seating\SeatingMapService;

/**
 * What an event has left to sell at an occurrence: seats against one shared pool (regular sales
 * and pass advance-bookings both draw on it), an allocated seat map's bands, the RSVP count, and
 * whether everything is gone. Reads only; the per-request memos stay on the event, so a second call
 * on the same instance reads no more than it did. Moved verbatim from App\Models\Event
 * (REFACTOR_PLAN.md P-B); its callers build it with the event (`new EventStock($event)`), and the
 * model keeps no delegate for it.
 */
final class EventStock
{
    public function __construct(private Event $event) {}

    /**
     * This occurrence's seat map, memoized for the request.
     *
     * Ticket::toData() asks per ticket, so an event with six bands would otherwise re-query the
     * map six times per page. Mirrors the passReservedSeatsCache pattern below.
     */
    public function seatingMapFor(?string $date)
    {
        if (! $this->event->hasAllocatedSeating()) {
            return null;
        }

        $key = (string) $date;
        if (! array_key_exists($key, $this->event->seatingMapCache)) {
            $this->event->seatingMapCache[$key] = app(SeatingMapService::class)->mapFor($this->event, $date);
        }

        return $this->event->seatingMapCache[$key];
    }

    /**
     * The plan's bands that actually hold seats.
     *
     * A STANDING section has a band and a ticket like any other - so the map can label and price
     * it - but no seat rows, so its ticket must keep the ordinary quantity path. Without this a
     * standing ticket would be treated as seat-allocated and report zero seats available, i.e.
     * permanently sold out. One query per event, memoized, because toData() asks per ticket.
     *
     * @return string[]
     */
    public function seatedBands(?string $date = null): array
    {
        // Answer from the SNAPSHOT when this occurrence has one. The snapshot is deliberately
        // frozen against later template edits, so reading the template here made a ticket stop
        // being "allocated" the moment somebody renamed a band on the plan - which silently
        // skipped the checkout balance check and sold seats that were never claimed.
        if ($date !== null && ($map = $this->seatingMapFor($date))) {
            $key = 'map:'.$map->id;

            if (! array_key_exists($key, $this->event->seatedBandsByMap)) {
                $this->event->seatedBandsByMap[$key] = SeatingSection::where('event_seating_map_id', $map->id)
                    ->where('is_deleted', false)
                    ->where('kind', '!=', 'standing')
                    ->whereNotNull('band')
                    ->whereHas('seats')
                    ->pluck('band')->unique()->values()->all();
            }

            return $this->event->seatedBandsByMap[$key];
        }

        if ($this->event->seatedBandsCache === null) {
            $plan = $this->event->seating_plan_id
                ? SeatingPlan::with('sections')->find($this->event->seating_plan_id)
                : null;

            // whereHas('seats') matters: a section drawn but not yet given rows would otherwise
            // make its ticket "allocated" while the map holds nothing, and the picker would offer
            // the per-order cap for a band with no seats at all.
            $this->event->seatedBandsCache = $plan
                ? SeatingSection::where('seating_plan_id', $plan->id)
                    ->where('is_deleted', false)
                    ->where('kind', '!=', 'standing')
                    ->whereNotNull('band')
                    ->whereHas('seats')
                    ->pluck('band')->unique()->values()->all()
                : [];
        }

        return $this->event->seatedBandsCache;
    }

    /** The attached plan, loaded at most once per request. */
    public function seatingPlanModel()
    {
        if ($this->event->seatingPlanCache === false) {
            $this->event->seatingPlanCache = $this->event->seating_plan_id
                ? SeatingPlan::where('is_deleted', false)->find($this->event->seating_plan_id)
                : null;
        }

        return $this->event->seatingPlanCache;
    }

    /** Seats still sellable for one allocated ticket at this occurrence. */
    public function allocatedSeatsRemaining(?string $date, Ticket $ticket): ?int
    {
        $map = $this->seatingMapFor($date);

        // Not snapshotted yet, so nobody can have bought a seat and the template's own count is
        // exact. Read it from the PLAN rather than from tickets.quantity: SaveEvent skips the
        // derivation when it computes to zero, so a band removed from the plan keeps whatever
        // quantity was posted and this would report seats that do not exist.
        if (! $map) {
            $plan = $this->seatingPlanModel();

            return $plan ? $plan->seatCountForBand($ticket->seating_band) : 0;
        }

        return app(SeatingMapService::class)->availableSeatCount($map, $ticket->id);
    }

    /**
     * Events whose private data (sales, revenue, check-ins) this user may read.
     *
     * A deliberate SUBSET of User::canViewEventData(), never a mirror of it. That is the whole
     * invariant: a row that is listed is always actionable, and a row this misses is only ever
     * one the check would have allowed anyway. Equality is what produced both of the bugs below.
     *
     * Two tightenings on top of the check's own rule, both load-bearing:
     *
     * 1. A pivot row is REQUIRED. canViewEventData() walks $event->roles, so granting on the
     *    events.creator_role_id column alone would list rows whose every action button 403s.
     *    roles()->sync() in SaveEvent detaches pivot rows while creator_role_id is write-once,
     *    so that state is real - CheckData::checkEventCreatorRoles() exists to find it.
     *
     * 2. Someone ELSE's event needs an ACCEPTED pivot. A decline does not detach: both
     *    EventListingController::decline() and ::uncurate() leave the row at is_accepted = false, so
     *    without this a venue that turned an event down keeps its buyer names, emails and revenue
     *    on the Sales page. Your OWN schedule's event (er.role_id = creator_role_id) is exempt,
     *    because an appointment booking sits at is_accepted null while it awaits approval and
     *    false once cancelled, and paid bookings are meant to appear on the Sales page.
     *
     *    canViewEventData() asks the same of somebody else's event since 2026-11
     *    (GHSA-4pvq-gfvr-g847): a declined OR still-pending schedule no longer reads the buyers
     *    through BoxOfficeController::resolve(), CheckInController::stats() or
     *    Api/ApiSaleController::show(). canEditEvent() is left open while a pivot is pending,
     *    because the Requests tab's Edit button relies on it.
     *
     * Curators are the third rule, inherited from the check: a curator that only LISTS an event
     * does not own the creator's private data, so it qualifies only for what it created.
     */
    /**
     * Has this event ever taken money, in any state that still counts as history?
     *
     * `paid` and `amount_mismatch` are live money; `refunded` is money that was taken and given
     * back, which reporting still denominates. `unpaid`, `cancelled` and `expired` never moved
     * anything, so they leave the event free to be re-denominated.
     *
     * Used to freeze events.ticket_currency_code once it means something. That column is the ONLY
     * record of what a sale was charged in - `sales` carries no currency of its own - so an edit
     * after the fact silently re-denominates every past row and misscales any later refund.
     */
    public function hasSettledMoney(): bool
    {
        return $this->event->sales()
            ->whereIn('status', ['paid', 'amount_mismatch', 'refunded'])
            ->where('is_deleted', false)
            ->exists();
    }

    /**
     * Whether a day has nothing left, by the ticket rows' own sold counts: no query, so it can
     * be asked of several days on one page. It does not see a seat held by a pass or a seat
     * map (those answer false), which is the event page's own, costlier, question.
     */
    public function rowsSoldOutOn(string $date): bool
    {
        $capacity = $this->event->tickets_enabled ? $this->seatCapacity() : null;

        return $capacity !== null && $capacity > 0
            && $capacity - $this->seatTickets()->sum(fn ($ticket) => $ticket->soldCountFor($date)) <= 0;
    }

    public function rsvpSoldCount($date)
    {
        $sold = $this->event->rsvp_sold ? json_decode($this->event->rsvp_sold, true) : [];

        return $sold[$date] ?? 0;
    }

    public function rsvpRemaining($date)
    {
        if (! $this->event->rsvp_limit) {
            return null;
        }

        return max(0, $this->event->rsvp_limit - $this->rsvpSoldCount($date));
    }

    public function isRsvpFull($date)
    {
        if (! $this->event->rsvp_limit) {
            return false;
        }

        return $this->rsvpSoldCount($date) >= $this->event->rsvp_limit;
    }

    public function allTicketsSoldOut($date)
    {
        // Allocated events need their own answer. occurrenceSeatsRemaining() returns null for
        // them on purpose (each band owns its seats, so there is no single house number), and null
        // reads as "unlimited, never sold out" - which would leave a completely full house showing
        // as available, and would keep guests off the waitlist forever, since WaitlistController
        // only opens it once this returns true.
        if ($this->event->hasAllocatedSeating()) {
            return $this->allocatedSoldOut($date);
        }

        // Sold out when the shared per-occurrence house (after both regular sales and
        // pass advance-bookings) has no seats left. Null = unlimited => never sold out.
        // Equivalent to the old per-ticket "every sold out" check when nothing is
        // reserved, and correctly accounts for pass reservations when they exist.
        $remaining = $this->occurrenceSeatsRemaining($date);

        return $remaining !== null && $remaining <= 0;
    }

    /**
     * Every sellable ticket on an allocated event is exhausted.
     *
     * Allocated bands are measured against the seat map; standing and general-admission tickets on
     * the same event keep the quantity path they have always used, so both have to agree before the
     * event counts as full.
     */
    protected function allocatedSoldOut(?string $date): bool
    {
        $tickets = $this->seatTickets();

        if ($tickets->isEmpty()) {
            return false;
        }

        foreach ($tickets as $ticket) {
            // Share this instance so isAllocated() and the map lookup memoize once, not per ticket.
            $ticket->setRelation('event', $this->event);

            if ($ticket->isAllocated($date)) {
                if ((int) $this->allocatedSeatsRemaining($date, $ticket) > 0) {
                    return false;
                }

                continue;
            }

            // Unlimited quantity is never sold out.
            if ($ticket->quantity <= 0) {
                return false;
            }

            if (($ticket->quantity - $ticket->soldCountFor($date)) > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Seat-defining tickets: sellable regular tickets only. tickets() already
     * excludes add-ons; this also excludes passes, which do not define a
     * per-occurrence seat capacity - they draw from it via advance booking.
     */
    public function seatTickets()
    {
        return $this->event->tickets->reject(fn ($ticket) => $ticket->is_pass)->values();
    }

    /**
     * Whether every seat ticket draws on one shared pool of the same size - the
     * precondition for combined mode meaning anything.
     *
     * EVERY seat ticket must carry the same positive quantity. This used to ignore the
     * unlimited ones, so an event with [unlimited, 40] counted as "combined" and nothing
     * downstream agreed what that meant: occurrenceSeatsRemaining() reported no ceiling
     * (so the guest picker was unbounded), while TicketCheckoutController capped the whole order
     * at 40 and counted the unlimited ticket's sales against that 40 - once it had sold
     * 40, the limited ticket was rejected forever. Matching the admin form's own
     * hasSameTicketQuantities (event/edit.blade.php), which has always been this strict,
     * makes such an event plainly individual instead.
     */
    public function hasSameTicketQuantities()
    {
        // Combined mode is meaningless on an allocated event, and actively harmful: quantities are
        // DERIVED from the plan, so two equal-sized sections make this true by accident, and the
        // checkout guard then caps the whole house at one band's size. A 100+100 house stopped
        // selling at 100 while a hundred seats sat empty and the picker went on offering them.
        if ($this->event->hasAllocatedSeating()) {
            return false;
        }

        $tickets = $this->seatTickets();
        if ($tickets->count() <= 1) {
            return false;
        }

        $quantities = $tickets->pluck('quantity')->map(fn ($qty) => (int) $qty)->unique();

        return $quantities->count() === 1 && $quantities->first() > 0;
    }

    public function getSameTicketQuantity()
    {
        if (! $this->hasSameTicketQuantities()) {
            return null;
        }

        // The one distinct positive quantity hasSameTicketQuantities() just validated.
        // Belt and braces now that the predicate is strict: first()->quantity would be
        // fine, but this cannot return the null of an unlimited ticket even if the
        // predicate is ever loosened again, and a null here reaches the checkout guards
        // as a capacity of zero.
        return $this->seatTickets()->pluck('quantity')->first(fn ($qty) => $qty > 0);
    }

    public function getTotalTicketQuantity()
    {
        // For combined mode, the total should be the same as the individual quantity
        if ($this->event->total_tickets_mode === 'combined' && $this->hasSameTicketQuantities()) {
            return $this->getSameTicketQuantity();
        }

        return $this->seatTickets()->sum('quantity');
    }

    /**
     * Single source of truth for how many seats remain at a given occurrence after
     * BOTH regular sales and pass advance-bookings, against one shared per-occurrence
     * house capacity. Null = unlimited (no defined ceiling). Used by the booking side
     * (PassBookingService::seatsLeft) and every regular-sale availability check, so the
     * two can never disagree and oversell. Safe for non-pass events: reserved is 0 and
     * the house equals the sum of per-ticket limits, so this never binds tighter than
     * the existing per-ticket checks.
     */
    public function occurrenceSeatsRemaining(?string $date): ?int
    {
        if (! $date) {
            return null;
        }

        // Allocated seating has no shared house: every band owns its own seats, and a standing
        // section keeps the ordinary quantity path. Bounding the order by one pooled number would
        // be wrong in both directions - it would cap a 400-seat stalls order at the smallest band,
        // and it would let a band oversell as long as the total still fit. The real bound is
        // per-ticket, via allocatedSeatsRemaining(), enforced seat by seat at checkout.
        if ($this->event->hasAllocatedSeating()) {
            return null;
        }

        $capacity = $this->seatCapacity();

        if ($capacity === null) {
            return null;
        }

        $regularSold = $this->seatTickets()->sum(fn ($t) => $t->soldCountFor($date));

        return max(0, $capacity - $regularSold - $this->passReservedSeats($date));
    }

    /**
     * How many seats one occurrence holds, or null when there is no ceiling: no seat tickets, any
     * seat ticket that is unlimited, or allocated seating (each band owns its own seats).
     */
    public function seatCapacity(): ?int
    {
        if ($this->event->hasAllocatedSeating()) {
            return null;
        }

        $seatTickets = $this->seatTickets();

        // No seat tickets, or any unlimited seat ticket => no defined ceiling.
        if ($seatTickets->isEmpty() || $seatTickets->contains(fn ($t) => $t->quantity <= 0)) {
            return null;
        }

        return ($this->event->total_tickets_mode === 'combined' && $this->hasSameTicketQuantities())
            ? (int) $this->getSameTicketQuantity()
            : (int) $seatTickets->sum('quantity');
    }

    /**
     * Seats remaining for the occurrence the ticket form is selling. Resolves a
     * missing date the same way LegStock::assertLegTicketsAvailable() does,
     * so the form and the guard it will be checked against can never disagree - a
     * one-time event page reaches the form with no date, and occurrenceSeatsRemaining()
     * would then report "unlimited" and drop the shared-pool bound. Null = unlimited.
     */
    public function seatsRemainingForSale(?string $date): ?int
    {
        return $this->occurrenceSeatsRemaining($date ?: $this->event->saleEventDateFromStartsAt());
    }

    /**
     * Seats reserved by pass advance-bookings for this event's given occurrence
     * date. Counts committed pass_usages entries naming this event+date across
     * active (paid) pass sale-tickets in this event's schedule. Reservations live
     * only in pass_usages (the source of truth), so a refunded/cancelled/expired
     * pass drops out of "paid" and releases its seats automatically. Memoized per
     * date for the request; can be optimized with a materialized counter later.
     */
    public function passReservedSeats(string $date): int
    {
        if (! array_key_exists($date, $this->event->passReservedSeatsCache)) {
            $this->event->passReservedSeatsCache[$date] = $this->computePassReservedSeats($date);
        }

        return $this->event->passReservedSeatsCache[$date];
    }

    protected function computePassReservedSeats(string $date): int
    {
        // A pass is sold on its own home event, which may live on a DIFFERENT schedule than
        // this one - a curator's pass covering a venue event cross-listed on the curator's
        // schedule. Ticket::covers() resolves coverage within the pass's home schedule, and
        // that schedule must therefore list this event, so every schedule listing this event
        // bounds the search exactly. Scoping to creatorRole alone hides those reservations
        // and lets occurrenceSeatsRemaining() resell a seat that is already held.
        $schedules = $this->event->roles;
        if ($this->event->creatorRole && ! $schedules->contains('id', $this->event->creatorRole->id)) {
            $schedules = $schedules->concat([$this->event->creatorRole]);
        }

        $scheduleIds = $schedules->pluck('id')->filter()->unique();
        if ($scheduleIds->isEmpty()) {
            return 0;
        }

        // An event belongs to a schedule either through the event_role pivot or through
        // creator_role_id, and a pass's home event may be linked by only one of them. Cover both.
        //
        // Do NOT filter the schedules by Role::hasPass() first - that helper only looks through
        // the pivot, so it drops a schedule whose pass lives on an event linked to it solely by
        // creator_role_id, and the reservation goes uncounted.
        //
        // Kept as a subquery rather than a plucked id list: a large curator schedule can list
        // tens of thousands of events, and binding one placeholder each would be slow and can
        // exceed MySQL's prepared-statement placeholder limit. A fresh builder per call, since
        // whereIn() consumes it.
        $scheduleEventIds = fn () => Event::query()
            ->select('id')
            ->where(fn ($query) => $query
                ->whereIn('creator_role_id', $scheduleIds)
                ->orWhereHas('roles', fn ($q) => $q->whereIn('roles.id', $scheduleIds)));

        // Cheap short-circuit for the overwhelming majority of schedules, which sell no passes.
        $hasPass = Ticket::query()
            ->where('is_pass', true)
            ->whereIn('event_id', $scheduleEventIds())
            ->exists();

        if (! $hasPass) {
            return 0;
        }

        $saleTickets = SaleTicket::query()
            ->whereNotNull('pass_usages')
            ->whereHas('ticket', fn ($q) => $q->where('is_pass', true))
            ->whereHas('sale', fn ($q) => $q->where('status', 'paid')->whereIn('event_id', $scheduleEventIds()))
            ->get(['id', 'pass_usages']);

        $count = 0;
        foreach ($saleTickets as $saleTicket) {
            foreach (($saleTicket->pass_usages ?? []) as $usage) {
                if ((int) ($usage['event_id'] ?? 0) === (int) $this->event->id
                    && ($usage['date'] ?? null) === $date
                    // A forfeited booking keeps the visit consumed but returns
                    // its seat(s) to the pool.
                    && SaleTicket::usageKind($usage) !== 'forfeited') {
                    // A single visit may admit more than one person (holder plus
                    // guests), so each occupies a seat in the shared pool.
                    $count += max(1, (int) ($usage['admits'] ?? 1));
                }
            }
        }

        return $count;
    }
}
