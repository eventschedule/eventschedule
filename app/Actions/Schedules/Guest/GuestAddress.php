<?php

namespace App\Actions\Schedules\Guest;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;

/**
 * What a guest address means, once ResolveGuestPage has resolved it to a page: the schedule, the
 * event (null for the schedule's own page), the sub-schedule the visitor is browsing, the date the
 * page is for ($date, which can be one the visitor did not ask for: an undated event's next
 * occurrence, or a one-off's own day) and the occurrence they did ask for ($requestedOccurrence,
 * which only a real one survives), the schedule an event is shown beside ($otherRole), and the
 * month the page opens on.
 */
final readonly class GuestAddress
{
    public function __construct(
        public Role $role,
        public ?Event $event,
        public ?Role $otherRole,
        public ?Group $selectedGroup,
        public ?string $date,
        public ?string $requestedOccurrence,
        public mixed $month,
        public mixed $year,
    ) {}
}
