<?php

namespace App\Services\Ticketing\Checkout;

use App\Exceptions\BusinessException;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Services\PromoterLinks;
use App\Services\SeatHoldService;
use App\Services\SeatingMapService;
use App\Services\Ticketing\SaleDate;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * One leg's sale row inside the checkout transaction: stock checked under row locks, the buyer's
 * side of the row written, and the held seats claimed for it once it is priced. Moved verbatim out
 * of TicketController (docs/REFACTOR_PLAN.md, S1.2).
 */
final class OpenLegSale
{
    /**
     * Row-lock every selected ticket and add-on for one event and refuse the order if any of them
     * cannot cover the requested quantity. Throws BusinessException on a shortfall.
     *
     * Scoped to a single event on purpose: a cart spanning several events must call this once per
     * leg, and must do so in a stable event order, or two overlapping carts deadlock on the locks.
     */
    /**
     * Turn this buyer's held seats into sold seats bound to the sale they just created.
     *
     * Deliberately trusts the session hold token rather than the posted seat ids - the client asks,
     * the server claims only what it is actually holding for them.
     *
     * Then checks the books balance: every allocated ticket must come away with exactly as many
     * seats as it sold. Anything else - a hold that lapsed between picking and submitting, a
     * quantity typed straight into the form, a band whose seats were taken - throws, and throwing
     * rolls the whole transaction back so no half-seated sale is ever written.
     */
    public static function claimSeatsForLeg(Request $request, Sale $sale, Event $event): void
    {
        if (! $event->hasAllocatedSeating()) {
            return;
        }

        $holds = app(SeatHoldService::class);
        $map = app(SeatingMapService::class)->mapFor($event, $sale->event_date);

        $counts = $map ? $holds->claimForSale($map, $holds->tokenFor($request), $sale) : [];

        // Balance EVERY line in the group. Checking only the primary's meant a guest attendee's
        // line was never verified, so a sale could be written with an attendee holding no seat.
        $groupSaleIds = Sale::where('id', $sale->id)->orWhere('group_id', $sale->id)->pluck('id');

        foreach (SaleTicket::with('ticket')->whereIn('sale_id', $groupSaleIds)->get() as $saleTicket) {
            $ticket = $saleTicket->ticket;

            if (! $ticket) {
                continue;
            }

            $ticket->setRelation('event', $event);

            if (! $ticket->isAllocated($sale->event_date)) {
                continue;
            }

            if (($counts[$saleTicket->id] ?? 0) !== (int) $saleTicket->quantity) {
                throw new BusinessException(__('messages.seating_seats_no_longer_held'));
            }
        }
    }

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

            // A season pass (valid for all dates) can't be combined with single-date
            // tickets in one order - the scan window would otherwise be ambiguous.
            $selectedTicketIds = collect($leg['tickets'])
                ->filter(fn ($q) => (int) $q > 0)
                ->keys()
                ->map(fn ($id) => UrlUtils::decodeId($id));
            $selectedTickets = $event->tickets->whereIn('id', $selectedTicketIds);
            if ($selectedTickets->contains(fn ($t) => $t->is_pass) && $selectedTickets->contains(fn ($t) => ! $t->is_pass)) {
                throw new BusinessException(__('messages.pass_cannot_combine'));
            }

            foreach ($leg['tickets'] as $ticketId => $quantity) {
                if ($quantity > 0) {
                    // Lock the ticket row to prevent concurrent modifications
                    $ticketModel = $event->tickets()->lockForUpdate()->find(UrlUtils::decodeId($ticketId));

                    if (! $ticketModel) {
                        throw new BusinessException(__('messages.ticket_not_found'));
                    }

                    if ($ticketModel->isSalesEnded()) {
                        throw new BusinessException(__('messages.tickets_not_available'));
                    }

                    if ($ticketModel->isSalesNotStarted()) {
                        throw new BusinessException(__('messages.tickets_not_available'));
                    }

                    if ($ticketModel->max_per_order && $quantity > $ticketModel->max_per_order) {
                        throw new BusinessException(__('messages.exceeded_max_per_order', [
                            'max' => $ticketModel->max_per_order,
                        ]));
                    }

                    if ($ticketModel->quantity > 0) {
                        // Handle combined mode logic (passes always use their own pool, never combined)
                        if (! $ticketModel->is_pass && $event->total_tickets_mode === 'combined' && $event->hasSameTicketQuantities()) {
                            // Lock all tickets for combined mode
                            $lockedTickets = $event->tickets()->lockForUpdate()->get();
                            $totalSold = $lockedTickets->filter(fn ($ticket) => ! $ticket->is_pass)->sum(function ($ticket) use ($eventDate) {
                                return $ticket->soldCountFor($eventDate);
                            });
                            // Pass holders who booked this occurrence in advance occupy shared seats too.
                            $totalSold += $eventDate ? $event->passReservedSeats($eventDate) : 0;
                            // In combined mode, the total quantity is the same as individual quantity
                            $totalQuantity = $event->getSameTicketQuantity();
                            $remainingTickets = $totalQuantity - $totalSold;

                            // Check if the total requested quantity exceeds remaining tickets
                            $totalRequested = array_sum($leg['tickets']);
                            if ($totalRequested > $remainingTickets) {
                                throw new BusinessException(__('messages.tickets_not_available'));
                            }
                        } else {
                            $soldCount = $ticketModel->soldCountFor($eventDate);
                            $remainingTickets = $ticketModel->quantity - $soldCount;

                            if ($quantity > $remainingTickets) {
                                throw new BusinessException(__('messages.tickets_not_available'));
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
                && ! ($event->total_tickets_mode === 'combined' && $event->hasSameTicketQuantities())) {
                $event->setRelation('tickets', $event->tickets()->lockForUpdate()->get());
                $houseRemaining = $event->occurrenceSeatsRemaining($eventDate);
                if ($houseRemaining !== null && array_sum($leg['tickets']) > $houseRemaining) {
                    throw new BusinessException(__('messages.tickets_not_available'));
                }
            }

            // Check add-on availability. Add-ons are Pro, and a lapsed schedule keeps its
            // rows (they are made dormant, never deleted), so the sell path needs its own
            // check rather than relying on the row's absence.
            $addonSelections = $event->canSellAddons() ? $leg['addons'] : [];
            foreach ($addonSelections as $addonId => $addonQty) {
                $addonQty = (int) $addonQty;
                if ($addonQty > 0) {
                    $addonModel = $event->addons()->lockForUpdate()->find(UrlUtils::decodeId($addonId));

                    if (! $addonModel) {
                        throw new BusinessException(__('messages.ticket_not_found'));
                    }

                    if ($addonModel->max_per_order && $addonQty > $addonModel->max_per_order) {
                        throw new BusinessException(__('messages.exceeded_max_per_order', [
                            'max' => $addonModel->max_per_order,
                        ]));
                    }

                    if ($addonModel->quantity > 0) {
                        $soldCount = $addonModel->soldCountFor($eventDate);
                        $remaining = $addonModel->quantity - $soldCount;

                        if ($addonQty > $remaining) {
                            throw new BusinessException(__('messages.tickets_not_available'));
                        }
                    }
                }
            }
        }
    }

    /**
     * The identity half of a sale row for one event: buyer details, attribution and the
     * event-level custom field answers. Unsaved; the caller saves it, then prices it.
     */
    public static function newSaleForLeg($request, array $leg, Event $event, $user, string $subdomain, ?string $guestLanguage = null): Sale
    {
        $sale = new Sale;
        $sale->language_code = $guestLanguage;
        $sale->name = $request->input('name');
        $sale->email = $request->input('email');
        $sale->phone = $request->input('phone') ? strip_tags(trim($request->input('phone'))) : null;
        $sale->event_date = $leg['event_date'];
        $sale->subdomain = $subdomain;
        $sale->event_id = $event->id;
        $sale->user_id = $user ? $user->id : null;
        $sale->secret = strtolower(Str::random(32));
        $sale->payment_method = $event->payment_method;

        // Whether Meta may hear about this purchase (MetaAdsService::sendSaleConversion): the
        // buyer's marketing consent at checkout, the same choice that gates the browser Pixel.
        $sale->ad_consent = consent_granted('marketing', $request);

        // Capture UTM attribution
        $utmParams = $request->session()->get('utm_params', []);
        if (empty($utmParams) && $request->cookie('utm_params')) {
            $utmParams = json_decode($request->cookie('utm_params'), true) ?? [];
        }
        $sale->utm_source = $utmParams['utm_source'] ?? null;
        $sale->utm_medium = $utmParams['utm_medium'] ?? null;
        $sale->utm_campaign = $utmParams['utm_campaign'] ?? null;
        if (($utmParams['utm_source'] ?? null) === 'boost' && ($utmParams['utm_campaign'] ?? null)) {
            // Verify the campaign exists before assigning it: sales.boost_campaign_id
            // carries a foreign key, so a crafted utm_campaign that decodes to an unknown
            // id would fail the INSERT and take the whole checkout down with it.
            $sale->boost_campaign_id = BoostCampaign::whereKey(
                UrlUtils::decodeId($utmParams['utm_campaign'])
            )->value('id');
        }
        if (($utmParams['utm_source'] ?? null) === 'newsletter' && ($utmParams['utm_campaign'] ?? null)) {
            $sale->newsletter_id = UrlUtils::decodeId($utmParams['utm_campaign']);
        }

        // The promoter whose link brought the buyer, for the event's own schedule only.
        $sale->promoter_link_id = PromoterLinks::linkFor($request, $event)?->id;

        if (! $sale->event_date) {
            $sale->event_date = $event->saleEventDateFromStartsAt();
        }

        // Store event-level custom field values using stable indices
        // Fallback to iteration order for backward compatibility with fields without index
        $eventCustomValues = $leg['event_custom_values'];
        $eventCustomFields = $event->custom_fields ?? [];
        $fallbackIndex = 1;
        foreach ($eventCustomFields as $fieldKey => $fieldConfig) {
            $index = $fieldConfig['index'] ?? $fallbackIndex;
            $fallbackIndex++;
            if ($index >= 1 && $index <= 10) {
                $value = $eventCustomValues[$fieldKey] ?? null;
                // Handle multiselect values (submitted as array)
                if (is_array($value)) {
                    $value = implode(', ', array_map('trim', $value));
                }
                // Sanitize custom field values to prevent stored XSS
                if ($value !== null) {
                    $value = trim(strip_tags($value));
                }
                $sale->{"custom_value{$index}"} = $value;
            }
        }

        return $sale;
    }
}
