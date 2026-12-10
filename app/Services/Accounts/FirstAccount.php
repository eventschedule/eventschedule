<?php

namespace App\Services\Accounts;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The first account of an install, which is its admin: made by the sign-up form
 * (Actions\Accounts\RegisterUser) or by Google or Facebook (SocialAuthController), never by the
 * API's register, which makes an account for a script.
 *
 * "First" is "there is no account at all", asked under one lock that every door making a first
 * account takes, and the account is made inside it: two first sign-ups at once used to both count
 * themselves after both were made (no admin at all, or two). A door asks only when there is no
 * account before it; with one, it makes no admin and takes no lock. A lock it cannot get within
 * its wait (another first sign-up that died holding it, until the lock expires) makes no admin
 * either: never two, and `php artisan app:make-admin` names one.
 */
final class FirstAccount
{
    public const LOCK = 'accounts.first-admin';

    /** Longer than the lock lives, so a lock left by a process that died is waited out. */
    public const WAIT_SECONDS = 15;

    private const LOCK_SECONDS = 10;

    /** How long a door waits for the lock; a test makes it 0. */
    public static int $waitSeconds = self::WAIT_SECONDS;

    /**
     * The account $make makes, told whether it is the install's first, and so its admin.
     *
     * @param  bool  $mayBeAdmin  whether this door, on this install, makes the first account the admin
     * @param  Closure(bool): User  $make
     */
    public static function make(bool $mayBeAdmin, Closure $make): User
    {
        if (! $mayBeAdmin || User::query()->exists()) {
            return $make(false);
        }

        try {
            return Cache::lock(self::LOCK, self::LOCK_SECONDS)->block(self::$waitSeconds, fn () => $make(! User::query()->exists())); // @phpstan-ignore booleanNot.alwaysTrue (asked again inside the lock, after another request may have made the first account)
        } catch (LockTimeoutException $e) {
            return $make(false);
        }
    }
}
