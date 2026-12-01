<?php

namespace App\Actions\Schedules;

/**
 * Why CreateSchedule made no schedule, or stopped after making it. Each door words it: the form as
 * a flash or its field messages, the API as a 422.
 *
 * A refused picture comes after the schedule is saved ($afterSave), as it always has: the form goes
 * back without its input. An address to import from that is not safe comes before anything is
 * written, and the form goes back with what was typed.
 */
final readonly class CreateScheduleRefused
{
    /** The account owns as many schedules as hosted allows (50). */
    public const SCHEDULE_LIMIT = 'schedule_limit';

    /** An address to import events from is not one the app will fetch. */
    public const INVALID_IMPORT_URL = 'invalid_import_url';

    /** An uploaded picture is not an image the app stores. */
    public const INVALID_PICTURE = 'invalid_picture';

    /**
     * @param  array<string, string>  $errors  the field messages the form shows
     */
    public function __construct(
        public string $code,
        public array $errors = [],
        public bool $afterSave = false,
    ) {}
}
