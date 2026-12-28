<?php

namespace App\Http\Sessions;

use App\Services\Events\ToolHandoff;

/**
 * The free tool's work (ToolHandoff) a visitor is on the way to an event form with: its token,
 * kept in the session through sign-up and the first schedule.
 */
final class WaitingHandoff
{
    public const KEY = 'pending_handoff';

    /** Where an agenda's token waited before the flyer maker shared the hand-off, read for a session from then. */
    private const LEGACY_KEY = 'pending_agenda';

    /** Keeps a token from the sign-up page's address (`?agenda=` or `?flyer=`) for the first schedule. */
    public static function keepFromSignUp(array $query): void
    {
        if ($token = ToolHandoff::tokenIn($query)) {
            self::keep($token);
        }
    }

    public static function keep(string $token): void
    {
        session([self::KEY => $token]);
    }

    public static function exists(): bool
    {
        return ToolHandoff::isToken(session(self::KEY)) || ToolHandoff::isToken(session(self::LEGACY_KEY));
    }

    /** What is waiting, or null; it stays there. */
    public static function find(): ?array
    {
        return ToolHandoff::find(session(self::KEY) ?? session(self::LEGACY_KEY));
    }

    /** Its kind, for the sign-up page's note, or null. */
    public static function kind(): ?string
    {
        return self::find()['kind'] ?? null;
    }

    /** Takes the waiting token out of the session: a token-shaped one, or null. */
    public static function pull(): ?string
    {
        $token = session()->pull(self::KEY) ?? session()->pull(self::LEGACY_KEY);

        return ToolHandoff::isToken($token) ? $token : null;
    }
}
