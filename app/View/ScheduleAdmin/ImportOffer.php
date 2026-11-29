<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Utils\ImportOptions;

/**
 * Whether the Schedule tab offers an import (a schedule with no events). A page view-model of the
 * schedule admin page (RoleController::viewAdmin(), role/show-admin).
 *
 * Moved verbatim from viewAdmin() (S2.4), so it still reads `auth()`, `session()`,
 * `is_demo_mode()` itself; passing them in is the Stage 4 pass (A1).
 */
final class ImportOffer
{
    public function load(Role $role, $tab, $subdomain): array
    {
        // A schedule with no events at all: the Schedule tab asks where they can be brought in from
        // (<x-import-options variant="schedule">). The calendar loads its events by Ajax, so this
        // asks the question itself (ImportOptions::scheduleIsEmpty()). Not for a viewer, who cannot
        // add events; not on a schedule that is not claimed, where adding one is refused
        // (EventController::create()) and the calendar's own Add Event is hidden; and not on the
        // redirect that undid an import, whose notice already offers to import again.
        $showImportOptions = $tab === 'schedule'
            && ! is_demo_mode()
            && ! session('import_undone')
            && $role->isClaimed()
            && auth()->user()->isEditor($subdomain)
            && ImportOptions::scheduleIsEmpty($role);

        return ['showImportOptions' => $showImportOptions];
    }
}
