<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * How this browser last signed in, so the login page can mark that button. Not sensitive (it names
 * a method, never an account), so it lives a year.
 */
final class LastSignInMethod
{
    public const COOKIE = 'last_login_method';

    public const METHODS = ['password', 'google', 'facebook'];

    public static function remember(string $method): void
    {
        if (in_array($method, self::METHODS, true)) {
            Cookie::queue(self::COOKIE, $method, 60 * 24 * 365);
        }
    }

    public static function of(Request $request): ?string
    {
        $method = $request->cookie(self::COOKIE);

        return is_string($method) && in_array($method, self::METHODS, true) ? $method : null;
    }
}
