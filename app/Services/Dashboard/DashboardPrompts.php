<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Services\Federation\FederationService;
use App\Support\HomeSchedule;

/**
 * What the dashboard asks of the person besides showing them their schedules: join the network, a
 * schedule to list on it, the network's first events, the install's one schedule at the site's
 * address. One ask per visit, and the invitation is counted when it is shown, so this writes:
 * HomeController::home() calls it after every redirect, beside the page's reads (DashboardPage).
 */
final class DashboardPrompts
{
    public function take(User $user, $pendingActionItems, $nextStepItems, SetupGuideOnPage $guide): array
    {
        // The invitation to put this install's events on eventschedule.com: a modal, now and then
        // (FederationService::shouldInvite()), and never over owed work. The dashboard no longer
        // shows the banner: the modal replaces it. Counted here, after every redirect above, by a
        // conditional UPDATE that only one tab can win, so closing it needs no request.
        $federation = app(FederationService::class);
        $federationInvite = null;
        if ($pendingActionItems->isEmpty()
            && $federation->shouldInvite($user, $guide)
            && $federation->recordInvite($user)) {
            // The picture is a nicety: an event that cannot be drawn costs the picture, never the
            // dashboard (the ask is already counted, and the invitation still shows).
            try {
                $poster = $federation->invitePoster($user);
            } catch (\Throwable $e) {
                report($e);
                $poster = null;
            }
            $federationInvite = ['poster' => $poster];
        }

        // The first approved sync with events on the network, told once to each admin.
        $federationLiveCount = $federationInvite ? null : $federation->takeLiveCard($user);

        // Once the install HAS joined: offer the owner their undecided schedules. Never both
        // prompts at once - one asks the operator to join, the other assumes they have.
        $federationListingSchedules = $federationInvite
            ? collect()
            : $federation->listingPromptSchedules($user);

        // A selfhost install with one schedule can show it at the site's own address.
        $homeSchedulePrompt = $federationInvite ? null : HomeSchedule::promptFor($user);

        // One ask per visit: while the invitation is open, the suggestions wait for the next one.
        if ($federationInvite) {
            $nextStepItems = collect();
        }

        return compact(
            'nextStepItems', 'federationListingSchedules', 'homeSchedulePrompt', 'federationInvite', 'federationLiveCount',
        );
    }
}
