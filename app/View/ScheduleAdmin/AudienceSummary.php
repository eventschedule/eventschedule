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
        //
        // What the label SAYS is who the schedule reaches: a sign-up nobody confirmed is not in it, as
        // it is not in the page's own figure nor in the dashboard's (59 there, 55 here).
        //
        // In the same query: the sign-ups waiting for the owner to approve (issue #144), which is
        // what the tab's count says while there are any, as a count that waits on an answer.
        $counts = RoleSubscriber::where('role_id', $role->id)
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(held_at IS NOT NULL), 0) AS held, COALESCE(SUM(confirmed_at IS NOT NULL), 0) AS confirmed')
            ->toBase()
            ->first();
        $subscribersCount = (int) $counts->total;
        $heldSubscribersCount = (int) $counts->held;

        return ['followers' => $followers, 'followersWithRoles' => $followersWithRoles, 'subscribers' => $subscribers, 'subscriberStats' => $subscriberStats, 'subscriberAccountEmails' => $subscriberAccountEmails, 'subscribersCount' => $subscribersCount, 'confirmedSubscribersCount' => (int) $counts->confirmed, 'heldSubscribersCount' => $heldSubscribersCount, 'heldSubscribers' => null, 'reviewSignups' => false];
    }
}
