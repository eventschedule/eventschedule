<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;

/**
 * Which of an event's schedules answers for it: the one whose mail settings send its mail, a
 * venue first (getRoleWithEmailSettings()), and the one a visitor is shown it under, a claimed
 * schedule first (getViewableRole()). Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B).
 * The model keeps a one-line delegate for getRoleWithEmailSettings(), which some twenty files call;
 * getViewableRole()'s callers build this class with the event (`new ScheduleForEvent($event)`).
 */
final class ScheduleForEvent
{
    public function __construct(private Event $event) {}

    /**
     * Get a role associated with this event that has email settings configured.
     * Prefers venue, then first role, then any role with settings.
     * Falls back to venue-or-first if none have settings.
     *
     * Never a schedule somebody runs that has no rights over the event (LinkRights): its people
     * are told of sales, feedback and payments, and mail through its server tells them who bought.
     */
    public function getRoleWithEmailSettings(): ?Role
    {
        if (! $this->event->relationLoaded('roles')) {
            $this->event->load('roles');
        }

        LinkRights::load([$this->event], $this->event->roles->where('type', '!=', 'curator')->pluck('id')->all());
        $roles = $this->event->roles->reject(fn (Role $role) => ! $role->isCurator() && LinkRights::withheldFrom($role, $this->event));
        $venue = $this->event->venueAmong($roles);
        $firstRole = $roles->first();

        // Prefer venue if it has email settings
        if ($venue && $venue->hasEmailSettings()) {
            return $venue;
        }

        // Then first role if it has email settings
        if ($firstRole && $firstRole->hasEmailSettings()) {
            return $firstRole;
        }

        // Then any role with email settings
        foreach ($roles as $role) {
            if ($role->hasEmailSettings()) {
                return $role;
            }
        }

        // No schedule on the event has its own email settings. Return the venue or the first schedule
        // anyway: transactional mail (ticket confirmations) then goes out through the platform
        // mailer, and the strict gates (sale notifications, gift cards) still refuse on their own.
        return $venue ?: $firstRole ?: ($this->event->roles->isEmpty() ? null : $this->event->creatorRole);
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
