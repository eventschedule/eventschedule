<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;

/**
 * The newsletter to copy, and who the copy is by: whoever cloned it, on both doors (decided
 * 2026-11-30), because the person who will send it answers for it: the send's mail pause and
 * verification read the author's account.
 */
final readonly class CloneNewsletterInput
{
    public function __construct(
        public Newsletter $newsletter,
        /** The copy's author: the person cloning it. */
        public int $authorUserId,
    ) {}
}
