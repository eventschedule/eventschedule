<?php

namespace App\Support;

/**
 * Who the install's own mail is from, for config/mail.php, where .env leaves it open.
 *
 * Plain PHP with no framework in it: a config file is read before there is an app.
 */
final class MailSender
{
    public const NAME = 'Event Schedule';

    /** The names Laravel ships: what an install that never chose one sends as. */
    private const NOT_CHOSEN = ['', 'Laravel', 'Example'];

    public static function name(?string $name): string
    {
        return in_array(trim((string) $name), self::NOT_CHOSEN, true) ? self::NAME : $name;
    }

    /**
     * MAIL_FROM_ADDRESS, or, left empty beside a real mail server (a form of a Docker catalog posts
     * every field, filled or not), an address that server is likely to take: the account it is
     * signed in to with, then one at the install's own domain. Empty, Symfony refuses to send a
     * mail with no From at all, and asking for a new password was a 500.
     */
    public static function address(?string $address, ?string $username, ?string $appUrl): string
    {
        if (trim((string) $address) !== '') {
            return $address;
        }

        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            return $username;
        }

        $host = preg_replace('/^www\./', '', (string) parse_url((string) $appUrl, PHP_URL_HOST));
        $own = 'hello@'.$host;

        return filter_var($host, FILTER_VALIDATE_IP) === false && filter_var($own, FILTER_VALIDATE_EMAIL) ? $own : 'hello@example.com';
    }
}
