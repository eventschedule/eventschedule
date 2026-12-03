<?php

namespace App\Actions\Events;

/**
 * What FilePendingFanContent did with a post that waited for sign-in: where to send the browser
 * (null: go on to the dashboard) and what to flash, by key, in the order it was said.
 */
final readonly class PendingFanContentFiled
{
    /** @param  array<string, string>  $flash */
    public function __construct(
        public ?string $url,
        public array $flash,
    ) {}
}
