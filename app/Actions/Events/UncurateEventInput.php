<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;

/**
 * What UncurateEvent is asked to do: take this event off this schedule's list.
 */
final readonly class UncurateEventInput
{
    public function __construct(
        public Event $event,
        public Role $role,
    ) {}
}
