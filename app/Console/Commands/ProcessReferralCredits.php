<?php

namespace App\Console\Commands;

use App\Mail\ReferralCreditEarned;
use App\Models\Referral;
use App\Services\Messaging\OneSignalService;
use App\Services\Plans\ReferralCreditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ProcessReferralCredits extends Command
{
    protected $signature = 'app:process-referral-credits';

    protected $description = 'Process referral qualifications and expirations';

    public function handle()
    {
        if (! config('app.hosted')) {
            return;
        }

        // 1. Expire stale pendings (>90 days with no subscription)
        $expiredPending = Referral::where('status', 'pending')
            ->where('created_at', '<=', now()->subDays(ReferralCreditService::PENDING_DAYS))
            ->update(['status' => 'expired']);

        // 2. Qualify subscribed referrals (30+ days since subscription, still active)
        $subscribedReferrals = Referral::where('status', 'subscribed')
            ->where('subscribed_at', '<=', now()->subDays(ReferralCreditService::DAYS))
            ->with('referredRole', 'referrer')
            ->get();

        $qualified = 0;
        foreach ($subscribedReferrals as $referral) {
            $role = $referral->referredRole;

            if (! $role) {
                continue;
            }

            $subscription = $role->subscription('default');
            $hasActiveSubscription = $subscription && ($subscription->active() || $subscription->onGracePeriod());

            if ($hasActiveSubscription) {
                $currentTier = $role->plan_type ?? 'pro';
                $referral->update([
                    'plan_type' => $currentTier,
                    'qualified_at' => now(),
                    'status' => 'qualified',
                ]);

                // Send email to referrer
                if ($referral->referrer && $referral->referrer->email) {
                    try {
                        Mail::to($referral->referrer->email)->send(
                            new ReferralCreditEarned($referral)
                        );

                        OneSignalService::pushToUser($referral->referrer, [
                            'title_key' => 'messages.push_referral_credit_title',
                            'body_key' => 'messages.push_referral_credit_body',
                            'url' => route('referrals'),
                            'options' => [],
                        ], null);
                    } catch (\Exception $e) {
                        report($e);
                    }
                }

                $qualified++;
            }
        }

        // 3. Expire cancelled referrals (subscribed but no longer active)
        $cancelledReferrals = Referral::where('status', 'subscribed')
            ->with('referredRole')
            ->get();

        $expiredCancelled = 0;
        foreach ($cancelledReferrals as $referral) {
            $role = $referral->referredRole;

            if (! $role) {
                $referral->update(['status' => 'expired']);
                $expiredCancelled++;

                continue;
            }

            $subscription = $role->subscription('default');
            $hasActiveSubscription = $subscription && ($subscription->active() || $subscription->onGracePeriod());

            if (! $hasActiveSubscription) {
                $referral->update(['status' => 'expired']);
                $expiredCancelled++;
            }
        }

    }
}
