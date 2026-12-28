<?php

namespace App\Services\Accounts;

/** Why a password did not sign anybody in beside a guest form. */
final readonly class PasswordSignInRefused
{
    public const LOCKED = 'locked';

    public const WRONG = 'wrong';

    public const BLOCKED = 'blocked';

    /** The sign-in page asks for the code; a password alone is not enough. */
    public const TWO_FACTOR = 'two_factor';

    /**
     * @param  self::*  $code
     * @param  int  $seconds  until a locked account may be tried again
     */
    public function __construct(public string $code, public int $seconds = 0) {}
}
