<?php

namespace App\Services\Ticketing\Checkout;

use App\Models\Event;
use App\Models\Role;
use App\Services\Ticketing\CheckOutRefused;
use App\Services\Ticketing\EventSelling;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Closure;

/**
 * Whether each leg of a checkout may be sold to this visitor, before anything is written: the
 * event is one they may buy from this schedule, it is selling on that date, every chosen row is
 * one its plan may sell, a donation is one it asks for and within its limits, and a cart's legs
 * can be paid for together. Run by the door, before a stub account is opened and before the
 * CheckOut Action, because visibility depends on who is asking. Lifted out of
 * TicketCheckoutController::checkout() (docs/REFACTOR_PLAN.md, Stage 4), each check as it was.
 */
final class LegGate
{
    /**
     * The legs with each one's Event under 'event' and its donation rounded to its currency,
     * sorted by event id; or why they cannot be sold.
     *
     * @param  list<array>  $legs  TicketCheckoutRequest::legs()
     * @param  bool  $isCart  the request carried legs[]: a cart's refusal names the leg, the single-event form's aborts or says no
     * @param  Closure(Event): bool  $passwordGiven  whether this visitor has typed the event's password
     */
    public static function check(array $legs, Role $role, bool $isMemberOrAdmin, bool $isCart, Closure $passwordGiven): array|CheckOutRefused
    {
        foreach ($legs as $index => $leg) {
            // canSellTickets() and the per-row gate below read these; without this they
            // lazy-load on the checkout POST. addons is here because the add-on pass needs it.
            $event = Event::with(['tickets', 'roles', 'addons'])->find(UrlUtils::decodeId($leg['event_id']));

            // Shared with the seat-map endpoints so the two cannot drift - see
            // EventSelling::guestVisibilityFailure().
            $visibility = $event ? (new EventSelling($event))->guestVisibilityFailure($role, $isMemberOrAdmin, $passwordGiven($event)) : 'hidden';

            if ($visibility !== null) {
                // A cart is held in the browser and is built to outlive the visit, so by the time
                // it is submitted a leg's event may have been unpublished, made private, taken off
                // the schedule or deleted. On the single-event path those states cannot be reached
                // with a stale form, so they still abort; from a cart they are ordinary and have to
                // come back as something the buyer can act on.
                if ($isCart) {
                    return new CheckOutRefused(CheckOutRefused::CART_LEG_UNAVAILABLE, leg: $leg, event: $event);
                }

                return new CheckOutRefused($visibility === 'not_on_schedule' ? CheckOutRefused::NOT_ON_SCHEDULE : CheckOutRefused::HIDDEN);
            }

            $leg = self::sells($leg, $event, $isCart);

            if ($leg instanceof CheckOutRefused) {
                return $leg;
            }

            $legs[$index] = $leg;
        }

        if ($code = self::cartIneligibility($legs)) {
            return new CheckOutRefused($code);
        }

        // Deterministic lock order. Each leg row-locks its own tickets inside the one transaction,
        // so two overlapping carts holding the same two events in opposite orders would deadlock.
        //
        // Sorted HERE, before the order's event is taken, so that it is the same leg the
        // transaction returns as the order primary. Sorting afterwards left the two pointing at
        // different events whenever the cart's first event was not the lowest-id one, and every
        // order-level side effect keyed on that event - the audit log, the free-path analytics -
        // was then filed against an event the sale had nothing to do with.
        usort($legs, fn ($a, $b) => $a['event']->id <=> $b['event']->id);

        return $legs;
    }

    /**
     * Whether the event sells what one leg asks for, whoever is asking: the leg with its Event under
     * 'event' and its donation rounded to its currency, or why not. Asked twice: by check(), before
     * anything is written, and by LegsNow under the order's locks, because the event may have been
     * changed while the order waited for them.
     */
    public static function sells(array $leg, Event $event, bool $isCart): array|CheckOutRefused
    {
        // Per-attendee events cannot be bought from the cart: it collects one name and email
        // for the whole purchase and carries no guest list, so the order would silently become
        // one anonymous multi-seat sale. The Add to cart button is hidden for them, so this
        // only catches a hand-built request - but it is the difference between refusing and
        // quietly discarding the attendee details the organizer asked for.
        if ($isCart && $event->individual_tickets) {
            // Its own message: the event is perfectly available, it just cannot be carted, and
            // "no longer available" would send the buyer to delete something they can still buy
            // from its own page.
            return new CheckOutRefused(CheckOutRefused::CART_LEG_NEEDS_OWN_CHECKOUT, leg: $leg, event: $event);
        }

        // Verify event can sell tickets (checks past dates, tickets_enabled, and the plan gate)
        if (! $event->canSellTickets($leg['event_date'])) {
            return $isCart
                ? new CheckOutRefused(CheckOutRefused::CART_LEG_UNAVAILABLE, leg: $leg, event: $event)
                : new CheckOutRefused(CheckOutRefused::TICKETS_NOT_AVAILABLE);
        }

        // Per-row plan gate. canSellTickets() above answers "is this event selling at all",
        // which stays true while a $0 row remains; this refuses the individual PAID rows a
        // free schedule may not sell, so a cart of free tiers still goes through.
        //
        // Whose plan decides, and whether the grandfather stamp applies, are settled inside
        // Ticket::isSellable() -> Event::canSellPaidTickets(), which is the same code the guest
        // form filters on. Keeping one definition is what stops the buy button and the write
        // path disagreeing.
        //
        // ADD-ONS ARE CHECKED SEPARATELY, and must be: $event->tickets is scoped
        // where('is_addon', false), so an add-on never appears in the loop below. Without the
        // second pass a free schedule could sell an arbitrarily priced add-on beside a $0
        // admission row.
        $unsellable = collect($leg['tickets'])
            ->filter(fn ($quantity) => (int) $quantity > 0)
            ->keys()
            ->map(fn ($hash) => $event->tickets->firstWhere('id', UrlUtils::decodeId($hash)))
            ->filter()
            ->contains(fn ($ticket) => ! $ticket->setRelation('event', $event)->isSellable());

        $unsellable = $unsellable || collect($leg['addons'] ?? [])
            ->filter(fn ($quantity) => (int) $quantity > 0)
            ->keys()
            ->map(fn ($hash) => $event->addons->firstWhere('id', UrlUtils::decodeId($hash)))
            ->filter()
            ->contains(fn ($addon) => ! $addon->setRelation('event', $event)->isSellable());

        if ($unsellable) {
            return $isCart
                ? new CheckOutRefused(CheckOutRefused::CART_LEG_UNAVAILABLE, leg: $leg, event: $event)
                : new CheckOutRefused(CheckOutRefused::TICKETS_NOT_AVAILABLE);
        }

        // A donation: only where the event asks for one, on its own checkout (the cart panel
        // offers none, so this is a hand-built request), within its limits, and rounded to
        // what its currency can charge. Refused rather than dropped: a buyer who chose to give
        // must never pay less, or more, than they saw.
        if ($leg['donation'] > 0) {
            $donation = self::donation($event, $leg['tickets'], $leg['donation'], $isCart);

            if ($donation instanceof CheckOutRefused) {
                return $donation;
            }

            $leg['donation'] = $donation;
        }

        $leg['event'] = $event;

        return $leg;
    }

    /**
     * A donation the buyer chose, rounded to what the event's currency can charge, or why it is
     * refused: the event does not ask for one (and a cart never offers one), the owner offers only
     * their suggested amounts and this is not one, or it is outside the event's limits for these
     * tickets. Also asked by the API's sale door.
     *
     * @param  array<string, int>  $tickets  encoded ticket id => quantity
     */
    public static function donation(Event $event, array $tickets, float $donation, bool $isCart): float|CheckOutRefused
    {
        if ($isCart || ! (new EventSelling($event))->offersDonations()) {
            return new CheckOutRefused(CheckOutRefused::DONATION_NOT_AVAILABLE);
        }

        $ticketsTotal = collect($tickets)->map(fn ($quantity, $hash) => (float) ($event->tickets->firstWhere('id', UrlUtils::decodeId($hash))->price ?? 0) * (int) $quantity)->sum();
        [$minimum, $maximum] = (new EventSelling($event))->donationLimits($ticketsTotal);
        $donation = round($donation, MoneyUtils::decimalsFor($event->ticket_currency_code ?: 'USD'));

        // An owner who offers only their suggested amounts gets only those.
        if ($event->donation_custom === false && ! in_array($donation, array_map(fn ($amount) => round((float) $amount, MoneyUtils::decimalsFor($event->ticket_currency_code ?: 'USD')), (new EventSelling($event))->donationAmounts()), true)) {
            return new CheckOutRefused(CheckOutRefused::DONATION_NOT_AVAILABLE);
        }

        if ($donation < $minimum || $donation > $maximum) {
            return new CheckOutRefused(CheckOutRefused::DONATION_OUT_OF_RANGE, [
                'min' => $minimum,
                'max' => $maximum,
                'currency' => $event->ticket_currency_code,
            ]);
        }

        return $donation;
    }

    /**
     * Why a cart cannot be paid for in one go, or null when it can.
     *
     * One Stripe Checkout Session cannot span Connect accounts, currencies or payment rails, and
     * those three live on the EVENT: events.user_id resolves the destination account,
     * ticket_currency_code the currency, payment_method the rail. A curator schedule genuinely
     * aggregates events from different owners, so none of this is theoretical.
     *
     * Invoice Ninja is excluded outright: payment-link mode stores its subscription on the event
     * and redirects to that event's purchase page, so it cannot represent an order.
     */
    public static function cartIneligibility(array $legs): ?string
    {
        if (count($legs) < 2) {
            return null;
        }

        $first = $legs[0]['event'];

        foreach ($legs as $leg) {
            $event = $leg['event'];

            if ($event->user_id !== $first->user_id
                || $event->ticket_currency_code !== $first->ticket_currency_code
                || $event->payment_method !== $first->payment_method) {
                return CheckOutRefused::CART_EVENTS_INCOMPATIBLE;
            }
        }

        // Only rails that settle a whole order in one go. Asked of the gateway rather than matched
        // against a literal list, so a new gateway that can do it says so once in its driver
        // instead of needing this line and the mirror of it in event/tickets.blade.php edited.
        if (! payment_gateways()->supportsCart($first->payment_method)) {
            return CheckOutRefused::CART_PAYMENT_METHOD_UNSUPPORTED;
        }

        return null;
    }
}
