<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Calendars\CalendarArrival;
use App\Services\Schedules\ScheduleCalendarSync;

/**
 * A step of UpdateSchedule: what this save changes about the owner's calendar syncs, after fill():
 * the owner's chosen calendars on their team row, the publish-on-arrival switches, and the
 * Google webhook and Outlook subscription when a direction or a calendar changed. What it
 * compares with was read before fill(), into CalendarChanges.
 */
final class SaveCalendarSync
{
    public function handle(UpdateScheduleInput $input, Role $role, CalendarChanges $calendar): void
    {
        // Save calendar ID to owner's pivot
        if ($calendar->oldCalendarId !== $calendar->newCalendarId) {
            $calendar->ownerPivot?->update(['google_calendar_id' => $calendar->newCalendarId ?: null]);
        }

        // Before the webhook below is made: Google's first ping pulls inside this request, and
        // what it reads in must arrive the way this save says.
        // Only from a page that drew the switch: one opened before it existed posts the row's
        // marker and no switch, which would read as "off" and quietly stop a sync that publishes.
        if ($calendar->googleSubmitted && ! $input->demoMode && $input->googlePublishOnArrival !== null) {
            ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::GOOGLE, $calendar->newSyncDirection, $calendar->oldSyncDirection, $input->googlePublishOnArrival, $input->googlePublishRendered);
        }

        // If sync_direction or calendar changed, handle webhook management
        if (($calendar->newSyncDirection && $calendar->oldSyncDirection !== $calendar->newSyncDirection) ||
            ($calendar->oldCalendarId !== $calendar->newCalendarId)) {
            ScheduleCalendarSync::handleSyncAndCalendarChanges($role, $calendar->newSyncDirection, $calendar->oldSyncDirection, $calendar->newCalendarId, $calendar->oldCalendarId);
        }

        // The whole Outlook tab (Teams toggle, calendar select, direction radios) only renders
        // for the connected owner. Gate every Outlook write on the hidden marker so a save that
        // did NOT render the tab (a non-owner editor, or the owner while disconnected) cannot
        // clobber the owner's calendar selection or tear down their Graph subscription with the
        // wrong account's token. NOTE: microsoft_sync_direction is fillable, so when the tab is
        // absent fill() simply leaves it unchanged.
        if ($calendar->microsoftSubmitted) {
            $role->microsoft_create_teams_meetings = $input->microsoftCreateTeamsMeetings;

            // Read the new direction from the model post-fill (fillable), not the raw request.
            $newMicrosoftSyncDirection = $role->microsoft_sync_direction;

            // Save Outlook calendar ID to owner's pivot
            if ($calendar->oldMicrosoftCalendarId !== $calendar->newMicrosoftCalendarId) {
                $calendar->ownerPivot?->update(['microsoft_calendar_id' => $calendar->newMicrosoftCalendarId ?: null]);
            }

            if (! $input->demoMode && $input->microsoftPublishOnArrival !== null) {
                ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::MICROSOFT, $newMicrosoftSyncDirection, $calendar->oldMicrosoftSyncDirection, $input->microsoftPublishOnArrival, $input->microsoftPublishRendered);
            }

            // Handle subscription management whenever the direction (incl. to "no sync") or the
            // calendar changed. The direction condition must NOT require a truthy new value, or
            // switching to "no sync" would leave the subscription live until it auto-expires.
            if (($calendar->oldMicrosoftSyncDirection !== $newMicrosoftSyncDirection) ||
                ($calendar->oldMicrosoftCalendarId !== $calendar->newMicrosoftCalendarId)) {
                ScheduleCalendarSync::handleMicrosoftSyncAndCalendarChanges($role, $newMicrosoftSyncDirection, $calendar->oldMicrosoftSyncDirection, $calendar->newMicrosoftCalendarId, $calendar->oldMicrosoftCalendarId);
            }
        }

        // CalDAV's direction is a field of this form (its connection is made on the page by
        // CalDAVController); the switch beside it is saved here, behind its own marker.
        if ($input->isOwner && $input->caldavIntegrationSubmitted && $input->caldavPublishOnArrival !== null && ! $input->demoMode) {
            ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::CALDAV, $role->caldav_sync_direction, $role->getOriginal('caldav_sync_direction'), $input->caldavPublishOnArrival, $input->caldavPublishRendered);
        }
    }
}
