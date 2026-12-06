<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Models\User;
use App\Services\Imports\ImportOptions;

/**
 * Whether the Schedule tab offers an import (a schedule with no events). A page view-model of the
 * schedule admin page (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class ImportOffer
{
    /**
     * @param  bool  $demoMode  is_demo_mode() for this member
     * @param  mixed  $importUndone  the session's import_undone, set by the redirect that undid an import
     */
    public function load(Role $role, $tab, $subdomain, User $user, bool $demoMode, $importUndone): array
    {
        // A schedule with no events at all: the Schedule tab asks where they can be brought in from
        // (<x-import-options variant="schedule">). The calendar loads its events by Ajax, so this
        // asks the question itself (ImportOptions::scheduleIsEmpty()). Not for a viewer, who cannot
        // add events; not on a schedule that is not claimed, where adding one is refused
        // (EventController::create()) and the calendar's own Add Event is hidden; and not on the
        // redirect that undid an import, whose notice already offers to import again.
        $showImportOptions = $tab === 'schedule'
            && ! $demoMode
            && ! $importUndone
            && $role->isClaimed()
            && $user->isEditor($subdomain)
            && ImportOptions::scheduleIsEmpty($role);

        return ['showImportOptions' => $showImportOptions];
    }
}
