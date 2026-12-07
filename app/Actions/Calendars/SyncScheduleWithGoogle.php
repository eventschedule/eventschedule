<?php

namespace App\Actions\Calendars;

use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Schedules\ScheduleCalendars;

/**
 * The owner's "Sync now": the schedule's events to Google ('to'), Google's to the schedule ('from'),
 * or both, as ['to' => what was sent, 'from' => what was read].
 */
final class SyncScheduleWithGoogle
{
    public function __construct(private readonly GoogleCalendarService $googleCalendarService) {}

    public function handle(User $user, Role $role, string $syncDirection): array
    {
        $results = [];

        // Handle different sync directions
        switch ($syncDirection) {
            case 'to':
                $results['to'] = $this->googleCalendarService->syncUserEvents($user, $role);
                break;

            case 'from':
                $calendarId = (new ScheduleCalendars($role))->getGoogleCalendarId();
                $results['from'] = $this->googleCalendarService->syncFromGoogleCalendar($user, $role, $calendarId);
                break;

            case 'both':
                // Sync to Google Calendar first
                $results['to'] = $this->googleCalendarService->syncUserEvents($user, $role);

                // Then sync from Google Calendar
                $calendarId = (new ScheduleCalendars($role))->getGoogleCalendarId();
                $results['from'] = $this->googleCalendarService->syncFromGoogleCalendar($user, $role, $calendarId);
                break;
        }

        return $results;
    }
}
