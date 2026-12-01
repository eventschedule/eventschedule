<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\View\Schedules\ScheduleLook;

/** A step of UpdateSchedule: the labels a Pro schedule renames, with their translations. */
final class SaveCustomLabels
{
    /** @param  array  $storedLabels  the labels as stored, read before fill() put the post on the model */
    public function handle(UpdateScheduleInput $input, Role $role, array $storedLabels): void
    {
        // Handle custom labels (Pro feature)
        if ($input->customLabelsSubmitted && $role->isPro()) {
            $submittedLabels = $input->customLabels;
            $validKeys = array_keys(ScheduleLook::getCustomizableLabels());
            $customLabels = [];

            foreach ($submittedLabels as $key => $labelData) {
                if (! in_array($key, $validKeys) || empty($labelData['value'])) {
                    continue;
                }

                $customLabels[$key] = ['value' => $labelData['value']];

                if (! empty($labelData['value_en'])) {
                    $customLabels[$key]['value_en'] = $labelData['value_en'];
                } elseif ($role->offersTranslation() && ! array_key_exists('value_en', $labelData)) {
                    // A page with no second-language box (an English schedule's) keeps the stored
                    // translation of a label it left as it was; a new value is translated again. A
                    // box sent empty asks for a new translation, as it always has. Until 2026-11-30
                    // this compared with $role->custom_labels after fill(), which by then held the
                    // post, so an English schedule lost every label's translation on every save.
                    $existingLabel = $storedLabels[$key] ?? null;
                    if ($existingLabel && ($existingLabel['value'] ?? null) === $labelData['value'] && ! empty($existingLabel['value_en'])) {
                        $customLabels[$key]['value_en'] = $existingLabel['value_en'];
                    }
                }
            }

            $role->custom_labels = ! empty($customLabels) ? $customLabels : null;
        }
    }
}
