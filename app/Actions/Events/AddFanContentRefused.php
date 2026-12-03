<?php

namespace App\Actions\Events;

/** Why AddFanContent stored nothing. Each door words it: the event page as an error, the post after sign-in as "submitted". */
final readonly class AddFanContentRefused
{
    /** The event already has this video (by its YouTube id) on the same part, and on a series the same date. */
    public const DUPLICATE = 'duplicate';

    public function __construct(public string $code) {}
}
