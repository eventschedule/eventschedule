<?php

namespace App\Actions\Promotions;

use App\Models\BoostCampaign;
use App\Services\Admin\AuditService;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\MetaAdsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cancelling a boost: it is over here, then deleted at Meta, then what was not spent is refunded.
 * The door (BoostController::cancel()) has decided that this person may, and that the boost is one
 * the platform runs (a partner's is stopped through BoostPartnerService).
 *
 * The Meta service is the door's choice (the fake one when boosting is not configured).
 */
final class CancelBoost
{
    public function __construct(private readonly MetaAdsService $metaService) {}

    /** False when it can no longer be cancelled: another request or a webhook got there first. */
    public function handle(BoostCampaign $campaign, int $userId): bool
    {
        // Update status in a transaction with locking (before Meta deletion, which is irreversible)
        $cancelled = DB::transaction(function () use ($campaign) {
            $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
            if (! $campaign->canBeCancelled()) {
                return false;
            }
            $campaign->update([
                'status' => 'cancelled',
                'meta_status' => $campaign->meta_campaign_id ? 'DELETED' : null,
            ]);

            return true;
        });

        if (! $cancelled) {
            return false;
        }

        AuditService::log(AuditService::BOOST_CANCEL, $userId, 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);

        if ($campaign->meta_campaign_id) {
            $deleted = $this->metaService->deleteCampaign($campaign);
            if (! $deleted) {
                Log::warning('Boost Meta campaign deletion failed after local cancellation', [
                    'campaign_id' => $campaign->id,
                    'meta_campaign_id' => $campaign->meta_campaign_id,
                ]);
            }
        }

        $this->refund($campaign);

        return true;
    }

    /** What the platform holds of the money goes back. */
    private function refund(BoostCampaign $campaign): void
    {
        // Attempt refund outside the transaction (billing methods handle their own locking)
        $campaign->refresh();
        if (! in_array($campaign->billing_status, ['refunded', 'partially_refunded'])) {
            if (! $campaign->stripe_payment_intent_id && $campaign->billing_status === 'charged') {
                // Credit-paid campaign - return the UNDELIVERED portion to the wallet.
                // This used to hand back total_charged in full without subtracting delivered
                // spend, so a campaign could be run to near-exhaustion and then cancelled for a
                // complete refund. refundOnCancellation() syncs spend first and returns only
                // what was never delivered.
                (new BoostBillingService)->refundOnCancellation($campaign);
            } elseif (config('app.hosted') && ! config('app.is_testing')) {
                $billingService = new BoostBillingService;

                if ($campaign->billing_status === 'pending') {
                    // Payment may not have been confirmed yet - cancel the intent
                    if ($campaign->stripe_payment_intent_id) {
                        $billingService->cancelPaymentIntent($campaign);
                    }
                } else {
                    $this->syncSpend($campaign);

                    $refunded = $billingService->refundOnCancellation($campaign);

                    if (! $refunded) {
                        Log::warning('Boost cancellation refund failed', [
                            'campaign_id' => $campaign->id,
                        ]);
                    }
                }
            }
        }
    }

    private function syncSpend(BoostCampaign $campaign): void
    {
        // Sync actual_spend from Meta before refund to prevent over-refund
        if ($campaign->meta_campaign_id && $campaign->actual_spend === null) {
            try {
                $insights = $this->metaService->fetchCampaignInsights($campaign);
                if ($insights && isset($insights['spend'])) {
                    $campaign->update([
                        'actual_spend' => (float) $insights['spend'],
                        'analytics_synced_at' => now(),
                    ]);
                    $campaign->refresh();
                }
            } catch (\Exception $e) {
                Log::warning('Failed to sync Meta spend before boost refund', [
                    'campaign_id' => $campaign->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
