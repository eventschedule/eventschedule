<?php

namespace App\View\Admin;

use App\Models\Newsletter;
use App\Models\User;
use App\Queries\Admin\PlatformTrends;
use App\Services\Demo\DemoService;
use App\Services\Growth\ActiveDays;
use App\Services\Growth\GrowthExportService;
use Illuminate\Support\Facades\DB;

/**
 * The platform admin's users page (/admin/users): accounts in the window against the one before,
 * active accounts, the newsletter, how people signed up (and the organizers among them), where they
 * came from, the newest sign-ups, the onboarding funnel and the queue of organizers still on their
 * way. The demo account and unverified accounts are left out throughout. A page view-model of
 * AdminUserController::users(), its body moved unchanged (docs/REFACTOR_PLAN.md, lane 14h); the
 * door reads the range and works out its dates.
 */
final class UsersPage
{
    /**
     * @param  mixed  $range  the address's range ('last_30_days' when absent)
     * @param  array  $dates  the window and the one before it (AdminDateRange::for())
     */
    public function load($range, array $dates): array
    {
        $startDate = $dates['start'];
        $endDate = $dates['end'];
        $previousStartDate = $dates['previous_start'];
        $previousEndDate = $dates['previous_end'];

        [$totalUsers, $usersInPeriod, $usersChangePercent] = $this->signupCounts($startDate, $endDate, $previousStartDate, $previousEndDate);

        [$activeUsers7Days, $activeUsers30Days, $activeUsers7Estimate, $activeUsers30Estimate] = $this->activeUsers();

        [$newsletterSubscribed, $newsletterUnsubscribed] = $this->newsletterCounts();

        [$emailUsers, $googleUsers, $hybridUsers] = $this->signupMethods();

        [$emailUsersInPeriod, $googleUsersInPeriod, $hybridUsersInPeriod] = $this->signupMethodsInPeriod($startDate, $endDate);

        [$emailOrganizersInPeriod, $googleOrganizersInPeriod, $hybridOrganizersInPeriod] = $this->organizerMethodsInPeriod($startDate, $endDate);

        // Trends data for signup methods
        $trendData = (new PlatformTrends)->series($startDate, $endDate);

        [$topUtmSources, $topUtmCampaigns, $utmSourcesInPeriod, $usersWithUtmInPeriod, $usersWithoutUtmInPeriod] = $this->attribution($startDate, $endDate);

        $topReferrerDomains = $this->referrerDomains();

        // Recent signups with UTM data (paginated)
        $recentSignups = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->orderByDesc('created_at')
            // id and blocked_at: each name leads to the account's page at /admin/blocked.
            ->paginate(20, ['id', 'blocked_at', 'name', 'email', 'created_at', 'signup_intent', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'referrer_url', 'landing_page'])
            ->withQueryString();

        // Onboarding conversion funnel (marketing visit -> first event)
        $growth = app(GrowthExportService::class);
        $funnel = $growth->funnelData($startDate, $endDate, $previousStartDate, $previousEndDate);
        $funnelTrend = $growth->funnelTrendData($startDate, $endDate);
        $onboardingProgress = $this->getOnboardingProgress();

        return compact(
            'totalUsers',
            'usersInPeriod',
            'usersChangePercent',
            'activeUsers7Days',
            'activeUsers30Days',
            'activeUsers7Estimate',
            'activeUsers30Estimate',
            'newsletterSubscribed',
            'newsletterUnsubscribed',
            'emailUsers',
            'googleUsers',
            'hybridUsers',
            'emailUsersInPeriod',
            'googleUsersInPeriod',
            'hybridUsersInPeriod',
            'emailOrganizersInPeriod',
            'googleOrganizersInPeriod',
            'hybridOrganizersInPeriod',
            'trendData',
            'range',
            'topUtmSources',
            'topUtmCampaigns',
            'utmSourcesInPeriod',
            'usersWithUtmInPeriod',
            'usersWithoutUtmInPeriod',
            'topReferrerDomains',
            'recentSignups',
            'funnel',
            'funnelTrend',
            'onboardingProgress'
        );
    }

    /**
     * Verified accounts, all of them and new in the window, and the change from the window before.
     */
    private function signupCounts($startDate, $endDate, $previousStartDate, $previousEndDate): array
    {
        // Total users
        $totalUsers = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->count();

        // Users in current period
        $usersInPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereBetween('created_at', [$startDate, $endDate])->count();
        $usersInPreviousPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereBetween('created_at', [$previousStartDate, $previousEndDate])->count();
        $usersChangePercent = $usersInPreviousPeriod > 0
            ? round((($usersInPeriod - $usersInPreviousPeriod) / $usersInPreviousPeriod) * 100, 1)
            : ($usersInPeriod > 0 ? 100 : 0);

        return [$totalUsers, $usersInPeriod, $usersChangePercent];
    }

    private function activeUsers(): array
    {
        // Active users: the record ActiveDays keeps, so this page and the dashboard show one
        // figure. It used to be users.updated_at, which calendar sync moves and a sign-in does not.
        // Guarded like the dashboard's card: stats() writes yesterday's totals on the way, and a
        // lock or a missing column there is not a reason to lose this whole page.
        try {
            $activeUsers = ActiveDays::stats();
        } catch (\Throwable $e) {
            report($e);
            $activeUsers = ['available' => false, 'active_7d' => 0, 'active_30d' => 0, 'exact' => false, 'exact_30d' => false];
        }
        $activeUsers7Days = $activeUsers['active_7d'];
        $activeUsers30Days = $activeUsers['active_30d'];
        // Until the record is old enough the figure is part estimate, and the tile says so. Not
        // where there is no record at all (the tables are not migrated yet): a zero is not an
        // estimate of anything.
        $activeUsers7Estimate = $activeUsers['available'] && ! $activeUsers['exact'];
        $activeUsers30Estimate = $activeUsers['available'] && ! $activeUsers['exact_30d'];

        return [$activeUsers7Days, $activeUsers30Days, $activeUsers7Estimate, $activeUsers30Estimate];
    }

    private function newsletterCounts(): array
    {
        // Newsletter subscriber stats
        $newsletterSubscribed = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNull('admin_newsletter_unsubscribed_at')
            ->count();
        $newsletterUnsubscribed = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('admin_newsletter_unsubscribed_at')
            ->count();

        return [$newsletterSubscribed, $newsletterUnsubscribed];
    }

    private function signupMethods(): array
    {
        // User signup method breakdown (all time)
        $emailUsers = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('password')
            ->whereNull('google_oauth_id')
            ->count();

        $googleUsers = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('google_oauth_id')
            ->whereNull('password')
            ->count();

        $hybridUsers = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('password')
            ->whereNotNull('google_oauth_id')
            ->count();

        return [$emailUsers, $googleUsers, $hybridUsers];
    }

    private function signupMethodsInPeriod($startDate, $endDate): array
    {
        // User signup method breakdown for selected period
        $emailUsersInPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('password')
            ->whereNull('google_oauth_id')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $googleUsersInPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('google_oauth_id')
            ->whereNull('password')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $hybridUsersInPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('password')
            ->whereNotNull('google_oauth_id')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        return [$emailUsersInPeriod, $googleUsersInPeriod, $hybridUsersInPeriod];
    }

    private function organizerMethodsInPeriod($startDate, $endDate): array
    {
        // The same three for organizers alone, for the "Signups by method" card's choice of
        // Organizers, Other accounts or All. An organizer is the funnel's: no sign-up intent (the
        // accounts from before it was recorded) or "organizer"; the others came to follow, buy,
        // subscribe or send a request. Other accounts are All minus these, in the page.
        $organizerMethods = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->where(fn ($q) => $q->whereNull('signup_intent')->orWhere('signup_intent', 'organizer'))
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('SUM(password IS NOT NULL AND google_oauth_id IS NULL) as email, '
                .'SUM(google_oauth_id IS NOT NULL AND password IS NULL) as google, '
                .'SUM(password IS NOT NULL AND google_oauth_id IS NOT NULL) as hybrid')
            ->first();
        $emailOrganizersInPeriod = (int) ($organizerMethods->email ?? 0);
        $googleOrganizersInPeriod = (int) ($organizerMethods->google ?? 0);
        $hybridOrganizersInPeriod = (int) ($organizerMethods->hybrid ?? 0);

        return [$emailOrganizersInPeriod, $googleOrganizersInPeriod, $hybridOrganizersInPeriod];
    }

    /**
     * The sources and campaigns accounts came from, all time and in the window, and how many in the
     * window came with one.
     */
    private function attribution($startDate, $endDate): array
    {
        // UTM Attribution - Top 10 sources (all time)
        $topUtmSources = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('utm_source')
            ->select('utm_source', DB::raw('COUNT(*) as count'))
            ->groupBy('utm_source')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // UTM Attribution - Top 10 campaigns (all time)
        $topUtmCampaigns = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('utm_campaign')
            ->select('utm_source', 'utm_medium', 'utm_campaign', DB::raw('COUNT(*) as count'))
            ->groupBy('utm_source', 'utm_medium', 'utm_campaign')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // UTM source breakdown for selected period
        $utmSourcesInPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('utm_source')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select('utm_source', DB::raw('COUNT(*) as count'))
            ->groupBy('utm_source')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // Users with vs without UTM data in period
        $usersWithUtmInPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('utm_source')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $usersWithoutUtmInPeriod = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNull('utm_source')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        return [$topUtmSources, $topUtmCampaigns, $utmSourcesInPeriod, $usersWithUtmInPeriod, $usersWithoutUtmInPeriod];
    }

    private function referrerDomains()
    {
        // Top referrer domains (all time)
        // Extract the domain in a subquery, then group by that real column. Grouping directly
        // on a select-list alias (or on the raw expression) trips ONLY_FULL_GROUP_BY with
        // error 1055 on some engines; grouping on a derived table's column is valid on all.
        $domainExpr = "SUBSTRING_INDEX(SUBSTRING_INDEX(REPLACE(REPLACE(referrer_url, 'https://', ''), 'http://', ''), '/', 1), '?', 1)";

        $referrerDomains = User::whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('referrer_url')
            ->where('referrer_url', '!=', '')
            ->select(DB::raw("{$domainExpr} as domain"));

        $topReferrerDomains = DB::query()
            ->fromSub($referrerDomains, 'referrer_domains')
            ->select('domain', DB::raw('COUNT(*) as count'))
            ->groupBy('domain')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        return $topReferrerDomains;
    }

    /**
     * Per-user onboarding progress (a re-engagement work queue): recent real signups with
     * their schedule/event counts and click milestones. Uses its own page name so it does
     * not collide with the recent-signups paginator on the same view.
     */
    private function getOnboardingProgress()
    {
        $growth = app(GrowthExportService::class);
        $scheduleFilter = $growth->scheduleFilter();
        $eventFilter = $growth->eventFilter();

        return User::query()
            ->whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            // Same intent restriction as funnelCohort(): the queue tracks organizer onboarding
            ->where(function ($query) {
                $query->whereNull('signup_intent')->orWhere('signup_intent', 'organizer');
            })
            ->withCount([
                'createdRoles as schedules_count' => $scheduleFilter,
                'createdEvents as events_count' => $eventFilter,
            ])
            ->orderByDesc('created_at')
            ->paginate(
                15,
                ['id', 'name', 'email', 'created_at', 'schedule_form_viewed_at', 'event_form_viewed_at'],
                'onboarding_page'
            )
            ->withQueryString();
    }
}
