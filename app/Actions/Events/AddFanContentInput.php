<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\User;
use App\Services\Events\FanContentRules;

/**
 * A fan post for AddFanContent, as its door took it: the part already checked to be the event's (or
 * null), the date as posted, and who posted it (null for a signed-out visitor, who left $guest).
 */
final readonly class AddFanContentInput
{
    /**
     * @param  FanContentRules::VIDEO|FanContentRules::COMMENT|FanContentRules::PHOTO  $kind
     * @param  string  $content  a video's canonical YouTube address, a comment's text, or a stored photo's file name
     * @param  array<string, string>  $guest  a signed-out poster's guest_name and guest_email
     */
    public function __construct(
        public string $kind,
        public Event $event,
        public ?int $eventPartId,
        public ?string $eventDate,
        public ?User $user,
        public string $content,
        public array $guest = [],
    ) {}
}
