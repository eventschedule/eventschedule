<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Schedules\ScheduleFormFields;
use App\Services\Schedules\ScheduleSaveGuard;

/**
 * A step of UpdateSchedule: the schedule filled from the form, less what only the server writes and
 * its type, with the list wording, the calendar directions held to what the owner's controls
 * allowed, and the second language, which the form says as a switch.
 */
final class FillSchedule
{
    public function handle(UpdateScheduleInput $input, Role $role, CalendarChanges $calendar): void
    {
        // Not the columns only the server writes (SERVER_OWNED_FIELDS), and not the type: what kind
        // of schedule this is was decided when it was made.
        $role->fill($input->form->except([...ScheduleSaveGuard::SERVER_OWNED_FIELDS, 'type']));
        ScheduleFormFields::applyListWording($role, $input->form);

        // sync_direction is fillable, so undo it when the Google controls were not submitted,
        // and hold it to what the connection may do when they were.
        $role->sync_direction = $calendar->googleSubmitted ? $calendar->newSyncDirection : $calendar->oldSyncDirection;
        if (! $calendar->microsoftSubmitted) {
            $role->microsoft_sync_direction = $calendar->oldMicrosoftSyncDirection;
        }

        // The "offer a second language" toggle maps onto the target column: when it is off (or the
        // submitted target is blank), the target equals the authored language = "no translation".
        // Skipped in demo mode, where the controls are disabled and frozen to current values above,
        // and on a save that did not carry the toggle at all: absent is not "off", and reading it
        // as off discarded the translations the schedule already had.
        // Fall back to 'en' so a request that also omits language_code can't null this NOT NULL column.
        if (! $input->demoMode && $input->translationEnabled === false) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }
        if (! $role->translation_language_code) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }
    }
}
