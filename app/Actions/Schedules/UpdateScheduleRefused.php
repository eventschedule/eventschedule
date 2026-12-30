<?php

namespace App\Actions\Schedules;

/**
 * A schedule save that was refused, with the field messages the form shows ($errors). Every refusal
 * comes before anything is written, so the form goes back with what was typed.
 */
final readonly class UpdateScheduleRefused
{
    /** @param  array<string, string>  $errors */
    public function __construct(public array $errors) {}
}
