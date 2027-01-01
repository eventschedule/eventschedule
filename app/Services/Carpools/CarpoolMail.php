<?php

namespace App\Services\Carpools;

use App\Jobs\SendQueuedEmail;
use App\Mail\CarpoolNotification;
use App\Models\Role;
use App\Models\User;
use App\Services\Mail\InstallMail;
use Illuminate\Support\Facades\Log;

/**
 * Tells a driver or a rider what happened to a ride, in the mail of the schedule whose board it is
 * on. Somebody who unsubscribed hears nothing, the demo sends nothing, and on hosted only a
 * schedule with its own mail server sends at all.
 */
final class CarpoolMail
{
    /**
     * Whether carpool mail of this schedule goes to every one of these people. send() asks it, and
     * so does every sentence that says somebody is told.
     *
     * @param  iterable<int, User>  $recipients
     */
    public static function reaches(iterable $recipients, Role $role): bool
    {
        if (is_demo_role($role) || ! (config('app.hosted') ? $role->hasEmailSettings() : InstallMail::sends())) {
            return false;
        }

        // Loose, never `=== false`: users.is_subscribed has no cast, so an opted-out row reads as
        // int 0 and a strict check let every carpool email through after an unsubscribe.
        return collect($recipients)->every(fn ($recipient) => (bool) $recipient->is_subscribed);
    }

    public static function send($recipient, $role, $type, $event, $offer, $carpoolRequest = null): void
    {
        if (! self::reaches([$recipient], $role)) {
            return;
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
