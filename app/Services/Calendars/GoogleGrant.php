<?php

namespace App\Services\Calendars;

use Google\Service\Calendar as GoogleCalendar;

/**
 * What Google's consent screen gave: which permissions, and whose account.
 */
final class GoogleGrant
{
    /**
     * Whether what Google granted is enough for where the connection was started. Whole scope
     * names are compared: "calendar.events" contains "calendar" and is a different permission.
     *
     * The import page starts by listing the person's calendars, which takes calendar.readonly
     * (or the whole calendar scope). The full request asks for that and for "edit events", and
     * Google lets a person tick either one alone: with only "edit events" the list answers 403.
     * Anywhere else a connection that can do one of the two is kept, as it always was.
     */
    public static function covers(string $granted, ?string $from): bool
    {
        $scopes = preg_split('/\s+/', trim($granted)) ?: [];
        $listsCalendars = [GoogleCalendar::CALENDAR_READONLY, GoogleCalendar::CALENDAR];

        return (bool) array_intersect($scopes, $from === 'import'
            ? $listsCalendars
            : array_merge($listsCalendars, [GoogleCalendar::CALENDAR_EVENTS]));
    }

    /**
     * Extract Google ID from ID token
     */
    public static function accountId(string $idToken): ?string
    {
        try {
            $parts = explode('.', $idToken);
            if (count($parts) !== 3) {
                return null;
            }

            // A token's parts are base64url: "-" and "_" where base64 has "+" and "/". Read as
            // plain base64 those two are skipped, everything after them shifts, and the payload
            // is no longer JSON. A name with a letter outside ASCII is enough to put one there.
            $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);

            return is_array($payload) && isset($payload['sub']) ? (string) $payload['sub'] : null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
