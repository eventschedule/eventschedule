<?php

namespace App\Actions\Promotions;

use App\Jobs\CreateBoostCampaign;
use App\Models\BoostAd;
use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\MetaAdsService;
use App\Services\Schedules\ScheduleLimits;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Buying a boost: a Meta campaign for an event, paid from the schedule's boost credit or the card
 * the buyer confirmed (on hosted), its ad, and the job that creates it at Meta. The door
 * (BoostController::store()) has validated the form and decided that this person may boost this
 * event through this schedule, on its plan and within its budget ceiling.
 *
 * The Meta service is the door's choice (the fake one when boosting is not configured).
 */
final class BuyBoost
{
    public function __construct(private MetaAdsService $metaService) {}

    public function handle(BuyBoostInput $input): BuyBoostOutcome|BuyBoostRefused
    {
        if ($answer = $this->campaignOfThisPayment($input)) {
            return $answer;
        }

        // Generate defaults for fields not provided
        $defaults = $this->metaService->generateQuickBoostDefaults($input->event);

        $campaign = $this->openCampaign($input, $defaults);
        if (! $campaign instanceof BoostCampaign) {
            return $campaign;
        }

        if ($refused = $this->createAd($input, $campaign, $defaults)) {
            return $refused;
        }

        if ($refused = $this->pay($input, $campaign)) {
            return $refused;
        }

        // Update status and dispatch campaign creation job
        $campaign->update(['status' => 'active']);

        AuditService::log(AuditService::BOOST_CREATE, $input->userId, 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);

        CreateBoostCampaign::dispatch($campaign);

        return new BuyBoostOutcome($campaign);
    }

    /**
     * Prevent duplicate campaigns from the same payment: the buyer's own lands them on it, and
     * somebody else's is refused.
     */
    private function campaignOfThisPayment(BuyBoostInput $input): BuyBoostOutcome|BuyBoostRefused|null
    {
        if ($input->paymentIntentId) {
            $existingCampaign = BoostCampaign::where('stripe_payment_intent_id', $input->paymentIntentId)->first();
            if ($existingCampaign) {
                if ($existingCampaign->user_id === $input->userId) {
                    return new BuyBoostOutcome($existingCampaign);
                }

                return new BuyBoostRefused(BuyBoostRefused::PAYMENT_FAILED);
            }
        }

        return null;
    }

    /**
     * Check concurrent boost limit and create campaign atomically.
     */
    private function openCampaign(BuyBoostInput $input, array $defaults): BoostCampaign|BuyBoostOutcome|BuyBoostRefused
    {
        $eventId = $input->eventId;
        $roleId = $input->roleId;
        $event = $input->event;
        $budget = $input->budget;
        $budgetType = $input->budgetType;
        $markupRate = config('app.hosted') ? config('services.meta.markup_rate', 0.20) : 0;

        DB::beginTransaction();
        try {
            DB::table('roles')->where('id', $roleId)->lockForUpdate()->first();

            // Meta-only: network promotions are capped separately by
            // ads.native_max_concurrent in BuyPromotion.
            $activeCampaigns = BoostCampaign::meta()
                ->where('role_id', $roleId)
                ->whereIn('status', ['active', 'pending_payment'])
                ->count();

            $completedCampaigns = BoostCampaign::meta()
                ->where('role_id', $roleId)
                ->where('status', 'completed')
                ->count();

            $maxConcurrent = config('app.hosted')
                ? ScheduleLimits::calculateBoostMaxConcurrentForCompletedCount($completedCampaigns)
                : (int) config('services.meta.max_concurrent_boosts', 3);

            if ($activeCampaigns >= $maxConcurrent) {
                DB::rollBack();

                return new BuyBoostRefused(BuyBoostRefused::MAX_CONCURRENT);
            }

            // "Today" means from now on, never from midnight: the ad set is not handed a start
            // time that has passed.
            $scheduledStart = $input->scheduledStart
                ? Carbon::parse($input->scheduledStart)
                : $defaults['scheduled_start'];
            if ($scheduledStart->lt(now())) {
                $scheduledStart = now();
            }

            $campaign = BoostCampaign::create([
                'event_id' => $eventId,
                'role_id' => $roleId,
                'user_id' => $input->userId,
                'name' => 'Boost: '.$event->translatedName(),
                'objective' => $input->objective ?? 'OUTCOME_AWARENESS',
                'status' => 'pending_payment',
                'daily_budget' => $budgetType === 'daily' ? $budget : null,
                'lifetime_budget' => $budgetType === 'lifetime' ? $budget : null,
                'budget_type' => $budgetType,
                'currency_code' => config('services.meta.default_currency', 'USD'),
                'scheduled_start' => $scheduledStart,
                'scheduled_end' => $input->scheduledEnd ?? $defaults['scheduled_end'],
                'targeting' => $input->targeting ? json_decode($input->targeting, true) : $defaults['targeting'],
                'placements' => $input->placements ? json_decode($input->placements, true) : null,
                'user_budget' => $budget,
                'billing_status' => config('app.hosted') ? 'pending' : 'charged',
                'stripe_payment_intent_id' => $input->paymentIntentId ?? (config('app.is_testing') ? 'test_pi_'.Str::random(24) : null),
            ]);

            // Set markup_rate explicitly (not via $fillable to prevent mass-assignment)
            $campaign->markup_rate = $markupRate;
            $campaign->save();

            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            // Duplicate payment intent - look up existing campaign
            $existingCampaign = BoostCampaign::where('stripe_payment_intent_id', $input->paymentIntentId)->first();
            if ($existingCampaign && $existingCampaign->user_id === $input->userId) {
                return new BuyBoostOutcome($existingCampaign);
            }

            return new BuyBoostRefused(BuyBoostRefused::PAYMENT_FAILED);
        }

        return $campaign;
    }

    /**
     * The campaign's one ad, its link tagged with the campaign. A campaign whose ad cannot be made
     * is failed, and its payment let go.
     */
    private function createAd(BuyBoostInput $input, BoostCampaign $campaign, array $defaults): ?BuyBoostRefused
    {
        $event = $input->event;

        // Create ad
        $destinationUrl = $event->getGuestUrl(false, null, true);
        $utmSeparator = str_contains($destinationUrl, '?') ? '&' : '?';
        $destinationUrl .= $utmSeparator.http_build_query([
            'utm_source' => 'boost',
            'utm_medium' => 'paid_social',
            'utm_campaign' => $campaign->hashedId(),
        ]);
        try {
            BoostAd::create([
                'boost_campaign_id' => $campaign->id,
                'headline' => $input->headline ?? $defaults['headline'],
                'primary_text' => $input->primaryText ?? $defaults['primary_text'],
                'description' => $input->description ?? $defaults['description'],
                'call_to_action' => $input->callToAction ?? $defaults['call_to_action'],
                'image_url' => $defaults['image_url'],
                'destination_url' => $destinationUrl,
                'variant' => 'A',
                'status' => 'pending',
            ]);
        } catch (\Exception $e) {
            Log::error('Boost ad creation failed', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
            $campaign->update(['status' => 'failed']);
            if (config('app.hosted') && ! config('app.is_testing')) {
                $billingService = new BoostBillingService;
                $billingService->cancelPaymentIntent($campaign->fresh());
            }

            return new BuyBoostRefused(BuyBoostRefused::PAYMENT_FAILED);
        }

        return null;
    }

    /**
     * Confirm payment (credit, testing/selfhosted, or Stripe). A campaign that could not be paid
     * for is failed, and its payment let go.
     */
    private function pay(BuyBoostInput $input, BoostCampaign $campaign): ?BuyBoostRefused
    {
        $roleId = $input->roleId;

        $billingService = new BoostBillingService;
        $totalCost = $campaign->getTotalCost();
        $role = Role::find($roleId);

        if ($role && $role->boost_credit >= $totalCost) {
            // Pay with boost credit (lock role to prevent race condition)
            $creditPaid = DB::transaction(function () use ($roleId, $campaign, $totalCost) {
                $role = Role::lockForUpdate()->find($roleId);
                if (! $role || $role->boost_credit < $totalCost) {
                    return false;
                }
                $role->decrement('boost_credit', $totalCost);
                $campaign->update([
                    'total_charged' => $totalCost,
                    'billing_status' => 'charged',
                    'stripe_payment_intent_id' => null,
                ]);
                BoostBillingRecord::create([
                    'boost_campaign_id' => $campaign->id,
                    'type' => 'charge',
                    'amount' => $totalCost,
                    'meta_spend' => $campaign->user_budget,
                    'markup_amount' => $campaign->getMarkupAmount(),
                    'status' => 'completed',
                    'notes' => 'Paid with boost credit',
                ]);

                return true;
            });
            if ($creditPaid) {
                $paymentConfirmed = true;
            } elseif (! config('app.hosted') || config('app.is_testing')) {
                $campaign->update([
                    'total_charged' => config('app.hosted') ? $totalCost : 0,
                    'billing_status' => 'charged',
                ]);
                $paymentConfirmed = true;
            } else {
                if (! $input->paymentIntentId) {
                    $campaign->update(['status' => 'failed']);

                    return new BuyBoostRefused(BuyBoostRefused::PAYMENT_FAILED);
                }
                $paymentConfirmed = $billingService->confirmPayment($campaign, $input->paymentIntentId);
            }
        } elseif (! config('app.hosted') || config('app.is_testing')) {
            $campaign->update([
                'total_charged' => config('app.hosted') ? $totalCost : 0,
                'billing_status' => 'charged',
            ]);
            $paymentConfirmed = true;
        } else {
            if (! $input->paymentIntentId) {
                $campaign->update(['status' => 'failed']);

                return new BuyBoostRefused(BuyBoostRefused::PAYMENT_FAILED);
            }
            $paymentConfirmed = $billingService->confirmPayment($campaign, $input->paymentIntentId);
        }

        if (! $paymentConfirmed) {
            $campaign->update(['status' => 'failed']);
            $billingService->cancelPaymentIntent($campaign->fresh());

            return new BuyBoostRefused(BuyBoostRefused::PAYMENT_FAILED);
        }

        return null;
    }
}
