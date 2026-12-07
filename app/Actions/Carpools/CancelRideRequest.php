<?php

namespace App\Actions\Carpools;

use App\Models\CarpoolRequest;
use App\Models\Event;
use App\Models\Role;
use App\Services\Carpools\CarpoolMail;
use Illuminate\Support\Facades\DB;

/** A rider withdraws. A driver who had said yes is told. The door has decided who may. */
final class CancelRideRequest
{
    public function handle(CarpoolRequest $carpoolRequest, Event $event, Role $role): ?RideRefused
    {
        $result = DB::transaction(function () use ($carpoolRequest) {
            $locked = CarpoolRequest::lockForUpdate()->find($carpoolRequest->id);
            if (! in_array($locked->status, ['pending', 'approved'])) {
                return null;
            }
            $wasApproved = $locked->status === 'approved';
            $locked->status = 'cancelled';
            $locked->save();

            return $wasApproved;
        });

        if ($result === null) {
            return new RideRefused(RideRefused::NOT_PENDING);
        }

        // Notify driver if rider was already approved
        if ($result) {
            $offer = $carpoolRequest->offer;
            CarpoolMail::send($offer->user, $role, 'carpool_request_cancelled', $event, $offer, $carpoolRequest);
        }

        return null;
    }
}
