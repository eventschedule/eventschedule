<?php

namespace App\Mail;

use App\Mail\Concerns\ResolvesScheduleSender;
use App\Models\Role;
use App\Models\RoleSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Sent when somebody gives a schedule their email address on the guest portal, and once more a day
 * later when they have not confirmed (asReminder(), app:remind-unconfirmed-subscribers).
 *
 * This is the confirm step of a single-opt-in flow: the visitor's experience is one form and one
 * click, but App\Services\Audience\AudienceResolver only ever mails rows with confirmed_at set. The repo has no bounce,
 * complaint or suppression handling anywhere, so an address typed in by somebody else has to cost
 * two stray messages at the most rather than a permanent subscription.
 *
 * Transactional, so it deliberately does NOT go through ScheduleLimits::canSendAudienceMail(): gating it
 * would withhold the confirmation step from exactly the unverified schedules that most need it.
 */
class SubscriptionConfirmation extends Mailable
{
    use Queueable, ResolvesScheduleSender, SerializesModels;

    /**
     * A property with a default, not a constructor argument: mail queued before this existed is
     * read back without the constructor, and would leave an argument unset.
     */
    public bool $reminder = false;

    public function __construct(
        public Role $role,
        public RoleSubscriber $subscriber,
        public string $confirmUrl,
        public string $unsubscribeUrl,
    ) {}

    public function asReminder(): static
    {
        $this->reminder = true;

        return $this;
    }

    /** Lets a mail app offer its own unsubscribe, which stops the reminder and the link too. */
    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __($this->reminder ? 'messages.subscription_reminder_subject' : 'messages.subscription_confirm_subject', ['schedule' => $this->role->name]),
            from: $this->scheduleFrom($this->role),
            replyTo: $this->scheduleReplyTo($this->role),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.subscription_confirmation',
            text: 'emails.subscription_confirmation_text',
            with: [
            ],
        );
    }
}
