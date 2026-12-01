<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DeletedUserNotification extends Notification
{
    use Queueable;

    protected $user;

    /**
     * Create a new notification instance.
     */
    public function __construct($user)
    {
        $this->user = $user;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $user = $this->user;

        return (new MailMessage)
            ->replyTo(config('app.support_email'))
            ->subject(__('messages.user_has_been_deleted'))
            ->line(str_replace(
                ':user',
                $user->name,
                __('messages.user_has_been_deleted_details'))
            )
            ->withSymfonyMessage(function ($message) use ($notifiable) {
                $encodedEmail = base64_encode($notifiable->routeNotificationFor('mail'));
                $unsubscribeUrl = route('user.unsubscribe', ['email' => $encodedEmail, 'sig' => \App\Services\Mail\UnsubscribeLinks::signEmail($encodedEmail)]);
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsubscribeUrl.'>');
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
