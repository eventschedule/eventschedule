<?php

namespace App\Actions\Calendars;

use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Schedules\ScheduleCalendars;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Which way a schedule syncs with Google from now on, and the push channel Google tells us of its
 * changes by: opened when the schedule reads from Google, closed when it only sends.
 */
final class SetGoogleSyncDirection
{
    public function __construct(private readonly GoogleCalendarService $googleCalendarService) {}

    public function handle(User $user, string $syncDirection, Role $role): void
    {
        try {
            // Update sync direction
            $role->update(['sync_direction' => $syncDirection]);

            // Handle webhook management based on sync direction
            if ($syncDirection === 'from' || $syncDirection === 'both') {
                // Need webhook for syncing from Google
                if (! (new ScheduleCalendars($role))->hasActiveWebhook()) {
                    // Ensure user has valid token before creating webhook
                    if (! $this->googleCalendarService->ensureValidToken($user)) {
                        Log::warning('Google Calendar token invalid and refresh failed during sync direction update', [
                            'user_id' => $user->id,
                            'role_id' => $role->id,
                        ]);

                        return;
                    }

                    $calendarId = (new ScheduleCalendars($role))->getGoogleCalendarId();
                    $webhookUrl = route('google.calendar.webhook.handle');

                    // Create webhook
                    $webhook = $this->googleCalendarService->createWebhook($calendarId, $webhookUrl);

                    // Not update(): the google_webhook_* columns are not fillable, so it dropped them.
                    $role->writeOperationalColumns([
                        'google_webhook_id' => $webhook['id'],
                        'google_webhook_resource_id' => $webhook['resourceId'],
                        'google_webhook_expires_at' => Carbon::createFromTimestamp($webhook['expiration'] / 1000),
                    ]);
                }
            } else {
                // No webhook needed for 'to' direction or no sync
                if ($role->google_webhook_id) {
                    // Delete existing webhook
                    if ($this->googleCalendarService->ensureValidToken($user)) {
                        $this->googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                    }
                }

                $role->writeOperationalColumns([
                    'google_webhook_id' => null,
                    'google_webhook_resource_id' => null,
                    'google_webhook_expires_at' => null,
                ]);
            }

        } catch (\Exception $e) {
            Log::error('Failed to update role sync direction', [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'sync_direction' => $syncDirection,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
