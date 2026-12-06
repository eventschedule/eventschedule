<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Group;
use App\Models\Role;
use App\Services\Ai\Translator;
use App\Services\Translation\TranslationGlossary;

/** A step of UpdateSchedule: the schedule's sub-schedules, kept, renamed, added and removed as the form listed them, with their translations. */
final class SaveSubSchedules
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        // Sync groups
        $existingGroupIds = $role->groups()->pluck('id')->toArray();
        $submittedGroups = $input->groups;
        $submittedIds = [];

        // Collect new group names for translation
        $newGroupNames = [];
        foreach ($submittedGroups as $key => $groupData) {
            if (isset($groupData['name']) && $groupData['name'] && ! is_numeric($key) && empty($groupData['name_en'])) {
                $newGroupNames[] = $groupData['name'];
            }
        }

        // Translate new group names if role is not in English
        $translations = [];
        if (! empty($newGroupNames) && $role->language_code !== $role->translation_language_code) {
            try {
                $translations = Translator::translateGroupNames($newGroupNames, $role->language_code, $role->translation_language_code, TranslationGlossary::relevant(TranslationGlossary::forRole($role), $newGroupNames));
            } catch (\Exception $e) {
                \Log::error('Failed to translate group names: '.$e->getMessage());
                // Continue without translations if API fails
            }
        }

        foreach ($submittedGroups as $key => $groupData) {
            if (isset($groupData['name']) && $groupData['name']) {
                if (is_numeric($key) && in_array($key, $existingGroupIds)) {
                    // Update existing
                    $updateData = [
                        'name' => $groupData['name'],
                        'color' => $groupData['color'] ?? null,
                    ];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $updateData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $updateData['name_en'] = $translations[$groupData['name']];
                    }

                    // A slug the user typed is honoured but still cleaned - it was stored raw
                    // before, so a non-Latin one persisted unusable.
                    $updateData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $updateData['name_en'] ?? null,
                        $groupData['slug'] ?? null,
                        (int) $key
                    );

                    $role->groups()->where('id', $key)->update($updateData);
                    $submittedIds[] = $key;
                } else {
                    // New group
                    $createData = [
                        'name' => $groupData['name'],
                        'color' => $groupData['color'] ?? null,
                    ];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $createData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $createData['name_en'] = $translations[$groupData['name']];
                    }

                    $createData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $createData['name_en'] ?? null,
                        $groupData['slug'] ?? null
                    );

                    $newGroup = $role->groups()->create($createData);
                    $submittedIds[] = $newGroup->id;
                }
            }
        }

        // Delete removed groups, when the list was on the page (it posts groups_submitted beside
        // itself). Absent is not empty: a save that never showed the list used to delete every
        // sub-schedule the schedule had.
        $toDelete = array_diff($existingGroupIds, $submittedIds);
        if (! empty($toDelete) && $input->groupsSubmitted) {
            $role->groups()->whereIn('id', $toDelete)->delete();
        }
    }
}
