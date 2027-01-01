<?php

namespace App\Services\Mail;

use Illuminate\Support\Facades\Route;

/**
 * Whether mail leaves this install at all: what a page asks before it says that something was sent.
 *
 * The hosted install always sends. A selfhost install sends once MAIL_MAILER names a real transport,
 * or its admin has set a mail server up on /admin/email (InstallMailSettings); until then (it ships
 * with `log`) every message is written to storage/logs/laravel.log and nobody gets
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

    /**
     * Whether the app has a page to set mail up on: everywhere but where mail is set up by a deploy.
     * Right after an update a server may still hold the routes that the version before cached.
     */
    public static function isSetUpHere(): bool
    {
        return InstallMailSettings::offered() && Route::has('admin.email');
    }

    /** Where whoever runs this install is sent to set mail up. */
    public static function setupUrl(): string
    {
        return self::isSetUpHere() ? route('admin.email') : marketing_url('/docs/selfhost/email#smtp');
    }

    public static function setupLabel(): string
    {
        return __(self::isSetUpHere() ? 'messages.set_up_email' : 'messages.how_to_set_up_email');
    }

    /** Whether a message that could not leave is in the log, where whoever runs the server can read it. */
    public static function keepsALog(): bool
    {
        return ! self::sends() && config('mail.default') === 'log';
    }
}
