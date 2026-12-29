<?php

namespace App\Actions\Calendars;

use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Schedules\ScheduleCalendars;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Which way a schedule syncs with Outlook from now on, and the subscription Outlook tells us of its
 * changes by: opened when the schedule reads from Outlook, closed when it only sends.
 */
final class SetOutlookSyncDirection
{
    public function __construct(private readonly MicrosoftCalendarService $microsoftCalendarService) {}

    public function handle(User $user, string $syncDirection, Role $role): void
    {
        try {
            $role->update(['microsoft_sync_direction' => $syncDirection]);

            if (! in_array($syncDirection, ['from', 'both'], true)) {
                $this->close($user, $role);

                return;
            }

            if ((new ScheduleCalendars($role))->hasActiveMicrosoftWebhook()) {
                return;
            }

            if (! $this->microsoftCalendarService->ensureValidToken($user)) {
                Log::warning('Outlook Calendar token invalid and refresh failed during sync direction update', [
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                ]);

                return;
            }

            $webhook = $this->microsoftCalendarService->createSubscription(
                $user,
                (new ScheduleCalendars($role))->getMicrosoftCalendarId(),
                route('microsoft.calendar.webhook.handle')
            );

            $role->writeOperationalColumns([
                'microsoft_webhook_id' => $webhook['id'],
                'microsoft_webhook_expires_at' => $webhook['expiration'] ? Carbon::parse($webhook['expiration']) : null,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update role Outlook sync direction', [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'sync_direction' => $syncDirection,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function close(User $user, Role $role): void
    {
        if ($role->microsoft_webhook_id && $this->microsoftCalendarService->ensureValidToken($user)) {
            $this->microsoftCalendarService->deleteSubscription($user, $role->microsoft_webhook_id);
        }

        $role->writeOperationalColumns(['microsoft_webhook_id' => null, 'microsoft_webhook_expires_at' => null]);
    }
}
