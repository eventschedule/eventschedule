<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Services\Participants\ParticipantDirectory;

/**
 * The Participants tab, and whether the strip shows it. A page view-model of the schedule admin
 * page (RoleController::viewAdmin(), role/show-admin).
 *
 * Moved verbatim from viewAdmin() (S2.4), so it still reads `auth()`, `request()` itself; passing
 * them in is the Stage 4 pass (A1).
 */
final class ParticipantsTab
{
    public function load(Role $role, $tab, $subdomain): array
    {
        // The Participants tab (booking details, issue #142). In the strip only where there is
        // somebody to list, as Feeds and Requests are: one query, skipped on the tab itself. A
        // teacher or a city calendar that never names anyone on an event never sees it.
        $participantsShown = $tab === 'participants' || ParticipantDirectory::hasAny($role);
        $participantsTab = null;
        if ($tab === 'participants') {
            $participantsEditor = auth()->user()->isEditor($subdomain);
            $participantsSort = in_array(request('sort'), ['name', 'last'], true) ? request('sort') : 'next';
            $participantsSearch = is_string(request('q')) ? mb_substr(trim(request('q')), 0, 100) : '';
            $participantsHidden = request()->boolean('hidden');
            $soon = ParticipantDirectory::soon($role);
            $participantsTab = [
                'editor' => $participantsEditor,
                'search' => $participantsSearch,
                'sort' => $participantsSort,
                'showHidden' => $participantsHidden,
                'list' => ParticipantDirectory::page($role, $participantsSearch, $participantsSort, max(1, (int) request('page', 1)), $participantsHidden, ! $participantsEditor),
                'soon' => $soon,
                'soonItems' => ParticipantDirectory::soonItems($role, $soon, $participantsEditor),
            ];
        }

        return ['participantsShown' => $participantsShown, 'participantsTab' => $participantsTab];
    }
}
