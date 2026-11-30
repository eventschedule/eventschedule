<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Models\RoleSubscriber;

/**
 * The audience every tab's strip counts (followers with an account, subscribers), and the
 * Followers tab's defaults. A page view-model of the schedule admin page
 * (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class AudienceSummary
{
    public function load(Role $role): array
    {
        // accountOnlyFollowers(), not followers(): a confirmed subscriber now also holds a follower
        // pivot, so the raw relation would list them in both audience tables and count them twice
        // in the tab strip below (count($followers) + $subscribersCount).
        $followers = $role->accountOnlyFollowers()->get();
        $followersWithRoles = [];
        // Populated only on the followers tab; compact() below runs for every tab.
        $subscribers = null;
        $subscriberStats = null;
        $subscriberAccountEmails = [];

        // Counted on EVERY tab, not just the followers one, because the tab strip needs it twice:
        // once to label the tab and once to decide whether to render the link at all. The link is
        // otherwise hosted-only, which stranded selfhost - the subscribe panel has no hosted gate,
        // so a selfhoster could collect an audience into a tab they could only reach by hand-typing
        // ?tab=followers. The tab CONTENT was never gated; only the way in was.
        $subscribersCount = RoleSubscriber::where('role_id', $role->id)->count();

        return ['followers' => $followers, 'followersWithRoles' => $followersWithRoles, 'subscribers' => $subscribers, 'subscriberStats' => $subscriberStats, 'subscriberAccountEmails' => $subscriberAccountEmails, 'subscribersCount' => $subscribersCount];
    }
}
