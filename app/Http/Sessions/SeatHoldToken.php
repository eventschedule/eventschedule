<?php

namespace App\Http\Sessions;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The visitor's token for the seats they hold (App\Services\Seating\SeatHoldService), kept in the
 * SESSION rather than passed by the client.
 *
 * A client-supplied token would let anyone claim somebody else's held seats simply by guessing or
 * replaying it, and the checkout path trusts this token to decide which seats the buyer is allowed
 * to convert.
 */
final class SeatHoldToken
{
    private const KEY = 'seating_hold_token';

    public static function of(Request $request): string
    {
        $token = $request->session()->get(self::KEY);

        if (! is_string($token) || strlen($token) !== 32) {
            $token = Str::random(32);
            $request->session()->put(self::KEY, $token);
        }

        return $token;
    }
}
