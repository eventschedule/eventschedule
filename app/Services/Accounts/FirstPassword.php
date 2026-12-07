<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Services\Admin\AuditService;
use App\Utils\TimezoneUtils;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The first password of an account that was made without one.
 */
final class FirstPassword
{
    /** The account is a real one from here on. */
    public static function set(User $user, string $password, mixed $requestTimezone, ?string $fallbackName): void
    {
        $user->forceFill(self::attributes($user, $password, $requestTimezone, $fallbackName))->save();

        AuditService::log(AuditService::AUTH_REGISTER, $user->id);
    }

    /**
     * The attributes that turn a passwordless stub into a real account.
     *
     * Shared by the two subscriber doors that do it - the optional field on the confirm page and the one-shot
     * form on /sub/done - so a preference added to one can never go missing from the other.
     *
     * Timezone and language are resolved from the USER row in one place: deriving use_24_hour_time
     * from a different expression than the one stored meant a claim with JavaScript off saved
     * America/New_York while detect_24_hour_time() saw null and left the preference unset.
     */
    private static function attributes(User $user, string $password, mixed $requestTimezone, ?string $fallbackName): array
    {
        // is_string(): input() hands back `timezone[]=x` as an array untouched, and this feeds a
        // string column and detect_24_hour_time().
        // TimezoneUtils stores the listed name for a browser alias (Asia/Calcutta), which the
        // schedule form's timezone select has no option for.
        $timezone = $user->timezone
            ?: (TimezoneUtils::canonicalize(is_string($requestTimezone) ? $requestTimezone : null) ?? 'America/New_York');
        $languageCode = is_valid_language_code($user->language_code) ? $user->language_code : 'en';

        $attributes = [
            'password' => Hash::make($password),
            // The confirm link proved the mailbox, so this is verified in the same sense a
            // registration verification code makes it verified. It is also load-bearing:
            // EnsureEmailIsVerified is appended to the whole web middleware group in
            // bootstrap/app.php, not merely aliased, so without this every authenticated page
            // bounces to verification.notice.
            'email_verified_at' => $user->email_verified_at ?: now(),
            'remember_token' => Str::random(60),
            'timezone' => $timezone,
            'use_24_hour_time' => detect_24_hour_time($timezone, $languageCode),
        ];

        // Never overwrite a name the account already has - an imported stub can carry a real one
        // while the subscription row is blank, and the reverse.
        $fallbackName = is_string($fallbackName) ? trim($fallbackName) : '';

        if ($fallbackName !== '' && trim((string) $user->name) === '') {
            $attributes['name'] = $fallbackName;
        }

        return $attributes;
    }
}
