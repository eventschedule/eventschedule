<?php

namespace App\Services\Schedules;

use App\Models\Role;

/**
 * What a schedule may sell beyond tickets: gift cards (settings and plan, a working payment method, and
 * on hosted the schedule's own mail server, which delivers the card), allocated seating, and whether it
 * offers bookable appointments. The memoised reads stay on the model, where their per-request caches
 * live: hasPass(), hasRedeemableGiftCards() and bookableAppointmentTypes(). Moved verbatim from
 * App\Models\Role (REFACTOR_PLAN.md P-B); the model keeps one-line delegates.
 */
final class ScheduleSelling
{
    public function __construct(private Role $role) {}

    /**
     * Whether this schedule currently offers bookable appointments - drives the GP
     * "Book a Time" button and the guest /book pages. Booking is available on every plan; a type
     * counts when active, not deleted, and either free or priced with both the plan and a working
     * payment method behind it (see bookableAppointmentTypes()).
     */
    public function hasBookableAppointments(): bool
    {
        return $this->role->bookableAppointmentTypes()->isNotEmpty();
    }

    /**
     * Whether this schedule currently SELLS gift cards (settings on + Pro).
     */
    public function giftCardsEnabled(): bool
    {
        return $this->role->gift_cards_enabled
            && ! empty($this->role->gift_card_amounts)
            && $this->role->isPro();
    }

    /**
     * Whether this schedule may build and sell from allocated seating plans.
     *
     * Enterprise, not Pro: it is aimed at venues and theatres rather than the long tail,
     * and it is the first ticketing capability to sit in that tier. Selfhost gets it for
     * free through isEnterprise(), as with every other gate.
     */
    public function seatingEnabled(): bool
    {
        return $this->role->isEnterprise();
    }

    /**
     * Whether the configured gift card payment method is usable by the owner.
     */
    public function giftCardPaymentMethodAvailable(): bool
    {
        $user = $this->role->user;
        if (! $user) {
            return false;
        }

        return match ($this->role->gift_card_payment_method) {
            'stripe' => $user->canAcceptStripePayments(),
            'invoiceninja' => (bool) $user->invoiceninja_api_key,
            'payment_url' => (bool) ($user->payment_url && $user->payment_secret),
            default => true, // cash
        };
    }

    /**
     * Full selling gate for the public purchase page and entry buttons:
     * settings + Pro, a working delivery channel (hosted needs role SMTP -
     * the recipient email IS the delivery mechanism), and a usable payment method.
     */
    public function canSellGiftCards(): bool
    {
        if (! $this->giftCardsEnabled()) {
            return false;
        }

        if (config('app.hosted') && ! $this->role->hasEmailSettings()) {
            return false;
        }

        return $this->giftCardPaymentMethodAvailable();
    }
}
