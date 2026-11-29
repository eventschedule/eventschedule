<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;

/**
 * The Team tab's members, and the sort its headings ask for. A page view-model of the schedule
 * admin page (RoleController::viewAdmin(), role/show-admin).
 *
 * Moved verbatim from viewAdmin() (S2.4), so it still reads `request()` itself; passing them in is
 * the Stage 4 pass (A1).
 */
final class TeamTab
{
    public function load(Role $role, $tab): array
    {
        $teamSortBy = '';
        $teamSortDir = 'asc';
        $membersQuery = $role->members();
        if ($tab == 'team') {
            $teamSortBy = request()->get('sort_by', '');
            $teamSortDir = strtolower(request()->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
            $allowedTeamSortColumns = ['name', 'email'];
            if (! in_array($teamSortBy, $allowedTeamSortColumns)) {
                $teamSortBy = '';
            }
            if ($teamSortBy) {
                $membersQuery->orderBy($teamSortBy, $teamSortDir);
            }
        }
        $members = $membersQuery->get();

        return ['teamSortBy' => $teamSortBy, 'teamSortDir' => $teamSortDir, 'members' => $members];
    }
}
