<?php

namespace App\Actions\Carpools;

use App\Models\CarpoolOffer;
use App\Models\Event;
use App\Models\Role;
use App\Services\Carpools\CarpoolMail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Take a ride off an event's board, by its driver or by the event's own people: whoever was coming
 * along, and whoever had asked to, is cancelled with it and told. The door has decided who may.
 */
final class CancelRide
{
    /**
     * $tellFrom is the schedule the riders hear from; with none, they do not hear. The organizer's
     * word holds whatever state the ride is in.
     */
    public function handle(CarpoolOffer $offer, Event $event, ?Role $tellFrom, bool $byOrganizer = false): ?RideRefused
    {
        $riders = DB::transaction(function () use ($offer, $byOrganizer) {
            $locked = CarpoolOffer::lockForUpdate()->find($offer->id);

            return $locked->status === 'active' || $byOrganizer ? $this->cancel($locked) : null;
        });

        if ($riders === null) {
            return new RideRefused(RideRefused::NOT_ACTIVE);
        }

        // Outside the transaction, after a successful cancellation.
        if ($tellFrom) {
            foreach ($riders as $carpoolRequest) {
                CarpoolMail::send($carpoolRequest->user, $tellFrom, 'carpool_offer_cancelled', $event, $offer, $carpoolRequest);
            }
        }

        return null;
    }

    /** @return Collection the riders' requests as they were: those approved, then those waiting */
    private function cancel(CarpoolOffer $locked): Collection
    {
        $locked->update(['status' => 'cancelled']);

        $pendingRequests = $locked->pendingRequests()->with('user')->get();
        $approvedRequests = $locked->approvedRequests()->with('user')->get();
        $locked->requests()->whereIn('status', ['pending', 'approved'])->update(['status' => 'cancelled']);

        return $approvedRequests->toBase()->concat($pendingRequests);
    }
}
