<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;

/**
 * What CurateEvent is asked to do: list this event on this schedule.
 */
final readonly class CurateEventInput
{
    public function __construct(
        public Event $event,
        public Role $role,
        /** Whether the caller is an editor of the schedule: their listing is accepted at once. */
        public bool $byEditor,
    ) {}
}
