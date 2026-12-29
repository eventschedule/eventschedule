<?php

namespace App\Actions\Schedules;

/** What SaveSubSchedule is told of a sub-schedule. Null is "not said"; an empty string empties. */
final readonly class SubScheduleInput
{
    public function __construct(
        public ?string $name = null,
        public ?string $color = null,
        /** Its name in the schedule's second language; not said, a new name is translated. */
        public ?string $nameEn = null,
        /** Its address; not said, it follows a new name. */
        public ?string $slug = null,
    ) {}
}
