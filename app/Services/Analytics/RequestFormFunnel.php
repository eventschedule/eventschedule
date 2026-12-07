<?php

namespace App\Services\Analytics;

use App\Models\MarketingDailyStat;
use App\Models\PageView;
use Illuminate\Http\Request;

/** How many visitors see a public request form, and how many send it. */
final class RequestFormFunnel
{
    /**
     * Count one stage of a public request form's funnel: the "Submit your event" page or the
     * booking request page (MarketingDailyStat::COLUMNS).
     *
     * One visitor per UTC day per stage, with the bot filters the sign-up counters use, so the
     * stages compare with each other: someone who submits three events is one visitor who
     * submitted, as they were one visitor who saw the form.
     */
    public static function count(string $column, string $bucket, Request $request): void
    {
        // A counter never costs a page view or a saved event: the daily slot is a cache write,
        // which on hosted is a database write, and this runs on a public page and again after
        // the submission is already stored.
        try {
            $ip = PageView::clientIp($request);

            if (! PageView::isBot($request->userAgent())
                && ! PageView::isSuspiciousRequest($request)
                && PageView::isFirstDailyVisit($bucket, $ip, $request->userAgent())) {
                MarketingDailyStat::record($column);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
