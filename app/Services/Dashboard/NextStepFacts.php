<?php

namespace App\Services\Dashboard;

use App\Models\DismissedNextStep;
use App\Models\Role;
use App\Models\User;
use App\Queries\Events\EventConstraints;
use App\Services\Calendars\CalendarArrival;
use App\Services\Events\LinkRights;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the dashboard's suggestions (NextSteps) are decided from, read once for every schedule of
 * the list: what each has upcoming, what it sells or takes sign-ups for, and what the person has
 * already connected or said no to. A list of schedules is keyed by the schedule's id.
 */
final class NextStepFacts
{
    /** Schedules with something upcoming they can sell. */
    public Collection $publicUpcoming;

    /** Those of them with something upcoming that does not take registrations. */
    public Collection $openUpcoming;

    /** Schedules with something upcoming a visitor of their page sees. */
    public Collection $listedUpcoming;

    /** Schedules that have ever had an event. */
    public Collection $anyEvent;

    /** Each schedule's soonest upcoming draft, by its id. */
    public Collection $upcomingDraft;

    /** Schedules with a ticket type. */
    public Collection $withTicketType;

    /** Schedules with a priced one. */
    public Collection $withPaidTicketType;

    /** Schedules with an event that takes registrations. */
    public Collection $withRegistration;

    /** Schedules with a grandfathered event that is still selling. */
    public Collection $grandfatheredSellers;

    /** How many people are waiting for each schedule's tickets. */
    public Collection $interestCounts;

    /** Each paid schedule's night just over, without photos. */
    public Collection $recentWithoutGallery;

    /** Each schedule's next event without questions answered. */
    public FaqStep $faqStep;

    /** The person can take money. */
    public bool $hasGateway;

    /** What they said no to, as "schedule:suggestion". */
    public Collection $dismissed;

    /** They said no to connecting payments, anywhere. */
    public bool $paymentsDismissed;

    /** They said no to any of these suggestions. */
    public bool $nextStepsDismissedBefore;

    /** The schedule whose setup guide was told "No tickets needed". */
    public ?int $declinedTickets;

    /** The schedule whose setup guide was told "not now" about accounts. */
    public ?int $skippedSocial;

    /** The ids of the schedules asked about. */
    private readonly Collection $ids;

    public function __construct(Collection $roles, User $user)
    {
        $this->ids = $roles->pluck('id');

        $this->readUpcoming();
        $this->readSelling();
        $this->readInterest();

        $this->recentWithoutGallery = $this->recentWithoutGallery($roles);
        // 7) The FAQ row, after the social accounts one: one query for every schedule.
        $this->faqStep = new FaqStep($roles);

        $this->readAnswers($user);
    }

    /**
     * Events a schedule is actually RESPONSIBLE for, mirroring Event::scopeManagedThrough()
     * and SendActivationNudges::ownedEvents(). Without it a schedule is offered steps for
     * events it does not own: a decline leaves the pivot in place at is_accepted = false, and
     * a curator that merely lists an event cannot even open the editor's Tickets panel, which
     * follows canViewEventData(). The accepted branch is deliberately not narrowed to
     * creator_role_id - a venue that accepted a talent's event CAN price it.
     */
    private function owned($query)
    {
        return $query
            ->join('roles', 'roles.id', '=', 'event_role.role_id')
            ->where(fn ($q) => $q->whereColumn('event_role.role_id', 'events.creator_role_id')
                ->orWhere(fn ($w) => $w->where('event_role.is_accepted', true)
                    ->where('roles.type', '!=', 'curator')
                    ->tap(fn ($given) => LinkRights::constrain($given))));
    }

    /**
     * Events on the schedule's PAGE, mirroring SendActivationNudges::listedEvents(). The
     * "is the page empty" questions use this instead of $owned: is_accepted is the gate the
     * guest page reads, so a curator's listed events are its page even though it cannot price
     * them. Same predicate as $owned for every other schedule type.
     */
    private function listed($query)
    {
        return $query
            ->where(fn ($q) => $q->whereColumn('event_role.role_id', 'events.creator_role_id')
                ->orWhere('event_role.is_accepted', true));
    }

    /**
     * What each schedule has coming up, public or still a draft, and whether it ever had an event.
     */
    private function readUpcoming(): void
    {
        // One query each rather than per schedule: the dashboard renders on every page load.
        //
        // Recurring-aware: a series' starts_at is its anchor, so a bare starts_at test told a
        // schedule running a weekly show to "add your next date".
        $publicUpcomingBy = fn ($filter) => $filter(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $this->ids)
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_internal', false)
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC'))))
            ->distinct()->pluck('event_role.role_id')->flip();

        // Something upcoming this schedule can sell (branch 1), and something upcoming anyone
        // visiting its page can see (branch 4). Only a curator can have the second without the
        // first, and it was told its page had no upcoming dates while it listed dozens.
        $this->publicUpcoming = $publicUpcomingBy($this->owned(...));
        $this->openUpcoming = $publicUpcomingBy(fn ($query) => $this->owned($query)->where('events.rsvp_enabled', false));
        $this->listedUpcoming = $publicUpcomingBy($this->listed(...));

        $this->anyEvent = $this->listed(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $this->ids))
            ->distinct()->pluck('event_role.role_id')->flip();

        // Each schedule's soonest upcoming draft, keyed to that event. A page whose only upcoming
        // date is a draft is not empty, it is unpublished, so "add your next date" is the wrong
        // ask - the first event someone saves as a draft got exactly that on day one. Internal
        // events are left out: there is nothing to publish, they are meant to stay off the page.
        $this->upcomingDraft = $this->owned(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $this->ids)
            ->where('events.is_draft', true)
            ->where('events.is_internal', false)
            // Not a draft a calendar sync is holding back: "Publish your draft event" would open
            // somebody's meeting with its passcode, or an email thread (CalendarArrival).
            ->when(CalendarArrival::tablesReady(), fn ($q) => $q->whereNotExists(fn ($held) => $held
                ->selectRaw('1')->from('calendar_import_holds')->whereColumn('calendar_import_holds.event_id', 'events.id')))
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC'))))
            ->orderBy('events.starts_at')
            ->get(['event_role.role_id', 'events.id as event_id'])
            ->unique('role_id')
            ->pluck('event_id', 'role_id');
    }

    /**
     * Who has tickets, priced tickets or registrations, and who may go on selling on a plan that cannot.
     */
    private function readSelling(): void
    {
        // is_addon excluded to match Event::tickets(), which the email half goes through: an
        // add-on is not a thing anyone buys on its own, so it is not a ticket type.
        $ticketTypes = fn (bool $paidOnly) => $this->owned(DB::table('tickets')
            ->join('event_role', 'event_role.event_id', '=', 'tickets.event_id')
            ->join('events', 'events.id', '=', 'tickets.event_id')
            ->whereIn('event_role.role_id', $this->ids)
            ->where('tickets.is_deleted', false)
            ->where('tickets.is_addon', false)
            ->when($paidOnly, fn ($q) => $q->where('tickets.price', '>', 0)))
            ->distinct()->pluck('event_role.role_id')->flip();

        $this->withTicketType = $ticketTypes(false);
        $this->withPaidTicketType = $ticketTypes(true);

        // Schedules with an event that takes registrations. Undated, like the ticket types
        // above: "they know how" is about the schedule, not about its next date. This is the
        // rule SendActivationNudges::dueForNoTicketTypeFree() already has, and branch 1 did not:
        // a free schedule that took sign-ups was still told to add free registration.
        $this->withRegistration = $this->owned(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $this->ids)
            ->where('events.rsvp_enabled', true))
            ->distinct()->pluck('event_role.role_id')->flip();

        // Schedules with a grandfathered event (events.tickets_grandfathered_at) that is itself
        // still selling: not cancelled, a date to come, and a priced row. Any old stamp was not
        // enough - a free schedule with one grandfathered 2025 event and a NEW priced event that
        // cannot sell got "connect payments" beside the to-do saying those tickets need Pro.
        $this->grandfatheredSellers = DB::table('events')
            ->whereIn('events.creator_role_id', $this->ids)
            ->whereNotNull('events.tickets_grandfathered_at')
            ->where('events.is_cancelled', false)
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC')))
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('tickets')
                ->whereColumn('tickets.event_id', 'events.id')
                ->where('tickets.is_deleted', false)
                ->where('tickets.is_addon', false)
                ->where('tickets.price', '>', 0))
            ->distinct()->pluck('events.creator_role_id')->flip();
    }

    /**
     * How many people are waiting to buy.
     */
    private function readInterest(): void
    {
        // How many DISTINCT people have asked to be told when each schedule's events go on sale.
        // One query, like the four above: the dashboard renders on every page load.
        //
        // This enriches the copy on branch 1 rather than adding a step type of its own, and that is
        // deliberate. Branch 1 already fires on exactly this population - something upcoming, no way
        // to buy - and then continues, so a new type could never reach them. Saying that real people
        // are waiting is something a generic nudge cannot do; the count is the whole point.
        $this->interestCounts = $this->owned(DB::table('event_interests')
            ->join('event_role', 'event_role.event_id', '=', 'event_interests.event_id')
            ->join('events', 'events.id', '=', 'event_interests.event_id')
            ->whereIn('event_role.role_id', $this->ids)
            ->whereNotNull('event_interests.confirmed_at')
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC'))))
            ->groupBy('event_role.role_id')
            // selectRaw + an alias, NOT pluck(DB::raw(...)): pluck treats its first argument as a
            // column NAME, so the raw expression is looked up as a property on the result row and
            // throws "Undefined property: stdClass::$email".
            ->selectRaw('event_role.role_id as role_id, COUNT(DISTINCT event_interests.email) as waiting')
            ->pluck('waiting', 'role_id');
    }

    /**
     * What the person has connected, and what they have said no to.
     */
    private function readAnswers(User $user): void
    {
        // The canonical check, and what the event form keys the same nudge off. Testing the
        // credential columns by hand missed users.payment_url and read stripe_account_id, which
        // is written when Connect onboarding STARTS rather than when it completes.
        $this->hasGateway = ! empty(payment_gateways()->connectedFor($user));

        // One query, like the four above: the dashboard renders on every page load. Keyed per
        // (schedule, step) rather than per user, so a schedule created after a dismissal still
        // gets its own suggestion, and a flat set so the branch checks below are plain isset().
        //
        // The or-clause is the exception: a payments dismissal is account-wide (see
        // DismissedNextStep::ACCOUNT_WIDE_STEP_TYPES), so it has to be found even when it was
        // taken on a schedule outside $ids - one since deleted, or simply a different one.
        $dismissedRows = DB::table('dismissed_next_steps')
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereIn('role_id', $this->ids)
                ->orWhereIn('step_type', DismissedNextStep::ACCOUNT_WIDE_STEP_TYPES))
            ->get(['role_id', 'step_type']);

        $this->dismissed = $dismissedRows->map(fn ($row) => $row->role_id.':'.$row->step_type)->flip();
        $this->paymentsDismissed = $dismissedRows->contains(fn ($row) => $row->step_type === 'next_step_payments');

        // Read by the dashboard's card (SetupGuide::suggestions()): somebody who has turned a
        // suggestion down before and is being suggested to again is offered the off switch
        // outright. Only this panel's own step types: the network prompt's dismissals share the
        // table and are a different question.
        $this->nextStepsDismissedBefore = $dismissedRows
            ->contains(fn ($row) => in_array($row->step_type, DismissedNextStep::STEP_TYPES, true));

        $this->declinedTickets = SetupGuide::declinedTicketsFor($user);
        $this->skippedSocial = SetupGuide::skippedSocialFor($user);
    }

    /**
     * Each paid schedule's most recent event that ended in the last two weeks without a photo
     * gallery: the moment an organizer has photos to share. One query. Only events the schedule
     * created, since the owning schedule is the one whose plan the gallery follows, and only
     * public one-off dates - a recurring series' gallery is not about one night.
     */
    private function recentWithoutGallery(Collection $roles): Collection
    {
        $proIds = $roles->filter(fn (Role $role) => $role->isPro())->pluck('id');

        return $proIds->isEmpty() ? collect() : DB::table('events')
            ->whereIn('events.creator_role_id', $proIds)
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_internal', false)
            ->whereNull('events.days_of_week')
            ->whereBetween('events.starts_at', [now()->subDays(14), now()->subHours(6)])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('gallery_images')
                ->whereColumn('gallery_images.event_id', 'events.id')
                ->whereNull('gallery_images.draft_token'))
            ->orderByDesc('events.starts_at')
            ->get(['events.creator_role_id', 'events.id', 'events.name'])
            ->unique('creator_role_id')
            ->keyBy('creator_role_id');
    }
}
