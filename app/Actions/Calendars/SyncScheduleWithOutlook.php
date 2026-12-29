<?php

namespace App\Actions\Calendars;

use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Schedules\ScheduleCalendars;

/**
 * The owner's "Sync now": the schedule's events to Outlook ('to'), Outlook's to the schedule ('from'),
 * or both, as ['to' => what was sent, 'from' => what was read].
 */
final class SyncScheduleWithOutlook
{
    public function __construct(private readonly MicrosoftCalendarService $microsoftCalendarService) {}

    public function handle(User $user, Role $role, string $syncDirection): array
    {
        $results = [];

        // Handle different sync directions
        switch ($syncDirection) {
            case 'to':
                $results['to'] = $this->microsoftCalendarService->syncUserEvents($user, $role);
                break;

            case 'from':
                $calendarId = (new ScheduleCalendars($role))->getMicrosoftCalendarId();
                $results['from'] = $this->microsoftCalendarService->syncFromMicrosoftCalendar($user, $role, $calendarId);
                break;

            case 'both':
                // Sync to Outlook first
                $results['to'] = $this->microsoftCalendarService->syncUserEvents($user, $role);

                // Then sync from Outlook
                $calendarId = (new ScheduleCalendars($role))->getMicrosoftCalendarId();
                $results['from'] = $this->microsoftCalendarService->syncFromMicrosoftCalendar($user, $role, $calendarId);
                break;
        }

        return $results;
    }
}
