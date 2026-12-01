<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Utils\UrlUtils;
use App\View\Schedules\ScheduleLook;

/**
 * A step of UpdateSchedule: the order of the logo wall, as the owner dragged it, kept to the schedules the wall shows.
 */
final class SaveLogoWallOrder
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        // Logo wall order: hidden input holds encoded role IDs in drag order; it is
        // only populated when the owner actually dragged, so an untouched save
        // leaves the stored order alone.
        if ($input->logoWallOrder !== null) {
            $orderedIds = collect(json_decode($input->logoWallOrder, true) ?: [])
                ->map(fn ($id) => UrlUtils::decodeId($id))
                ->filter()
                ->values();
            $validIds = (new ScheduleLook($role))->logoWallRoles()->pluck('id');
            $role->logo_wall_order = $orderedIds->intersect($validIds)->values()->toJson();
        }
    }
}
