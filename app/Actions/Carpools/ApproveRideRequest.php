<?php

namespace App\Actions\Carpools;

use App\Models\CarpoolOffer;
use App\Models\CarpoolRequest;
use App\Models\Event;
use App\Models\Role;
use App\Services\Carpools\CarpoolMail;
use Illuminate\Support\Facades\DB;

/**
 * A driver says yes to somebody who asked for a place, while the ride is on and there is room. The
 * rider is told, with the driver's contact details. The door has decided who may.
 */
final class ApproveRideRequest
{
    public function handle(CarpoolRequest $carpoolRequest, CarpoolOffer $offer, Event $event, Role $role): ?RideRefused
    {
        // Atomically check status, spots and approve
        $refused = DB::transaction(function () use ($offer, $carpoolRequest) {
            $lockedOffer = CarpoolOffer::lockForUpdate()->find($offer->id);
            $lockedRequest = CarpoolRequest::lockForUpdate()->find($carpoolRequest->id);

            if ($lockedOffer->status !== 'active') {
                return new RideRefused(RideRefused::NOT_ACTIVE);
            }

            if ($lockedRequest->status !== 'pending') {
                return new RideRefused(RideRefused::NOT_PENDING);
            }

            $approvedCount = CarpoolRequest::where('carpool_offer_id', $lockedOffer->id)
                ->where('status', 'approved')
                ->count();

            if ($approvedCount >= $lockedOffer->total_spots) {
                return new RideRefused(RideRefused::FULL);
            }

            $lockedRequest->status = 'approved';
            $lockedRequest->save();

            return null;
        });

        // Notify rider with contact info
        if (! $refused) {
            CarpoolMail::send($carpoolRequest->user, $role, 'carpool_request_approved', $event, $offer, $carpoolRequest);
        }

        return $refused;
    }
}
