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
}
