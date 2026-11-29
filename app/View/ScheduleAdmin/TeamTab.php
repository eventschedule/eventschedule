<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;

/**
 * The Team tab's members, and the sort its headings ask for. A page view-model of the schedule
 * admin page (RoleController::viewAdmin(), role/show-admin).
 */
final class TeamTab
{
    /**
     * @param  mixed  $sortBy  the address's sort_by ('' when absent)
     * @param  mixed  $sortDir  the address's sort_dir ('asc' when absent)
     */
    public function load(Role $role, $tab, $sortBy, $sortDir): array
    {
        $teamSortBy = '';
        $teamSortDir = 'asc';
        $membersQuery = $role->members();
        if ($tab == 'team') {
            $teamSortBy = $sortBy;
            $teamSortDir = strtolower($sortDir) === 'desc' ? 'desc' : 'asc';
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
