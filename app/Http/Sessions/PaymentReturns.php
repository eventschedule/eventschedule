<?php

namespace App\Http\Sessions;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Utils\UrlUtils;

/**
 * What a guest's session remembers of a payment page they came back from: that they paid (and
 * when), what leaves their cart for it, and that they backed out.
 *
 * The keys and what is under them are read by whichever version answers next. A buyer is away at a
 * provider while a deploy runs, so neither changes without the old one still being read.
 */
final class PaymentReturns
{
    /**
     * Session key of the one-shot "a payment was just cancelled" signal.
     */
    public const CANCELLED_FLASH = 'payment_cancelled';

    /**
     * Tell the page the buyer is about to land on that their payment was cancelled.
     *
     * The form saves what was typed just before it hands the buyer to the provider, and used to
     * put it back only after a refused submit, so backing out of the provider's page landed on an
     * empty form with no word on whether anything had been charged. Said for every way a cancelled
     * payment comes back (PaymentGatewayDriver::handleCancel(), TicketCheckoutController::cancel()
     * and ::paymentUrlCancel()), and ONLY when that one has just moved the sale from unpaid to
     * expired: a cancel address is a GET the buyer can open again after paying, and "nothing was
     * charged" would then be false.
     *
     * $chargeUnknown is for a payment that happens on a page we do not run (the organizer's own
     * payment link): there we know the order was not placed, and cannot vouch for the money.
     */
    public static function flashCancelled(Sale $sale, bool $chargeUnknown = false): void
    {
        session()->flash(self::CANCELLED_FLASH, [
            'event_id' => UrlUtils::encodeId($sale->event_id),
            'charge_unknown' => $chargeUnknown,
        ]);
    }

    /**
     * Session key of the one-shot "your payment is being confirmed" signal.
     */
    public const CONFIRMING_FLASH = 'payment_confirming';

    /**
     * The buyer is back from Stripe and Stripe could not vouch for it, so they are sent to the event
     * (or to the schedule's gift cards) with no ticket. Without a word there, they paid and landed
     * on a page that asks them to buy.
     *
     * Said of the PAGE and never of the sale: the address is a GET anybody can open with a number
     * they guessed (GHSA-fc2p-5626-5rf4), so nothing here may differ by what became of the sale.
     */
    public static function flashConfirming(Event|Role|null $page): void
    {
        session()->flash(self::CONFIRMING_FLASH, $page ? [$page::class, $page->id] : null);
    }

    public static function isConfirming(Event|Role $page): bool
    {
        return session(self::CONFIRMING_FLASH) === [$page::class, $page->id];
    }

    /**
     * The buyer has just been sent back from a payment page to these sales' tickets.
     *
     * Read from the session for a minute and a half, not flashed for one request: the ticket says
     * "Confirming your payment" while a confirmation is on its way
     * (PaymentGatewayDriver::awaitsConfirmation()), and a flash was gone on the first reload and
     * never reached a ticket opened from the order page of a several-event checkout. Both showed
     * NOT PAID across a code that had just been paid for.
     */
    public const LANDED_SESSION = 'purchase_landed';

    public const LANDED_SECONDS = 90;

    /**
     * How long a landing stays noted, which is longer than it says "Confirming": a booking reads the
     * note (hasLanded()) for as long as its payment may still arrive, and the longest hold is a day
     * (Payfast, the payment URL). Tidied at LANDED_SECONDS instead, the next checkout in the same
     * browser erased the note and offered a second payment for a booking whose EFT was clearing.
     */
    public const LANDED_KEEP_SECONDS = 86400;

    public static function markLanded(Sale $sale): void
    {
        // now(), not time(): a test moves the clock to see the seconds run out.
        $now = now()->getTimestamp();
        $landed = array_filter(
            (array) session(self::LANDED_SESSION, []),
            fn ($at) => is_int($at) && $now - $at < self::LANDED_KEEP_SECONDS
        );

        foreach ($sale->orderLegs() as $leg) {
            $landed[$leg->id] = $now;
        }

        session([self::LANDED_SESSION => $landed]);
    }

    /**
     * How much longer this sale's ticket may say it is confirming: 0 when it never landed here,
     * or did longer ago than a confirmation takes.
     */
    public static function landedSecondsLeft(Sale $sale): int
    {
        $at = ((array) session(self::LANDED_SESSION, []))[$sale->id] ?? null;

        return is_int($at) ? max(0, self::LANDED_SECONDS - (now()->getTimestamp() - $at)) : 0;
    }

    /**
     * Whether the buyer was sent back here from the payment page for this sale at all, however long
     * ago. A booking's manage page reads it once the confirming window has closed: a guest who came
     * back from paying is not asked to pay again while the confirmation is still on its way.
     *
     * As long as the session's note of the landing lasts: a day (LANDED_KEEP_SECONDS), or the
     * session itself if that ends first.
     */
    public static function hasLanded(Sale $sale): bool
    {
        return is_int(((array) session(self::LANDED_SESSION, []))[$sale->id] ?? null);
    }

    /**
     * The signal, if it is for this event (event/partials/payment-cancelled, event/tickets).
     *
     * @return array{event_id: string, charge_unknown: bool}|null
     */
    public static function cancelledFor(Event $event): ?array
    {
        $flash = session(self::CANCELLED_FLASH);

        return is_array($flash) && ($flash['event_id'] ?? null) === UrlUtils::encodeId($event->id) ? $flash : null;
    }

    /**
     * Tell the guest cart what was just bought.
     *
     * The cart lives in localStorage and is rendered only by the guest layout; both landing pages go
     * through x-app-layout, so the widget is not there to empty itself (partials/cart-clear does it
     * from this). Left alone, the cart still holds the completed purchase on the buyer's next visit,
     * with a live CHECKOUT button that would charge them for it a second time.
     *
     * Flashed rather than cleared unconditionally on the ticket page: a ticket link is permanent and
     * gets opened long after the fact, and re-opening an old ticket must not silently empty a cart
     * the buyer has since refilled.
     */
    public static function flashBought(Sale $sale): void
    {
        session()->flash('cart_purchased', $sale->orderLegs()->map(fn (Sale $leg) => [
            'subdomain' => $leg->subdomain,
            'event_id' => UrlUtils::encodeId($leg->event_id),
            'event_date' => (string) $leg->event_date,
        ])->values()->all());
    }
}
