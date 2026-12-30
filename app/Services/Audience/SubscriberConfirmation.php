<?php

namespace App\Services\Audience;

use App\Jobs\SendQueuedEmail;
use App\Mail\SubscriptionConfirmation;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Queue\UrgentQueue;

/**
 * The double opt-in email for an account-less subscriber: sent when somebody signs up on a
 * schedule's public forms (RoleSubscriberController::store()) and, on a schedule that reviews its
 * sign-ups, when the owner approves one (RoleSubscriberReviewController::approve()).
 */
final class SubscriberConfirmation
{
    public static function send(Role $role, RoleSubscriber $subscriber): void
    {
        // A fresh single-use token per send, so an earlier confirmation email stops working the
        // moment a newer one goes out. A confirmation sent is the end of a review: a sign-up held
        // while the owner reviewed, sent one after review was turned off, is no longer waiting.
        $subscriber->forceFill(['confirm_token' => RoleSubscriber::newToken(), 'held_at' => null])->save();

        // roleId is passed so it goes out from the schedule's own SMTP where one is configured.
        //
        // The try/catch is not defensive padding. This used to read "Queued, never Mail::send(),
        // so a synchronous send cannot block the request on SMTP" - which is exactly backwards on
        // the install it named. Under QUEUE_CONNECTION=sync (the .env.example default, so most
        // selfhost installs) dispatch() IS the send: SyncQueue runs handle() inline and rethrows,
        // SendQueuedEmail has no catch of its own, and on selfhost RoleMailerService::sendForRole()
        // takes its non-role-mailer branch whose Mail::send() sits outside that method's try. So a
        // dead or misconfigured SMTP host rendered a 500 to an anonymous visitor on a public form -
        // with the transport exception on the page wherever APP_DEBUG is on - for a subscriber row
        // that had already been committed a few lines above.
        //
        // Swallowed to the same neutral response every other outcome returns, so a send failure
        // reveals nothing either. It is reported, so it is not silent.
        //
        // Residual, deliberately not chased here: under sync the SMTP round trip is still inside
        // the request, and store()'s already-confirmed branch is the one path that skips this call,
        // so response LATENCY still distinguishes "already a confirmed subscriber" from every other
        // state. Closing that means deferring the send past the response, which on sync would take
        // it out of the queue the tests fake and off the retry path queue-backed installs rely on.
        // The response body is identical in every case, which is the enumeration vector that
        // matters for an endpoint reachable on every schedule page.
        try {
            self::dispatch($role, $subscriber, self::mailable($role, $subscriber), UrgentQueue::open());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * The same email once more, for a sign-up nobody confirmed (app:remind-unconfirmed-subscribers).
     * It carries the link the first one did, so whichever of the two is opened works. False when it
     * could not be sent, for the command to let go of its claim.
     */
    public static function remind(Role $role, RoleSubscriber $subscriber): bool
    {
        try {
            self::dispatch($role, $subscriber, self::mailable($role, $subscriber)->asReminder());

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private static function mailable(Role $role, RoleSubscriber $subscriber): SubscriptionConfirmation
    {
        return new SubscriptionConfirmation(
            $role,
            $subscriber,
            route('subscriber.show_confirm', ['token' => $subscriber->confirm_token]),
            route('subscriber.show_unsubscribe', ['token' => $subscriber->token]),
        );
    }

    private static function dispatch(Role $role, RoleSubscriber $subscriber, SubscriptionConfirmation $mailable, ?string $queue = null): void
    {
        SendQueuedEmail::dispatch(
            $mailable,
            $subscriber->email,
            $role->id,
            $subscriber->locale ?: ($role->language_code ?: app()->getLocale()),
        )->onQueue($queue);
    }
}
