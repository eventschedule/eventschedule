<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A new version is out, to an admin of a selfhost install (App\Services\Updates\UpdateMail). Account voice. */
class AppUpdateAvailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $version,
        public string $installed,
        public string $notesUrl,
        /** What is new in it, sanitized (App\Services\Updates\ReleaseNotes), where that is known. */
        public string $notesHtml = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('messages.app_update_mail_subject', ['version' => $this->version]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.app_update_available',
            text: 'emails.app_update_available_text',
            with: [
                'host' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: (string) config('app.name'),
                'updateUrl' => app_url(route('admin.app_update', [], false)),
                'settingsUrl' => app_url(route('profile.edit', [], false)).'#section-app',
            ],
        );
    }
}
