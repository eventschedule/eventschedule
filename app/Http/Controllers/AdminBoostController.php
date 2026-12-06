<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Mail\PromotionDecision;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Messaging\OneSignalService;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\PromotionService;
use App\View\Admin\BoostPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $statusFilter = $request->input('status');

        return view('admin.boost', (new BoostPage)->load($range, $dates, $statusFilter));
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
