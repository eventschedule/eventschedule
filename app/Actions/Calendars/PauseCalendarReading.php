<?php

namespace App\Actions\Calendars;

use App\Models\CalendarExposureReview;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use Illuminate\Support\Facades\Log;

/**
 * The operator stops a schedule reading its owner's calendars. What it sends them goes on.
 */
final class PauseCalendarReading
{
    public function __construct(
        private readonly GoogleCalendarService $googleCalendarService,
        private readonly MicrosoftCalendarService $microsoftCalendarService,
    ) {}

    /** @return list<string> the calendars it was reading; none when there was nothing to pause */
    public function handle(Role $role, int $byUserId): array
    {
        $stopped = CalendarArrival::stopReading($role, 'admin');

        if ($stopped) {
            $this->stopListening($role->fresh(), $stopped);
        }

        CalendarExposureReview::updateOrCreate(['role_id' => $role->id], [
            'paused_at' => now(),
            'paused_by' => $byUserId,
        ]);

        AuditService::log(AuditService::ADMIN_CALENDAR_PRIVACY_PAUSE, $byUserId, 'App\\Models\\Role', $role->id, null,
            ['providers' => $stopped], "Paused calendar reading for {$role->subdomain}");

        return $stopped;
    }

    /**
     * A paused sync is not told about changes any more: the channels that would wake it are taken
     * down, best effort. The refresh commands and the owner's next save make new ones.
     *
     * @param  list<string>  $providers
     */
    private function stopListening(Role $role, array $providers): void
    {
        $owner = $role->user;

        if (in_array(CalendarArrival::GOOGLE, $providers, true) && $role->google_webhook_id) {
            try {
                if ($owner && $owner->google_token && $role->google_webhook_resource_id && $this->googleCalendarService->ensureValidToken($owner)) {
                    $this->googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                }
            } catch (\Throwable $e) {
                Log::warning('Could not stop a Google Calendar webhook while pausing', ['role_id' => $role->id, 'error' => $e->getMessage()]);
            }

            $role->writeOperationalColumns(['google_webhook_id' => null, 'google_webhook_resource_id' => null, 'google_webhook_expires_at' => null]);
        }

        if (in_array(CalendarArrival::MICROSOFT, $providers, true) && $role->microsoft_webhook_id) {
            try {
                if ($owner && $owner->microsoft_token) {
                    $this->microsoftCalendarService->deleteSubscription($owner, $role->microsoft_webhook_id);
                }
            } catch (\Throwable $e) {
                Log::warning('Could not delete an Outlook subscription while pausing', ['role_id' => $role->id, 'error' => $e->getMessage()]);
            }

            $role->writeOperationalColumns(['microsoft_webhook_id' => null, 'microsoft_webhook_expires_at' => null]);
        }
    }
}
