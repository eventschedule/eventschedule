<?php

namespace App\View\Admin;

use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Services\Admin\AdminAlertService;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\PromotionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The platform admin's boost page (/admin/boost): campaigns and money over the window (the markup
 * net of refunds, what went to Meta, refunds), how the campaigns performed, the alerts (payments
 * stuck, failures and disapprovals of the last BOOST_ALERT_DAYS), the spend and markup series, the
 * biggest boosters, the credit and limits granted, every campaign by status, the latest billing
 * records and the promotions waiting for review. A page view-model of AdminBoostController::boost(),
 * its body moved unchanged (docs/REFACTOR_PLAN.md, lane 14h); the door reads the range and the
 * status filter.
 */
final class BoostPage
{
    /**
     * @param  mixed  $range  the address's range ('last_30_days' when absent)
     * @param  array  $dates  the window it names (AdminDateRange::for())
     * @param  mixed  $statusFilter  the campaigns table's ?status=
     */
    public function load($range, array $dates, $statusFilter): array
    {
        $startDate = $dates['start'];
        $endDate = $dates['end'];

        [$totalCampaignsAllTime, $totalCampaignsInPeriod, $activeCampaigns] = $this->campaignCounts($startDate, $endDate);

        [$markupRevenue, $markupCurrency, $totalAdSpend, $totalRefunds] = $this->money($startDate, $endDate);

        [$avgCtr, $avgCpc, $avgCpm, $rejectionRate] = $this->performance($startDate, $endDate);

        [$stuckPending, $failedCampaigns, $disapprovedCampaigns] = $this->alerts();

        // Status distribution
        $statusDistribution = BoostCampaign::selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        [$trendLabels, $adSpendData, $markupData] = $this->trend($startDate, $endDate);

        [$topBoosters, $topBoosterRoles] = $this->topBoosters();

        [$rolesWithCredit, $rolesWithLimit] = $this->creditAndLimits();

        $campaigns = $this->campaigns($statusFilter);

        // Recent billing records
        $recentBilling = BoostBillingRecord::with(['campaign:id,name,currency_code'])
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        // Approve-before-serve review queue. Same predicate as AdminAlertService's
        // promos_pending count, so the dashboard badge and this panel can never disagree.
        $pendingPromotions = PromotionService::isEnabled()
            ? BoostCampaign::awaitingReview()
                ->with(['event', 'role', 'user', 'ads'])
                ->orderBy('created_at')
                ->limit(50)
                ->get()
            : collect();

        return compact(
            'pendingPromotions',
            'range',
            'totalCampaignsAllTime',
            'totalCampaignsInPeriod',
            'activeCampaigns',
            'markupRevenue',
            'markupCurrency',
            'totalAdSpend',
            'totalRefunds',
            'avgCtr',
            'avgCpc',
            'avgCpm',
            'rejectionRate',
            'stuckPending',
            'failedCampaigns',
            'disapprovedCampaigns',
            'statusDistribution',
            'trendLabels',
            'adSpendData',
            'markupData',
            'topBoosters',
            'topBoosterRoles',
            'rolesWithCredit',
            'rolesWithLimit',
            'campaigns',
            'statusFilter',
            'recentBilling',
        );
    }

    private function campaignCounts($startDate, $endDate): array
    {
        // Summary metrics
        $totalCampaignsAllTime = BoostCampaign::count();
        $totalCampaignsInPeriod = BoostCampaign::whereBetween('created_at', [$startDate, $endDate])->count();
        $activeCampaigns = BoostCampaign::where('status', 'active')->count();

        return [$totalCampaignsAllTime, $totalCampaignsInPeriod, $activeCampaigns];
    }

    /**
     * The markup kept, net of refunds, and its currency; what went to Meta; what was refunded.
     */
    private function money($startDate, $endDate): array
    {
        // Net of refunds. A refund record writes markup_amount = 0 (there is no markup to
        // reverse - the money goes back as principal), so summing charges alone reported the
        // full markup on a campaign that was refunded most of its budget.
        $markupRevenue = BoostBillingRecord::where('type', 'charge')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('markup_amount')
            - BoostBillingRecord::where('type', 'refund')
                ->where('status', 'completed')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->sum('markup_amount');

        // The markup tile spans both rails, so its label comes off the campaigns rather than
        // from META_DEFAULT_CURRENCY. $boostCurrency below stays on the Meta config: the tiles
        // that use it are Meta-only spend and the per-campaign budget ceiling, which really are
        // denominated in the Meta ad account's currency.
        $markupCurrency = BoostBillingService::markupCurrency($startDate, $endDate);

        // Meta only. This tile means "money that left for an external ad platform"; a network
        // promotion buys inventory on this instance, so its delivery is revenue the operator
        // KEPT, not a cost. Summing both channels counted the same money as spend and as
        // revenue, and disagreed with the SUM(meta_spend) chart rendered beside it.
        // A boost partner's campaigns spend in the partner's own ad account, not the platform's,
        // so they are left out here; the platform earns its fee on them through boost statements.
        $totalAdSpend = BoostCampaign::meta()
            ->whereNull('boost_partner_id')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('actual_spend');

        $totalRefunds = BoostBillingRecord::where('type', 'refund')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('amount');

        return [$markupRevenue, $markupCurrency, $totalAdSpend, $totalRefunds];
    }

    private function performance($startDate, $endDate): array
    {
        // Average performance (from campaigns with meaningful statuses)
        $performanceCampaigns = BoostCampaign::whereIn('status', ['active', 'paused', 'completed'])
            ->whereBetween('created_at', [$startDate, $endDate]);

        $avgCtr = (clone $performanceCampaigns)->where('impressions', '>', 0)->avg(DB::raw('clicks / impressions * 100')) ?? 0;
        $avgCpc = (clone $performanceCampaigns)->where('clicks', '>', 0)->avg(DB::raw('actual_spend / clicks')) ?? 0;
        $avgCpm = (clone $performanceCampaigns)->where('impressions', '>', 0)->avg(DB::raw('actual_spend / impressions * 1000')) ?? 0;

        $totalWithStatus = (clone $performanceCampaigns)->count() + BoostCampaign::where('status', 'rejected')->whereBetween('created_at', [$startDate, $endDate])->count();
        $rejectedCount = BoostCampaign::where('status', 'rejected')->whereBetween('created_at', [$startDate, $endDate])->count();
        $rejectionRate = $totalWithStatus > 0 ? ($rejectedCount / $totalWithStatus * 100) : 0;

        return [$avgCtr, $avgCpc, $avgCpm, $rejectionRate];
    }

    private function alerts(): array
    {
        // Alerts (not date-filtered)
        $stuckPending = BoostCampaign::with(['event:id,name', 'user:id,name,email', 'role:id,subdomain,name'])
            ->where('status', 'pending_payment')
            ->where('created_at', '<', now()->subMinutes(30))
            ->get();

        // Windowed rather than capped at 10: nothing ever transitions a campaign out of
        // 'failed', and Meta's DISAPPROVED is never cleared, so an all-time list only
        // grows and a silent limit(10) would hide the newest entries behind old ones.
        // The window matches AdminAlertService::BOOST_ALERT_DAYS so the dashboard alert
        // count and this list always agree.
        $boostAlertSince = now()->subDays(AdminAlertService::BOOST_ALERT_DAYS);

        $failedCampaigns = BoostCampaign::with(['event:id,name', 'user:id,name,email'])
            ->where('status', 'failed')
            ->where('created_at', '>=', $boostAlertSince)
            ->orderByDesc('created_at')
            ->get();

        // Meta writes its verdict to boost_ads.meta_status; boost_ads.status is a
        // separate lowercase app enum that never holds DISAPPROVED.
        $disapprovedCampaigns = BoostCampaign::with(['event:id,name', 'user:id,name,email'])
            ->where('created_at', '>=', $boostAlertSince)
            ->whereHas('ads', function ($q) {
                $q->where('meta_status', 'DISAPPROVED');
            })
            ->orderByDesc('created_at')
            ->get();

        return [$stuckPending, $failedCampaigns, $disapprovedCampaigns];
    }

    /**
     * What went to Meta and the markup kept, per day, week or month as the window's length asks.
     */
    private function trend($startDate, $endDate): array
    {
        // Performance trend data
        $daysDiff = $startDate->diffInDays($endDate);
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

        $dateFormatExpr = match ($formatKey) {
            'daily' => DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d') as period"),
            'weekly' => DB::raw("DATE_FORMAT(created_at, '%Y-%u') as period"),
            'monthly' => DB::raw("DATE_FORMAT(created_at, '%Y-%m') as period"),
        };

        $adSpendTrend = BoostBillingRecord::select(
            $dateFormatExpr,
            DB::raw('SUM(meta_spend) as total')
        )
            ->where('type', 'charge')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        $markupTrend = BoostBillingRecord::select(
            match ($formatKey) {
                'daily' => DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d') as period"),
                'weekly' => DB::raw("DATE_FORMAT(created_at, '%Y-%u') as period"),
                'monthly' => DB::raw("DATE_FORMAT(created_at, '%Y-%m') as period"),
            },
            DB::raw('SUM(markup_amount) as total')
        )
            ->where('type', 'charge')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        $allPeriods = collect()
            ->merge($adSpendTrend->pluck('period'))
            ->merge($markupTrend->pluck('period'))
            ->unique()
            ->sort()
            ->values();

        $trendLabels = $allPeriods->map(function ($period) use ($labelFormat) {
            if (str_contains($labelFormat, 'W')) {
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

        $adSpendData = $allPeriods->map(fn ($period) => (float) ($adSpendTrend->firstWhere('period', $period)?->total ?? 0))->toArray(); // @phpstan-ignore property.notFound (an alias the query selects)
        $markupData = $allPeriods->map(fn ($period) => (float) ($markupTrend->firstWhere('period', $period)?->total ?? 0))->toArray(); // @phpstan-ignore property.notFound (an alias the query selects)

        return [$trendLabels, $adSpendData, $markupData];
    }

    private function topBoosters(): array
    {
        // Top boosters
        $topBoosters = BoostCampaign::select(
            'role_id',
            DB::raw('COUNT(*) as campaign_count'),
            DB::raw('SUM(user_budget) as total_budget'),
            DB::raw('SUM(actual_spend) as total_spend'),
            DB::raw('SUM(impressions) as total_impressions'),
            DB::raw('SUM(clicks) as total_clicks')
        )
            ->groupBy('role_id')
            ->orderByDesc('total_budget')
            ->limit(10)
            ->get();

        $topBoosterRoleIds = $topBoosters->pluck('role_id')->toArray();
        $topBoosterRoles = Role::whereIn('id', $topBoosterRoleIds)->get()->keyBy('id');

        return [$topBoosters, $topBoosterRoles];
    }

    private function creditAndLimits(): array
    {
        // Grant credit section
        $rolesWithCredit = Role::where('boost_credit', '>', 0)
            ->select('subdomain', 'boost_credit')
            ->orderByDesc('boost_credit')
            ->get();

        // Spending limit section
        $rolesWithLimit = Role::whereNotNull('boost_max_budget')
            ->select('subdomain', 'boost_max_budget')
            ->orderByDesc('boost_max_budget')
            ->get();

        return [$rolesWithCredit, $rolesWithLimit];
    }

    private function campaigns($statusFilter)
    {
        // Campaigns table (paginated, filterable)
        $campaignsQuery = BoostCampaign::with(['event:id,name', 'user:id,name,email', 'role:id,subdomain,name'])
            ->orderByDesc('created_at');

        if ($statusFilter) {
            $campaignsQuery->where('status', $statusFilter);
        }

        $campaigns = $campaignsQuery->paginate(20)->withQueryString();

        return $campaigns;
    }
}
