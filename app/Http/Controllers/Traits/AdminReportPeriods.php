<?php

namespace App\Http\Controllers\Traits;

use App\Services\Admin\AdminDateRange;

/**
 * The period an admin report covers, shared by the report pages that were one AdminController
 * until docs/REFACTOR_PLAN.md S2.1 split it by page. Moved verbatim. The trend series that lived
 * here too is App\Queries\Admin\PlatformTrends (lane 14h).
 */
trait AdminReportPeriods
{
    /**
     * Get date range based on selection. See AdminDateRange, which the growth endpoint and
     * app:export-growth share so a range means the same window everywhere.
     */
    private function getDateRange(mixed $range): array
    {
        return AdminDateRange::for($range);
    }
}
