<?php

namespace App\Actions\Promotions;

use App\Models\BoostAd;
use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Promotions\AdsService;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\PromotionBillingService;
use App\Services\Promotions\PromotionModerationService;
use App\Services\Promotions\PromotionService;
use Illuminate\Support\Facades\DB;

/**
 * Buying an on-network promotion: a campaign shown in other schedules' slots for an event, paid
 * from the schedule's promotion credit or the card the buyer confirmed (on hosted), and its ad.
 * The door (PromotionController::store()) has validated the form and decided that this person
 * may promote this event through this schedule, within its budget ceiling.
 *
 * Mirrors the shape of the Meta purchase (BuyBoost) - the same three settlement branches, the
 * same duplicate-intent guard, the same role lock - without touching that path, the Meta money path.
 */
final class BuyPromotion
{
    public function handle(BuyPromotionInput $input): BuyPromotionOutcome|BuyPromotionRefused
    {
        if ($answer = $this->campaignOfThisPayment($input)) {
            return $answer;
        }

        $budget = round((float) $input->budget, 2);
        $pricingModel = $input->pricingModel;
        $rate = (float) AdsService::setting($pricingModel === 'cpm' ? 'native_cpm' : 'native_cpc',
            $pricingModel === 'cpm' ? 2.00 : 0.25);

        // A zero rate would make both chargeImpression() and chargeClick() free, so the campaign
        // would deliver forever without ever exhausting its budget. Refuse to sell it rather than
        // create something that can never complete.
        //
        // CPM needs a floor rather than just "> 0": impressionCostMicros() is
        // intdiv($unit_rate_micros, 1000), and toMicros() scales dollars by 1e6, so any CPM
        // below $0.001 truncates to a cost of 0 and behaves exactly like a zero rate. CPC uses
        // the rate directly (clickCostMicros), so a small CPC is harmless.
        if ($rate <= 0 || ($pricingModel === 'cpm' && $rate < 0.001)) {
            return new BuyPromotionRefused(BuyPromotionRefused::RATE_NOT_CONFIGURED);
        }

        $campaign = $this->openCampaign($input, $budget, $pricingModel, $rate);
        if (! $campaign) {
            return new BuyPromotionRefused(BuyPromotionRefused::MAX_CONCURRENT);
        }

        if ($refused = $this->createAd($input, $campaign)) {
            return $refused;
        }

        if (! $this->pay($campaign, $input->role, $input)) {
            return new BuyPromotionRefused(BuyPromotionRefused::PAYMENT_FAILED);
        }

        $campaign->update([
            'status' => PromotionModerationService::activationStatusFor($campaign),
            'moderation_status' => PromotionModerationService::moderationStatusFor($campaign),
        ]);

        app(PromotionService::class)->forgetCandidates();

        AuditService::log(
            AuditService::PROMO_CREATE, $input->userId, 'BoostCampaign', $campaign->id,
            null, null, 'role_id:'.$campaign->role_id
        );

        return new BuyPromotionOutcome($campaign);
    }

    /**
     * Same duplicate-payment guard as the Meta flow: stripe_payment_intent_id is UNIQUE, so a
     * double submit would otherwise hit a constraint violation instead of landing the buyer on
     * their campaign. Somebody else's campaign is refused.
     */
    private function campaignOfThisPayment(BuyPromotionInput $input): BuyPromotionOutcome|BuyPromotionRefused|null
    {
        if ($input->paymentIntentId) {
            $existing = BoostCampaign::where('stripe_payment_intent_id', $input->paymentIntentId)->first();

            if ($existing) {
                return $existing->user_id === $input->userId
                    ? new BuyPromotionOutcome($existing, again: true)
                    : new BuyPromotionRefused(BuyPromotionRefused::NOT_YOURS);
            }
        }

        return null;
    }

    /**
     * The campaign, pending payment, unless the schedule is at its cap. Concurrency cap, counted
     * only against network campaigns so the two channels never starve each other.
     */
    private function openCampaign(BuyPromotionInput $input, float $budget, string $pricingModel, float $rate): ?BoostCampaign
    {
        $role = $input->role;
        $event = $input->event;
        $campaign = null;

        $capReached = DB::transaction(function () use ($role, &$campaign, $event, $budget, $pricingModel, $rate, $input) {
            DB::table('roles')->where('id', $role->id)->lockForUpdate()->first();

            $active = BoostCampaign::network()
                ->where('role_id', $role->id)
                ->whereIn('status', ['active', 'paused', 'pending_payment', 'pending_review'])
                ->count();

            if ($active >= (int) config('ads.native_max_concurrent', 2)) {
                return true;
            }

            $campaign = BoostCampaign::create([
                'event_id' => $event->id,
                'role_id' => $role->id,
                'user_id' => $input->userId,
                'channel' => 'network',
                'name' => mb_substr($event->name ?: __('messages.promotion'), 0, 191),
                'status' => 'pending_payment',
                'moderation_status' => 'pending',
                'billing_status' => 'pending',
                'user_budget' => $budget,
                'budget_type' => 'lifetime',
                'lifetime_budget' => $budget,
                'currency_code' => AdsService::nativeCurrency(),
                'pricing_model' => $pricingModel,
                'unit_rate_micros' => PromotionBillingService::toMicros($rate),
                'budget_micros' => PromotionBillingService::toMicros($budget),
                'scheduled_start' => $input->scheduledStart,
                'scheduled_end' => $input->scheduledEnd,
                // Claim the intent AT INSERT so the UNIQUE index on this column is what
                // arbitrates concurrent submits. Checking for an existing campaign earlier and
                // then not writing the column left a window where two requests both passed the
                // check, both inserted, and the loser only discovered the collision later -
                // inside confirmPayment(), which swallows it and reports "payment failed" to a
                // customer whose card was charged. pay() nulls this again if the
                // purchase ends up being covered by credit.
                'stripe_payment_intent_id' => $input->paymentIntentId ?: null,
                'network_targeting' => array_filter([
                    'visitor_countries' => $input->visitorCountries,
                    'schedule_types' => $input->scheduleTypes,
                ]),
            ]);

            // Not fillable, so it cannot be mass-assigned from the request: a network
            // promotion has no external ad spend to mark up, so the whole charge is revenue.
            $campaign->markup_rate = 0;
            $campaign->save();

            return false;
        });

        return $capReached ? null : $campaign;
    }

    /** The campaign's one ad; a failure marks the campaign failed and releases the payment. */
    private function createAd(BuyPromotionInput $input, BoostCampaign $campaign): ?BuyPromotionRefused
    {
        $event = $input->event;

        try {
            BoostAd::create([
                'boost_campaign_id' => $campaign->id,
                'headline' => mb_substr($input->headline ?: $event->translatedName(), 0, 255),
                'primary_text' => $input->primaryText,
                'image_url' => $event->flyer_image_url,
                // NOT the custom-domain variant: EventUrls::buildGuestUrl() emits an unverified custom
                // domain for any non-'direct' mode, and this value becomes a redirect target.
                'destination_url' => $event->getGuestUrl(false, null, false),
                'variant' => 'A',
                'status' => 'pending',
            ]);
        } catch (\Throwable $e) {
            // Without this the campaign is stranded in pending_payment with a live intent.
            report($e);
            $campaign->update(['status' => 'failed']);
            (new BoostBillingService)->cancelPaymentIntent($campaign->fresh());

            return new BuyPromotionRefused(BuyPromotionRefused::PAYMENT_FAILED);
        }

        return null;
    }

    /**
     * Settle a network purchase: credit balance, free (selfhost/testing), or Stripe.
     */
    private function pay(BoostCampaign $campaign, Role $role, BuyPromotionInput $input): bool
    {
        $billing = new BoostBillingService;
        $total = $campaign->getTotalCost();

        if ($role->boost_credit >= $total) {
            $paid = DB::transaction(function () use ($role, $campaign, $total) {
                $locked = Role::lockForUpdate()->find($role->id);

                if (! $locked || $locked->boost_credit < $total) {
                    return false;
                }

                $locked->decrement('boost_credit', $total);
                $campaign->update([
                    'total_charged' => $total,
                    'billing_status' => 'charged',
                    'stripe_payment_intent_id' => null,
                ]);

                BoostBillingRecord::create([
                    'boost_campaign_id' => $campaign->id,
                    'type' => 'charge',
                    'amount' => $total,
                    // No external spend on this channel, so the entire charge is margin -
                    // which keeps App\View\Admin\BoostPage::money()'s SUM(markup_amount) correct
                    // across both channels with no change there.
                    'meta_spend' => 0,
                    'markup_amount' => $total,
                    'status' => 'completed',
                    'notes' => 'Paid with promotion credit',
                ]);

                return true;
            });

            if ($paid) {
                return true;
            }
        }

        if (! config('app.hosted') || config('app.is_testing')) {
            $campaign->update([
                'total_charged' => config('app.hosted') ? $total : 0,
                'billing_status' => 'charged',
            ]);

            return true;
        }

        if (! $input->paymentIntentId) {
            $campaign->update(['status' => 'failed']);

            return false;
        }

        if (! $billing->confirmPayment($campaign, $input->paymentIntentId)) {
            $campaign->update(['status' => 'failed']);
            // Otherwise an uncharged intent is left dangling on the Stripe account.
            $billing->cancelPaymentIntent($campaign->fresh());

            return false;
        }

        return true;
    }
}
