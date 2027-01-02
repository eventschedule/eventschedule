<?php

namespace App\Mail;

use App\Services\Setups\SetupLinks;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "We got your request": the first mail of "Describe it" (App\Services\Setups\SetupCodes). It goes to
 * an address nobody has shown to be theirs, so it holds NOTHING of what was sent: no words, no
 * picture, no name. Otherwise the box would mail a stranger whatever a stranger typed.
 *
 * The button opens the page with the code filled in, and that page shows what was sent only once the
 * address is confirmed (`?mail`, App\View\Setups\SetupPage), for the same reason. The code rides behind the #, which no server is
 * sent and no log keeps, and opening the page confirms nothing: that is the press on it.
 */
class SetupCode extends Mailable
{
    /** @param  string|null  $code  null for an account that signs in on the sign-in page instead */
    public function __construct(private string $secret, private ?string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code !== null
            ? __('messages.describe_mail1_subject', ['code' => $this->code])
            : __('messages.describe_mail1_subject_sign_in'));
    }

    public function content(): Content
    {
        $page = SetupLinks::page($this->secret).'?mail';

        return new Content(view: 'emails.setup_code', text: 'emails.setup_code_text', with: [
            'code' => $this->code,
            'url' => $this->code !== null ? $page.'#'.$this->code : $page,
        ]);
    }
}
