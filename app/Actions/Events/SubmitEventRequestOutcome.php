<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;

/** What SubmitEventRequest filed, for the door's answer. */
final readonly class SubmitEventRequestOutcome
{
    public function __construct(
        public Event $event,
        /** The submitter's own schedule the event was saved on, where the schedule requires an account; null otherwise. */
        public ?Role $talent,
        /** Listed on the schedule at once, or waiting for its answer. */
        public bool $isAccepted,
    ) {}
}
