<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;

/**
 * What AcceptEventRequest is asked to do: list this event on this schedule. The door has decided
 * the caller runs the schedule, and found the event among the schedule's own links.
 */
final readonly class AcceptEventRequestInput
{
    public function __construct(
        public Event $event,
        public Role $role,
    ) {}
}
