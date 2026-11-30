<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;

/**
 * The newsletter to copy, and who the copy is by. The two doors differ here (the lane 4 map of
 * 2026-11-30, the owner's question 1): the platform admin's copy is by whoever cloned it, the
 * schedule owner's keeps the original author, whose account the send's mail pause and
 * verification then read. Each door says which.
 */
final readonly class CloneNewsletterInput
{
    public function __construct(
        public Newsletter $newsletter,
        /** The copy's author, or null to keep the original one's. */
        public ?int $authorUserId,
    ) {}
}
