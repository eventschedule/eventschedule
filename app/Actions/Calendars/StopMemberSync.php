<?php

namespace App\Actions\Calendars;

use App\Models\CalendarSync;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Calendars\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Turning off a team member's own sync: what it put on their Google calendar is taken off again.
 */
final class StopMemberSync
{
    public function __construct(private readonly GoogleCalendarService $googleCalendarService) {}

    public function handle(User $user, Role $role, RoleUser $roleUser): void
    {
        $oldCalendarId = $roleUser->google_calendar_id;

        if ($oldCalendarId) {
            // Ensure valid token
            if ($this->googleCalendarService->ensureValidToken($user)) {
                $this->googleCalendarService->setAccessToken([
                    'access_token' => $user->google_token,
                    'refresh_token' => $user->google_refresh_token,
                    'expires_in' => $this->calculateExpiresIn($user->google_token_expires_at),
                ]);

                // Delete synced events from member's Google Calendar
                $syncs = CalendarSync::where('user_id', $user->id)
                    ->where('role_id', $role->id)
                    ->whereNotNull('google_event_id')
                    ->get();

                foreach ($syncs as $sync) {
                    try {
                        $this->googleCalendarService->deleteEvent($sync->google_event_id, $oldCalendarId, $role->id);
                    } catch (\Exception $e) {
                        Log::warning('Failed to delete member synced event from Google Calendar', [
                            'user_id' => $user->id,
                            'event_id' => $sync->event_id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }

            // Clean up sync records
            CalendarSync::where('user_id', $user->id)
                ->where('role_id', $role->id)
                ->delete();
        }

        $roleUser->update(['google_calendar_id' => null]);
    }

    /**
     * Safely calculate expires_in seconds from google_token_expires_at
     */
    private function calculateExpiresIn($expiresAt): int
    {
        if (! $expiresAt) {
            return 3600; // Default to 1 hour
        }

        if (is_string($expiresAt)) {
            $expiresAt = Carbon::parse($expiresAt);
        }

        return (int) now()->diffInSeconds($expiresAt);
    }
}
