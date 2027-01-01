<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person may do to an event (CLAUDE.md "Listing an event is not running it" and "A place on a
 * team gives what its level says"): edit it (canEditEvent(): the venue and the performers too, never a
 * curator that only lists it or a schedule that said no), run it (runsEvent(): the maker while they
 * still run its schedule, and that schedule's owners and admins; deleting, cancelling and restoring
 * ask this), scan its tickets (canScanEvent(): viewers too), read its money (canViewEventData()) and
 * read its page traffic (canViewEventTraffic(), which a listing curator may). Built with the person.
 * Moved verbatim from App\Models\User (REFACTOR_PLAN.md P-B); the team plan check
 * (User::planAllowsTeamAccess()) stays on the model, which the memoised schedule lists share.
 */
final class EventRights
{
    public function __construct(private User $user) {}

    public function canEditEvent($event)
    {
        $owning = self::owningScheduleId($event);

        if ($this->madeAndStillRuns($event, $owning)) {
            return true;
        }

        // Check if user has owner or admin role level for any role associated with this event
        // (not just any member - followers should not be able to edit)
        foreach ($event->roles as $role) {
            // Listing an event is not running it. Any curator can put a public event on its own
            // list (EventListingController::curate(), or by naming a schedule as a source), so a
            // curator's link carries rights over the event only where the curator is the event's
            // own schedule.
            if ($role->isCurator() && (int) $role->id !== $owning) {
                continue;
            }

            // A schedule that said no to the event has no say over it.
            if ((int) $role->id !== $owning && self::declined($role)) {
                continue;
            }

            $pivot = $this->user->roles()
                ->where('roles.id', $role->id)
                ->wherePivotIn('level', ['owner', 'admin'])
                ->first();

            if ($pivot && $this->user->planAllowsTeamAccess($this->withPlan($role)) && $this->linkGivesRights($role, $event, $owning)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whose event it is: whoever made it, or an owner or admin of the schedule that owns it.
     *
     * Narrower than canEditEvent(), which reaches the venue and the performers an event is on.
     * Deleting an event, cancelling it (which can mail every buyer) and restoring it are for the
     * event's own people; a schedule the event is merely on can take it off its own list.
     */
    public function runsEvent($event): bool
    {
        $owning = self::owningScheduleId($event);

        if ($this->madeAndStillRuns($event, $owning)) {
            return true;
        }

        return $owning !== null && $this->runsSchedule($owning);
    }

    /**
     * Whether the schedule turned the event down. The link stays, at is_accepted = false, and
     * EventRole does not cast that column: it comes back as 0, never as false, and null is
     * "not answered yet", which is not a refusal.
     */
    private static function declined($role): bool
    {
        $answer = $role->pivot->is_accepted ?? null;

        return $answer !== null && ! $answer;
    }

    /**
     * "I made it" counts while the person is still one of the people who run the event's
     * schedule. It used to count for good: somebody removed from a team went on editing the
     * events they had made there, cancelling them with a note mailed to buyers, refunding sales
     * and reading who bought. An event with no schedule of its own stays its maker's.
     */
    private function madeAndStillRuns($event, ?int $owning): bool
    {
        if ($this->user->id != $event->user_id) {
            return false;
        }

        return $owning === null || $this->runsSchedule($owning);
    }

    /**
     * The schedule, with its subscriptions loaded where User::planAllowsTeamAccess() is about to
     * read them: on hosted, for somebody else's schedule (isEnterprise() reads them first thing).
     * The query it would have made lazily, asked as a load, so a loop over an event's schedules
     * is not an N+1 to QueryGuard; nothing is read that the question does not read.
     */
    private function withPlan(Role $role): Role
    {
        if (config('app.hosted') && (int) $role->user_id !== (int) $this->user->id) {
            $role->loadMissing('subscriptions');
        }

        return $role;
    }

    /** An owner or admin of the schedule, on a plan that lets a team member act there. */
    private function runsSchedule(int $roleId): bool
    {
        $role = $this->user->roles()
            ->where('roles.id', $roleId)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();

        return $role !== null && $this->user->planAllowsTeamAccess($role);
    }

    /**
     * The schedule an event belongs to. An event from before events.creator_role_id has none on
     * record, and the schedule it was first put on stands in for it, where somebody ran that
     * schedule then: a name nobody answered to owned nothing, and the event is its maker's.
     */
    public static function owningScheduleId($event): ?int
    {
        if ($event->creator_role_id) {
            return (int) $event->creator_role_id;
        }

        $first = DB::table('event_role')->where('event_id', $event->id)->orderBy('id')
            ->first(LinkRights::ready() ? ['role_id', 'gives_rights'] : ['role_id']);

        if (! $first || (LinkRights::ready() && (int) $first->gives_rights !== LinkRights::RUN_THEN)) {
            return null;
        }

        return (int) $first->role_id;
    }

    /**
     * Whether a schedule on the event is one whose people have a say over it: the event's own, or
     * one whose link gives rights. An event put on a schedule while nobody ran it is on that
     * schedule's page, and gives whoever runs it since nothing else (LinkRights).
     */
    private function linkGivesRights(Role $role, $event, ?int $owning): bool
    {
        return (int) $role->id === $owning || LinkRights::given($role, $event);
    }

    /**
     * The schedule an API update of the event is saved through, or null when the person runs none
     * of those it is on. $through is the one they named, if they named one.
     */
    public function scheduleToSaveThrough(Event $event, ?Role $through): ?Role
    {
        // The schedule the save runs through: the one the caller named, when the event is on it
        // (store() has already checked the caller runs it), else the first of the event's
        // schedules the caller runs under the rule canEditEvent() asks: owner or admin on a plan
        // that lets a team member act there (manageableRoles()), and never a curator that merely
        // lists the event or a schedule that turned it down. A bare owner/admin row used to pick
        // a schedule the plan had closed to the caller, or a curator's list, to save through.
        $currentRole = $through ? $event->roles->firstWhere('id', $through->id) : null;

        if (! $currentRole) {
            $runs = $this->user->manageableRoles()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $owning = (int) self::owningScheduleId($event);

            foreach ($event->roles as $role) {
                if (! in_array((int) $role->id, $runs, true)) {
                    continue;
                }

                if ((int) $role->id !== $owning && ($role->isCurator() || self::declined($role))) {
                    continue;
                }

                if (! $this->linkGivesRights($role, $event, $owning)) {
                    continue;
                }

                $currentRole = $role;
                break;
            }
        }

        return $currentRole;
    }

    public function canScanEvent($event)
    {
        if ($this->canEditEvent($event)) {
            return true;
        }

        $owning = self::owningScheduleId($event);

        // Viewers can also scan tickets, on the schedules whose admins edit the event: never a
        // curator that only lists it, nor a schedule that said no to it (scanning shows a buyer's
        // name and admits the ticket).
        foreach ($event->roles as $role) {
            if ($role->isCurator() && (int) $role->id !== $owning) {
                continue;
            }

            if ((int) $role->id !== $owning && self::declined($role)) {
                continue;
            }

            $pivot = $this->user->roles()
                ->where('roles.id', $role->id)
                ->wherePivot('level', 'viewer')
                ->first();

            if ($pivot && $this->user->planAllowsTeamAccess($this->withPlan($role)) && $this->linkGivesRights($role, $event, $owning)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Events whose PRIVATE data (revenue, sales, buyers, check-ins) this user may read.
     *
     * Owner/admin on any schedule attached to the event grants access, EXCEPT a curator schedule
     * that did not create the event: curators that only list/promote an event don't own the
     * creator's private data. Read by BoxOfficeController, CheckInController, Api\ApiSaleController,
     * SaleAdminController, SaleImportController and the analytics revenue/check-ins tabs, so do not widen it.
     */
    public function canViewEventData(Event $event): bool
    {
        return $this->hasEventRoleAccess($event, skipUnownedCurators: true);
    }

    /**
     * Events whose PAGE TRAFFIC this user may read: the same rule minus the curator exception.
     *
     * A curator that lists an event serves the page view itself, and PageView::recordView() writes
     * analytics_events_daily keyed on event_id alone with no schedule dimension, so a schedule that
     * shows an event has a real claim on the view count. AnalyticsService::getTopEvents() already
     * puts that count on the curator's own analytics page.
     *
     * Strictly WIDER than canViewEventData(), never narrower, which is why the two share a body:
     * the analytics web tab may authorize on this, and nothing that reads money may.
     */
    public function canViewEventTraffic(Event $event): bool
    {
        return $this->hasEventRoleAccess($event, skipUnownedCurators: false);
    }

    private function hasEventRoleAccess(Event $event, bool $skipUnownedCurators): bool
    {
        if ($this->madeAndStillRuns($event, self::owningScheduleId($event))) {
            return true;
        }

        // planAllowsTeamAccess() asks each schedule's plan, which only hosted reads from billing.
        if (config('app.hosted')) {
            $event->roles->loadMissing('subscriptions');
        }

        foreach ($event->roles as $role) {
            if ($event->creator_role_id != $role->id) {
                // Private data: a curator that only lists an event never owns the creator's money.
                if ($role->isCurator() && $skipUnownedCurators) {
                    continue;
                }

                // Somebody else's event counts only once this schedule ACCEPTED it. A decline
                // leaves the row at false rather than detaching, and an invitation waits at null:
                // until 2026-11 only the decline was turned away here, so a venue or talent that
                // had merely been invited could read the buyers and mark paid, cancel or delete
                // another organizer's sales (GHSA-4pvq-gfvr-g847). Event::scopeManagedBy(), which
                // lists the Sales page, has always asked for the accept. For a curator's traffic it
                // is the same rule: acceptance is what put the event on the curator's page and made
                // the view its own (syncCuratorSources() attaches at null without anyone agreeing).
                // An appointment booking waiting for approval sits at null on the schedule's OWN
                // event, which the condition above exempts. Loose truthiness on purpose: EventRole
                // casts is_auto_sourced but NOT is_accepted, so the pivot hands back 1/0/null.
                if (! $role->pivot->is_accepted) {
                    continue;
                }
            }

            $pivot = $this->user->roles()
                ->where('roles.id', $role->id)
                ->wherePivotIn('level', ['owner', 'admin'])
                ->first();

            // A curator gets here for its traffic alone: the view was served on its own page.
            if ($pivot && $this->user->planAllowsTeamAccess($role)
                && ($role->isCurator() || $this->linkGivesRights($role, $event, (int) $event->creator_role_id))) {
                return true;
            }
        }

        return false;
    }
}
