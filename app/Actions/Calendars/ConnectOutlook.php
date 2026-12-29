<?php

namespace App\Actions\Calendars;

use App\Models\User;
use App\Services\Admin\AuditService;

/** Keeps what Outlook answered when a person connected their calendar. */
final class ConnectOutlook
{
    /** @param  array<string, mixed>  $token  as MicrosoftCalendarService::getAccessToken() gives it */
    public function handle(User $user, array $token): void
    {
        $user->update([
            'microsoft_id' => ! empty($token['id_token']) ? self::accountId($token['id_token']) : null,
            'microsoft_token' => $token['access_token'],
            'microsoft_refresh_token' => $token['refresh_token'] ?? null,
            'microsoft_token_expires_at' => now()->addSeconds($token['expires_in'] ?? 3600),
        ]);

        AuditService::log(AuditService::MICROSOFT_CALENDAR_CONNECT, $user->id, 'User', $user->id);
    }

    /** Whose account it is, from the id_token (base64url), or null when it cannot be read. */
    private static function accountId(string $idToken): ?string
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            return null;
        }

        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);

        return $payload['sub'] ?? null;
    }
}
