<?php

namespace App\Actions\Promotions;

use App\Models\BoostCampaign;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\BoostPartnerService;
use App\Services\Promotions\MetaAdsService;

/**
 * Stopping boosts because what they advertise is going away or is off: a schedule deleted
 * (App\Actions\Schedules\DeleteSchedule), an account deleted (App\Actions\Accounts\DeleteAccount),
 * an event cancelled or deleted (EventLifecycleService::cancelBoosts()). Each caller says WHICH boosts
 * (StopBoostsInput::$boosts: a schedule's, a person's, an event's); every unsettled one of them is
 * stopped here the same way.
 *
 * Role's and Event's deleting hooks call it too, for a row removed by any other road (a
 * performer's own events going with its schedule, a demo reset), and after a door's own call.
 *
 * A partner boost is stopped through BoostPartnerService and nothing else. Any other boost is
 * cancelled under a row lock, and only while it can still be cancelled (a second request or a
 * webhook may have got there first), then deleted at Meta (when the install has Meta set up) and
 * refunded where the platform holds its money. A finished boost is left to the reconcile, which
 * reads Meta's final spend, except where the caller settles it now (the hooks:
 * StopBoostsInput::$settlesCompleted).
 *
 * Until 2026-12 this loop was written out five times: in the two deletions and the event
 * lifecycle, and in the two hooks, whose older copy took no lock and refunded only a boost marked
 * charged, so a card payment that did not match the price was kept when a hook got there first.
 */
final class StopBoosts
{
    public function handle(StopBoostsInput $input): void
    {
        $activeCampaigns = $input->boosts
            ->unsettled()
            ->get();

        foreach ($activeCampaigns as $campaign) {
            // A partner boost is stopped, never deleted at Meta and never refunded: the platform
            // holds none of its money, and its spend must stay readable for the statement.
            if ($campaign->isPartner()) {
                BoostPartnerService::stopInCascade($campaign);

                continue;
            }

            try {
                $cancelled = \DB::transaction(function () use ($campaign, $input) {
                    $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
                    if (! $campaign || ! ($campaign->canBeCancelled() || ($input->settlesCompleted && $campaign->status === 'completed'))) {
                        return false;
                    }
                    $campaign->update([
                        'status' => 'cancelled',
                        'meta_status' => $campaign->meta_campaign_id ? 'DELETED' : null,
                    ]);

                    return true;
                });

                if ($cancelled) {
                    if ($campaign->meta_campaign_id && MetaAdsService::isBoostConfigured()) {
                        (new MetaAdsService)->deleteCampaign($campaign);
                    }

                    // Gate the STRIPE call, not the refund. settlePayment()'s credit branch
                    // debits boost_credit regardless of mode, so gating the whole block meant
                    // deleting on selfhost destroyed the advertiser's wallet balance outright.
                    // refundOnCancellation() reaches Stripe only when there is an intent, which
                    // a selfhost campaign never has.
                    $campaign->refresh();
                    if (! in_array($campaign->billing_status, ['refunded', 'partially_refunded'])) {
                        $billingService = new BoostBillingService;
                        if ($campaign->billing_status === 'pending') {
                            if (config('app.hosted') && ! config('app.is_testing') && $campaign->stripe_payment_intent_id) {
                                $billingService->cancelPaymentIntent($campaign);
                            }
                        } else {
                            $billingService->refundOnCancellation($campaign);
                        }
                    }
                }
            } catch (\Exception $e) {
                \Log::warning($input->failure, array_merge(['campaign_id' => $campaign->id], $input->context, [
                    'error' => $e->getMessage(),
                ]));
            }
        }
    }
}
