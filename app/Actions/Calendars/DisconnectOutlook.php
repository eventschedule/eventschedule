<?php

namespace App\Actions\Calendars;

use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Calendars\MicrosoftCalendarService;
use Illuminate\Support\Facades\Log;

/**
 * Lets go of a person's Outlook connection: the subscriptions at Outlook, then every token, cursor
 * and sync record here (MicrosoftCalendarService::forgetAuthorization()). Outlook not answering does not
 * keep the connection.
 */
final class DisconnectOutlook
{
    public function __construct(private readonly MicrosoftCalendarService $microsoftCalendarService) {}

    public function handle(User $user): void
    {
        try {
            $this->microsoftCalendarService->forgetAuthorization($user, true);
        } catch (\Exception $e) {
            Log::warning('Failed to clean up during Outlook Calendar disconnect', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        $user->update([
            'microsoft_id' => null,
            'microsoft_token' => null,
            'microsoft_refresh_token' => null,
            'microsoft_token_expires_at' => null,
        ]);

        AuditService::log(AuditService::MICROSOFT_CALENDAR_DISCONNECT, $user->id, 'User', $user->id);
    }
}
