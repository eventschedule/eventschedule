<?php

namespace App\Actions\Promotions;

use App\Models\BoostPartner;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/** The card the platform's monthly fee is charged to, once Stripe has taken it. */
final class SavePartnerCard
{
    /**
     * False when Stripe did not take the card, or it is not this partner's.
     *
     * @throws ApiErrorException
     */
    public function handle(BoostPartner $partner, string $setupIntentId): bool
    {
        $stripe = new StripeClient(config('services.stripe_platform.secret'));
        $intent = $stripe->setupIntents->retrieve($setupIntentId);
        if ($intent->status !== 'succeeded' || $intent->customer !== $partner->stripe_customer_id || ! $intent->payment_method) {
            return false;
        }

        $card = $stripe->paymentMethods->retrieve($intent->payment_method);
        $stripe->customers->update($partner->stripe_customer_id, ['invoice_settings' => ['default_payment_method' => $card->id]]);

        $partner->forceFill([
            'stripe_payment_method_id' => $card->id,
            'pm_brand' => $card->card->brand ?? null,
            'pm_last_four' => $card->card->last4 ?? null,
        ])->save();

        // A statement that failed on the old card is tried again on the new one. Its attempts only
        // ever go up: they are part of each confirm's idempotency key.
        $partner->statements()->whereIn('status', ['failed', 'action_required'])
            ->update(['last_attempt_at' => null, 'status' => 'pending']);

        return true;
    }
}
