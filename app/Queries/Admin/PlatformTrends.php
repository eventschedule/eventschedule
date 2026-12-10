<?php

namespace App\Queries\Admin;

use App\Models\AnalyticsEventsDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The trend series of the platform admin's report pages (/admin/users and /admin/revenue): new
 * accounts (and by sign-up method, with the organizers among them), new schedules, new events and
 * the money taken in the platform's currency, per day, week or month as the window's length asks,
 * on one set of labels. Moved from AdminReportPeriods::getTrendData() with its body unchanged
 * (docs/REFACTOR_PLAN.md, lane 14h), and shaped into steps.
 */
final class PlatformTrends
{
    public function series(Carbon $startDate, Carbon $endDate): array
    {
        [$formatKey, $labelFormat, $groupFormat, $dateFormatExpr] = $this->grouping($startDate, $endDate);

        [$usersTrend, $emailUsersTrend, $googleUsersTrend, $hybridUsersTrend] = $this->accountSeries($dateFormatExpr, $formatKey, $startDate, $endDate);

        [$schedulesTrend, $eventsTrend] = $this->contentSeries($formatKey, $startDate, $endDate);

        $revenueTrend = $this->revenueSeries($formatKey, $startDate, $endDate);

        [$allPeriods, $labels] = $this->labels($usersTrend, $schedulesTrend, $eventsTrend, $labelFormat, $groupFormat);

        $usersData = $allPeriods->map(fn ($period) => $usersTrend->firstWhere('period', $period)->count ?? 0)->toArray();
        $schedulesData = $allPeriods->map(fn ($period) => $schedulesTrend->firstWhere('period', $period)->count ?? 0)->toArray();
        $eventsData = $allPeriods->map(fn ($period) => $eventsTrend->firstWhere('period', $period)->count ?? 0)->toArray();
        $emailUsersData = $allPeriods->map(fn ($period) => $emailUsersTrend->firstWhere('period', $period)->count ?? 0)->toArray();
        $googleUsersData = $allPeriods->map(fn ($period) => $googleUsersTrend->firstWhere('period', $period)->count ?? 0)->toArray();
        $hybridUsersData = $allPeriods->map(fn ($period) => $hybridUsersTrend->firstWhere('period', $period)->count ?? 0)->toArray();
        $organizers = fn ($trend) => $allPeriods->map(fn ($period) => (int) ($trend->firstWhere('period', $period)->organizers ?? 0))->toArray();

        $revenueData = $allPeriods->map(fn ($period) => (float) ($revenueTrend->firstWhere('period', $period)->total ?? 0))->toArray();

        return [
            'labels' => $labels,
            'users' => $usersData,
            'schedules' => $schedulesData,
            'events' => $eventsData,
            'emailUsers' => $emailUsersData,
            'googleUsers' => $googleUsersData,
            'hybridUsers' => $hybridUsersData,
            'emailOrganizers' => $organizers($emailUsersTrend),
            'googleOrganizers' => $organizers($googleUsersTrend),
            'hybridOrganizers' => $organizers($hybridUsersTrend),
            'revenue' => $revenueData,
        ];
    }

    /**
     * How the window is cut: by day up to a month, by week up to three, by month beyond, and the
     * period expression the series are grouped on.
     *
     * @return array{'daily'|'weekly'|'monthly', string, string, \Illuminate\Contracts\Database\Query\Expression}
     */
    private function grouping(Carbon $startDate, Carbon $endDate): array
    {
        $daysDiff = $startDate->diffInDays($endDate);

        // Determine grouping based on date range
        // Using whitelisted format strings to prevent SQL injection
        $allowedFormats = [
            'daily' => '%Y-%m-%d',
            'weekly' => '%Y-%u',
            'monthly' => '%Y-%m',
        ];

        if ($daysDiff <= 31) {
            $formatKey = 'daily';
            $labelFormat = 'M d';
        } elseif ($daysDiff <= 90) {
            $formatKey = 'weekly';
            $labelFormat = 'W';
        } else {
            $formatKey = 'monthly';
            $labelFormat = 'M Y';
        }

        $groupFormat = $allowedFormats[$formatKey];

        // Build the DATE_FORMAT expression safely using whitelisted format
        $dateFormatExpr = match ($formatKey) {
            'daily' => DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d') as period"),
            'weekly' => DB::raw("DATE_FORMAT(created_at, '%Y-%u') as period"),
            'monthly' => DB::raw("DATE_FORMAT(created_at, '%Y-%m') as period"),
        };

        return [$formatKey, $labelFormat, $groupFormat, $dateFormatExpr];
    }

    /**
     * New verified accounts, the demo account left out: all of them, and by how they sign in.
     *
     * @param  'daily'|'weekly'|'monthly'  $formatKey
     */
    private function accountSeries($dateFormatExpr, string $formatKey, Carbon $startDate, Carbon $endDate): array
    {
        // Users trend (only confirmed, excluding demo user)
        $usersTrend = User::select(
            $dateFormatExpr,
            DB::raw('COUNT(*) as count')
        )
            ->whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        // Email users trend (users with password, no google_oauth_id), and how many of them are
        // organizers (the users page's Signups by method card can show either, or the rest).
        $emailUsersTrend = User::select(
            $dateFormatExpr,
            DB::raw('COUNT(*) as count'),
            DB::raw("SUM(signup_intent IS NULL OR signup_intent = 'organizer') as organizers")
        )
            ->whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('password')
            ->whereNull('google_oauth_id')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        // Google users trend (users with google_oauth_id, no password)
        $googleUsersTrend = User::select(
            match ($formatKey) {
                'daily' => DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d') as period"),
                'weekly' => DB::raw("DATE_FORMAT(created_at, '%Y-%u') as period"),
                'monthly' => DB::raw("DATE_FORMAT(created_at, '%Y-%m') as period"),
            },
            DB::raw('COUNT(*) as count'),
            DB::raw("SUM(signup_intent IS NULL OR signup_intent = 'organizer') as organizers")
        )
            ->whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('google_oauth_id')
            ->whereNull('password')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        // Hybrid users trend (users with both password and google_oauth_id)
        $hybridUsersTrend = User::select(
            match ($formatKey) {
                'daily' => DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d') as period"),
                'weekly' => DB::raw("DATE_FORMAT(created_at, '%Y-%u') as period"),
                'monthly' => DB::raw("DATE_FORMAT(created_at, '%Y-%m') as period"),
            },
            DB::raw('COUNT(*) as count'),
            DB::raw("SUM(signup_intent IS NULL OR signup_intent = 'organizer') as organizers")
        )
            ->whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            ->whereNotNull('password')
            ->whereNotNull('google_oauth_id')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        return [$usersTrend, $emailUsersTrend, $googleUsersTrend, $hybridUsersTrend];
    }

    /**
     * New claimed schedules and new events, the demo's left out.
     *
     * @param  'daily'|'weekly'|'monthly'  $formatKey
     */
    private function contentSeries(string $formatKey, Carbon $startDate, Carbon $endDate): array
    {
        // Schedules trend (only claimed, excluding demo roles)
        $schedulesTrend = Role::select(
            match ($formatKey) {
                'daily' => DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d') as period"),
                'weekly' => DB::raw("DATE_FORMAT(created_at, '%Y-%u') as period"),
                'monthly' => DB::raw("DATE_FORMAT(created_at, '%Y-%m') as period"),
            },
            DB::raw('COUNT(*) as count')
        )
            ->whereNotNull('user_id')
            ->where(function ($query) {
                $query->whereNotNull('email_verified_at')
                    ->orWhereNotNull('phone_verified_at');
            })
            ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
            ->where('subdomain', 'not like', 'demo-%')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        // Events trend (excluding demo events)
        $eventsTrend = Event::select(
            match ($formatKey) {
                'daily' => DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d') as period"),
                'weekly' => DB::raw("DATE_FORMAT(created_at, '%Y-%u') as period"),
                'monthly' => DB::raw("DATE_FORMAT(created_at, '%Y-%m') as period"),
            },
            DB::raw('COUNT(*) as count')
        )
            ->whereDoesntHave('roles', function ($query) {
                $query->where('subdomain', DemoService::DEMO_ROLE_SUBDOMAIN)
                    ->orWhere('subdomain', 'like', 'demo-%');
            })
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        return [$schedulesTrend, $eventsTrend];
    }

    /** @param  'daily'|'weekly'|'monthly'  $formatKey */
    private function revenueSeries(string $formatKey, Carbon $startDate, Carbon $endDate)
    {
        // Revenue trend (from analytics_events_daily)
        $revenueTrend = AnalyticsEventsDaily::select(
            match ($formatKey) {
                'daily' => DB::raw("DATE_FORMAT(date, '%Y-%m-%d') as period"),
                'weekly' => DB::raw("DATE_FORMAT(date, '%Y-%u') as period"),
                'monthly' => DB::raw("DATE_FORMAT(date, '%Y-%m') as period"),
            },
            DB::raw('SUM(revenue) as total')
        )
            // One currency, the platform's, like the tiles beside this chart: a line that adds
            // dollars to euros to shekels day by day measures nothing.
            ->whereIn('event_id', Event::query()->select('id')
                ->whereRaw("UPPER(COALESCE(NULLIF(ticket_currency_code, ''), 'USD')) = ?", [strtoupper(platform_currency())]))
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        return $revenueTrend;
    }

    /**
     * The periods any of the three counts has, in order, and how each is written on the chart.
     */
    private function labels($usersTrend, $schedulesTrend, $eventsTrend, string $labelFormat, string $groupFormat): array
    {
        // Build unified labels
        $allPeriods = collect()
            ->merge($usersTrend->pluck('period'))
            ->merge($schedulesTrend->pluck('period'))
            ->merge($eventsTrend->pluck('period'))
            ->unique()
            ->sort()
            ->values();

        $labels = $allPeriods->map(function ($period) use ($labelFormat, $groupFormat) {
            if ($groupFormat === '%Y-%u') {
                // Parse week format
                $parts = explode('-', $period);
                if (count($parts) === 2) {
                    return 'Week '.ltrim($parts[1], '0');
                }
            }
            try {
                return Carbon::parse($period)->format($labelFormat);
            } catch (\Exception $e) {
                return $period;
            }
        })->toArray();

        return [$allPeriods, $labels];
    }
}
