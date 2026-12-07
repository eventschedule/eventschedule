<?php

namespace App\Actions\Carpools;

use App\Models\CarpoolOffer;
use Illuminate\Support\Facades\DB;

/** A driver changes how many fit: never fewer than are coming along. The door has decided who may. */
final class ChangeRideSpots
{
    public function handle(CarpoolOffer $offer, int $newSpots): ?RideRefused
    {
        return DB::transaction(function () use ($offer, $newSpots) {
            $locked = CarpoolOffer::lockForUpdate()->find($offer->id);

            if ($locked->status !== 'active') {
                return new RideRefused(RideRefused::NOT_ACTIVE);
            }

            $approvedCount = $locked->approvedRequests()->count();

            if ($newSpots < $approvedCount) {
                return new RideRefused(RideRefused::BELOW_APPROVED);
            }

            $locked->total_spots = $newSpots;
            $locked->save();

            return null;
        });
    }
}
