<?php

namespace App\Services\Carpools;

use App\Jobs\SendQueuedEmail;
use App\Mail\CarpoolNotification;
use Illuminate\Support\Facades\Log;

/**
 * Tells a driver or a rider what happened to a ride, in the mail of the schedule whose board it is
 * on. Somebody who unsubscribed hears nothing, the demo sends nothing, and on hosted only a
 * schedule with its own mail server sends at all.
 */
final class CarpoolMail
{
    public static function send($recipient, $role, $type, $event, $offer, $carpoolRequest = null): void
    {
        if (is_demo_role($role)) {
            return;
        }

        // Loose, never `=== false`: users.is_subscribed has no cast, so an opted-out row reads as
        // int 0 and a strict check let every carpool email through after an unsubscribe.
        if (! $recipient->is_subscribed) {
            return;
        }

        // Check if email sending is possible
        if (config('app.hosted')) {
            if (! $role->hasEmailSettings()) {
                return;
            }
        } else {
            $mailer = config('mail.default');
            if (in_array($mailer, ['log', 'array'])) {
                return;
            }
        }

        try {
            $mailable = new CarpoolNotification($type, $event, $offer, $carpoolRequest, $role, $recipient);

            SendQueuedEmail::dispatch(
                $mailable,
                $recipient->email,
                $role->id,
                $recipient->language_code ?? app()->getLocale()
            );
        } catch (\Exception $e) {
            report($e);
            Log::error('Failed to send carpool notification: '.$e->getMessage(), [
                'type' => $type,
                'offer_id' => $offer->id,
                'recipient_id' => $recipient->id,
            ]);
        }
    }
}
