<?php

namespace App\Actions\Calendars;

use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Calendars\GoogleGrant;

/** Keeps what Google answered when a person connected their calendar, and what they allowed. */
final class ConnectGoogle
{
    /**
     * @param  array<string, mixed>  $token  as GoogleCalendarService::getAccessToken() gives it
     * @param  string|null  $granted  the permissions left ticked on Google's screen
     */
    public function handle(User $user, array $token, ?string $granted): void
    {
        $user->update([
            'google_id' => ! empty($token['id_token']) ? GoogleGrant::accountId($token['id_token']) : null,
            'google_token' => $token['access_token'],
            'google_refresh_token' => $token['refresh_token'] ?? null,
            'google_token_expires_at' => now()->addSeconds($token['expires_in']),
        ]);

        // What was granted, so the app knows whether it may write to the calendar
        // (User::googleCanWrite()). Not mass-assignable. Skipped for the moment of a deploy
        // in which the column is not there yet: the connection then reads as one made
        // before grants were recorded, which is how every existing one reads.
        if (User::googleScopesColumnReady()) {
            $user->forceFill(['google_token_scopes' => $granted])->save();
        }

        AuditService::log(AuditService::GOOGLE_CALENDAR_CONNECT, $user->id, 'User', $user->id);
    }
}
