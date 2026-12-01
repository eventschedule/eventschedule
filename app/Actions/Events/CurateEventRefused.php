<?php

namespace App\Actions\Events;

/**
 * Why CurateEvent left an event off the list. The door words each one, as JSON for the page's
 * script and as a flash otherwise.
 */
final readonly class CurateEventRefused
{
    /** The schedule is a venue or an event schedule, which lists only its own events. */
    public const NOT_A_CURATOR = 'not_a_curator';

    /** The event is already linked to the schedule, at any answer. */
    public const ALREADY_LISTED = 'already_listed';

    public function __construct(public string $code) {}
}
