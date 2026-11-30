<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;

/** A step of UpdateSchedule: the labels a Pro schedule renames, with their translations. */
final class SaveCustomLabels
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        // Handle custom labels (Pro feature)
        if ($input->customLabelsSubmitted && $role->isPro()) {
            $submittedLabels = $input->customLabels;
            $existingLabels = $role->custom_labels ?? [];
            $validKeys = array_keys(Role::getCustomizableLabels());
            $customLabels = [];

            foreach ($submittedLabels as $key => $labelData) {
                if (! in_array($key, $validKeys) || empty($labelData['value'])) {
                    continue;
                }

                $customLabels[$key] = ['value' => $labelData['value']];

                if (! empty($labelData['value_en'])) {
                    $customLabels[$key]['value_en'] = $labelData['value_en'];
                } elseif ($role->offersTranslation()) {
                    // Preserve existing translation if value unchanged, otherwise null out for re-translation
                    $existingLabel = $existingLabels[$key] ?? null;
                    if ($existingLabel && ($existingLabel['value'] ?? null) === $labelData['value'] && ! empty($existingLabel['value_en'])) {
                        $customLabels[$key]['value_en'] = $existingLabel['value_en'];
                    }
                }
            }

            $role->custom_labels = ! empty($customLabels) ? $customLabels : null;
        }
    }
}
