<?php

namespace App\Actions\Promotions;

use App\Models\Role;
use App\Services\Promotions\BoostBillingService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stripe\StripeClient;

/**
 * The payment a boost form opens: the budget and, on hosted, the platform's share of it. The door
 * (BoostController::createPaymentIntent()) has decided that this person may boost this event and that
 * the budget is within what the schedule is trusted with. BuyBoost then takes the payment.
 */
final class OpenBoostPayment
{
    /**
     * What the form needs to go on: that the schedule's credit covers it, or a card payment to
     * confirm. Null when Stripe would not open one.
     */
    public function handle(OpenBoostPaymentInput $input): ?array
    {
        $role = $input->role;
        $markupRate = config('app.hosted') ? config('services.meta.markup_rate', 0.20) : 0;
        $totalAmount = round($input->budget * (1 + $markupRate), 2);

        // Check if role has enough boost credit to cover the total
        if ($role && $role->boost_credit >= $totalAmount) {
            return [
                'use_credit' => true,
                'credit_balance' => $role->boost_credit,
                'total_amount' => $totalAmount,
            ];
        }

        if (config('app.is_testing')) {
            $fakeId = 'test_pi_'.Str::random(24);

            return [
                'client_secret' => $fakeId.'_secret_test',
                'payment_intent_id' => $fakeId,
                'total_amount' => $totalAmount,
            ];
        }

        $amountInCents = (int) round($totalAmount * 100);

        try {
            $stripe = new StripeClient(config('services.stripe_platform.secret'));

            // Cancel previous payment intent if provided
            if ($input->previousPaymentIntentId) {
                $this->letGoOfPrevious($stripe, $input);
            }

            $params = [
                'amount' => $amountInCents,
                'currency' => strtolower(config('services.meta.default_currency', 'USD')),
                'payment_method_types' => ['card'],
                'metadata' => [
                    'type' => 'boost',
                    'event_id' => $input->event->id,
                    // Who made it: only they can have it given back or cancelled from a request
                    // (BoostBillingService::intentIsFor()), and only their campaign can take it.
                    'user_id' => (string) $input->userId,
                    'user_budget' => $input->budget,
                    'markup_rate' => $markupRate,
                ],
                'description' => "Boost: {$input->event->translatedName()}",
            ];

            // Attach Stripe customer so saved payment methods are available
            $customerSessionClientSecret = null;
            if ($role && $role->stripe_id) {
                $params['customer'] = $role->stripe_id;
                $customerSessionClientSecret = $this->savedCards($stripe, $role);
            }

            $paymentIntent = $stripe->paymentIntents->create($params);

            return [
                'client_secret' => $paymentIntent->client_secret,
                'payment_intent_id' => $paymentIntent->id,
                'total_amount' => $totalAmount,
                'has_saved_card' => $role && ! empty($role->pm_last_four),
                'pm_last_four' => $role?->pm_last_four,
                'customer_session_client_secret' => $customerSessionClientSecret,
            ];
        } catch (\Exception $e) {
            Log::error('Stripe payment intent creation failed', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function letGoOfPrevious(StripeClient $stripe, OpenBoostPaymentInput $input): void
    {
        try {
            $previous = $stripe->paymentIntents->retrieve($input->previousPaymentIntentId);
            // Only one this form made for this event and this person: the id is the
            // request's, and anything else on the account (another advertiser's
            // checkout, a boost partner's fee waiting on 3-D Secure) must not be cancelled.
            if (! BoostBillingService::intentIsFor($previous->metadata ? $previous->metadata->toArray() : [], 'boost', (int) $input->event->id, $input->userId)) {
                Log::warning('Previous payment intent is not this checkout\'s', [
                    'previous_id' => $input->previousPaymentIntentId,
                    'expected_event_id' => $input->event->id,
                ]);
            } elseif (in_array($previous->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'])) {
                $stripe->paymentIntents->cancel($input->previousPaymentIntentId);
            }
        } catch (\Exception $e) {
            // Non-critical - previous intent may already be cancelled or expired
            Log::info('Could not cancel previous payment intent', [
                'previous_id' => $input->previousPaymentIntentId,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    /** The key that lets the payment form offer the cards the schedule has saved. */
    private function savedCards(StripeClient $stripe, Role $role): ?string
    {
        try {
            $customerSession = $stripe->customerSessions->create([
                'customer' => $role->stripe_id,
                'components' => [
                    'payment_element' => [
                        'enabled' => true,
                        'features' => [
                            'payment_method_redisplay' => 'enabled',
                        ],
                    ],
                ],
            ]);

            return $customerSession->client_secret;
        } catch (\Exception $e) {
            // Non-critical - fall back to manual card entry
            Log::info('Could not create customer session for boost', [
                'role_id' => $role->id,
                'reason' => $e->getMessage(),
            ]);
        }

        return null;
    }
}
