<?php

namespace App\Actions\Events;

use App\Services\Outbound\ScheduleWebhooks;

/**
 * A curator puts an event on its own list by hand (EventListingController::curate(): the Add button on an
 * event's page and the import page's list). The door has decided who may reach the event (a draft,
 * a booking or an unlisted event only by its own people) and who may add to this schedule (its
 * team, or anybody while it takes requests), and words each answer, for the page or its script.
 *
 * Pushing a new event onto the curators its maker picked is AutoCurateEvent; a curator's sources
 * are CuratorSourceService. Taking an event off the list is UncurateEvent.
 */
final class CurateEvent
{
    public function handle(CurateEventInput $input): ?CurateEventRefused
    {
        $event = $input->event;
        $role = $input->role;

        // Only a curator lists somebody else's event. A venue and a performer are put on an event
        // by the event's own people, in its form: attached here, any schedule could name itself
        // the venue or a performer of a stranger's event, and be treated as one from then on.
        if (! $role->isCurator()) {
            return new CurateEventRefused(CurateEventRefused::NOT_A_CURATOR);
        }

        // Check if the event is already curated by this role
        if ($role->events()->where('event_id', $event->id)->exists()) {
            return new CurateEventRefused(CurateEventRefused::ALREADY_LISTED);
        }

        // Add the event to the curator's schedule.
        //
        // The editor test is kept as the rule for a CLAIMED curator, exactly as before: this
        // endpoint's own gate only requires acceptEventRequests(), so any signed-in visitor
        // reaches it, and routing that through autoAcceptsEventFrom() would auto-publish for a
        // mere `viewer` (isMember counts viewer, isEditor does not) and for any visitor at all
        // whenever require_approval is off. Those are somebody else's public pages.
        //
        // The one case the old inline rule got wrong was an OWNERLESS placeholder: it wrote
        // is_accepted = null there, and accept() requires isEditor(), which a role with no owner
        // has nobody to satisfy - a pending row no human could ever clear. An ownerless schedule
        // has no one to ask, so there is nothing to hold the event back for.
        $accepted = $input->byEditor || ! $role->user_id;

        $role->events()->attach($event->id, [
            'is_accepted' => $accepted ?: null,
        ]);

        if (! $accepted) {
            ScheduleWebhooks::requested($role, $event);
        }

        return null;
    }
}
