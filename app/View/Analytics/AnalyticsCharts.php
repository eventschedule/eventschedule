<?php

namespace App\View\Analytics;

use Carbon\Carbon;

/**
 * Where the analytics page's charts begin and which period an event is marked under, shared by
 * its Web and Revenue tabs.
 */
final class AnalyticsCharts
{
    /**
     * The events of a chart's window, each given the key of the period it falls in, so the chart
     * can mark it under that day, week or month.
     */
    public static function chartEvents(array $events, string $period): array
    {
        return array_map(fn ($e) => $e + ['key' => match ($period) {
            'weekly' => Carbon::parse($e['date'])->format('o-W'),
            'monthly' => substr($e['date'], 0, 7),
            default => $e['date'],
        }], $events);
    }

    /**
     * Where a chart begins. "All time" is ten years back as a WHERE clause, and as a chart that
     * is ten years of empty days before the first view: it begins at the first period that has
     * data instead. $keys are the period keys of the rows (any order).
     */
    public static function chartStart(string $range, Carbon $start, string $period, array $keys): array
    {
        if ($range !== 'all_time') {
            return [$start];
        }
        // All Time with no views at all (only appearances or broken links): the last 30 days,
        // not ten years of empty days.
        if (! $keys) {
            return [now()->subDays(29)->startOfDay()];
        }

        sort($keys);
        $first = (string) $keys[0];

        return [match (true) {
            (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $first) => Carbon::parse($first)->startOfDay(),
            (bool) preg_match('/^(\d{4})-(\d{2})$/', $first, $m) && $period === 'monthly' => Carbon::create((int) $m[1], (int) $m[2], 1)->startOfDay(),
            (bool) preg_match('/^(\d{4})-(\d{2})$/', $first, $m) => Carbon::now()->setISODate((int) $m[1], (int) $m[2])->startOfWeek(Carbon::MONDAY)->startOfDay(),
            default => $start,
        }];
    }
}
