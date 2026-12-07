<?php

namespace App\Actions\Carpools;

use App\Models\CarpoolOffer;
use App\Models\CarpoolRequest;
use App\Models\Event;
use App\Models\Role;
use App\Services\Carpools\CarpoolMail;
use Illuminate\Support\Facades\DB;

/** A driver says no to somebody who asked for a place. The rider is told. The door has decided who may. */
final class DeclineRideRequest
{
    public function handle(CarpoolRequest $carpoolRequest, CarpoolOffer $offer, Event $event, Role $role): ?RideRefused
    {
        $declined = DB::transaction(function () use ($carpoolRequest) {
            $locked = CarpoolRequest::lockForUpdate()->find($carpoolRequest->id);
            if ($locked->status !== 'pending') {
                return false;
            }
            $locked->status = 'declined';
            $locked->save();

            return true;
        });

        if (! $declined) {
            return new RideRefused(RideRefused::NOT_PENDING);
        }

        // Notify rider
        CarpoolMail::send($carpoolRequest->user, $role, 'carpool_request_declined', $event, $offer, $carpoolRequest);

        return null;
    }
}
