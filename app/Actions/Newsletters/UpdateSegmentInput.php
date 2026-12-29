<?php

namespace App\Actions\Newsletters;

use App\Models\NewsletterSegment;

final readonly class UpdateSegmentInput
{
    public function __construct(
        public NewsletterSegment $segment,
        public string $name,
        /** What the page narrowed it to; false where the page sent nothing about it. */
        public bool $filterSent = false,
        public ?int $eventId = null,
        public ?int $groupId = null,
    ) {}
}
