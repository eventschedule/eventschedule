<?php

namespace App\Actions\Ticketing;

use App\Models\Event;

/**
 * Why a checkout or an RSVP did not go through, as a code each door words (docs/REFACTOR_PLAN.md
 * 6.2). The web door words them in TicketCheckoutController::refused().
 *
 * RULE carries the message of a BusinessException thrown inside the order's transaction (stock,
 * the gift card, the sale's date, the seats, a guest list), already in the request's language,
 * because those are thrown from deep inside the pricing and stock helpers. They become codes of
 * their own when a second door needs to word them differently (S2.10).
 */
final readonly class CheckOutRefused
{
    /** The event is not one this visitor may buy from this schedule (a 404 on the single-event form). */
    public const HIDDEN = 'hidden';

    /** The event is not on this schedule (a 403 on the single-event form). */
    public const NOT_ON_SCHEDULE = 'not_on_schedule';

    /** One leg of a cart cannot be sold; `leg` and `event` name it. */
    public const CART_LEG_UNAVAILABLE = 'cart_leg_unavailable';

    /** One leg of a cart is per-attendee and must be bought on its own page. */
    public const CART_LEG_NEEDS_OWN_CHECKOUT = 'cart_leg_needs_own_checkout';

    public const TICKETS_NOT_AVAILABLE = 'tickets_not_available';

    public const DONATION_NOT_AVAILABLE = 'donation_not_available';

    /** `params`: min, max and the currency they are in. */
    public const DONATION_OUT_OF_RANGE = 'donation_out_of_range';

    public const CART_EVENTS_INCOMPATIBLE = 'cart_events_incompatible';

    public const CART_PAYMENT_METHOD_UNSUPPORTED = 'cart_payment_method_unsupported';

    public const SEATING_PAYMENT_LINK_UNSUPPORTED = 'seating_payment_link_unsupported';

    /** A BusinessException from inside the transaction; `message` is its text. */
    public const RULE = 'rule';

    /** Anything else that failed inside the transaction (reported). */
    public const ERROR = 'error';

    public function __construct(
        public string $code,
        public array $params = [],
        public ?array $leg = null,
        public ?Event $event = null,
        public ?string $message = null,
    ) {}
}
