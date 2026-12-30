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
     * @param  array<string, string>|null  $translations  what translate() answered, for a caller that asked ahead of its transaction; null asks now
     * @param  bool  $removeOthers  that the list was on the page: absent is not empty, and a save that never showed it used to delete every sub-schedule
     */
    public function handle(Role $role, array $rows, bool $removeOthers, ?array $translations = null): void
    {
        $existing = $role->groups()->get()->keyBy('id');
        $translations ??= $this->translate($role, $rows);
        $rows = $this->named($rows);
        $isNew = fn ($key, $row) => $existing->get($key)?->name !== $row['name'];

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

    /**
     * The new names in the schedule's second language, asked in one call.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array<string, string> by name
     */
    public function translate(Role $role, array $rows): array
    {
        $rows = $this->named($rows);
        $names = $rows ? $role->groups()->pluck('name', 'id') : collect();

        return $this->names->translate($role, array_values(array_unique(array_column(
            array_filter($rows, fn ($row, $key) => $names->get($key) !== $row['name'] && empty($row['name_en']), ARRAY_FILTER_USE_BOTH),
            'name'
        ))));
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array<int|string, array<string, mixed>>
     */
    private function named(array $rows): array
    {
        return array_filter($rows, fn ($row) => ! empty($row['name']));
    }
}
