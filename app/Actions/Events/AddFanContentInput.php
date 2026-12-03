<?php

namespace App\Actions\Events;

use App\Models\Event;

/**
 * A fan post for AddFanContent, as its door decided it: the part already checked to be the event's
 * (or null), the date kept only on a series, who posted it and whether it is approved at once.
 */
final readonly class AddFanContentInput
{
    public const VIDEO = 'video';

    public const COMMENT = 'comment';

    public const PHOTO = 'photo';

    /**
     * @param  string  $content  a video's canonical YouTube address, a comment's text, or a stored photo's file name
     * @param  array<string, string>  $guest  a signed-out poster's guest_name and guest_email
     */
    public function __construct(
        public string $kind,
        public Event $event,
        public ?int $eventPartId,
        public ?string $eventDate,
        public ?int $userId,
        public bool $isApproved,
        public string $content,
        public array $guest = [],
    ) {}
}
