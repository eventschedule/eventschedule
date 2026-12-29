<?php

namespace App\Http\Sessions;

use Illuminate\Http\Request;

/**
 * The secret a calendar connection is started with and must come back with, so that nobody can
 * finish another person's (Google and Outlook, one at a time each).
 */
final class CalendarOAuthState
{
    public const GOOGLE = 'google_oauth_state';

    public const MICROSOFT = 'microsoft_oauth_state';

    /** A new one, for the address the person is sent to. The last one issued is the one that counts. */
    public static function issue(Request $request, string $provider): string
    {
        $state = bin2hex(random_bytes(32));
        $request->session()->put($provider, $state);

        return $state;
    }

    /** Whether the provider's answer carries the one this session was sent with. Spent by asking. */
    public static function matches(Request $request, string $provider): bool
    {
        $expected = $request->session()->pull($provider);

        return $expected && hash_equals($expected, (string) $request->get('state'));
    }
}
