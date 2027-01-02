<?php

namespace App\Mail;

use App\Models\SetupRequest;
use App\Services\Setups\SetupLinks;
use App\View\Setups\SetupMail;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Your schedule is ready to look at": the second mail of "Describe it" (App\Actions\Setups\TellHowItEnded).
 * Every line of it is ours, from the keys of the request's `result`: nothing the model wrote and none
 * of their words, but the name of the schedule.
 */
class SetupReady extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(private SetupRequest $request) {}

    public static function hasSomethingToShow(SetupRequest $request): bool
    {
        $role = $request->role()->first(['id', 'is_deleted']);

        return $role !== null && ! $role->is_deleted;
    }

    /** Asked again as it leaves: the schedule may have been deleted while the mail stood in the queue. */
    public function send($mailer)
    {
        return self::hasSomethingToShow($this->request) ? parent::send($mailer) : null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('messages.describe_mail2_subject', ['name' => $this->request->role?->name]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.setup_ready', text: 'emails.setup_ready_text', with: [
            'role' => $this->request->role,
            'title' => __('messages.describe_mail2_subject', ['name' => $this->request->role?->name]),
            'url' => SetupLinks::page($this->request),
        ] + SetupMail::of($this->request));
    }
}
