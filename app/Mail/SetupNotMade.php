<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The second mail of "Describe it" when no schedule was made: the two ordinary ways, and no reason (App\Actions\Setups\TellHowItEnded). */
class SetupNotMade extends Mailable
{
    use Queueable;

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('messages.describe_mail2_other_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.setup_not_made', text: 'emails.setup_not_made_text', with: [
            'start' => app_url(route('new', ['type' => 'talent'], false)),
            'flyer' => marketing_url('/#upload'),
        ]);
    }
}
