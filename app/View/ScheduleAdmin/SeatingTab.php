<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Models\SeatingPlan;

/**
 * The Seating tab's plans. A page view-model of the schedule admin page
 * (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class SeatingTab
{
    public function load(Role $role): array
    {
        // A schedule has a handful of plans at most, so seatCount() per row in the view is
        // cheaper to read than a withCount() carrying the live-section subquery.
        $seatingPlans = SeatingPlan::where('role_id', $role->id)
            ->where('is_deleted', false)
            ->orderBy('name')
            ->get();

        return ['seatingPlans' => $seatingPlans];
    }
}
