<?php

namespace App\Actions\Events;

/**
 * Why SubmitEventRequest filed nothing, as a code the door words (docs/REFACTOR_PLAN.md 6.2). Both
 * are decided after the door's account step, as they were before the Action: the account stays.
 */
final readonly class SubmitEventRequestRefused
{
    /** On hosted, the submitter already owns 50 schedules and has none to post as. */
    public const SCHEDULE_LIMIT = 'schedule_limit';

    /** The save failed in the database (reported). */
    public const SAVE_FAILED = 'save_failed';

    public function __construct(public string $code) {}
}
