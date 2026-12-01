<?php

namespace App\Services\Events;

use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;

/**
 * The category a new event on a schedule is filed under when nothing else names one: the schedule's
 * default, while it is still one of the schedule's own (docs/REFACTOR_PLAN.md S3.1, from EventRepo).
 * The event save, the importers and the calendar syncs ask it.
 */
final class DefaultCategory
{
    /**
     * Resolve the default category id to apply to a new event on this schedule.
     * Returns the role's default_category_id only if it's still in the schedule's
     * effective enabled list; otherwise null. Use this everywhere we auto-tag
     * imports/new-events with the schedule default.
     */
    public static function idFor(?Role $role): ?int
    {
        if (! $role || ! $role->default_category_id) {
            return null;
        }
        $enabledIds = collect((new ScheduleCategories($role))->getEventCategories())->pluck('id')->all();

        return in_array((int) $role->default_category_id, $enabledIds, true)
            ? (int) $role->default_category_id
            : null;
    }
}
