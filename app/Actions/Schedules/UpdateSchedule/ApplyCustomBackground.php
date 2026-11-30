<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;

/**
 * A step of UpdateSchedule: the two colours of a custom background, stored only beside an empty select.
 */
final class ApplyCustomBackground
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        // "Custom" is an empty select with two colours beside it. A save that sent none of the
        // three did not show the background at all, and used to store ", " in its place.
        if (! $input->backgroundColors && $input->customBackgroundSent) {
            $role->background_colors = $input->customColor1.', '.$input->customColor2;
        }
    }
}
