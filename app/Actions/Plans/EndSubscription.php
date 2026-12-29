<?php

namespace App\Actions\Plans;

use App\Models\SubscriptionCancellation;
use Laravel\Cashier\Subscription;

/**
 * A subscription is over at Stripe: our row says so, and the cancellation is recorded once, whoever says
 * it first (Stripe's own notice, or the operator's Cancel on a subscription that outlived its schedule).
 *
 * The row is found by the subscription and not by its schedule, as Cashier does: subscriptions.role_id has
 * no foreign key, so the schedule may be gone, and the row stayed active for ever.
 */
final class EndSubscription
{
    /** @param  array<string, mixed>  $cancellation  who, why and by which door (SubscriptionCancellation::record()) */
    public function handle(string $stripeId, array $cancellation): void
    {
        // A no-op when Cashier already marked it: ends_at is set by then.
        Subscription::where('stripe_id', $stripeId)
            ->whereNull('ends_at')
            ->update(['stripe_status' => 'canceled', 'ends_at' => now()]);

        SubscriptionCancellation::record(['stripe_subscription_id' => $stripeId] + $cancellation);
    }
}
