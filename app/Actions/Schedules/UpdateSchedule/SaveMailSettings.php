<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Schedules\ScheduleMailServer;

/**
 * A step of UpdateSchedule: the schedule's own mail server, merged over what is stored, with the
 * masked password standing for the stored one. A server moved without a new password was
 * refused before anything was written (ScheduleSaveGuard::mailServerMovedWithoutPassword()).
 */
final class SaveMailSettings
{
    public function handle(UpdateScheduleInput $input, Role $role, array $existingSettings): void
    {
        // Handle email settings
        if ($input->emailSettings !== null) {
            $submittedSettings = $input->emailSettings;

            // If password is all bullets, use the old value
            if (isset($submittedSettings['password'])) {
                $passwordValue = trim($submittedSettings['password']);
                if ($passwordValue === '••••••••••' || $passwordValue === str_repeat('•', 10)) {
                    // Use existing password instead
                    if (isset($existingSettings['password'])) {
                        $submittedSettings['password'] = $existingSettings['password'];
                    } else {
                        // No existing password, remove it
                        unset($submittedSettings['password']);
                    }
                }
            }

            // Merge with existing settings to preserve values not being updated
            $emailSettings = array_merge($existingSettings, $submittedSettings);
            (new ScheduleMailServer($role))->setEmailSettings($emailSettings);
        }
    }
}
