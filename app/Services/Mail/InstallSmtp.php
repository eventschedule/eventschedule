<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/** The connection to the mail server a selfhost admin typed in (InstallMailSettings, InstallMailTest). */
final class InstallSmtp
{
    /**
     * @param  array<string, mixed>  $settings  provider, host, port, encryption (ssl, tls or none), username
     */
    public static function to(array $settings, #[\SensitiveParameter] ?string $password, int $timeout): EsmtpTransport
    {
        $host = (string) $settings['host'];
        $smtp = new EsmtpTransport(
            filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$host.']' : $host,
            (int) $settings['port'],
            $settings['encryption'] === 'ssl',
        );

        // "STARTTLS" means it: a server that does not offer it is never sent the password in the clear.
        $smtp->setRequireTls($settings['encryption'] === 'tls');
        $smtp->setAutoTls($settings['encryption'] !== 'none');
        $smtp->setUsername(InstallMailProviders::signIn($settings, $password));
        $smtp->setPassword((string) $password);

        if ($name = config('mail.mailers.smtp.local_domain')) {
            $smtp->setLocalDomain($name);
        }

        $stream = $smtp->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout($timeout);
        }

        return $smtp;
    }
}
