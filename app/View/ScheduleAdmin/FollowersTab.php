<?php

namespace App\View\ScheduleAdmin;

use App\Models\AudienceSetting;
use App\Models\NewsletterUnsubscribe;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The Followers tab: followers and subscribers, a page of each, and the subscribers' counts. A
 * page view-model of the schedule admin page (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class FollowersTab
{
    /**
     * The two lists' pages (page, subscribers_page) and their links' query strings are read by
     * Laravel's paginator from the current request, as paginate() and withQueryString() always do.
     *
     * @param  mixed  $sortBy  the address's sort_by ('pivot_created_at' when absent)
     * @param  mixed  $sortDir  the address's sort_dir ('desc' when absent)
     * @param  int  $heldCount  how many sign-ups wait for review (AudienceSummary), so a schedule
     *                          with none asks nothing more for that list
     */
    public function load(Role $role, $sortBy, $sortDir, int $heldCount = 0): array
    {
        $followerSortBy = $sortBy;
        $followerSortDir = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';
        $allowedFollowerSortColumns = ['name', 'email', 'pivot_created_at'];
        if (! in_array($followerSortBy, $allowedFollowerSortColumns)) {
            $followerSortBy = 'pivot_created_at';
        }

        $followersWithRoles = $role->accountOnlyFollowers()
            ->with(['roles' => function ($query) {
                $query->wherePivotIn('level', ['owner', 'admin'])
                    ->where('is_deleted', false)
                    ->orderBy('role_user.created_at', 'asc')
                    ->limit(1);
            }])
            ->orderBy($followerSortBy, $followerSortDir)
            ->paginate(10)
            ->withQueryString();

        // Account-less subscribers. A SECOND paginator with its own page name rather than a
        // UNION: the two sources have different columns and different sort keys, and the
        // existing $followersWithRoles paginator keeps 'page'.
        //
        // The status column is left-joined from newsletter_unsubscribes, which is the single
        // suppression list - role_subscribers deliberately has no unsubscribed_at of its own,
        // because a mirrored flag is a second source of truth that will drift.
        $subscribers = RoleSubscriber::query()
            ->where('role_subscribers.role_id', $role->id)
            // A held sign-up is listed on its own, above (issue #144): nobody has been mailed for
            // it, and it is not on the list until the owner approves it.
            ->notHeld()
            ->leftJoin('newsletter_unsubscribes', function ($join) use ($role) {
                $join->on('newsletter_unsubscribes.email', '=', 'role_subscribers.email')
                    ->where('newsletter_unsubscribes.role_id', '=', $role->id);
            })
            ->orderByDesc('role_subscribers.created_at')
            ->select([
                'role_subscribers.*',
                DB::raw('newsletter_unsubscribes.id is not null as has_unsubscribed'),
            ])
            ->paginate(10, ['*'], 'subscribers_page')
            ->withQueryString();

        // Sign-ups waiting for the owner (AudienceSetting::reviewsSignups()), oldest first, so a
        // page of them is the order they arrived in.
        $heldSubscribers = $heldCount ? RoleSubscriber::where('role_id', $role->id)
            ->held()
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(10, ['*'], 'review_page')
            ->withQueryString() : null;

        // Breakdown for the panel above the table. Owners cannot otherwise answer "how many
        // people can I actually email?" - the table paginates at 10 and the three states are
        // only legible as badges. Pending rows are never resolved as recipients, so this
        // count and the newsletter's recipient count legitimately differ; the panel says so.
        $suppressed = NewsletterUnsubscribe::where('role_id', $role->id)
            ->pluck('email')
            ->map(fn ($email) => strtolower($email))
            ->all();
        // Which of the rows on THIS page have an account, for the badge. One query over ten
        // emails rather than a join, because the two tables have no key in common.
        $subscriberAccountEmails = User::whereIn(
            'email',
            collect($subscribers->items())->pluck('email')->all()
        )->pluck('email')->map(fn ($email) => strtolower($email))->all();

        $subscriberStats = [
            'confirmed' => RoleSubscriber::where('role_id', $role->id)
                ->whereNotNull('confirmed_at')
                ->when($suppressed, fn ($q) => $q->whereNotIn('email', $suppressed))
                ->count(),
            'pending' => RoleSubscriber::where('role_id', $role->id)
                ->whereNull('confirmed_at')
                ->notHeld()
                ->count(),
            'unsubscribed' => $suppressed
                ? RoleSubscriber::where('role_id', $role->id)
                    ->whereIn('email', $suppressed)
                    ->notHeld()
                    ->count()
                : 0,
        ];

        return ['followerSortBy' => $followerSortBy, 'followerSortDir' => $followerSortDir, 'followersWithRoles' => $followersWithRoles, 'subscribers' => $subscribers, 'subscriberAccountEmails' => $subscriberAccountEmails, 'subscriberStats' => $subscriberStats, 'heldSubscribers' => $heldSubscribers, 'reviewSignups' => AudienceSetting::reviewsSignups($role)];
    }
}
