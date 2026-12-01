<?php

namespace App\Services\Mail;

/**
 * The signed opt-out links mail carries: an account's (users.is_subscribed) and a schedule contact
 * address's (roles.is_subscribed), each an HMAC of the base64 address under the app key, which
 * RoleUnsubscribeController verifies before it writes anything.
 */
final class UnsubscribeLinks
{
    /**
     * Generate an HMAC signature for an unsubscribe email token
     */
    public static function signEmail(string $email): string
    {
        return hash_hmac('sha256', $email, config('app.key'));
    }

    /**
     * Verify an HMAC signature for an unsubscribe email token
     */
    public static function verifyEmailSignature(string $email, string $signature): bool
    {
        return hash_equals(self::signEmail($email), $signature);
    }

    /**
     * The signed link to the account-wide email opt-out (users.is_subscribed). Signed over the
     * BASE64 value, which is what RoleUnsubscribeController::signedUnsubscribeEmail() verifies. $lang only
     * picks the language of the confirm page and is not covered by the signature.
     *
     * Serves as both the footer link and the List-Unsubscribe header: the GET confirms, and a
     * mail client's RFC 8058 one-click POST to the same URL acts.
     */
    public static function userUnsubscribeUrl(string $email, ?string $lang = null): string
    {
        $encodedEmail = base64_encode($email);

        return route('user.unsubscribe', array_filter([
            'email' => $encodedEmail,
            'sig' => self::signEmail($encodedEmail),
            'lang' => $lang,
        ]));
    }

    /**
     * The RFC 8058 one-click opt-out for a SCHEDULE'S contact address (roles.is_subscribed): what
     * a claim invitation or a schedule verification email puts in its List-Unsubscribe header.
     * Signed over the base64 value like userUnsubscribeUrl(); the route is CSRF-exempt because a
     * mail client's POST carries no session, and an unsigned POST writes nothing.
     */
    public static function roleUnsubscribeOneClickUrl(string $email): string
    {
        $encodedEmail = base64_encode($email);

        return route('role.unsubscribe.one_click', [
            'email' => $encodedEmail,
            'sig' => self::signEmail($encodedEmail),
        ]);
    }
}
