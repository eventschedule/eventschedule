<?php

namespace App\Services\Mail;

use App\Mail\InstallMailWorks;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Mail\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Throwable;

/**
 * A test mail from a selfhost admin to their own address, sent while they wait: with the settings
 * they typed (nothing of them is stored here), or with the ones in force. The answer is whether the
 * mail server accepted it, which is as much as anybody can know at this end.
 */
final class InstallMailTest
{
    private const SETTING = 'install_mail_test';

    /** Seconds the server is given for each answer. A port that a host blocks never gives one. */
    public const TIMEOUT = 10;

    /**
     * @param  array<string, mixed>  $settings  as InstallMailSettings::save() takes them
     * @return string|null what went wrong (InstallMailProblem), or null where the server accepted it
     */
    public function typed(User $to, array $settings, #[\SensitiveParameter] ?string $password): ?string
    {
        return $this->send($to, InstallSmtp::to($settings, $password, self::TIMEOUT), $settings['host'], $settings['from_address'], $settings['from_name']);
    }

    /** The settings in force, from .env or from the page. What came of it is kept for the page and the dashboard. */
    public function inForce(User $to): ?string
    {
        $mailers = app('mail.manager');
        $name = (string) config('mail.default');

        try {
            // One of its own, so that the short wait below is this test's alone.
            $mailers->purge($name);
            $transport = $mailers->mailer($name)->getSymfonyTransport();
            $mailers->purge($name);
        } catch (Throwable $e) {
            report($e);

            return $this->remember(InstallMailProblem::UNKNOWN);
        }

        if ($transport instanceof EsmtpTransport && $transport->getStream() instanceof SocketStream) {
            $transport->getStream()->setTimeout(self::TIMEOUT);
        }

        return $this->remember($this->send($to, $transport, self::server(), (string) config('mail.from.address'), (string) config('mail.from.name')));
    }

    /** The server in force, as it is named on the page: its host name, or the mailer's own name. */
    public static function server(): string
    {
        $mailer = (string) config('mail.default');

        return match ($mailer) {
            InstallMailSettings::MAILER => (string) (InstallMailSettings::saved()['host'] ?? ''),
            'smtp' => (string) (config('mail.mailers.smtp.host') ?: parse_url((string) config('mail.mailers.smtp.url'), PHP_URL_HOST)),
            'ses' => 'Amazon SES',
            default => ucfirst($mailer),
        };
    }

    /**
     * The last test of what is in force NOW: a test of settings that were changed since says nothing.
     *
     * @return array{at: int, problem: ?string}|null
     */
    public static function last(): ?array
    {
        $last = json_decode((string) Setting::get(self::SETTING), true);

        return is_array($last) && ($last['of'] ?? null) === self::fingerprint()
            ? ['at' => (int) $last['at'], 'problem' => $last['problem'] ?? null]
            : null;
    }

    /** Keep what a test of the settings in force came to. */
    public function remember(?string $problem): ?string
    {
        Setting::set(self::SETTING, json_encode(['at' => now()->timestamp, 'problem' => $problem, 'of' => self::fingerprint()]));

        return $problem;
    }

    private function send(User $to, TransportInterface $transport, string $server, string $fromAddress, string $fromName): ?string
    {
        $mailer = new Mailer('install-test', app('view'), $transport, app('events'));

        try {
            $mailer->to($to->email)->send(new InstallMailWorks($server, $fromAddress, $fromName));

            return null;
        } catch (Throwable $e) {
            return InstallMailProblem::of($e);
        }
    }

    /** What is in force, as a mark to compare. Holds no secret: the page's version is a hash of an encrypted one. */
    private static function fingerprint(): string
    {
        $mailer = (string) config('mail.default');
        $of = (array) config('mail.mailers.'.$mailer);

        return hash('xxh128', json_encode([
            $mailer, $of['version'] ?? null, $of['url'] ?? null ? 'url' : null, $of['host'] ?? null, $of['port'] ?? null, $of['username'] ?? null, config('mail.from.address'),
        ]));
    }
}
