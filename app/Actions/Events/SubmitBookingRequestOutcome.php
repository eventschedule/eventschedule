<?php

namespace App\Actions\Events;

use App\Models\Event;

/** What SubmitBookingRequest filed, for the door's answer. */
final readonly class SubmitBookingRequestOutcome
{
    public function __construct(
        public Event $event,
        /** true: on the schedule now. null: waiting for the schedule's answer. */
        public ?bool $isAccepted,
        /** Nobody was signed in, so no answer can be mailed (it goes to an account, never a typed address). */
        public bool $isGuestSubmission,
    ) {}
}
