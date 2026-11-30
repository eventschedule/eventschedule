<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Models\User;

/**
 * The handover waiting on the Team tab, for its owner. A page view-model of the schedule admin
 * page (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class TransferPanel
{
    public function load(Role $role, $tab, User $user): array
    {
        // The pending-handover panel replaces the Transfer button on the Team tab. Owner
        // only: an admin can manage members but cannot give the schedule away.
        $openTransfer = $tab == 'team' && $user->id == $role->user_id
            ? $role->openTransfer()
            : null;

        return ['openTransfer' => $openTransfer];
    }
}
