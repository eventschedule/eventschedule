<?php

namespace App\Services\Ticketing\Checkout;

use App\Models\Event;
use App\Services\Ticketing\CheckOutRefused;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * The checks a sale recorded through the API passes before its order (POST /api/sales): the event
 * is not over, the date is one it happens on (required of a recurring event) and not past, it may sell, every
 * ticket type asked for exists by encoded id or by name, is on sale and may be sold on this plan,
 * every add-on likewise, and a schedule gives the sale its subdomain. The API's counterpart of
 * LegGate::check(), which the web checkout runs: the two ask differently and the API's answers are
 * its own, so each refusal is a code that ApiSaleController::refused() words exactly as the door
 * did (ApiSaleStoreErrorsCharacterizationTest). Moved from ApiSaleController::store()
 * (docs/REFACTOR_PLAN.md, lane 14j), in the order it asked, but for a past occurrence, which it asked
 * last and is asked before whether the event sells (the owner's decision of 2026-12-03).
 */
final class RecordedSaleGate
{
    /**
     * @param  array<string|int, mixed>  $tickets  ticket identifier (encoded id or type) => quantity, as posted
     * @param  array<string|int, mixed>  $addons  encoded add-on id => quantity, as posted
     * @return array{eventDate: string, tickets: array<string, int>, subdomain: string}|CheckOutRefused
     */
    public static function check(Event $event, ?string $requestedDate, array $tickets, array $addons): array|CheckOutRefused
    {
        if (self::nonRecurringIsOver($event)) {
            return new CheckOutRefused(CheckOutRefused::EVENT_PAST);
        }

        // Require event_date for recurring events
        if ($event->days_of_week && ! $requestedDate) {
            return new CheckOutRefused(CheckOutRefused::DATE_REQUIRED);
        }

        // Determine event_date. Resolved BEFORE the gate below rather than after the ticket loop,
        // because canSellTickets() resolves the past-occurrence check against it; without it a
        // recurring event answers for its recurrence anchor, which is in the past.
        $eventDate = $requestedDate;
        if (! $eventDate) {
            if (! $event->starts_at) {
                return new CheckOutRefused(CheckOutRefused::NO_START_DATE);
            }
            $eventDate = $event->saleEventDateFromStartsAt();
        } elseif (! Event::isOccurrenceDate($eventDate) || ! $event->matchesDate($eventDate, $event->scheduleTimezone())) {
            // The date a sale is for is decided by the event, never by the request: stock is kept
            // per date string, so a date the event does not happen on had a full allotment of its
            // own and a sold-out ticket type sold again under it. The same test as checkout's
            // SaleDate::assertIsTheEvents().
            return new CheckOutRefused(CheckOutRefused::INVALID_DATE);
        }

        // Before the gate below, which refuses a past occurrence too, in words about tickets and plans.
        if (self::occurrenceIsOver($event, $eventDate)) {
            return new CheckOutRefused(CheckOutRefused::EVENT_PAST);
        }

        // Verify event has tickets enabled and may sell
        if (! $event->canSellTickets($eventDate)) {
            return new CheckOutRefused(CheckOutRefused::NOT_SELLING);
        }

        $resolved = self::tickets($event, $tickets);
        if ($resolved instanceof CheckOutRefused) {
            return $resolved;
        }

        $addonRefusal = self::addons($event, $addons);
        if ($addonRefusal) {
            return $addonRefusal;
        }

        $subdomain = self::subdomain($event);
        if (! $subdomain) {
            return new CheckOutRefused(CheckOutRefused::NO_SUBDOMAIN);
        }

        return ['eventDate' => $eventDate, 'tickets' => $resolved, 'subdomain' => $subdomain];
    }

    /** Check if non-recurring event is in the past */
    private static function nonRecurringIsOver(Event $event): bool
    {
        if (! $event->days_of_week && $event->starts_at) {
            if ($event->sell_after_start) {
                if ($event->getEndDateTime(null, true)->isPast()) {
                    return true;
                }
            } elseif ($event->is_multi_day) {
                if ($event->getEndDateTime(null, true)->isPast()) {
                    return true;
                }
            } elseif (Carbon::parse($event->starts_at)->isPast()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate tickets - support both ticket ID and ticket type
     *
     * @return array<string, int>|CheckOutRefused encoded ticket id => quantity
     */
    private static function tickets(Event $event, array $requested): array|CheckOutRefused
    {
        $tickets = [];
        foreach ($requested as $ticketIdentifier => $quantity) {
            $ticket = null;

            // Try to decode as ticket ID first
            try {
                $decodedTicketId = UrlUtils::decodeId($ticketIdentifier);
                $ticket = $event->tickets()->where('id', $decodedTicketId)->where('is_deleted', false)->first();
            } catch (\Exception $e) {
                // Not a valid encoded ID, treat as ticket type
            }

            // If not found by ID, try to find by type
            if (! $ticket) {
                $ticket = $event->tickets()->where('type', $ticketIdentifier)->where('is_deleted', false)->first();

                if (! $ticket) {
                    return new CheckOutRefused(CheckOutRefused::NO_SUCH_TICKET);
                }
            }

            if ($ticket->isSalesEnded()) {
                return new CheckOutRefused(CheckOutRefused::SALES_ENDED);
            }

            if ($ticket->isSalesNotStarted()) {
                return new CheckOutRefused(CheckOutRefused::SALES_NOT_STARTED);
            }

            // Per-row plan gate. canSellTickets() above answers "is this event selling at all",
            // which stays true while a $0 row survives; this refuses the PAID rows a free schedule
            // may not sell. The web path does the same in LegGate::check(). Without it
            // a free schedule adds one $0 row and sells priced tickets through the API unchecked.
            if (! $ticket->isSellable()) {
                return new CheckOutRefused(CheckOutRefused::TICKET_NOT_SELLABLE);
            }

            $tickets[UrlUtils::encodeId($ticket->id)] = (int) $quantity;
        }

        return $tickets;
    }

    /**
     * ADD-ONS ARE A SEPARATE PASS, and must be: $event->tickets is scoped
     * where('is_addon', false), so an add-on never appears in the ticket pass. Add-ons are a Pro
     * feature resolved through the creator schedule (EventSelling::canSellAddons()), and the order
     * does not gate them, so without this a free schedule could sell an arbitrarily priced add-on
     * beside a $0 admission row. Mirrors LegGate::check().
     */
    private static function addons(Event $event, array $requested): ?CheckOutRefused
    {
        foreach ($requested as $addonId => $addonQty) {
            if ((int) $addonQty < 1) {
                continue;
            }

            try {
                $addon = $event->addons->firstWhere('id', UrlUtils::decodeId($addonId));
            } catch (\Exception $e) {
                $addon = null;
            }

            if (! $addon) {
                return new CheckOutRefused(CheckOutRefused::TICKET_NOT_FOUND, ['addon' => $addonId]);
            }

            if (! $addon->setRelation('event', $event)->isSellable()) {
                return new CheckOutRefused(CheckOutRefused::ADDON_NOT_SELLABLE);
            }
        }

        return null;
    }

    /**
     * Check if recurring event occurrence is in the past. Resolve it in the venue's
     * timezone, not the authenticated API user's.
     */
    private static function occurrenceIsOver(Event $event, string $eventDate): bool
    {
        if ($event->days_of_week) {
            $eventTz = $event->scheduleTimezone();
            if ($event->sell_after_start) {
                if ($event->getEndDateTime($eventDate, true, $eventTz)->isPast()) {
                    return true;
                }
            } elseif ($event->getStartDateTime($eventDate, true, $eventTz)->isPast()) {
                return true;
            }
        }

        return false;
    }

    /** Get subdomain from event */
    private static function subdomain(Event $event): ?string
    {
        $subdomain = null;
        if ($event->creatorRole) {
            $subdomain = $event->creatorRole->subdomain;
        } elseif ($event->venue) {
            $subdomain = $event->venue->subdomain;
        } elseif ($event->roles->count() > 0) {
            $subdomain = $event->roles->first()->subdomain;
        }

        return $subdomain;
    }
}
