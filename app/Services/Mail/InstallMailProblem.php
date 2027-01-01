<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Why a mail server did not take a test, as one of a few things somebody can act on. The exception's
 * own words never leave this class: they quote the server, and can hold an address or a sign-in.
 */
final class InstallMailProblem
{
    public const NO_SUCH_SERVER = 'no_such_server';

    public const REFUSED = 'refused';

    public const NO_ANSWER = 'no_answer';

    public const SECURITY = 'security';

    public const CERTIFICATE = 'certificate';

    public const SIGN_IN = 'sign_in';

    public const SENDER = 'sender';

    public const RECIPIENT = 'recipient';

    public const LATER = 'later';

    public const UNKNOWN = 'unknown';

    public const ALL = [
        self::NO_SUCH_SERVER, self::REFUSED, self::NO_ANSWER, self::SECURITY, self::CERTIFICATE,
        self::SIGN_IN, self::SENDER, self::RECIPIENT, self::LATER, self::UNKNOWN,
    ];

    public static function of(Throwable $e): string
    {
        $words = strtolower($e->getMessage().' '.$e->getPrevious()?->getMessage());
        $says = fn (string ...$any) => array_filter($any, fn ($one) => str_contains($words, $one)) !== [];

        return match (true) {
            $says('getaddrinfo', 'name or service not known', 'nodename nor servname', 'no address associated') => self::NO_SUCH_SERVER,
            $says('certificate verify', 'did not match expected cn') => self::CERTIFICATE,
            $says('starttls', 'tls required', 'wrong version number', 'ssl operation failed', 'enable crypto') => self::SECURITY,
            // Port 465 waits for SSL: met without it, the server says nothing at all or hangs up.
            preg_match('#connection to "(?!ssl://)[^"]*:465"#', $words) === 1 => self::SECURITY,
            $says('connection refused') => self::REFUSED,
            $says('timed out', 'unreachable', 'no route to host', 'could not be established') => self::NO_ANSWER,
            default => self::ofAnswer($e),
        };
    }

    /** What the server answered, by its code and by what it had been asked. */
    private static function ofAnswer(Throwable $e): string
    {
        $code = (int) $e->getCode();
        $asked = self::lastAsked($e);

        return match (true) {
            $code >= 400 && $code < 500 => self::LATER,
            // 530: it takes no mail before a sign-in.
            $asked === 'AUTH' || in_array($code, [530, 534, 535, 538], true) => self::SIGN_IN,
            $code < 500 => self::UNKNOWN,
            $asked === 'RCPT' => self::RECIPIENT,
            in_array($asked, ['MAIL', 'DATA', '.'], true) => self::SENDER,
            default => self::UNKNOWN,
        };
    }

    /** The last command of the conversation, which Symfony keeps with the exception. It holds the sign-in: never log it. */
    private static function lastAsked(Throwable $e): ?string
    {
        if (! $e instanceof TransportExceptionInterface) {
            return null;
        }

        preg_match_all('/^\[[^\]]*\] > (EHLO|HELO|STARTTLS|AUTH|MAIL|RCPT|DATA|\.)(?=\s|$)/m', $e->getDebug(), $asked);

        return array_pop($asked[1]);
    }
}
