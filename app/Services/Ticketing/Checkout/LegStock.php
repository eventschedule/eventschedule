<?php

namespace App\Services\Ticketing\Checkout;

use App\Models\Event;
use App\Queries\Events\EventStock;
use App\Services\Ticketing\CheckOutRefusal;
use App\Services\Ticketing\CheckOutRefused;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\SaleDate;
use App\Utils\UrlUtils;

/**
 * Whether one leg's tickets and add-ons are still there to sell, under row locks, inside the
 * checkout's transaction. Was OpenLegSale's (docs/REFACTOR_PLAN.md, S1.2), unchanged; the rest of
 * OpenLegSale is now the CheckOut Action's own (Stage 4).
 *
 * A shortfall's refusal carries the row (`ticket` or `addon`, the leg's own key for it) and what is
 * left (`remaining`), because the API names both in its answer; the web's words use neither.
 */
final class LegStock
{
    /**
     * Row-lock every selected ticket and add-on for one event and refuse the order if any of them
     * cannot cover the requested quantity. Throws a CheckOutRefusal on a shortfall.
     *
     * Scoped to a single event on purpose: a cart spanning several events must call this once per
     * leg, and must do so in a stable event order, or two overlapping carts deadlock on the locks.
     */
    public static function assertLegTicketsAvailable(array $leg, Event $event, bool $isPaymentLink): void
    {
        SaleDate::assertIsTheEvents($event, $leg['event_date'] ?? null);

        // Check ticket availability with row locking (skip for payment link mode)
        if (! $isPaymentLink) {
            // Resolve event_date for one-time events (hidden field may be empty)
            $eventDate = $leg['event_date'];
            if (! $eventDate && $event->starts_at) {
                $eventDate = $event->saleEventDateFromStartsAt();
            }

            // Every ticket of the event first, as a pass booking takes them. Taking the chosen one by
            // its id and the rest afterwards left a buyer holding one row and waiting for another
            // that a booking held, which was waiting for the first; the buyer's order was the one
            // that was ended.
            $event->tickets()->lockForUpdate()->pluck('id');

            // A season pass (valid for all dates) can't be combined with single-date
            // tickets in one order - the scan window would otherwise be ambiguous.
            $selectedTicketIds = collect($leg['tickets'])
                ->filter(fn ($q) => (int) $q > 0)
                ->keys()
                ->map(fn ($id) => UrlUtils::decodeId($id));
            $selectedTickets = $event->tickets->whereIn('id', $selectedTicketIds);
            if ($selectedTickets->contains(fn ($t) => $t->is_pass) && $selectedTickets->contains(fn ($t) => ! $t->is_pass)) {
                throw CheckOutRefusal::because(CheckOutRefused::PASS_CANNOT_COMBINE);
            }

            foreach ($leg['tickets'] as $ticketId => $quantity) {
                if ($quantity > 0) {
                    // Lock the ticket row to prevent concurrent modifications
                    $ticketModel = $event->tickets()->lockForUpdate()->find(UrlUtils::decodeId($ticketId));

                    if (! $ticketModel) {
                        throw CheckOutRefusal::because(CheckOutRefused::TICKET_NOT_FOUND);
                    }

                    if ($ticketModel->isSalesEnded()) {
                        throw CheckOutRefusal::because(CheckOutRefused::TICKETS_NOT_AVAILABLE);
                    }

                    if ($ticketModel->isSalesNotStarted()) {
                        throw CheckOutRefusal::because(CheckOutRefused::TICKETS_NOT_AVAILABLE);
                    }

                    if ($ticketModel->max_per_order && $quantity > $ticketModel->max_per_order) {
                        throw CheckOutRefusal::because(CheckOutRefused::EXCEEDED_MAX_PER_ORDER, [
                            'max' => $ticketModel->max_per_order,
                        ]);
                    }

                    if ($ticketModel->quantity > 0) {
                        // Handle combined mode logic (passes always use their own pool, never combined)
                        if (! $ticketModel->is_pass && $event->total_tickets_mode === 'combined' && (new EventStock($event))->hasSameTicketQuantities()) {
                            // Lock all tickets for combined mode
                            $lockedTickets = $event->tickets()->lockForUpdate()->get();
                            $totalSold = $lockedTickets->filter(fn ($ticket) => ! $ticket->is_pass)->sum(function ($ticket) use ($eventDate) {
                                return $ticket->soldCountFor($eventDate);
                            });
                            // Pass holders who booked this occurrence in advance occupy shared seats too.
                            $totalSold += $eventDate ? (new EventStock($event))->passReservedSeats($eventDate) : 0;
                            // In combined mode, the total quantity is the same as individual quantity
                            $totalQuantity = (new EventStock($event))->getSameTicketQuantity();
                            $remainingTickets = $totalQuantity - $totalSold;

                            // Check if the total requested quantity exceeds remaining tickets
                            $totalRequested = array_sum($leg['tickets']);
                            if ($totalRequested > $remainingTickets) {
                                throw CheckOutRefusal::because(CheckOutRefused::TICKETS_NOT_AVAILABLE, ['remaining' => $remainingTickets]);
                            }
                        } else {
                            $soldCount = $ticketModel->soldCountFor($eventDate);
                            $remainingTickets = $ticketModel->quantity - $soldCount;

                            if ($quantity > $remainingTickets) {
                                throw CheckOutRefusal::because(CheckOutRefused::TICKETS_NOT_AVAILABLE, [
                                    'ticket' => $ticketId, 'remaining' => $remainingTickets,
                                ]);
                            }
                        }
                    }
                }
            }

            // Pass advance-bookings share the per-occurrence seat pool with regular
            // sales, so a non-pass order can't exceed what's left after reservations.
            // The combined+equal-quantity case is already capped per-ticket above; this
            // covers individual / single-ticket modes. No-op when nothing is reserved
            // (the house equals the sum of per-ticket limits).
            $orderIsPass = $selectedTickets->contains(fn ($t) => $t->is_pass);
            if (! $orderIsPass && $eventDate
                && ! ($event->total_tickets_mode === 'combined' && (new EventStock($event))->hasSameTicketQuantities())) {
                $event->setRelation('tickets', $event->tickets()->lockForUpdate()->get());
                $houseRemaining = (new EventStock($event))->occurrenceSeatsRemaining($eventDate);
                if ($houseRemaining !== null && array_sum($leg['tickets']) > $houseRemaining) {
                    throw CheckOutRefusal::because(CheckOutRefused::TICKETS_NOT_AVAILABLE);
                }
            }

            // Check add-on availability. Add-ons are Pro, and a lapsed schedule keeps its
            // rows (they are made dormant, never deleted), so the sell path needs its own
            // check rather than relying on the row's absence.
            $addonSelections = (new EventSelling($event))->canSellAddons() ? $leg['addons'] : [];
            foreach ($addonSelections as $addonId => $addonQty) {
                $addonQty = (int) $addonQty;
                if ($addonQty > 0) {
                    $addonModel = $event->addons()->lockForUpdate()->find(UrlUtils::decodeId($addonId));

                    if (! $addonModel) {
                        throw CheckOutRefusal::because(CheckOutRefused::TICKET_NOT_FOUND, ['addon' => $addonId]);
                    }

                    if ($addonModel->max_per_order && $addonQty > $addonModel->max_per_order) {
                        throw CheckOutRefusal::because(CheckOutRefused::EXCEEDED_MAX_PER_ORDER, [
                            'max' => $addonModel->max_per_order,
                        ]);
                    }

                    if ($addonModel->quantity > 0) {
                        $soldCount = $addonModel->soldCountFor($eventDate);
                        $remaining = $addonModel->quantity - $soldCount;

                        if ($addonQty > $remaining) {
                            throw CheckOutRefusal::because(CheckOutRefused::TICKETS_NOT_AVAILABLE, [
                                'addon' => $addonId, 'remaining' => $remaining,
                            ]);
                        }
                    }
                }
            }
        }
    }
}
