<?php

namespace App\Services\Events;

use App\Jobs\SyncEventToGoogleCalendar;
use App\Models\Event;
use App\Models\Role;
use App\Services\Outbound\WebhookService;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleCalendars;

/**
 * Tells the outside that a published event was saved: the calendars its schedule is connected to and
 * the event webhooks (docs/REFACTOR_PLAN.md S3.1, from EventRepo). The event save and a feed's update
 * of an event it made call it.
 */
final class EventAnnouncer
{
    /**
     * Tell the outside that a PUBLISHED event was saved: the calendars its schedule is connected
     * to, and whoever listens for event webhooks.
     *
     * The end of every save, and of a feed's update of an event it made (FeedEventWriter), which
     * writes the model directly because a save reads everything a request does not carry as
     * emptied.
     *
     * @param  bool  $isNewOrJustPublished  The outside has not seen this event before.
     */
    public function announceSave(Event $event, ?Role $currentRole, bool $isNewOrJustPublished): void
    {
        // A cancelled event has been taken off connected calendars (EventLifecycleService::
        // cancel()), and the calendar jobs create the entry when they find no mapping for it:
        // saving a cancelled event used to put it straight back. It returns when it is restored.
        if (! $event->is_cancelled) {
            // Sync to Google Calendar for the current role
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToGoogle()) {
                if ($isNewOrJustPublished) {
                    (new EventCalendarSync($event))->syncToGoogleCalendar('create');
                } else {
                    (new EventCalendarSync($event))->syncToGoogleCalendar('update');
                }
            } elseif ($currentRole) {
                // Sync for members even when owner sync is not enabled
                $memberAction = $isNewOrJustPublished ? 'create' : 'update';
                foreach ((new NotificationEmails($currentRole))->getMembersWithCalendarSync() as $member) {
                    if ($member->google_token) {
                        SyncEventToGoogleCalendar::dispatchSync(
                            $event, $currentRole, $memberAction, $member, $member->pivot->google_calendar_id
                        );
                    }
                }
            }

            // Sync to Outlook / Microsoft calendar for the current role
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToMicrosoft()) {
                if ($isNewOrJustPublished) {
                    (new EventCalendarSync($event))->syncToMicrosoftCalendar('create');
                } else {
                    (new EventCalendarSync($event))->syncToMicrosoftCalendar('update');
                }
            }

            // Sync to CalDAV for the current role
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToCalDAV()) {
                if ($isNewOrJustPublished) {
                    (new EventCalendarSync($event))->syncToCalDAV('create');
                } else {
                    (new EventCalendarSync($event))->syncToCalDAV('update');
                }
            }
        }

        // Dispatch webhook
        WebhookService::dispatch(
            $isNewOrJustPublished ? 'event.created' : 'event.updated',
            $event
        );
    }
}
