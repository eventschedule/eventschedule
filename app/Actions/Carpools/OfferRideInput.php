<?php

namespace App\Actions\Carpools;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;

/** A ride offered to an event: as the door has checked it. */
final readonly class OfferRideInput
{
    public function __construct(
        public Event $event,
        public Role $role,
        public User $driver,
        /** @var 'to_event'|'from_event'|'round_trip' as CarpoolOfferRequest validated it */
        public string $direction,
        /** The night of a series it is for; null for an event that happens once. */
        public ?string $eventDate,
        public ?string $city,
        public ?string $departureTime,
        public ?string $meetingPoint,
        public int $totalSpots,
        public ?string $note,
    ) {}
}
