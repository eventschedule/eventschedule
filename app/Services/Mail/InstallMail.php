<?php

namespace App\Services\Mail;

/**
 * Whether mail leaves this install at all: what a page asks before it says that something was sent.
 *
 * The hosted install always sends. A selfhost install sends once MAIL_MAILER names a real transport;
 * until then (it ships as `log`) every message is written to storage/logs/laravel.log and nobody gets
 * it. A schedule's own mail server is a hosted setting (RoleMailerService::shouldUseRoleMailer()), so
 * it makes no difference here. Whether a schedule on hosted may send what is asked of it is
 * EmailService::canSendScheduleMail()'s question, not this one.
 */
final class InstallMail
{
    public static function sends(): bool
    {
        $mailer = config('mail.default');

        return config('app.hosted')
            || ! in_array($mailer, [null, '', 'log', 'array'], true)
            // The suite's own mailer, which keeps what was sent for a test to read.
            || ($mailer === 'array' && config('app.is_testing'));
    }

    /** Where somebody is sent to set mail up. The one place to change when the app has a page for it. */
    public static function setupUrl(): string
    {
        return marketing_url('/docs/selfhost/email#smtp');
    }

    /** Whether a message that could not leave is in the log, where whoever runs the server can read it. */
    public static function keepsALog(): bool
    {
        return ! self::sends() && config('mail.default') === 'log';
    }
}
