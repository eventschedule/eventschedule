<?php

namespace App\Http\Sessions;

use App\Models\Event;
use Illuminate\Http\Request;

/**
 * Whether this visitor has given an event's password in this session. RoleGuestController writes
 * the mark; Controllers\Traits\ReadsUnlockedEvents lists every event a session has unlocked.
 */
final class EventPasswords
{
    private const KEY = 'event_password_';

    public static function given(Request $request, Event $event): bool
    {
        return $request->session()->has(self::KEY.$event->id);
    }
}
