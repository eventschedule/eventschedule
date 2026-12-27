<?php

namespace App\Actions\Schedules;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Outbound\ScheduleWebhooks;
use App\Services\Schedules\ScheduleAccess;

/**
 * Push a schedule's new event onto the curators its owner picked (roles.default_curator_ids): each
 * picked schedule that is still a live curator and is not on the event yet gets a row, accepted where
 * the curator would accept the event from this schedule and this person, pending otherwise. Every
 * door that saves an event for the schedule calls it: the event form, the import, a guest's request
 * and booking, Eventbrite and WhatsApp. Moved verbatim from App\Models\Role::autoCurateEvent()
 * (REFACTOR_PLAN.md P-B); those doors call it directly (`app(AutoCurateEvent::class)->handle($role, ...)`).
 */
final class AutoCurateEvent
{
    /**
     * Push this schedule's events onto the curators its owner picked in default_curator_ids.
     *
     * $actingUser is the authenticated submitter, so a curator they run accepts immediately
     * instead of queueing a request they would only have to approve themselves. Optional so
     * an unauthenticated caller (webhooks, console) simply gets no membership credit.
     */
    public function handle(Role $role, Event $event, ?User $actingUser = null): void
    {
        $curatorIds = $role->default_curator_ids;
        if (empty($curatorIds)) {
            return;
        }

        foreach ($curatorIds as $curatorId) {
            $curator = Role::where('id', $curatorId)->where('is_deleted', false)->where('type', 'curator')->first();
            if (! $curator) {
                continue;
            }

            if ($event->roles()->where('roles.id', $curator->id)->exists()) {
                continue;
            }

            $isAccepted = (new ScheduleAccess($curator))->autoAcceptsEventFrom($actingUser, $role);

            $event->roles()->attach($curator->id, ['is_accepted' => $isAccepted ?: null]);

            if (! $isAccepted) {
                ScheduleWebhooks::requested($curator, $event);
            }
        }
    }
}
