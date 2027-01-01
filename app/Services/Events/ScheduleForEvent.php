<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * Which of an event's schedules answers for it: the one whose mail settings send its mail, a
 * venue first and never a curator that only lists it (getRoleWithEmailSettings()), and the one a
 * visitor is shown it under, a claimed schedule first (getViewableRole()). Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B).
 * The model keeps a one-line delegate for getRoleWithEmailSettings(), which some twenty files call;
 * getViewableRole()'s callers build this class with the event (`new ScheduleForEvent($event)`).
 */
final class ScheduleForEvent
{
    public function __construct(private Event $event) {}

    /**
     * The schedule the event's mail goes through, and whose people are told about its buyers: of those
     * that answer for it (answering()), the venue when it has mail settings of its own, else the
     * event's own schedule, else any with settings; and the venue, or the event's own, when none has.
     *
     * Transactional mail (ticket confirmations) then goes out through the platform mailer, and the
     * strict gates (sale notifications, gift cards) still refuse on their own.
     */
    public function getRoleWithEmailSettings(): ?Role
    {
        $answering = $this->answering();
        $venue = $this->event->venueAmong($answering);

        if ($venue?->hasEmailSettings()) {
            return $venue;
        }

        return $answering->first(fn (Role $role) => $role->hasEmailSettings()) ?? $venue ?? $answering->first();
    }

    /**
     * The schedule that speaks to a buyer about the page they bought on (a request for feedback):
     * the one that sold the ticket, where it answers for the event, else the event's own. A ticket
     * is sold on a curator's page as well, and the curator is not told who bought it.
     */
    public function thatSold(?string $subdomain): ?Role
    {
        $answering = $this->answering()->reject(fn (Role $role) => $role->is_deleted);

        return $answering->firstWhere('subdomain', $subdomain) ?? $answering->first();
    }

    /**
     * The event's own schedule, a curator's included when the event is its own. An event older than
     * events.creator_role_id has the one EventRights reads for it, or none.
     */
    public function own(): ?Role
    {
        $id = EventRights::owningScheduleId($this->event);

        return $id === null ? null : ($this->event->roles->firstWhere('id', $id)
            ?? ($this->event->creator_role_id ? $this->event->creatorRole : null));
    }

    /**
     * The schedules that answer for the event, its own first: then the venue and the performers that
     * accepted it and whose link gives rights over it (LinkRights). That is who may read its buyers
     * (EventRights::canViewEventData()), since a mail server and a notice both say who bought: never
     * a curator that lists it, and not one that was asked and has not answered.
     *
     * An event taken off every schedule has none. One with no schedule of its own and nobody to answer
     * keeps the first name it was put on that nobody runs: its buyers' tickets need a sender, and
     * there is no one there to be told.
     *
     * @return Collection<int, Role>
     */
    private function answering(): Collection
    {
        $this->event->loadMissing('roles');
        if ($this->event->roles->isEmpty()) {
            return collect();
        }

        $own = $this->own();
        $others = $this->event->roles->filter(fn (Role $role) => ! $role->isCurator() && ! ($own && (int) $role->id === (int) $own->id));
        $accepted = $others->filter(fn (Role $role) => (bool) $role->pivot?->is_accepted);
        LinkRights::load([$this->event], $accepted->pluck('id')->all());

        $answering = collect([$own])->filter()
            ->concat($accepted->filter(fn (Role $role) => LinkRights::given($role, $this->event)))->values();

        return $answering->isNotEmpty() ? $answering
            : $others->filter(fn (Role $role) => ! LinkRights::isRun((int) $role->id))->take(1)->values();
    }

    /**
     * Get a role that can be used to view this event publicly.
     * Priority: first claimed role, then creatorRole if claimed, then any role.
     */
    public function getViewableRole()
    {
        // First, try to find a claimed role
        $claimed = $this->event->roles->first(fn ($role) => $role->isClaimed());
        if ($claimed) {
            return $claimed;
        }

        // Fall back to creatorRole (which should be claimed if it's a curator)
        if ($this->event->creatorRole && $this->event->creatorRole->isClaimed()) {
            return $this->event->creatorRole;
        }

        // Last resort: return first role even if unclaimed
        return $this->event->roles->first();
    }
}
