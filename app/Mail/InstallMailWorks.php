<?php

namespace App\Mail;

use App\Services\Mail\InstallMailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The test a selfhost admin sends from /admin/email to their own address. Account voice. */
class InstallMailWorks extends Mailable
{
    use Queueable;

    public function __construct(
        public string $server,
        public string $fromAddress,
        public string $fromName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->fromAddress, $this->fromName),
            subject: __('messages.site_email_test_subject', ['host' => $this->host()]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.install_mail_works',
            text: 'emails.install_mail_works_text',
            with: [
                'host' => $this->host(),
                'settingsUrl' => InstallMailSettings::offered() ? app_url(route('admin.email', [], false)) : null,
            ],
        );
    }

    private function host(): string
    {
        return parse_url((string) config('app.url'), PHP_URL_HOST) ?: (string) config('app.name');
    }
}
