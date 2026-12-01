<?php

namespace App\Services\Ticketing;

use App\Models\Event;
use Carbon\Carbon;

/**
 * Where and when a pass is scanned (PassRedemptionService): the event at the door, the zone its
 * dates are read in (the event's own schedule, not the pass's home), the local day as a date and
 * as a string, and the instant, as given and in UTC.
 */
final readonly class DoorMoment
{
    public function __construct(
        public Event $event,
        public string $tz,
        public Carbon $day,
        public string $today,
        public Carbon $now,
        public Carbon $nowUtc,
    ) {}
}
