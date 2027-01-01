<?php

namespace App\Services\Mail;

/**
 * Who a selfhost admin may send mail through without knowing what a mail server is: for each, the
 * server's details, and what has to be typed. Nothing here is asked of anybody: it is a list.
 *
 * `user`: `address` is the person's own email address, which is the sender too; `login` a user name
 * the service gives out; `token` the key over again; any other value is the name itself.
 * `secret`: `app` is an app password, `key` an API key, `smtp` a password made for sending.
 */
final class InstallMailProviders
{
    public const OTHER = 'other';

    private const ACCOUNTS = [
        'gmail' => ['name' => 'Gmail', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'address', 'secret' => 'app', 'url' => 'https://myaccount.google.com/apppasswords'],
        'icloud' => ['name' => 'iCloud Mail', 'host' => 'smtp.mail.me.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'address', 'secret' => 'app', 'url' => 'https://account.apple.com/account/manage'],
        'yahoo' => ['name' => 'Yahoo Mail', 'host' => 'smtp.mail.yahoo.com', 'port' => 465, 'encryption' => 'ssl', 'user' => 'address', 'secret' => 'app', 'url' => 'https://login.yahoo.com/account/security'],
        'fastmail' => ['name' => 'Fastmail', 'host' => 'smtp.fastmail.com', 'port' => 465, 'encryption' => 'ssl', 'user' => 'address', 'secret' => 'app', 'url' => 'https://app.fastmail.com/settings/security'],
    ];

    private const SERVICES = [
        'ses' => ['name' => 'Amazon SES', 'host' => '', 'port' => 587, 'encryption' => 'tls', 'user' => 'login', 'secret' => 'smtp', 'url' => 'https://console.aws.amazon.com/ses/home#/smtp', 'example' => 'email-smtp.us-east-1.amazonaws.com'],
        'brevo' => ['name' => 'Brevo', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'login', 'secret' => 'smtp', 'url' => 'https://app.brevo.com/settings/keys/smtp'],
        'mailgun' => ['name' => 'Mailgun', 'host' => 'smtp.mailgun.org', 'port' => 587, 'encryption' => 'tls', 'user' => 'login', 'secret' => 'smtp', 'url' => 'https://app.mailgun.com/'],
        'mailjet' => ['name' => 'Mailjet', 'host' => 'in-v3.mailjet.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'login', 'secret' => 'smtp', 'url' => 'https://app.mailjet.com/account/apikeys'],
        'postmark' => ['name' => 'Postmark', 'host' => 'smtp.postmarkapp.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'token', 'secret' => 'key', 'url' => 'https://account.postmarkapp.com/servers'],
        'resend' => ['name' => 'Resend', 'host' => 'smtp.resend.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'resend', 'secret' => 'key', 'url' => 'https://resend.com/api-keys'],
        'sendgrid' => ['name' => 'SendGrid', 'host' => 'smtp.sendgrid.net', 'port' => 587, 'encryption' => 'tls', 'user' => 'apikey', 'secret' => 'key', 'url' => 'https://app.sendgrid.com/settings/api_keys'],
        'smtp2go' => ['name' => 'SMTP2GO', 'host' => 'mail.smtp2go.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'login', 'secret' => 'smtp', 'url' => 'https://app.smtp2go.com/'],
    ];

    /** @return array<string, array<string, mixed>> a mailbox somebody already has */
    public static function accounts(): array
    {
        return self::ACCOUNTS;
    }

    /** @return array<string, array<string, mixed>> a service that sends mail for a site */
    public static function services(): array
    {
        return self::SERVICES;
    }

    /** @return array<string, mixed>|null null for "Other", and for a key that is not in the list */
    public static function find(?string $key): ?array
    {
        return (self::ACCOUNTS + self::SERVICES)[$key] ?? null;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return [...array_keys(self::ACCOUNTS + self::SERVICES), self::OTHER];
    }

    /** Whether the provider's user name is not typed but follows from its key. */
    public static function namesItself(array $provider): bool
    {
        return ! in_array($provider['user'], ['address', 'login'], true);
    }

    /**
     * The user name to keep. Where it is the secret over again (`token`) it is left empty, because a
     * user name is kept and printed as it is; signIn() puts it back.
     */
    public static function username(array $provider, ?string $typed): string
    {
        return match ($provider['user']) {
            'address', 'login' => trim((string) $typed),
            'token' => '',
            default => $provider['user'],
        };
    }

    /** The user name to sign in with. */
    public static function signIn(array $settings, #[\SensitiveParameter] ?string $password): string
    {
        $isToken = (self::find($settings['provider'] ?? null)['user'] ?? null) === 'token';

        return (string) ($isToken ? $password : ($settings['username'] ?? ''));
    }
}
