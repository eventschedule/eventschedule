<?php

namespace App\View\Analytics;

use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The Web tab of the analytics page: page traffic for the schedules and the event picked, its
 * hero chart and the panels under it. A page view-model of AnalyticsController::index()
 * (analytics/index), which has decided who may read what before it asks.
 */
final class WebTab
{
    /**
     * @param  mixed  $range  the address's range ('last_30_days' when absent)
     */
    public function load(AnalyticsService $analytics, User $user, Collection $roles, Collection $roleIds, $selectedRoleId, $selectedEventId, $range, string $period, Carbon $start, Carbon $end): array
    {
        // Get period comparison based on selected range (for dynamic comparison card)
        $periodComparison = $range !== 'all_time'
            ? $analytics->getPeriodComparison($user, $range, $start, $end, $selectedRoleId, $selectedEventId)
            : null;

        // Get total views (all time)
        $totalViews = $selectedEventId
            ? $analytics->getTotalViewsForEvent($selectedEventId)
            : $analytics->getTotalViewsForRoles(
                $selectedRoleId ? collect([$selectedRoleId]) : $roleIds
            );

        // Get top events
        $topEvents = $analytics->getTopEvents($user, 10, $start, $end, $selectedEventId, $selectedRoleId);

        // Broken links: schedule-scoped and unfiltered by event, because a miss has no event to
        // attribute it to. Only shown when a schedule is selected, for the same reason the event
        // picker is.
        $missingLinks = $selectedRoleId && ! $selectedEventId
            ? $analytics->getMissingLinks($selectedRoleId, $start, $end)
            : collect();

        // Get views by period for chart
        $viewsByPeriod = $analytics->getViewsByPeriod($user, $period, $start, $end, $selectedRoleId, $selectedEventId);

        // Get device breakdown
        $deviceBreakdown = $analytics->getDeviceBreakdown($user, $start, $end, $selectedRoleId, $selectedEventId);

        // Get views by schedule
        $viewsBySchedule = $analytics->getViewsBySchedule($user, $start, $end, $selectedRoleId);

        // Get top associated talents/venues (appearance views on this schedule)
        $topAppearances = collect();
        if ($selectedRoleId) {
            $selectedRole = $roles->firstWhere('id', $selectedRoleId);
            if ($selectedRole) {
                $topAppearances = $analytics->getTopAppearancesForSchedule($selectedRole, 10, $start, $end);
            }
        }

        // Get appearance views for talents/venues (views from appearing on other schedules)
        $appearanceViews = 0;
        $topSchedulesAppearedOn = collect();
        if ($selectedRoleId) {
            $selectedRole = $roles->firstWhere('id', $selectedRoleId);
            if ($selectedRole && ($selectedRole->isTalent() || $selectedRole->isVenue())) {
                $appearanceViews = $analytics->getTotalAppearanceViewsForRole($selectedRoleId, $start, $end);
                $topSchedulesAppearedOn = $analytics->getAppearancesByScheduleForRole($selectedRoleId, 10, $start, $end);
            }
        }

        // Get traffic sources
        $trafficSources = $analytics->getTrafficSources($user, $start, $end, $selectedRoleId);

        // Get top referrer domains
        $topReferrers = $analytics->getTopReferrerDomains($user, 10, $start, $end, $selectedRoleId);

        // Get top UTM parameters
        $topUtmSources = $analytics->getTopUtmParams($user, 'source', 10, $start, $end, $selectedRoleId);
        $topUtmMediums = $analytics->getTopUtmParams($user, 'medium', 10, $start, $end, $selectedRoleId);
        $topUtmCampaigns = $analytics->getTopUtmParams($user, 'campaign', 10, $start, $end, $selectedRoleId);

        // Get social link click stats
        $socialClickStats = $analytics->getSocialClickStats($user, $start, $end, $selectedRoleId);

        // Get visitor locations, and the whole each listed country is a share of
        $locationBreakdown = $analytics->getLocationBreakdown($user, 10, $start, $end, $selectedRoleId);
        $locationTotal = $locationBreakdown->isNotEmpty() ? $analytics->getLocationTotal($user, $start, $end, $selectedRoleId) : 0;

        // Get boost views by period for chart overlay
        $boostStats = $analytics->getBoostStats($user, $start, $end, $selectedRoleId);
        $boostViewsByPeriod = $boostStats['has_data']
            ? $analytics->getBoostViewsByPeriod($user, $period, $start, $end, $selectedRoleId)
            : collect();

        // Get newsletter views by period for chart overlay
        $newsletterStats = $analytics->getNewsletterStats($user, $start, $end, $selectedRoleId);
        $newsletterViewsByPeriod = $newsletterStats['has_data']
            ? $analytics->getNewsletterViewsByPeriod($user, $period, $start, $end, $selectedRoleId)
            : collect();

        // The hero chart's series, one point for every day, week or month of the range, and the
        // range before it laid under it point for point. "All time" starts where the data does
        // and not ten years back. The overlays are views that came from a boost or a newsletter.
        [$chartStart] = AnalyticsCharts::chartStart($range, $start, $period, $viewsByPeriod->pluck('period')->all());
        $pluck = fn ($rows) => collect($rows)->pluck('view_count', 'period')->all();
        [$keys, $values] = AnalyticsService::fillPeriods($pluck($viewsByPeriod), $period, $chartStart, $end);
        $viewsChart = [
            'keys' => $keys,
            'views' => $values,
            'boost' => $boostViewsByPeriod->isNotEmpty() ? AnalyticsService::fillPeriods($pluck($boostViewsByPeriod), $period, $chartStart, $end)[1] : [],
            'newsletter' => $newsletterViewsByPeriod->isNotEmpty() ? AnalyticsService::fillPeriods($pluck($newsletterViewsByPeriod), $period, $chartStart, $end)[1] : [],
            'previous' => [],
            'previousKeys' => [],
        ];
        // The events of the window, marked on the chart under the period they fall in.
        $viewsChart['events'] = AnalyticsCharts::chartEvents($analytics->getChartEvents($user, $chartStart, $end, $selectedRoleId, $selectedEventId), $period);
        if ($periodComparison) {
            [$previousStart, $previousEnd] = $analytics->previousWindow($range);
            [$previousKeys, $previousValues] = AnalyticsService::fillPeriods(
                $pluck($analytics->getViewsByPeriod($user, $period, $previousStart, $previousEnd, $selectedRoleId, $selectedEventId)),
                $period, $previousStart, $previousEnd
            );
            // Day for day from the start of each: "this month" so far is laid over the same
            // days of last month, not all of it.
            $viewsChart['previous'] = array_slice($previousValues, 0, count($keys));
            $viewsChart['previousKeys'] = array_slice($previousKeys, 0, count($keys));
        }

        return compact(
            'totalViews',
            'periodComparison',
            'topEvents',
            'missingLinks',
            'viewsByPeriod',
            'deviceBreakdown',
            'viewsBySchedule',
            'topAppearances',
            'appearanceViews',
            'topSchedulesAppearedOn',
            'trafficSources',
            'topReferrers',
            'boostViewsByPeriod',
            'newsletterViewsByPeriod',
            'topUtmSources',
            'topUtmMediums',
            'topUtmCampaigns',
            'socialClickStats',
            'locationBreakdown',
            'locationTotal',
            'viewsChart',
            'boostStats',
            'newsletterStats'
        );
    }
}
