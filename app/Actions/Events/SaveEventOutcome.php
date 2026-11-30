<?php

namespace App\Actions\Events;

use App\Models\Event;

/**
 * What a save tells the door that asked for it: the event, how many people its change notice went
 * to (and how many of those were on the interest list rather than ticket holders), whether an AI
 * flyer was refused while the event saved, and what each posted performer key became.
 */
final readonly class SaveEventOutcome
{
    /**
     * @param  array<string, int>  $memberKeyMap  posted performer key => the schedule id it became
     */
    public function __construct(
        public Event $event,
        public ?int $notifiedCount,
        public ?int $notifiedInterestCount,
        public bool $aiImageRejected,
        public array $memberKeyMap,
    ) {}
}
