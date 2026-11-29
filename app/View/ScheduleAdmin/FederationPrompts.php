<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Services\FederationService;

/**
 * The Schedule tab's two network prompts: join the network, or list this schedule on it. A page
 * view-model of the schedule admin page (RoleController::viewAdmin(), role/show-admin).
 *
 * Moved verbatim from viewAdmin() (S2.4), so it still reads `auth()` itself; passing them in is
 * the Stage 4 pass (A1).
 */
final class FederationPrompts
{
    public function load(Role $role, $tab): array
    {
        // Federation nudge, on the schedule tab only - this is the page you land on
        // after creating an event, which is where the prompt is meant to appear. On the
        // invitation's clock (shouldInvite()): its Not now counts as one of the three asks.
        $showFederationPrompt = $tab === 'schedule'
            && app(FederationService::class)->shouldInvite(auth()->user());

        // And once the install has joined, the same moment is when to ask about THIS schedule.
        // Defined on every tab: compact() below throws on a name that was never set.
        $federationListingSchedules = collect();
        if ($tab === 'schedule' && ! $showFederationPrompt) {
            $federationListingSchedules = app(FederationService::class)
                ->listingPromptSchedules(auth()->user(), $role);
        }

        return ['showFederationPrompt' => $showFederationPrompt, 'federationListingSchedules' => $federationListingSchedules];
    }
}
