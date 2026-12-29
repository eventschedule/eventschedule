<?php

namespace App\Actions\Calendars;

use App\Models\Event;
use App\Models\MicrosoftCalendarSync;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Schedules\ScheduleCalendars;

/**
 * Taking an event off a person's Outlook calendar, if it was ever put there. False when Outlook no
 * longer takes their token, and the copy is still there.
 *
 * @throws \RuntimeException when Outlook would not take it off; it is still remembered, to be tried again
 */
final class RemoveEventFromOutlook
{
    public function __construct(private readonly MicrosoftCalendarService $microsoftCalendarService) {}

    public function handle(User $user, Event $event, Role $role): bool
    {
        $sync = MicrosoftCalendarSync::where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->where('role_id', $role->id)
            ->first();

        if ($sync?->microsoft_event_id) {
            // Ensure user has valid token before deleting
            if (! $this->microsoftCalendarService->ensureValidToken($user)) {
                return false;
            }

            $calendarId = $sync->microsoft_calendar_id ?: (new ScheduleCalendars($role))->getMicrosoftCalendarId();
            if (! $this->microsoftCalendarService->deleteEvent($sync->microsoft_event_id, $calendarId, $role->id)) {
                // The service says no by answering false. Forgotten here, the copy could never be taken off.
                throw new \RuntimeException('Outlook did not take the event off the calendar.');
            }
            $sync->delete();
        }

        return true;
    }
}
