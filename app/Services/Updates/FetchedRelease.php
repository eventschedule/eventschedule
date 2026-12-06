<?php

namespace App\Services\Updates;

/** A release unpacked on this server and not yet installed: its folder, and how to throw it away. */
final class FetchedRelease
{
    public function __construct(public readonly string $folder, private readonly \Closure $throwAway) {}

    public function discard(): void
    {
        ($this->throwAway)();
    }
}
