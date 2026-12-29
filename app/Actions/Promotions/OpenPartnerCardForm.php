<?php

namespace App\Actions\Promotions;

use App\Models\BoostPartner;
use App\Models\User;
use Stripe\Exception\ApiErrorException;
use Stripe\SetupIntent;
use Stripe\StripeClient;

/** Stripe's card form for the platform's monthly fee, on the partner's one customer. */
final class OpenPartnerCardForm
{
    /** @throws ApiErrorException */
    public function handle(BoostPartner $partner, User $user): SetupIntent
    {
        $stripe = new StripeClient(config('services.stripe_platform.secret'));

        if (! $partner->stripe_customer_id) {
            $customer = $stripe->customers->create([
                'email' => $user->email,
                'name' => $user->name,
                'metadata' => ['boost_partner_id' => (string) $partner->id],
            ]);
            // Of two forms opened at once the first customer stands: a card is refused on another.
            BoostPartner::whereKey($partner->id)->whereNull('stripe_customer_id')->update(['stripe_customer_id' => $customer->id]);
            $partner->refresh();
        }

        return $stripe->setupIntents->create([
            'customer' => $partner->stripe_customer_id,
            'usage' => 'off_session',
            'payment_method_types' => ['card'],
        ]);
    }
}
