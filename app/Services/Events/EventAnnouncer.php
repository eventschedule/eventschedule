<?php

namespace App\Services\Events;

use App\Jobs\SyncEventToGoogleCalendar;
use App\Models\Event;
use App\Models\Role;
use App\Services\Outbound\WebhookService;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleCalendars;
use App\Support\AfterCommit;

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
     * The event is stored whatever comes of it, so each is told on its own (AfterCommit::attempt()):
     * a calendar that fails is reported, and the next calendar and the webhook still hear of it.
     *
     * @param  bool  $isNewOrJustPublished  The outside has not seen this event before.
     */
    public function announceSave(Event $event, ?Role $currentRole, bool $isNewOrJustPublished): void
    {
        // A cancelled event has been taken off connected calendars (EventLifecycleService::
        // cancel()), and the calendar jobs create the entry when they find no mapping for it:
        // saving a cancelled event used to put it straight back. It returns when it is restored.
        if (! $event->is_cancelled) {
            $this->tellCalendars($event, $currentRole, $isNewOrJustPublished ? 'create' : 'update');
        }

        AfterCommit::attempt(fn () => WebhookService::dispatch(
            $isNewOrJustPublished ? 'event.created' : 'event.updated',
            $event
        ));
    }

    /** An event that was published until this save: its copies in the calendars go. */
    public function takeOffCalendars(Event $event, ?Role $currentRole): void
    {
        $this->tellCalendars($event, $currentRole, 'delete');
    }

    private function tellCalendars(Event $event, ?Role $currentRole, string $action): void
    {
        if (! $currentRole) {
            return;
        }

        $calendars = new ScheduleCalendars($currentRole);
        $sync = new EventCalendarSync($event);

        if ($calendars->syncsToGoogle()) {
            AfterCommit::attempt(fn () => $sync->syncToGoogleCalendar($action));
        } else {
            // The members' own calendars, where the schedule's own does not sync.
            foreach ((new NotificationEmails($currentRole))->getMembersWithCalendarSync() as $member) {
                if ($member->google_token) {
                    AfterCommit::attempt(fn () => SyncEventToGoogleCalendar::dispatchSync(
                        $event, $currentRole, $action, $member, $member->pivot->google_calendar_id
                    ));
                }
            }
        }

        if ($calendars->syncsToMicrosoft()) {
            AfterCommit::attempt(fn () => $sync->syncToMicrosoftCalendar($action));
        }

        if ($calendars->syncsToCalDAV()) {
            AfterCommit::attempt(fn () => $sync->syncToCalDAV($action));
        }
    }
}
