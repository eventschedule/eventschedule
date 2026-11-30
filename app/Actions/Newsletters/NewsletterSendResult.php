<?php

namespace App\Actions\Newsletters;

/**
 * What NewsletterService answered for a send that passed the door's checks: true, false, or
 * [reason, figure] (send() and sendCopyNow() list the reasons). Each door words it as before.
 */
final readonly class NewsletterSendResult
{
    public function __construct(public bool|array $result) {}

    /** The reason of an answer that came back as [reason, figure], or null. */
    public function reason(): ?string
    {
        return is_array($this->result) ? $this->result[0] : null;
    }
}
