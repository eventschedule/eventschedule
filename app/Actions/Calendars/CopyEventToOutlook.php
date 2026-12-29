<?php

namespace App\Actions\Calendars;

use App\Models\Event;
use App\Models\MicrosoftCalendarSync;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Schedules\ScheduleCalendars;

/**
 * Putting an event on a person's Outlook calendar, or changing the copy already there. Returns the
 * event as Outlook has it, or null when it was not taken. The door has checked that this person is
 * on the schedule's team, that the event may go to a calendar and that the token still works.
 */
final class CopyEventToOutlook
{
    public function __construct(private readonly MicrosoftCalendarService $microsoftCalendarService) {}

    /** @return array<string, mixed>|null */
    public function handle(User $user, Event $event, Role $role): ?array
    {
        $sync = MicrosoftCalendarSync::where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->where('role_id', $role->id)
            ->first();

        if ($sync?->microsoft_event_id) {
            $calendarId = $sync->microsoft_calendar_id ?: (new ScheduleCalendars($role))->getMicrosoftCalendarId();
            $microsoftEvent = $this->microsoftCalendarService->updateEvent($event, $sync->microsoft_event_id, $role, $calendarId);
        } else {
            $calendarId = (new ScheduleCalendars($role))->getMicrosoftCalendarId();
            $microsoftEvent = $this->microsoftCalendarService->createEvent($event, $role, $calendarId);
            if (! empty($microsoftEvent['id'])) {
                MicrosoftCalendarSync::updateOrCreate(
                    ['user_id' => $user->id, 'event_id' => $event->id, 'role_id' => $role->id],
                    ['microsoft_event_id' => $microsoftEvent['id'], 'microsoft_calendar_id' => $calendarId]
                );
            }
        }

        return empty($microsoftEvent['id']) ? null : $microsoftEvent;
    }
}
