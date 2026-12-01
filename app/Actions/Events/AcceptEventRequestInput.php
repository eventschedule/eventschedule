<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;

/**
 * What AcceptEventRequest is asked to do: list this event on this schedule, for the person who
 * pressed Accept (named on the audit row). The door has decided the caller runs the schedule, and
 * found the event among the schedule's own links.
 */
final readonly class AcceptEventRequestInput
{
    public function __construct(
        public Event $event,
        public Role $role,
        public User $actor,
    ) {}
}
