<?php

namespace App\View\Analytics;

use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Carbon\Carbon;

/**
 * The Revenue tab of the analytics page: what was sold, through which promo codes, boosts and
 * newsletters, and the money over time against the window before. A page view-model of
 * AnalyticsController::index() (analytics/index), which has decided who may read what before it asks.
 */
final class RevenueTab
{
    /**
     * @param  mixed  $range  the address's range ('last_30_days' when absent)
     */
    public function load(AnalyticsService $analytics, User $user, $range, string $period, Carbon $start, Carbon $end, $selectedRoleId, $selectedEventId): array
    {
        // Get conversion stats
        $conversionStats = $analytics->getConversionStats($user, $start, $end, $selectedRoleId, $selectedEventId);

        // Get per-promo-code breakdown
        $promoCodeStats = $conversionStats['promo_sales'] > 0
            ? $analytics->getPromoCodeStats($user, $start, $end, $selectedRoleId, $selectedEventId)
            : collect();

        // Get top events by revenue
        $topEventsByRevenue = $analytics->getTopEventsByRevenue($user, 10, $start, $end, $selectedEventId, $selectedRoleId);

        // Get boost stats
        $boostStats = $analytics->getBoostStats($user, $start, $end, $selectedRoleId);

        // Get newsletter stats
        $newsletterStats = $analytics->getNewsletterStats($user, $start, $end, $selectedRoleId);

        // The money over time, and what it was the window before. Only in one currency: a bar
        // cannot add euros to dollars, and with more than one the figures above say each.
        $revenueChart = null;
        $revenueComparison = null;
        if ($conversionStats['currency_count'] === 1) {
            $currency = $conversionStats['primary_currency'];
            // All Time begins at the first month that took money (by month: a few dozen rows,
            // where by day it was every day of ten years).
            $chartStart = $start;
            if ($range === 'all_time') {
                $months = array_keys($analytics->getRevenueByPeriod($user, 'monthly', $start, $end, $currency, $selectedRoleId, $selectedEventId));
                sort($months);
                $chartStart = $months ? Carbon::createFromFormat('Y-m-d', $months[0].'-01')->startOfDay() : $end->copy()->subDays(29)->startOfDay();
            }
            [$keys, $values] = AnalyticsService::fillPeriods(
                $analytics->getRevenueByPeriod($user, $period, $chartStart, $end, $currency, $selectedRoleId, $selectedEventId),
                $period, $chartStart, $end
            );
            $revenueChart = ['keys' => $keys, 'values' => $values, 'currency' => $currency, 'previous' => [], 'previousKeys' => []];
            $revenueChart['events'] = AnalyticsCharts::chartEvents($analytics->getChartEvents($user, $chartStart, $end, $selectedRoleId, $selectedEventId, true), $period);

            if ($range !== 'all_time') {
                [$previousStart, $previousEnd, $label] = $analytics->previousWindow($range);
                $previous = $analytics->getRevenueTotal($user, $previousStart, $previousEnd, $currency, $selectedRoleId, $selectedEventId);
                [$previousKeys, $previousValues] = AnalyticsService::fillPeriods(
                    $analytics->getRevenueByPeriod($user, $period, $previousStart, $previousEnd, $currency, $selectedRoleId, $selectedEventId),
                    $period, $previousStart, $previousEnd
                );
                $revenueChart['previous'] = array_slice($previousValues, 0, count($keys));
                $revenueChart['previousKeys'] = array_slice($previousKeys, 0, count($keys));
                $revenueComparison = [
                    'previous' => $previous,
                    'percentage_change' => $previous > 0
                        ? round((($conversionStats['total_revenue'] - $previous) / $previous) * 100, 1)
                        : null,
                    'label' => $label,
                ];
            }
        }

        return compact(
            'conversionStats',
            'promoCodeStats',
            'topEventsByRevenue',
            'boostStats',
            'newsletterStats',
            'revenueChart',
            'revenueComparison'
        );
    }
}
