<?php

namespace App\Services\Accounts;

use Illuminate\Support\Facades\Cache;

/**
 * The six-digit code mailed to an address before an account is made for it on the website: the
 * sign-up page, the submit page and the booking form all send it, and all ask here whether it is right.
 *
 * Five wrong codes an ADDRESS, over every door together, and none is taken until a new one is sent:
 * the check beside the sign-up page's boxes stopped there while the doors that make the account did
 * not, so they were the way around it. The route limits are per visitor, and whoever guesses has
 * more than one network address.
 *
 * The code is kept under itself (`signup_code_email_{code}` holds the address), so a guess can be
 * somebody else's: it is read and compared first, and taken away only from the address it was sent to.
 *
 * The API's code is not kept here: it lies under its address and its first guess, right or wrong,
 * spends it (ApiAuthController).
 */
final class SignupCodes
{
    public const WRONG = 'wrong';

    public const TOO_MANY = 'too_many';

    /** Wrong codes an address may type before it has to ask for a new one. */
    private const TRIES = 5;

    /** How long a code can be used, and how long wrong ones are remembered: after it there is nothing left to guess at. */
    private const MINUTES = 10;

    /** A new code for this address. Each has its own ten minutes; one sent earlier still works. */
    public function make(string $email): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put('signup_code_email_'.$code, $email, now()->addMinutes(self::MINUTES));

        return $code;
    }

    /** A code has left for this address, so it may try five times again. The door sends at most five an hour. */
    public function sent(string $email): void
    {
        Cache::forget(self::wrongKey($email));
    }

    /**
     * Whether this is a code sent to this address, without using it up.
     *
     * @return self::WRONG|self::TOO_MANY|null why not, or null when it is right
     */
    public function refusal(string $email, string $code): ?string
    {
        $wrongKey = self::wrongKey($email);

        // Counted before it is compared, and taken back when it is right: guesses sent all at once
        // would otherwise each read the count the others had not written yet.
        Cache::add($wrongKey, 0, now()->addMinutes(self::MINUTES));
        if (Cache::increment($wrongKey) > self::TRIES) {
            return self::TOO_MANY;
        }

        if (strtolower((string) Cache::get('signup_code_email_'.$code)) !== strtolower($email)) {
            return self::WRONG;
        }

        Cache::decrement($wrongKey);

        return null;
    }

    /**
     * The same, and a right code is used up: it makes one account.
     *
     * @return self::WRONG|self::TOO_MANY|null why not, or null when it was right
     */
    public function use(string $email, string $code): ?string
    {
        $refusal = $this->refusal($email, $code);

        if ($refusal === null) {
            Cache::forget('signup_code_email_'.$code);
        }

        return $refusal;
    }

    /** @param self::WRONG|self::TOO_MANY $refusal */
    public static function says(string $refusal): string
    {
        return match ($refusal) {
            self::WRONG => __('messages.code_invalid'),
            self::TOO_MANY => __('messages.code_invalid_request_new'),
        };
    }

    private static function wrongKey(string $email): string
    {
        return 'signup_code_checks_'.strtolower($email);
    }
}
