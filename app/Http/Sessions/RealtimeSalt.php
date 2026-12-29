<?php

namespace App\Http\Sessions;

use Illuminate\Http\Request;

/**
 * What an owner's live view salts a visitor's handle with (App\Services\Realtime\ScheduleRealtime): a
 * row's handle is a hash made with this, so it means nothing outside the session that is looking,
 * not to another owner, and not to the same owner tomorrow or on another device.
 */
final class RealtimeSalt
{
    private const KEY = 'realtime_owner_salt';

    public static function of(Request $request): string
    {
        $session = $request->session();

        if (! is_string($session->get(self::KEY)) || $session->get(self::KEY) === '') {
            $session->put(self::KEY, bin2hex(random_bytes(16)));
        }

        return $session->get(self::KEY);
    }
}
