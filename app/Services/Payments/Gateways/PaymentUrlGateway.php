<?php

namespace App\Services\Payments\Gateways;

use App\Models\Sale;
use App\Models\User;
use App\Services\Payments\CheckoutContext;
use App\Services\Payments\NextPage;
use App\Services\Payments\PaymentGatewayDriver;

/**
 * A plain link out to whatever the owner already uses - Venmo, Cash App, PayPal.me, a bank page.
 *
 * Not a gateway in any real sense: this app sends the buyer away and never hears from the provider.
 * The buyer comes back through an HMAC-signed return URL, and that return is what marks the sale
 * paid, so the "payment" is on the buyer's word. That is the owner's deliberate trade for being able
 * to use a provider we do not integrate with.
 */
class PaymentUrlGateway extends PaymentGatewayDriver
{
    public function key(): string
    {
        return 'payment_url';
    }

    /**
     * The guest pays on the merchant's own page and the owner marks the booking paid by hand, which
     * can take a while.
     */
    public function appointmentHoldHours(): int
    {
        return 24;
    }

    public function label(?User $owner): string
    {
        if ($owner?->payment_url) {
            return __('messages.payment_url').' - '.$owner->paymentUrlHost();
        }

        return __('messages.payment_url');
    }

    public function isConfiguredFor(?User $owner): bool
    {
        return (bool) $owner?->payment_url;
    }

    /**
     * Custom UI: connecting is not a credentials form here.
     */
    public function settingsView(): ?string
    {
        return 'profile.partials.payments.payment-url';
    }

    /** The link is the owner's to take away, and an event goes on naming this method after they do. */
    public function canSendToPay(?User $owner): bool
    {
        return $this->isConfiguredFor($owner);
    }

    /**
     * Send the buyer to the owner's own link. That is the whole integration: we never hear from the
     * provider, and the buyer comes back through an HMAC-signed return URL.
     */
    public function startCheckout(CheckoutContext $context): NextPage
    {
        $owner = $context->owner();

        // An order is refused before it is written (canSendToPay()); this is the link that went in
        // between. Nobody was given it, so nothing can be paid for the seats given back.
        if (! $this->canSendToPay($owner)) {
            return $this->refuseCheckout($context->sale, 'payment_url_unconfigured', __('messages.tickets_not_available'));
        }

        return NextPage::at($owner->payment_url);
    }

    /**
     * A per-sale callback token, so one leaked return URL cannot mark every other sale paid.
     *
     * Derived rather than stored, which is why this rail needed no schema change to get per-sale
     * tokens. Kept here with verify() because the two are only ever meaningful together.
     */
    public static function generateHmac(Sale $sale, $paymentSecret): string
    {
        return hash_hmac('sha256', (string) $sale->id, $paymentSecret);
    }

    /**
     * Accepts either the per-sale token or, for links handed out before per-sale tokens existed, the
     * owner's global payment_secret.
     */
    public function verifySecret(string $secret, Sale $sale, $owner): bool
    {
        if (! $owner || ! $owner->payment_secret) {
            return false;
        }

        if (hash_equals(self::generateHmac($sale, $owner->payment_secret), $secret)) {
            return true;
        }

        return hash_equals((string) $owner->payment_secret, $secret);
    }
}
