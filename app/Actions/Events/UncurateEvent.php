<?php

namespace App\Actions\Events;

/**
 * A schedule takes an event off its own list (EventListingController::uncurate()). The door has decided
 * the caller is an editor of the schedule, and words the answer.
 */
final class UncurateEvent
{
    public function handle(UncurateEventInput $input): void
    {
        $event = $input->event;
        $role = $input->role;

        // An auto-sourced row would be relinked by the next app:sync-curator-sources pass, so
        // record the removal as a decline instead of detaching. is_accepted = false is already
        // the app's "declined" state and every read site honours it.
        $isAutoSourced = $role->events()
            ->wherePivot('event_id', $event->id)
            ->wherePivot('is_auto_sourced', true)
            ->exists();

        // Same reasoning for the schedule that CREATED the event. events.creator_role_id is
        // write-once, so detaching here strands it, and a missing event_role row is the one state
        // no arm of Event::scopeManagedThrough() can rescue: the schedule's own team silently
        // loses the event's sales and check-ins while the owner keeps them through
        // events.user_id. Decline it instead - the guest-side reads honour is_accepted = false,
        // so the listing still clears.
        $isCreator = $event->creator_role_id && (int) $event->creator_role_id === (int) $role->id;

        if ($isAutoSourced || $isCreator) {
            $role->events()->updateExistingPivot($event->id, ['is_accepted' => false]);
        } else {
            $role->events()->detach($event->id);
        }
    }
}
