<?php

namespace App\Actions\Schedules;

use App\Models\Group;
use App\Models\Role;
use App\Services\Translation\SubScheduleNames;

/**
 * Makes a sub-schedule, or changes one: the API's door, and each row of the schedule's settings and of
 * a new schedule (SaveSubSchedules).
 *
 * A new name takes a second name and an address of its own, unless they came with it: the old name's
 * translation is no translation of the new one. The name it already has changes neither.
 */
final class SaveSubSchedule
{
    public function __construct(private readonly SubScheduleNames $names) {}

    /** @param  Group|null  $group  one of this schedule's, or null for a new one */
    public function handle(Role $role, SubScheduleInput $input, ?Group $group = null): Group
    {
        $group ??= $role->groups()->make();
        $newName = $input->name !== null && $input->name !== $group->name;

        if ($newName) {
            $group->name = $input->name;
        }

        if ($input->nameEn !== null) {
            $group->name_en = $input->nameEn ?: null;
        } elseif ($newName) {
            $group->name_en = $this->names->translate($role, [$group->name])[$group->name] ?? null;
        }

        if ($newName || $input->slug !== null || ! $group->slug) {
            $group->slug = Group::cleanSlug($role->id, $group->name, $group->name_en, $input->slug, $group->id);
        }

        if ($input->color !== null) {
            $group->color = $input->color ?: null;
        }

        $group->save();

        return $group;
    }
}
