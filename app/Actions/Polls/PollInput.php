<?php

namespace App\Actions\Polls;

/** A poll as it was typed: a question and two choices or more, which the door has seen to. */
final readonly class PollInput
{
    /** @param  list<string>  $options */
    public function __construct(
        public string $question,
        public array $options,
        /** Guests may suggest a choice of their own. */
        public bool $allowUserOptions = false,
        /** What they suggest waits for an editor. */
        public bool $requireOptionApproval = false,
    ) {}
}
