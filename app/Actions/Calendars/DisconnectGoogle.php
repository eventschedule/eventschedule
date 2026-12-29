<?php

namespace App\Actions\Calendars;

use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Calendars\GoogleCalendarService;
use Illuminate\Support\Facades\Log;

/**
 * Lets go of a person's Google connection: the webhooks and the grant at Google, then every token, cursor
 * and sync record here (GoogleCalendarService::forgetAuthorization()). Google not answering does not
 * keep the connection.
 */
final class DisconnectGoogle
{
    public function __construct(private readonly GoogleCalendarService $googleCalendarService) {}

    public function handle(User $user): void
    {
        try {
            $this->googleCalendarService->forgetAuthorization($user, true);
        } catch (\Exception $e) {
            Log::warning('Failed to clean up during Google Calendar disconnect', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        $user->update([
            'google_id' => null,
            'google_token' => null,
            'google_refresh_token' => null,
            'google_token_expires_at' => null,
        ]);

        AuditService::log(AuditService::GOOGLE_CALENDAR_DISCONNECT, $user->id, 'User', $user->id);
    }
}
