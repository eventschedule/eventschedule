<?php

namespace App\Actions\Calendars;

use App\Models\CalendarSync;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Schedules\ScheduleCalendars;

/**
 * Taking an event off a person's Google calendar, if it was ever put there. False when Google no
 * longer takes their token, and the copy is still there.
 */
final class RemoveEventFromGoogle
{
    public function __construct(private readonly GoogleCalendarService $googleCalendarService) {}

    public function handle(User $user, Event $event, Role $role): bool
    {
        $sync = CalendarSync::where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->where('role_id', $role->id)
            ->first();

        if ($sync?->google_event_id) {
            // Ensure user has valid token before deleting
            if (! $this->googleCalendarService->ensureValidToken($user)) {
                return false;
            }

            $calendarId = $sync->google_calendar_id ?: (new ScheduleCalendars($role))->getGoogleCalendarId();
            $this->googleCalendarService->deleteEvent($sync->google_event_id, $calendarId, $role->id);
            $sync->delete();
        }

        return true;
    }
}
