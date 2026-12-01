<?php

namespace App\View;

use App\Models\Event;
use App\Models\Role;
use App\Services\Schedules\ScheduleAccess;

/**
 * The placeholder page's view-model (RoleGuestController::viewGuestUnclaimed(),
 * role/show-guest-unclaimed): the events a guest could see on a schedule nobody runs yet, and the
 * schedule to name as the one that brought the page into being.
 */
final class GuestUnclaimedPage
{
    public function load(Role $role): array
    {
        // The events a guest could see here: accepted on this schedule, and neither a draft, nor
        // unlisted, nor cancelled, nor - older rows can carry a password while listed - locked.
        $guestVisible = fn ($query) => $query
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id)->where('event_role.is_accepted', true))
            ->where('is_draft', false)
            ->where('is_private', false)
            ->where('is_cancelled', false)
            ->notPasswordProtected();

        // No narrowed select: Role::saving recomputes description_html and its siblings from
        // in-memory attributes, and Event needs creator_role_id present or getStartDateTime()
        // short-circuits on the null key and silently falls back to the app timezone.
        $events = Event::with(['roles', 'creatorRole', 'venue'])
            ->tap($guestVisible)
            ->upcomingOrOngoing()
            ->orderBy('starts_at')
            ->limit(20)
            ->get();

        // Who to name in "this page was created by". The row itself records no creator, so the
        // earliest event on it is the best evidence: whoever listed this act first is who brought
        // the page into being. Falls back to nothing rather than to a guess.
        //
        // Only an event a guest could see, the list's own filter: the earliest of ANY event named
        // the schedule behind a draft or a password event, which the visitor could not see. And
        // only a creator whose own pages a guest could see: naming a deleted or unpublished
        // schedule told the visitor it was there.
        $publicCreator = fn (?Event $event) => ($creator = $event?->creatorRole) && (new ScheduleAccess($creator))->isVisibleToGuest(null)
            ? $creator
            : null;

        $createdBy = $events->map($publicCreator)->filter()->first()
            ?: Event::where('creator_role_id', '!=', null)
                ->tap($guestVisible)
                ->with('creatorRole')
                ->orderBy('created_at')
                ->limit(20)
                ->get()
                ->map($publicCreator)
                ->filter()
                ->first();

        return ['events' => $events, 'createdBy' => $createdBy];
    }
}
