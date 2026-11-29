<?php

namespace App\Services\Ticketing\Checkout;

use App\Utils\UrlUtils;

/**
 * A checkout request read as one leg per event, and whether those legs can be paid for together.
 * Moved verbatim out of TicketController::checkout()'s helpers (docs/REFACTOR_PLAN.md, S1.2).
 */
final class ResolveLegs
{
    /**
     * Normalise a checkout request into one leg per event.
     *
     * Without legs[] this returns a single leg built from the flat fields - every request the
     * single-event form has ever sent - so the multi-leg path is additive rather than a rewrite of
     * the wire format.
     *
     * Order-level fields (name, email, phone, gift card, account creation) stay on the request;
     * only what differs per event lives here.
     */
    public static function resolveCheckoutLegs($request): array
    {
        $raw = $request->input('legs');

        if (! is_array($raw) || $raw === []) {
            $raw = [[
                'event_id' => $request->input('event_id'),
                'event_date' => $request->input('event_date'),
                'tickets' => $request->input('tickets', []),
                'addons' => $request->input('addons', []),
                'guests' => $request->input('guests', []),
                'event_custom_values' => $request->input('event_custom_values', []),
                'ticket_custom_values' => $request->input('ticket_custom_values', []),
                'guest_ticket_custom_values' => $request->input('guest_ticket_custom_values', []),
                'promo_code' => $request->input('promo_code'),
                'donation_amount' => $request->input('donation_amount'),
            ]];
        }

        return array_map(fn ($leg) => [
            // Scalar or nothing: an array here would reach UrlUtils::decodeId() and throw.
            'event_id' => is_array($leg) && (is_string($leg['event_id'] ?? null) || is_numeric($leg['event_id'] ?? null))
                ? $leg['event_id']
                : null,
            'event_date' => $leg['event_date'] ?? null,
            'tickets' => array_filter((array) ($leg['tickets'] ?? []), fn ($qty) => (int) $qty > 0),
            'addons' => (array) ($leg['addons'] ?? []),
            'guests' => (array) ($leg['guests'] ?? []),
            'event_custom_values' => (array) ($leg['event_custom_values'] ?? []),
            'ticket_custom_values' => (array) ($leg['ticket_custom_values'] ?? []),
            'guest_ticket_custom_values' => (array) ($leg['guest_ticket_custom_values'] ?? []),
            'promo_code' => $leg['promo_code'] ?? null,
            'donation' => is_numeric($leg['donation_amount'] ?? null) ? max(0.0, (float) $leg['donation_amount']) : 0.0,
        ], array_values($raw));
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
    public static function cartEligibilityError(array $legs): ?string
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
                return __('messages.cart_events_incompatible');
            }
        }

        // Only rails that settle a whole order in one go. Asked of the gateway rather than matched
        // against a literal list, so a new gateway that can do it says so once in its driver
        // instead of needing this line and the mirror of it in event/tickets.blade.php edited.
        if (! payment_gateways()->supportsCart($first->payment_method)) {
            return __('messages.cart_payment_method_unsupported');
        }

        return null;
    }
}
