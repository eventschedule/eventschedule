<?php

namespace App\Services\Mail;

use App\Models\Setting;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * The mail server of a selfhost install, where its admin set one up on /admin/email instead of in .env.
 *
 * Which wins: .env does. An install whose MAIL_MAILER names a real mailer is used as it is, and what
 * was saved on the page waits unused (the page says so). Otherwise what the page saved is in force,
 * and it is saved only once its server has accepted a test, so "saved" always means "worked once".
 *
 * How it reaches every process: each boot (web, scheduler, a command) and each queued job asks
 * apply(), which names the mailer `site` as the default. That mailer reads the Setting when it is
 * made, so the password is never in config(), and `php artisan config:cache` cannot write it down.
 * What .env said is kept under mail.configured (config/mail.php), which a cached config keeps too.
 */
final class InstallMailSettings
{
    public const MAILER = 'site';

    private const SETTING = 'install_mail';

    /** Seconds a mail server is given to answer, outside a test (InstallMailTest has its own). */
    private const TIMEOUT = 30;

    /** Whether this install has the page at all: a selfhost one, never the hosted service or the nexus. */
    public static function offered(): bool
    {
        return ! config('app.hosted') && ! config('app.is_nexus');
    }

    /** Where the mail settings in force come from: 'env', 'page', or null while there are none. */
    public static function source(): ?string
    {
        return match (true) {
            self::envSends() => 'env',
            self::offered() && self::inForce() !== null => 'page',
            default => null,
        };
    }

    /** Whether .env names a real mailer. `log` is what it ships with; `array` keeps mail in memory. */
    public static function envSends(): bool
    {
        return ! in_array(self::envMailer(), [null, '', 'log', 'array'], true);
    }

    public static function envMailer(): ?string
    {
        // A config cached by a version before this one has no `configured`.
        return config('mail.configured.default', config('mail.default') === self::MAILER ? 'log' : config('mail.default'));
    }

    /** @return array<string, mixed>|null what the page saved, without its password */
    public static function saved(): ?array
    {
        $saved = json_decode((string) Setting::get(self::SETTING), true);

        if (! is_array($saved) || empty($saved['host'])) {
            return null;
        }

        $saved['has_password'] = ! empty($saved['password']);
        unset($saved['password']);

        return $saved;
    }

    /** The saved password, or null where there is none or this install's key no longer opens it. */
    public static function password(): ?string
    {
        $saved = json_decode((string) Setting::get(self::SETTING), true);

        if (empty($saved['password'])) {
            return null;
        }

        try {
            return Crypt::decryptString($saved['password']);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Whether there is a saved password that cannot be read any more (APP_KEY was changed). */
    public static function passwordIsLost(): bool
    {
        return (self::saved()['has_password'] ?? false) && self::password() === null;
    }

    /**
     * @param  array{provider: string, host: string, port: int, encryption: string, username: string, from_address: string, from_name: string}  $settings
     */
    public static function save(array $settings, #[\SensitiveParameter] ?string $password): void
    {
        Setting::set(self::SETTING, json_encode($settings + [
            'password' => ($password ?? '') === '' ? null : Crypt::encryptString($password),
        ]));

        self::apply();
    }

    public static function forget(): void
    {
        Setting::set(self::SETTING, null);

        self::apply();
    }

    /** Make config() say what is in force now. Asked at boot, before each queued job and after a save. */
    public static function apply(): void
    {
        if (! self::offered()) {
            return;
        }

        $saved = self::envSends() ? null : self::inForce();
        $applied = config('mail.mailers.'.self::MAILER.'.version');
        // Changes with every save, and holds nothing of what was saved: the password in it is encrypted.
        $version = $saved ? hash('xxh128', (string) Setting::get(self::SETTING)) : null;

        if (config()->has('mail.mailers.'.self::MAILER) && $applied === $version) {
            return;
        }

        // Always there: a mail queued while the page's settings were in force names this mailer.
        config(['mail.mailers.'.self::MAILER => ['transport' => self::MAILER, 'version' => $version]]);

        if ($saved) {
            config([
                'mail.default' => self::MAILER,
                'mail.from' => ['address' => $saved['from_address'], 'name' => $saved['from_name']],
            ]);
        } elseif (config('mail.default') === self::MAILER) {
            config(['mail.default' => self::envMailer(), 'mail.from' => config('mail.configured.from', config('mail.from'))]);
        }

        self::forgetMailer();
    }

    /** The `site` mailer's transport (App\Providers\InstallMailServiceProvider registers it). */
    public static function transport(MailManager $mailers): TransportInterface
    {
        $saved = self::inForce();

        // A mail that was queued for this mailer before its settings were taken out.
        return $saved
            ? InstallSmtp::to($saved, self::password(), self::TIMEOUT)
            : $mailers->mailer(self::envMailer() ?: 'log')->getSymfonyTransport();
    }

    /** What the page saved, unless its password is lost: a server that asks for one would refuse every mail. */
    private static function inForce(): ?array
    {
        return self::passwordIsLost() ? null : self::saved();
    }

    private static function forgetMailer(): void
    {
        $mailers = app()->resolved('mail.manager') ? app('mail.manager') : null;

        if ($mailers instanceof MailManager) {
            $mailers->purge(self::MAILER);
        }
    }
}
