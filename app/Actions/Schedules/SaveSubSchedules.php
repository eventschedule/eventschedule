<?php

namespace App\Actions\Schedules;

use App\Models\Group;
use App\Models\Role;
use App\Services\Translation\SubScheduleNames;

/**
 * A schedule's sub-schedules as a form listed them: kept, changed and added, and the ones no longer
 * on the list removed. The new names are translated in one call.
 */
final class SaveSubSchedules
{
    public function __construct(
        private readonly SaveSubSchedule $save,
        private readonly SubScheduleNames $names,
    ) {}

    /**
     * @param  array<int|string, array<string, mixed>>  $rows  by the id of one the schedule has, or any other key for a new one; a row with no name is not one
     * @param  bool  $removeOthers  that the list was on the page: absent is not empty, and a save that never showed it used to delete every sub-schedule
     */
    public function handle(Role $role, array $rows, bool $removeOthers): void
    {
        $existing = $role->groups()->get()->keyBy('id');
        $rows = array_filter($rows, fn ($row) => ! empty($row['name']));
        $isNew = fn ($key, $row) => $existing->get($key)?->name !== $row['name'];

        $translations = $this->names->translate($role, array_values(array_unique(array_column(
            array_filter($rows, fn ($row, $key) => $isNew($key, $row) && empty($row['name_en']), ARRAY_FILTER_USE_BOTH),
            'name'
        ))));

        foreach ($rows as $key => $row) {
            $this->save->handle($role, new SubScheduleInput(
                name: $row['name'],
                color: (string) ($row['color'] ?? ''),
                // An empty one says that the translator has already been asked.
                nameEn: $row['name_en'] ?? ($isNew($key, $row) ? (string) ($translations[$row['name']] ?? '') : null),
                slug: array_key_exists('slug', $row) ? (string) $row['slug'] : null,
            ), $existing->get($key));
        }

        if ($removeOthers) {
            $existing->diffKeys($rows)->each(fn (Group $group) => $group->delete());
        }
    }
}
