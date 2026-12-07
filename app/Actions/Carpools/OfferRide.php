<?php

namespace App\Actions\Carpools;

use App\Models\CarpoolOffer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Put a ride on an event's board: one a driver a way there, and there and back is both ways. The
 * door has decided that the visitor may, that the night is one of the event's, and that it is not
 * too late.
 */
final class OfferRide
{
    public function handle(OfferRideInput $input): CarpoolOffer|RideRefused
    {
        try {
            return DB::transaction(function () use ($input) {
                $directionsToCheck = match ($input->direction) {
                    'round_trip' => ['round_trip', 'to_event', 'from_event'],
                    'to_event' => ['to_event', 'round_trip'],
                    'from_event' => ['from_event', 'round_trip'],
                };

                $existingOffer = CarpoolOffer::where('event_id', $input->event->id)
                    ->where('user_id', $input->driver->id)
                    ->whereIn('direction', $directionsToCheck)
                    ->where('status', 'active')
                    ->when($input->eventDate, fn ($q) => $q->where('event_date', $input->eventDate))
                    ->when(! $input->eventDate, fn ($q) => $q->whereNull('event_date'))
                    ->lockForUpdate()
                    ->exists();

                if ($existingOffer) {
                    return new RideRefused(RideRefused::ALREADY_OFFERED);
                }

                return CarpoolOffer::create([
                    'event_id' => $input->event->id,
                    'user_id' => $input->driver->id,
                    'role_id' => $input->role->id,
                    'event_date' => $input->eventDate,
                    'direction' => $input->direction,
                    'city' => $input->city,
                    'departure_time' => $input->departureTime,
                    'meeting_point' => $input->meetingPoint,
                    'total_spots' => $input->totalSpots,
                    'note' => $input->note,
                ]);
            });
        } catch (QueryException $e) {
            report($e);

            return new RideRefused(RideRefused::FAILED);
        }
    }
}
