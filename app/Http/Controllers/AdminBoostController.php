<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Mail\PromotionDecision;
use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Services\AdminAlertService;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\OneSignalService;
use App\Services\PromotionService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminBoostController extends Controller
{
    use AdminReportPeriods;

    /**
     * Display the admin boost dashboard.
     */
    public function boost(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $range = $request->input('range', 'last_30_days');
        $dates = $this->getDateRange($range);
        $startDate = $dates['start'];
        $endDate = $dates['end'];

        // Summary metrics
        $totalCampaignsAllTime = BoostCampaign::count();
        $totalCampaignsInPeriod = BoostCampaign::whereBetween('created_at', [$startDate, $endDate])->count();
        $activeCampaigns = BoostCampaign::where('status', 'active')->count();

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

        // Average performance (from campaigns with meaningful statuses)
        $performanceCampaigns = BoostCampaign::whereIn('status', ['active', 'paused', 'completed'])
            ->whereBetween('created_at', [$startDate, $endDate]);

        $avgCtr = (clone $performanceCampaigns)->where('impressions', '>', 0)->avg(DB::raw('clicks / impressions * 100')) ?? 0;
        $avgCpc = (clone $performanceCampaigns)->where('clicks', '>', 0)->avg(DB::raw('actual_spend / clicks')) ?? 0;
        $avgCpm = (clone $performanceCampaigns)->where('impressions', '>', 0)->avg(DB::raw('actual_spend / impressions * 1000')) ?? 0;

        $totalWithStatus = (clone $performanceCampaigns)->count() + BoostCampaign::where('status', 'rejected')->whereBetween('created_at', [$startDate, $endDate])->count();
        $rejectedCount = BoostCampaign::where('status', 'rejected')->whereBetween('created_at', [$startDate, $endDate])->count();
        $rejectionRate = $totalWithStatus > 0 ? ($rejectedCount / $totalWithStatus * 100) : 0;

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

        // Status distribution
        $statusDistribution = BoostCampaign::selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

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

        $adSpendData = $allPeriods->map(fn ($period) => (float) ($adSpendTrend->firstWhere('period', $period)?->total ?? 0))->toArray();
        $markupData = $allPeriods->map(fn ($period) => (float) ($markupTrend->firstWhere('period', $period)?->total ?? 0))->toArray();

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

        // Campaigns table (paginated, filterable)
        $statusFilter = $request->input('status');
        $campaignsQuery = BoostCampaign::with(['event:id,name', 'user:id,name,email', 'role:id,subdomain,name'])
            ->orderByDesc('created_at');

        if ($statusFilter) {
            $campaignsQuery->where('status', $statusFilter);
        }

        $campaigns = $campaignsQuery->paginate(20)->withQueryString();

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

        return view('admin.boost', compact(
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
        ));
    }

    /**
     * Grant boost credit to a schedule.
     */
    public function boostGrantCredit(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        // Hosted only: credit pays a boost's charge, and a plain selfhost charges none, so a
        // granted balance is only ever spent on nothing.
        abort_unless(config('app.hosted'), 404);

        $request->validate([
            'subdomain' => 'required|exists:roles,subdomain',
            'amount' => 'required|numeric|min:1|max:5000',
        ]);

        $role = Role::where('subdomain', $request->subdomain)->firstOrFail();
        $oldCredit = $role->boost_credit;
        $amount = (float) $request->amount;
        $role->increment('boost_credit', $amount);

        AuditService::log(
            AuditService::ADMIN_BOOST_CREDIT,
            auth()->id(),
            'App\\Models\\Role',
            $role->id,
            ['boost_credit' => $oldCredit],
            ['boost_credit' => $oldCredit + $amount],
            "Granted \${$amount} boost credit to {$role->subdomain}",
        );

        return redirect()->back()->with('success', "Granted \${$request->amount} boost credit to {$role->subdomain}");
    }

    /**
     * Set boost spending limit for a schedule.
     */
    public function boostSetLimit(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        // Hosted only: ScheduleLimits::getBoostMaxBudget() reads boost_max_budget on hosted installs alone,
        // so off them a saved limit is never applied.
        abort_unless(config('app.hosted'), 404);

        $request->validate([
            'subdomain' => 'required|exists:roles,subdomain',
            'amount' => 'required|numeric|min:1|max:'.config('services.meta.max_budget', 1000),
        ]);

        $role = Role::where('subdomain', $request->subdomain)->firstOrFail();
        $oldLimit = $role->boost_max_budget;
        $amount = (float) $request->amount;
        $role->update(['boost_max_budget' => $amount]);

        AuditService::log(
            AuditService::ADMIN_BOOST_LIMIT,
            auth()->id(),
            'App\\Models\\Role',
            $role->id,
            ['boost_max_budget' => $oldLimit],
            ['boost_max_budget' => $amount],
            "Set boost spending limit to \${$amount} for {$role->subdomain}",
        );

        return redirect()->back()->with('success', "Set boost spending limit to \${$request->amount} for {$role->subdomain}");
    }

    /**
     * Approve an amount_mismatch boost campaign.
     */
    public function approveBoost(Request $request, $campaignId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $campaign = BoostCampaign::find($campaignId);

        if (! $campaign || $campaign->billing_status !== 'amount_mismatch') {
            return redirect()->back()->with('error', __('messages.boost_not_found'));
        }

        $campaign->update(['billing_status' => 'charged']);

        AuditService::log(AuditService::ADMIN_UPDATE, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'Approved amount_mismatch boost');

        return redirect()->back()->with('success', __('messages.boost_approved'));
    }

    /**
     * Refund an amount_mismatch boost campaign.
     */
    public function refundBoost(Request $request, $campaignId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $campaign = BoostCampaign::find($campaignId);

        if (! $campaign || $campaign->billing_status !== 'amount_mismatch') {
            return redirect()->back()->with('error', __('messages.boost_not_found'));
        }

        $billingService = new BoostBillingService;
        $result = $billingService->refundFull($campaign);

        if (! $result) {
            return redirect()->back()->with('error', 'Refund failed. Check logs for details.');
        }

        AuditService::log(AuditService::ADMIN_UPDATE, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'Refunded amount_mismatch boost');

        return redirect()->back()->with('success', __('messages.boost_refunded'));
    }

    /**
     * Approve an on-network promotion so it can start serving.
     */
    public function approvePromotion(Request $request, $campaignId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $campaign = BoostCampaign::awaitingReview()->find($campaignId);

        if (! $campaign) {
            return redirect()->back()->with('error', __('messages.boost_not_found'));
        }

        $campaign->update([
            'moderation_status' => 'approved',
            'moderated_by' => auth()->id(),
            'moderated_at' => now(),
            // Only a paid campaign starts delivering; one still awaiting payment stays put.
            'status' => $campaign->billing_status === 'charged' ? 'active' : $campaign->status,
        ]);

        // The candidate snapshot is cached, so without this the approval would not take
        // effect until the TTL expired.
        app(PromotionService::class)->forgetCandidates();

        $this->notifyPromotionDecision($campaign->fresh(), true);

        AuditService::log(AuditService::PROMO_APPROVE, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);

        return redirect()->back()->with('success', __('messages.promotion_approved'));
    }

    /**
     * Reject an on-network promotion and refund the advertiser.
     */
    public function rejectPromotion(Request $request, $campaignId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $request->validate(['moderation_notes' => ['nullable', 'string', 'max:2000']]);

        $campaign = BoostCampaign::awaitingReview()->find($campaignId);

        if (! $campaign) {
            return redirect()->back()->with('error', __('messages.boost_not_found'));
        }

        $campaign->update([
            'moderation_status' => 'rejected',
            'moderation_notes' => $request->input('moderation_notes'),
            'moderated_by' => auth()->id(),
            'moderated_at' => now(),
            'status' => 'rejected',
        ]);

        // Set the ad's own status, NOT meta_status: 'DISAPPROVED' there is Meta's verdict and
        // drives the boosts_disapproved alert, which must stay uncontaminated by this channel.
        $campaign->ads()->update(['status' => 'rejected']);

        $this->refundRejectedPromotion($campaign);

        app(PromotionService::class)->forgetCandidates();

        $this->notifyPromotionDecision($campaign->fresh(), false);

        AuditService::log(AuditService::PROMO_REJECT, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);

        return redirect()->back()->with('success', __('messages.promotion_rejected'));
    }

    /**
     * Tell the advertiser what happened to their campaign.
     *
     * An advertiser who has already paid and is waiting on a review must not be left
     * guessing, so both outcomes notify - mail plus push, mirroring what the Meta channel
     * already does on campaign creation.
     */
    private function notifyPromotionDecision(?BoostCampaign $campaign, bool $approved): void
    {
        // fresh() returns null if the row vanished mid-request, and ->user on null is fatal.
        if (! $campaign || ! $campaign->user) {
            return;
        }

        try {
            Mail::to($campaign->user->email)->send(new PromotionDecision($campaign, $approved));
        } catch (\Throwable $e) {
            // A failed notification must not roll back a completed moderation decision.
            Log::warning('Failed to send promotion decision email', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
        }

        OneSignalService::pushToUser($campaign->user, [
            'title_key' => $approved ? 'messages.push_promotion_approved_title' : 'messages.push_promotion_rejected_title',
            'body_key' => $approved ? 'messages.push_promotion_approved_body' : 'messages.push_promotion_rejected_body',
            'url' => route('boost.show', ['hash' => $campaign->hashedId()]),
            'options' => [],
        ]);
    }

    /**
     * Return the money for a rejected promotion.
     *
     * A rejected campaign has never served, so this is always a full refund - down the same
     * fork BoostController::cancel() uses: credit back to the wallet when it was paid that
     * way, Stripe otherwise.
     */
    private function refundRejectedPromotion(BoostCampaign $campaign): void
    {
        if ($campaign->billing_status !== 'charged') {
            return;
        }

        if (! $campaign->stripe_payment_intent_id) {
            // Delegated: the inline version checked billing_status outside its transaction and
            // locked only the Role, so two admins working the queue - or one double-click -
            // both passed the guard and both credited the wallet. refundCreditRemainder()
            // locks the CAMPAIGN and re-reads the status under that lock.
            //
            // Same amount: a rejected promotion never served, so actual_spend is 0 and
            // min(user_budget * (1 + markup_rate), total_charged) is exactly total_charged.
            (new BoostBillingService)->refundCreditRemainder($campaign);

            return;
        }

        if (config('app.hosted') && ! config('app.is_testing')) {
            (new BoostBillingService)->refundFull($campaign);
        }
    }
}
