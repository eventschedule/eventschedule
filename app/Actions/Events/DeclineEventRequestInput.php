<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;

/**
 * What DeclineEventRequest is asked to do: turn this event down on this schedule, for the person
 * who pressed Decline (named on the audit row). The door has decided the caller runs the schedule,
 * and found the event among the schedule's own links.
 */
final readonly class DeclineEventRequestInput
{
    public function __construct(
        public Event $event,
        public Role $role,
        public User $actor,
    ) {}
}
