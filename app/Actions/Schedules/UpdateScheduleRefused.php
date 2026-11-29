<?php

namespace App\Actions\Schedules;

/**
 * A schedule save that was refused, with the field messages the form shows ($errors).
 *
 * Most refusals come before anything is written: the form goes back with what was typed
 * ($withInput). A refused picture comes after the settings, the calendar blocks and the lists are
 * saved ($afterSave): that half-saved state is how the save has always behaved, and the form goes
 * back without its input, as it did. $notices are the flashes a step asked for before the refusal.
 */
final readonly class UpdateScheduleRefused
{
    /**
     * @param  array<string, string>  $errors
     * @param  list<array{0: string, 1: mixed}>  $notices
     */
    public function __construct(
        public array $errors,
        public bool $withInput = true,
        public bool $afterSave = false,
        public array $notices = [],
    ) {}
}
