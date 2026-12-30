<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Calendars\CalendarArrival;
use App\Services\Schedules\ScheduleCalendarSync;

/**
 * A step of UpdateSchedule: what this save changes about the owner's calendar syncs. What it compares
 * with was read before the fill, into CalendarChanges. In three parts: onto the schedule, before its
 * own save; the rows beside it (the owner's chosen calendars on their team row, the
 * publish-on-arrival switches); and, once those are committed, the Google webhook and the Outlook
 * subscription when a direction or a calendar changed.
 */
final class SaveCalendarSync
{
    public function fill(UpdateScheduleInput $input, Role $role, CalendarChanges $calendar): void
    {
        if (! $calendar->microsoftSubmitted) {
            return;
        }

        $role->microsoft_create_teams_meetings = $input->microsoftCreateTeamsMeetings;

        // A deltaLink is scoped to a calendar, so a calendar switch invalidates the stored token. With
        // the switch itself: a read of the new calendar with the old one's token finds nothing.
        if ($calendar->oldMicrosoftCalendarId !== $calendar->newMicrosoftCalendarId && $input->user->microsoft_token) {
            $role->forceFill(['microsoft_sync_token' => null, 'microsoft_last_sync_at' => null]);
        }
    }

    /** Before the schedule's own save, which is what still tells CalDAV's stored direction. */
    public function write(UpdateScheduleInput $input, Role $role, CalendarChanges $calendar): void
    {
        // Save calendar ID to owner's pivot
        if ($calendar->oldCalendarId !== $calendar->newCalendarId) {
            $this->chooseCalendar($calendar, 'google_calendar_id', $calendar->newCalendarId);
        }

        // Before the webhook is made (outside()): Google's first ping pulls inside that request, and
        // what it reads in must arrive the way this save says.
        // Only from a page that drew the switch: one opened before it existed posts the row's
        // marker and no switch, which would read as "off" and quietly stop a sync that publishes.
        if ($calendar->googleSubmitted && ! $input->demoMode && $input->googlePublishOnArrival !== null) {
            ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::GOOGLE, $calendar->newSyncDirection, $calendar->oldSyncDirection, $input->googlePublishOnArrival, $input->googlePublishRendered);
        }

        // The whole Outlook tab (Teams toggle, calendar select, direction radios) only renders
        // for the connected owner. Gate every Outlook write on the hidden marker so a save that
        // did NOT render the tab (a non-owner editor, or the owner while disconnected) cannot
        // clobber the owner's calendar selection or tear down their Graph subscription with the
        // wrong account's token. NOTE: microsoft_sync_direction is fillable, so when the tab is
        // absent fill() simply leaves it unchanged.
        if ($calendar->microsoftSubmitted) {
            // Save Outlook calendar ID to owner's pivot
            if ($calendar->oldMicrosoftCalendarId !== $calendar->newMicrosoftCalendarId) {
                $this->chooseCalendar($calendar, 'microsoft_calendar_id', $calendar->newMicrosoftCalendarId);
            }

            // The new direction is read from the model post-fill (fillable), not the raw request.
            if (! $input->demoMode && $input->microsoftPublishOnArrival !== null) {
                ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::MICROSOFT, $role->microsoft_sync_direction, $calendar->oldMicrosoftSyncDirection, $input->microsoftPublishOnArrival, $input->microsoftPublishRendered);
            }
        }

        // CalDAV's direction is a field of this form (its connection is made on the page by
        // CalDAVController); the switch beside it is saved here, behind its own marker.
        if ($input->isOwner && $input->caldavIntegrationSubmitted && $input->caldavPublishOnArrival !== null && ! $input->demoMode) {
            ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::CALDAV, $role->caldav_sync_direction, $role->getOriginal('caldav_sync_direction'), $input->caldavPublishOnArrival, $input->caldavPublishRendered);
        }
    }

    /** Google and Outlook themselves, for a schedule whose new direction and calendar are committed. */
    public function outside(Role $role, CalendarChanges $calendar): void
    {
        // If sync_direction or calendar changed, handle webhook management
        if (($calendar->newSyncDirection && $calendar->oldSyncDirection !== $calendar->newSyncDirection) ||
            ($calendar->oldCalendarId !== $calendar->newCalendarId)) {
            ScheduleCalendarSync::handleSyncAndCalendarChanges($role, $calendar->newSyncDirection, $calendar->oldSyncDirection, $calendar->newCalendarId, $calendar->oldCalendarId);
        }

        // Handle subscription management whenever the direction (incl. to "no sync") or the
        // calendar changed. The direction condition must NOT require a truthy new value, or
        // switching to "no sync" would leave the subscription live until it auto-expires.
        if ($calendar->microsoftSubmitted
            && ($calendar->oldMicrosoftSyncDirection !== $role->microsoft_sync_direction || $calendar->oldMicrosoftCalendarId !== $calendar->newMicrosoftCalendarId)) {
            ScheduleCalendarSync::handleMicrosoftSyncAndCalendarChanges($role, $role->microsoft_sync_direction, $calendar->oldMicrosoftSyncDirection, $calendar->newMicrosoftCalendarId, $calendar->oldMicrosoftCalendarId);
        }
    }

    /** On a copy of the row, because a save tried again after a deadlock must find it as it was read. */
    private function chooseCalendar(CalendarChanges $calendar, string $column, mixed $calendarId): void
    {
        if ($calendar->ownerPivot) {
            (clone $calendar->ownerPivot)->update([$column => $calendarId ?: null]);
        }
    }
}
