<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;

/**
 * The handover waiting on the Team tab, for its owner. A page view-model of the schedule admin
 * page (RoleController::viewAdmin(), role/show-admin).
 *
 * Moved verbatim from viewAdmin() (S2.4), so it still reads `auth()` itself; passing them in is
 * the Stage 4 pass (A1).
 */
final class TransferPanel
{
    public function load(Role $role, $tab): array
    {
        // The pending-handover panel replaces the Transfer button on the Team tab. Owner
        // only: an admin can manage members but cannot give the schedule away.
        $openTransfer = $tab == 'team' && auth()->user()->id == $role->user_id
            ? $role->openTransfer()
            : null;

        return ['openTransfer' => $openTransfer];
    }
}
