<?php

namespace App\Services\Ticketing;

use App\Models\Event;

/**
 * Why a checkout or an RSVP did not go through, as a code each door words (docs/REFACTOR_PLAN.md
 * 6.2). The web door words them in TicketCheckoutController::refused().
 *
 * A refusal decided inside an order's transaction is thrown as a CheckOutRefusal, so the
 * transaction rolls back, and returned as its value. RULE is what is left: the message of a
 * BusinessException from outside the ticketing code (the seat services' own, such as an orphaned
 * seat, which the seat picker's endpoints show too), already in the request's language.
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

    // Before a sale recorded through the API (RecordedSaleGate), worded by ApiSaleController::refused():

    /** The event, or the occurrence asked for, is over. */
    public const EVENT_PAST = 'event_past';

    /** A recurring event was asked for with no date. */
    public const DATE_REQUIRED = 'date_required';

    /** No date was asked for and the event has none of its own. */
    public const NO_START_DATE = 'no_start_date';

    /** The event does not sell tickets on that date (EventSelling). */
    public const NOT_SELLING = 'not_selling';

    /** No ticket type of the event has the encoded id or the name asked for. */
    public const NO_SUCH_TICKET = 'no_such_ticket';

    public const SALES_ENDED = 'sales_ended';

    public const SALES_NOT_STARTED = 'sales_not_started';

    /** A priced row the schedule's plan may not sell. */
    public const TICKET_NOT_SELLABLE = 'ticket_not_sellable';

    public const ADDON_NOT_SELLABLE = 'addon_not_sellable';

    /** No schedule to file the sale under. */
    public const NO_SUBDOMAIN = 'no_subdomain';

    // From inside the transaction (CheckOutRefusal):

    /** The sale's date is not one the event happens on (SaleDate). */
    public const INVALID_DATE = 'invalid_date';

    public const PASS_CANNOT_COMBINE = 'pass_cannot_combine';

    public const TICKET_NOT_FOUND = 'ticket_not_found';

    /** `params`: max. */
    public const EXCEEDED_MAX_PER_ORDER = 'exceeded_max_per_order';

    public const GIFT_CARD_INVALID = 'gift_card_invalid';

    public const DUPLICATE_GUEST_EMAILS = 'duplicate_guest_emails';

    /** A guest list that is not one name per ticket. */
    public const GUESTS_DO_NOT_FIT = 'guests_do_not_fit';

    public const SEATS_NO_LONGER_HELD = 'seats_no_longer_held';

    /** The event takes no registrations (any more): cancelled, closed or over (EventSelling::canAcceptRsvp()). */
    public const RSVP_UNAVAILABLE = 'rsvp_unavailable';

    public const RSVP_FULL = 'rsvp_full';

    public const RSVP_ALREADY_REGISTERED = 'rsvp_already_registered';

    /** A BusinessException from outside the ticketing code; `message` is its text. */
    public const RULE = 'rule';

    /** Anything else that failed inside the transaction (reported). */
    public const ERROR = 'error';

    /** @param  self::*  $code */
    public function __construct(
        public string $code,
        public array $params = [],
        public ?array $leg = null,
        public ?Event $event = null,
        public ?string $message = null,
    ) {}
}
