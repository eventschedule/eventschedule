<?php

namespace App\Actions\Calendars;

use App\Models\CalendarSync;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Schedules\ScheduleCalendars;
use Google\Service\Calendar\Event as GoogleEvent;

/**
 * Putting an event on a person's Google calendar, or changing the copy already there. Returns the
 * event as Google has it, or null when it was not taken. The door has checked that this person is
 * on the schedule's team, that the event may go to a calendar and that the token still works.
 */
final class CopyEventToGoogle
{
    public function __construct(private readonly GoogleCalendarService $googleCalendarService) {}

    public function handle(User $user, Event $event, Role $role): ?GoogleEvent
    {
        $sync = CalendarSync::where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->where('role_id', $role->id)
            ->first();

        if ($sync?->google_event_id) {
            $calendarId = $sync->google_calendar_id ?: (new ScheduleCalendars($role))->getGoogleCalendarId();
            $googleEvent = $this->googleCalendarService->updateEvent($event, $sync->google_event_id, $role, $calendarId);
        } else {
            $calendarId = (new ScheduleCalendars($role))->getGoogleCalendarId();
            $googleEvent = $this->googleCalendarService->createEvent($event, $role, $calendarId);
            if ($googleEvent) {
                CalendarSync::updateOrCreate(
                    ['user_id' => $user->id, 'event_id' => $event->id, 'role_id' => $role->id],
                    ['google_event_id' => $googleEvent->getId(), 'google_calendar_id' => $calendarId]
                );
            }
        }

        return $googleEvent;
    }
}
