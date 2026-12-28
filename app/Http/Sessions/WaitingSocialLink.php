<?php

namespace App\Http\Sessions;

use App\Services\Accounts\PendingSocialLink;

/**
 * The provider identity a visitor came back with, waiting for them to sign in to the account that
 * has its address: they prove control of BOTH identities in this one browser session before the two
 * are joined.
 */
final class WaitingSocialLink
{
    public const KEY = 'pending_social_link';

    public static function keep(PendingSocialLink $link): void
    {
        session([self::KEY => $link->toArray()]);
    }

    /** One-shot: taken out of the session whether or not it is then linked. */
    public static function pull(): ?PendingSocialLink
    {
        return PendingSocialLink::fromStored(session()->pull(self::KEY));
    }
}
