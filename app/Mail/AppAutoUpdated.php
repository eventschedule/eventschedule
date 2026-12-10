<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * What an automatic update did, to the admins of a selfhost install (App\Services\Updates\AutomaticUpdates):
 * the version it moved to, or why it did not. Account voice.
 */
class AppAutoUpdated extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  array<string, mixed>  $reasonWith  what the reason's sentence names */
    public function __construct(
        public string $fromVersion,
        public string $toVersion,
        public bool $updated,
        /** Installed, with its migrations or cache clears still to run. */
        public bool $unfinished = false,
        /** Why it did not: a lang key, said in the admin's own language. */
        public string $reason = '',
        public array $reasonWith = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->updated ? 'messages.app_update_auto_mail_updated_subject' : 'messages.app_update_auto_mail_failed_subject', ['host' => $this->host(), 'version' => $this->toVersion]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.app_auto_updated',
            text: 'emails.app_auto_updated_text',
            with: [
                'host' => $this->host(),
                'heading' => $this->envelope()->subject,
                'intro' => __($this->updated ? 'messages.app_update_auto_mail_updated_intro' : 'messages.app_update_auto_mail_failed_intro', ['host' => $this->host(), 'version' => $this->toVersion, 'from' => $this->fromVersion]),
                'why' => $this->updated ? '' : __($this->reason ?: 'messages.app_update_failed', $this->reasonWith),
                'updateUrl' => app_url(route('admin.app_update', [], false)),
            ],
        );
    }

    private function host(): string
    {
        return parse_url((string) config('app.url'), PHP_URL_HOST) ?: (string) config('app.name');
    }
}
