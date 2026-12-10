<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\NewEventSetting;
use App\Models\Role;

/**
 * A step of UpdateSchedule: what the schedule's new events are given (Settings > New events), in a
 * table beside the schedule (`roles` is at its row limit), written only from a save whose form
 * carried the switch, because absent is not off: the API and a form drawn before the switch
 * existed leave it as it is.
 */
final class SaveNewEventSettings
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        if ($input->addPerformers === null) {
            return;
        }

        // A schedule that never chose, saved with the switch as the page showed it (on), is not
        // given a row: none reads as on.
        if ($input->addPerformers && ! NewEventSetting::where('role_id', $role->id)->exists()) {
            return;
        }

        NewEventSetting::store($role, ['add_performers' => $input->addPerformers]);
    }
}
