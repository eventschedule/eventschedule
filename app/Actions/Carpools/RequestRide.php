<?php

namespace App\Actions\Carpools;

use App\Models\CarpoolOffer;
use App\Models\CarpoolRequest;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Carpools\CarpoolMail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Ask a driver for a place. Asked again after a no, or after withdrawing, it is the same row,
 * waiting again. The driver is told. The door has decided that the visitor may, and that it is not
 * too late.
 */
final class RequestRide
{
    public function handle(CarpoolOffer $offer, Event $event, Role $role, User $user, ?string $message): ?RideRefused
    {
        try {
            $carpoolRequest = DB::transaction(function () use ($offer, $user, $message) {
                $lockedOffer = CarpoolOffer::lockForUpdate()->find($offer->id);

                if ($lockedOffer->status !== 'active') {
                    return new RideRefused(RideRefused::NOT_ACTIVE);
                }

                // Check fullness atomically inside transaction
                $approvedCount = CarpoolRequest::where('carpool_offer_id', $offer->id)
                    ->where('status', 'approved')
                    ->count();
                if ($approvedCount >= $lockedOffer->total_spots) {
                    return new RideRefused(RideRefused::FULL);
                }

                // Check for existing cancelled/declined request and reuse it
                $existing = CarpoolRequest::lockForUpdate()
                    ->where('carpool_offer_id', $offer->id)
                    ->where('user_id', $user->id)
                    ->whereIn('status', ['cancelled', 'declined'])
                    ->first();

                if ($existing) {
                    $existing->status = 'pending';
                    $existing->message = $message;
                    $existing->reminder_sent_at = null;
                    $existing->save();

                    return $existing;
                }

                return CarpoolRequest::create([
                    'carpool_offer_id' => $offer->id,
                    'user_id' => $user->id,
                    'message' => $message,
                ]);
            });
        } catch (QueryException $e) {
            report($e);

            return new RideRefused($e->errorInfo[1] == 1062 ? RideRefused::ALREADY_REQUESTED : RideRefused::FAILED);
        }

        if ($carpoolRequest instanceof RideRefused) {
            return $carpoolRequest;
        }

        // Notify driver
        CarpoolMail::send($offer->user, $role, 'carpool_ride_requested', $event, $offer, $carpoolRequest);

        return null;
    }
}
