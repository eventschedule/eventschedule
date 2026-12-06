<?php

namespace App\View\Admin;

use App\Models\Role;
use App\Services\Admin\AdminPlanCounts;
use App\Services\Schedules\SchedulePlan;

/**
 * The platform admin's schedules page (/admin/schedules): the plan cards (free, Pro and Enterprise
 * by actualPlanTier(), the schedules waiting for a verified contact, Stripe, granted, on trial,
 * expiring within 30 days) over every live schedule with an owner that is not the demo, and the
 * list under the filters the page offers. A page view-model of AdminScheduleController::schedules(),
 * its body moved unchanged but for the six filters, which the door reads and passes in
 * (docs/REFACTOR_PLAN.md, lane 14h).
 */
final class SchedulesPage
{
    /**
     * @param  array  $filters  the address's owner, search, plan_type, status, source and verification, as given
     */
    public function load(array $filters): array
    {
        // The two scopes the plan cards share, and their counts, are AdminPlanCounts'.
        $validSubscriptionScope = AdminPlanCounts::validSubscription();

        [$freeCount, $proCount, $enterpriseCount, $stripePaidCount, $manualPlanCount, $trialCount, $expiringSoon, $unverifiedCount] = $this->planCards($validSubscriptionScope);

        $query = $this->listQuery($filters);

        // The plan, plan-status and source filters only mean something where there are plans. On
        // a plain selfhost the page does not offer them, and every schedule is enterprise
        // whatever plan_type says, so a stale query string must not narrow the list.
        $hosted = (bool) config('app.hosted');

        $query = $this->narrowByPlanAndStatus($query, $filters, $hosted, $validSubscriptionScope);

        $query = $this->narrowByVerification($query, $filters);

        $roles = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();

        return compact(
            'roles',
            'freeCount',
            'proCount',
            'enterpriseCount',
            'unverifiedCount',
            'stripePaidCount',
            'manualPlanCount',
            'trialCount',
            'expiringSoon'
        );
    }

    /**
     * The cards over the top of the page. Free, Pro and Enterprise and the three beside them count
     * verified live schedules that are not the demo; Unverified is the rest of the list's default.
     */
    private function planCards($validSubscriptionScope): array
    {
        // Plan statistics (excluding demo roles) using actualPlanTier() for accurate counts
        $verifiedNonDemoScope = AdminPlanCounts::verifiedNonDemo();

        $totalRoleCount = Role::where($verifiedNonDemoScope)->count();

        $potentiallyPaidRoles = Role::where($verifiedNonDemoScope)
            ->where(function ($q) use ($validSubscriptionScope) {
                $q->whereHas('subscriptions', $validSubscriptionScope)
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('trial_ends_at')
                            ->where('trial_ends_at', '>', now());
                    })
                    ->orWhere(function ($q2) {
                        $q2->where('plan_type', '!=', 'free')
                            ->whereNotNull('plan_expires')
                            ->where('plan_expires', '>=', now()->format('Y-m-d'));
                    });
            })
            ->with('subscriptions')
            ->get();

        $enterpriseCount = 0;
        $proCount = 0;
        foreach ($potentiallyPaidRoles as $role) {
            $tier = (new SchedulePlan($role))->actualPlanTier();
            if ($tier === 'enterprise') {
                $enterpriseCount++;
            } elseif ($tier === 'pro') {
                $proCount++;
            }
        }
        $freeCount = $totalRoleCount - $proCount - $enterpriseCount;

        // Active Stripe subscriptions (verified, non-demo roles only)
        $stripePaidCount = Role::where($verifiedNonDemoScope)
            ->whereHas('subscriptions', $validSubscriptionScope)
            ->count();

        // Manually assigned paid plans (have plan_expires, not free, no active Stripe subscription)
        $manualPlanCount = AdminPlanCounts::manual();

        // Schedules currently on trial (verified, non-demo roles only)
        $trialCount = AdminPlanCounts::trial();

        // Expiring in 30 days (verified, non-demo roles only)
        $expiringSoon = Role::where($verifiedNonDemoScope)
            ->where('plan_type', '!=', 'free')
            ->whereNotNull('plan_expires')
            ->whereBetween('plan_expires', [now()->format('Y-m-d'), now()->addDays(30)->format('Y-m-d')])
            ->count();

        // The complement of the plan cards, which all use $verifiedNonDemoScope: free +
        // pro + enterprise + unverified is every live non-demo schedule with an owner, so the
        // top row adds up. Mirrors the list query below plus its verification=unverified
        // filter exactly, so the card and the page it links to can never disagree - which is
        // why the is_deleted filter below has to track the list's own default.
        // adminListable(), not a hand-copied whereNotNull('user_id') + demo pair: that copy said
        // "has a user_id" while the list says "has a real owner", and the two stopped agreeing the
        // moment ownership grew a definition. A venue ConvertsLocationToVenue invented carries the
        // curator's user_id with only a follower pivot, so it counted here and was absent there.
        $unverifiedCount = Role::adminListable()
            ->where('is_deleted', false)
            ->whereNull('email_verified_at')
            ->whereNull('phone_verified_at')
            ->count();

        return [$freeCount, $proCount, $enterpriseCount, $stripePaidCount, $manualPlanCount, $trialCount, $expiringSoon, $unverifiedCount];
    }

    /**
     * The list: whose schedules (owned by default), with their owner and subscriptions, and the search.
     */
    private function listQuery(array $filters)
    {
        // Build query for role list (excluding demo roles). The adminListable* scopes are the
        // shared definitions the search-subdomains autocomplete behind the filter box also uses,
        // so the picker can never offer a schedule this list is unable to return.
        //
        // Owner scope. Defaults to owned-only, which is what this page has always shown.
        // Widening it by default would put the count on the Unverified card (owner-only, and
        // pinned by AdminSchedulesUnverifiedCountTest) at odds with the list it links to, and
        // ownerless auto-created rows are the long tail - they would bury the paying customers
        // the page exists to manage. But they ARE reachable now, because a venue SaveEvent
        // auto-created while importing an event takes a subdomain like any other schedule and is
        // the likeliest squatter of a good name.
        $owner = $filters['owner'];
        $query = match ($owner) {
            'unclaimed' => Role::adminListableUnclaimed(),
            'any' => Role::adminListableAny(),
            default => Role::adminListable(),
        };

        $query->with(['user', 'subscriptions']);

        // Search filter
        if ($search = $filters['search']) {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('subdomain', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * The plan, deleted and status, and source filters (the plan ones on a hosted install only).
     */
    private function narrowByPlanAndStatus($query, array $filters, bool $hosted, $validSubscriptionScope)
    {
        // Plan type filter
        if ($hosted && ($planType = $filters['plan_type'])) {
            $query->where('plan_type', $planType);
        }

        // Deleted schedules are shown only when asked for. Until this filter existed they were
        // mixed into every view unbadged, while the autocomplete that feeds the box above
        // refused to offer them - so searching the dropdown for one found nothing and typing the
        // same name and pressing Filter found it. Excluding them by default is what makes the
        // picker and the table agree.
        $status = $filters['status'];

        if ($status === 'deleted') {
            $query->where('is_deleted', true);
        } else {
            $query->where('is_deleted', false);
        }

        // Status filter
        if ($hosted && $status && $status !== 'deleted') {
            if ($status === 'active') {
                $query->where(function ($q) use ($validSubscriptionScope) {
                    $q->where('plan_expires', '>=', now()->format('Y-m-d'))
                        ->orWhereHas('subscriptions', $validSubscriptionScope);
                });
            } elseif ($status === 'expired') {
                $query->where(function ($q) {
                    $q->where('plan_expires', '<', now()->format('Y-m-d'))
                        ->orWhereNull('plan_expires');
                })->whereDoesntHave('subscriptions', $validSubscriptionScope);
            } elseif ($status === 'trial') {
                $query->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '>', now());
            }
        }

        // Source filter
        if ($hosted && ($source = $filters['source'])) {
            if ($source === 'stripe') {
                $query->whereHas('subscriptions', $validSubscriptionScope);
            } elseif ($source === 'manual') {
                $query->where('plan_type', '!=', 'free')
                    ->whereNotNull('plan_expires')
                    ->where('plan_expires', '>=', now()->format('Y-m-d'))
                    ->whereDoesntHave('subscriptions', $validSubscriptionScope)
                    ->whereNull('trial_ends_at');
            } elseif ($source === 'trial') {
                $query->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '>', now());
            }
        }

        return $query;
    }

    private function narrowByVerification($query, array $filters)
    {
        // Verification filter
        if ($verification = $filters['verification']) {
            if ($verification === 'verified') {
                $query->where(function ($q) {
                    $q->whereNotNull('email_verified_at')
                        ->orWhereNotNull('phone_verified_at');
                });
            } elseif ($verification === 'unverified') {
                $query->whereNull('email_verified_at')
                    ->whereNull('phone_verified_at');
            }
        }

        return $query;
    }
}
