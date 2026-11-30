<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Models\User;
use App\Services\Participants\ParticipantDirectory;

/**
 * The Participants tab, and whether the strip shows it. A page view-model of the schedule admin
 * page (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class ParticipantsTab
{
    /**
     * @param  mixed  $sort  the address's sort
     * @param  mixed  $search  the address's q
     * @param  bool  $showHidden  the address's hidden, as a boolean
     * @param  mixed  $page  the address's page (1 when absent)
     */
    public function load(Role $role, $tab, $subdomain, User $user, $sort, $search, bool $showHidden, $page): array
    {
        // The Participants tab (booking details, issue #142). In the strip only where there is
        // somebody to list, as Feeds and Requests are: one query, skipped on the tab itself. A
        // teacher or a city calendar that never names anyone on an event never sees it.
        $participantsShown = $tab === 'participants' || ParticipantDirectory::hasAny($role);
        $participantsTab = null;
        if ($tab === 'participants') {
            $participantsEditor = $user->isEditor($subdomain);
            $participantsSort = in_array($sort, ['name', 'last'], true) ? $sort : 'next';
            $participantsSearch = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
            $participantsHidden = $showHidden;
            $soon = ParticipantDirectory::soon($role);
            $participantsTab = [
                'editor' => $participantsEditor,
                'search' => $participantsSearch,
                'sort' => $participantsSort,
                'showHidden' => $participantsHidden,
                'list' => ParticipantDirectory::page($role, $participantsSearch, $participantsSort, max(1, (int) $page), $participantsHidden, ! $participantsEditor),
                'soon' => $soon,
                'soonItems' => ParticipantDirectory::soonItems($role, $soon, $participantsEditor),
            ];
        }

        return ['participantsShown' => $participantsShown, 'participantsTab' => $participantsTab];
    }
}
