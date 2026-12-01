<?php

namespace App\Services\Ticketing\Checkout;

use App\Models\Event;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\Ticket;
use App\Services\Ticketing\CheckOutRefusal;
use App\Services\Ticketing\CheckOutRefused;
use App\Services\Ticketing\EventSelling;
use App\Services\TicketVolumeDiscount;
use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The money of one leg: its ticket and add-on lines, volume discount, promo code, donation, its
 * draw on the order's gift card, and in individual-tickets mode one sale per attendee. Moved
 * verbatim out of TicketController (docs/REFACTOR_PLAN.md, S1.2); since Stage 4 it takes values, not
 * the request, and the CheckOut Action calls it.
 */
final class PriceLeg
{
    /**
     * The gift card this checkout is paying with, locked for the transaction, or null when no code
     * was supplied. Throws a CheckOutRefusal when a code was given but cannot be used.
     *
     * Resolved ONCE for the whole order rather than per leg. A card is an order-level payment
     * instrument, and re-validating it on every leg meant that the moment one leg spent the last of
     * the balance the next leg saw a depleted card, judged it invalid and threw - rolling back a
     * checkout that was entirely legitimate. Legs now just draw down whatever is left.
     *
     * Owner and currency are read from the first leg, which LegGate::check() has proven every
     * other leg matches. The card itself may belong to any leg's schedule.
     */
    public static function resolveOrderGiftCard($code, array $legs): ?GiftCard
    {
        if (! $code) {
            return null;
        }

        $event = $legs[0]['event'];
        $roleIds = collect($legs)
            ->flatMap(fn ($leg) => $leg['event']->roles()->pluck('roles.id'))
            ->unique();

        $giftCard = GiftCard::whereIn('role_id', $roleIds)
            ->where('code', GiftCard::normalizeCode($code))
            ->lockForUpdate()
            ->first();

        // Cards are sold through the schedule owner's payment account but redemption
        // reduces the event owner's payout, so both must be the same user.
        if (! $giftCard || $event->user_id !== $giftCard->role->user_id
            || ! $giftCard->isRedeemable($event->ticket_currency_code)) {
            throw CheckOutRefusal::because(CheckOutRefused::GIFT_CARD_INVALID);
        }

        return $giftCard;
    }

    /**
     * The money half: ticket rows, add-ons, volume discount, promo code, gift card and - in
     * individual-tickets mode - the per-guest sale rows nested under this one.
     *
     * Mutates $sale in place and leaves it unsaved; the caller saves.
     */
    public static function priceSaleLeg(Sale $sale, array $leg, Event $event, string $subdomain, bool $isPaymentLink, ?GiftCard $giftCard = null): void
    {
        if ($isPaymentLink) {
            // Payment link mode: quantities selected on IN, SaleTickets created by webhook
            $sale->payment_amount = 0;
        } else {
            $tickets = self::legTickets($leg, $event);

            // Check if individual tickets mode is active
            $guests = $leg['guests'];
            $isIndividualTickets = $event->individual_tickets && count($guests) > 1;

            if ($isIndividualTickets) {
                [$ticketAssignments, $seatPrices, $subtotal] = self::individualTicketLines($sale, $leg, $event, $guests, $tickets);
            } else {
                self::ticketLines($sale, $leg, $event, $tickets);

                $subtotal = $sale->calculateTotal();
                $sale->payment_amount = $subtotal;
            }

            // Capture seat-only subtotal (before add-ons) for per-seat allocation
            $seatsSubtotal = $isIndividualTickets ? $subtotal : 0;

            [$addonTotal, $subtotal] = self::addAddons($sale, $leg, $event, $subtotal);
            if (! $isIndividualTickets) {
                $sale->payment_amount = $subtotal;
            }

            $volumeTotal = self::volumeDiscount($sale, $leg, $event, $isIndividualTickets, $tickets);
            $subtotalAfterVolume = $subtotal - $volumeTotal;

            [$promoCodeId, $discountTotal] = self::applyPromoCode($sale, $leg, $event, $isIndividualTickets, $tickets);

            // Draw down the gift card resolved for the whole order (deducted after volume + promo).
            // The card is validated once, up front, in resolveOrderGiftCard(); each leg simply
            // spends whatever is left, and a leg that finds nothing left just pays its own way.
            $donation = self::donation($leg, $event, $giftCard, $subtotalAfterVolume, $discountTotal);

            [$giftCardId, $giftCardApplied] = self::drawGiftCard($giftCard, $event, $subtotalAfterVolume, $discountTotal, $donation);

            // Per-seat allocation for individual tickets, group total for standard flow
            if ($isIndividualTickets) {
                [$seatVolumeShares, $seatPromoShares, $seatGiftShares] = self::allocateSeats($sale, $ticketAssignments, $seatPrices, $seatsSubtotal, $volumeTotal, $discountTotal, $addonTotal, $donation, $giftCardApplied, $giftCardId, $promoCodeId);
            } else {
                $sale->volume_discount_amount = $volumeTotal > 0 ? $volumeTotal : null;
                if ($promoCodeId) {
                    $sale->promo_code_id = $promoCodeId;
                    $sale->discount_amount = $discountTotal;
                }
                if ($giftCardId) {
                    $sale->gift_card_id = $giftCardId;
                    $sale->gift_card_amount = $giftCardApplied;
                }
                $sale->payment_amount = max(0, $subtotalAfterVolume - $discountTotal + $donation - $giftCardApplied);
            }
            $sale->donation_amount = $donation > 0 ? $donation : null;

            // Create guest sales for individual tickets
            if ($isIndividualTickets) {
                self::guestSales($sale, $leg, $event, $tickets, $subdomain, $guests, $ticketAssignments, $seatPrices, $seatVolumeShares, $seatPromoShares, $seatGiftShares, $promoCodeId, $giftCardId);
            }
        }
    }

    /**
     * The ticket types the leg sells, keyed by id, read once: the lines, the volume discount, the
     * promo code and each attendee's answers all take their type from here. Every row the order
     * names with a quantity is one of the event's own (LegStock refused any other first).
     */
    private static function legTickets(array $leg, Event $event): Collection
    {
        $ids = [];
        foreach ($leg['tickets'] as $ticketId => $quantity) {
            if ($quantity > 0) {
                $ids[] = UrlUtils::decodeId($ticketId);
            }
        }

        return $ids === [] ? collect() : $event->tickets()->whereIn('tickets.id', $ids)->get()->keyBy('id');
    }

    /** One of the leg's ticket types, refused as findOrFail() refuses a row that is not there. */
    private static function ticketOrFail(Collection $tickets, $id): Ticket
    {
        return $tickets->get($id) ?? throw (new ModelNotFoundException)->setModel(Ticket::class, [$id]);
    }

    private static function individualTicketLines(Sale $sale, array $leg, Event $event, $guests, Collection $tickets): array
    {
        // Validate no duplicate emails among guests
        $guestEmails = collect($guests)->pluck('email')->filter()->map(fn ($e) => strtolower(trim($e)));
        if ($guestEmails->count() !== $guestEmails->unique()->count()) {
            throw CheckOutRefusal::because(CheckOutRefused::DUPLICATE_GUEST_EMAILS);
        }

        // Build flat list of ticket assignments for guests
        $ticketAssignments = [];
        $seatPrices = [];
        $subtotal = 0;
        foreach ($leg['tickets'] as $ticketId => $quantity) {
            if ($quantity > 0) {
                $decodedId = UrlUtils::decodeId($ticketId);
                $ticketModel = self::ticketOrFail($tickets, $decodedId);
                $subtotal += $ticketModel->price * $quantity;
                for ($i = 0; $i < $quantity; $i++) {
                    $ticketAssignments[] = $decodedId;
                    $seatPrices[] = (float) $ticketModel->price;
                }
            }
        }

        // Validate guest count matches ticket count
        if (count($ticketAssignments) !== count($guests)) {
            throw CheckOutRefusal::because(CheckOutRefused::GUESTS_DO_NOT_FIT);
        }

        // Primary sale gets the first ticket (qty=1)
        $primarySaleTicketData = [
            'ticket_id' => $ticketAssignments[0],
            'quantity' => 1,
            'seats' => json_encode([1 => null]),
        ];

        // Store per-guest ticket custom fields for primary guest
        if ($event->individual_ticket_fields) {
            $guestTicketCustomValues = $leg['guest_ticket_custom_values'];
            $primaryTicketModel = $tickets->get($ticketAssignments[0]);
            $primaryTicketCustomFields = $primaryTicketModel->custom_fields ?? [];
            $ticketFallbackIndex = 1;
            foreach ($primaryTicketCustomFields as $fieldKey => $fieldConfig) {
                $index = $fieldConfig['index'] ?? $ticketFallbackIndex;
                $ticketFallbackIndex++;
                if ($index >= 1 && $index <= 10) {
                    $value = $guestTicketCustomValues[0][$fieldKey] ?? null;
                    if (is_array($value)) {
                        $value = implode(', ', array_map('trim', $value));
                    }
                    if ($value !== null) {
                        $value = trim(strip_tags($value));
                    }
                    $primarySaleTicketData["custom_value{$index}"] = $value;
                }
            }
        }

        $sale->saleTickets()->create($primarySaleTicketData);

        $sale->group_id = $sale->id;
        // payment_amount allocated per-seat after volume + promo below

        return [$ticketAssignments, $seatPrices, $subtotal];
    }

    private static function ticketLines(Sale $sale, array $leg, Event $event, Collection $tickets): void
    {
        // Standard flow: create SaleTickets with full quantities
        $ticketCustomValues = $leg['ticket_custom_values'];

        foreach ($leg['tickets'] as $ticketId => $quantity) {
            if ($quantity > 0) {
                $ticketModel = self::ticketOrFail($tickets, UrlUtils::decodeId($ticketId));
                $ticketCustomFields = $ticketModel->custom_fields ?? [];

                $saleTicketData = [
                    'sale_id' => $sale->id,
                    'ticket_id' => UrlUtils::decodeId($ticketId),
                    'quantity' => $quantity,
                    'seats' => json_encode(array_fill(1, $quantity, null)),
                ];

                // Store ticket-level custom field values using stable indices
                $ticketFallbackIndex = 1;
                foreach ($ticketCustomFields as $fieldKey => $fieldConfig) {
                    $index = $fieldConfig['index'] ?? $ticketFallbackIndex;
                    $ticketFallbackIndex++;
                    if ($index >= 1 && $index <= 10) {
                        $value = $ticketCustomValues[$ticketId][$fieldKey] ?? null;
                        if (is_array($value)) {
                            $value = implode(', ', array_map('trim', $value));
                        }
                        if ($value !== null) {
                            $value = trim(strip_tags($value));
                        }
                        $saleTicketData["custom_value{$index}"] = $value;
                    }
                }

                $sale->saleTickets()->create($saleTicketData);
            }
        }
    }

    private static function addAddons(Sale $sale, array $leg, Event $event, $subtotal): array
    {
        // Create SaleTickets for add-ons (attach to primary sale only). Pro-gated, same
        // as the availability check above.
        $addonSelections = (new EventSelling($event))->canSellAddons() ? $leg['addons'] : [];
        $hasAddons = false;
        $addonTotal = 0;
        foreach ($addonSelections as $addonId => $addonQty) {
            $addonQty = (int) $addonQty;
            if ($addonQty > 0) {
                $addonModel = $event->addons()->findOrFail(UrlUtils::decodeId($addonId));
                $sale->saleTickets()->create([
                    'ticket_id' => $addonModel->id,
                    'quantity' => $addonQty,
                    'seats' => json_encode(array_fill(1, $addonQty, null)),
                ]);
                $hasAddons = true;
            }
        }

        // Add add-on total to subtotal if add-ons were added
        if ($hasAddons) {
            $sale->load('saleTickets.ticket');
            $addonTotal = $sale->saleTickets->filter(fn ($st) => $st->ticket->is_addon)
                ->sum(fn ($st) => $st->ticket->price * $st->quantity);
            $subtotal += $addonTotal;
        }

        return [$addonTotal, $subtotal];
    }

    private static function volumeDiscount(Sale $sale, array $leg, Event $event, bool $isIndividualTickets, Collection $tickets)
    {
        $sale->loadMissing(['saleTickets.ticket']);
        foreach ($sale->saleTickets as $st) {
            if ($st->ticket) {
                $st->ticket->setRelation('event', $event);
            }
        }

        $volumeTotal = $isIndividualTickets
            ? TicketVolumeDiscount::totalVolumeDiscountForTicketQuantities($event, $leg['tickets'], $tickets)
            : TicketVolumeDiscount::totalVolumeDiscountForSaleTickets($sale->saleTickets);

        return $volumeTotal;
    }

    private static function applyPromoCode(Sale $sale, array $leg, Event $event, bool $isIndividualTickets, Collection $tickets): array
    {
        // Apply promo code if provided (eligible subtotal is post-volume; see PromoCode::calculateDiscount)
        $promoCodeId = null;
        $discountTotal = 0;
        if ($leg['promo_code']) {
            $promoCode = PromoCode::where('event_id', $event->id)
                ->whereRaw('LOWER(code) = ?', [strtolower($leg['promo_code'])])
                ->lockForUpdate()
                ->first();

            if ($promoCode && $promoCode->isValid()) {
                if ($isIndividualTickets) {
                    // Calculate discount from all ticket selections
                    $allSaleTickets = collect();
                    foreach ($leg['tickets'] as $ticketId => $quantity) {
                        if ($quantity > 0) {
                            $decodedId = UrlUtils::decodeId($ticketId);
                            $ticketModel = $tickets->get($decodedId);
                            if ($ticketModel) {
                                $ticketModel->setRelation('event', $event);
                                $fakeSaleTicket = new SaleTicket(['ticket_id' => $decodedId, 'quantity' => $quantity]);
                                $fakeSaleTicket->setRelation('ticket', $ticketModel);
                                $allSaleTickets->push($fakeSaleTicket);
                            }
                        }
                    }
                    $promoCode->setRelation('event', $event);
                    $discountAmount = $promoCode->calculateDiscount($allSaleTickets);
                } else {
                    $promoCode->setRelation('event', $event);
                    $discountAmount = $promoCode->calculateDiscount($sale->saleTickets);
                }
                if ($discountAmount > 0) {
                    $promoCodeId = $promoCode->id;
                    $discountTotal = (float) $discountAmount;
                    $promoCode->increment('times_used');
                }
            }
        }

        return [$promoCodeId, $discountTotal];
    }

    private static function donation(array $leg, Event $event, ?GiftCard $giftCard, $subtotalAfterVolume, $discountTotal): float
    {
        // The buyer's donation (validated in LegGate::check()): after the volume and promo discounts,
        // which never touch it, and before the gift card, which may pay it like anything else.
        $donation = (float) ($leg['donation'] ?? 0);

        // LegGate::check() waived the gateway's minimum for a donation beside a priced ticket, from
        // list prices. A promo code can still bring the tickets to nothing, and then the
        // donation alone is the charge: it must reach the minimum, or the gateway refuses the
        // order after the seats are held. A gift card that pays the whole of it leaves nothing
        // to charge, which is fine; one that pays only part cannot help, since the draw below
        // can only leave the minimum or nothing, and an order under the minimum has neither.
        if ($donation > 0) {
            $ticketsNet = max(0, $subtotalAfterVolume - $discountTotal);
            $minCharge = (float) (payment_gateways()->get($event->payment_method)
                ?->amountLimits($event->ticket_currency_code ?: 'USD')[0] ?? 0);
            $coveredByCard = $giftCard && (float) $giftCard->remaining_amount >= $ticketsNet + $donation;
            if ($ticketsNet + $donation < $minCharge && ! $coveredByCard) {
                throw CheckOutRefusal::because(CheckOutRefused::DONATION_OUT_OF_RANGE, [
                    'min' => $minCharge - $ticketsNet, 'max' => (new EventSelling($event))->donationLimits()[1],
                    'currency' => $event->ticket_currency_code,
                ]);
            }
        }

        return $donation;
    }

    private static function drawGiftCard(?GiftCard $giftCard, Event $event, $subtotalAfterVolume, $discountTotal, float $donation): array
    {
        $giftCardId = null;
        $giftCardApplied = 0.0;
        if ($giftCard) {
            // Re-read through the locked instance: earlier legs of this order have already
            // decremented it in memory and in the row.
            $orderTotal = max(0, $subtotalAfterVolume - $discountTotal) + $donation;
            $giftCardApplied = min((float) $giftCard->remaining_amount, $orderTotal);

            // A gateway with a floor (Stripe refuses under ~50 smallest units) must be left
            // either nothing to charge or at least its minimum; the sliver stays on the card.
            // Asked of the driver rather than hardcoded, so the mirror of this in the guest form
            // and this authority cannot drift apart.
            $minCharge = payment_gateways()->get($event->payment_method)
                ?->amountLimits($event->ticket_currency_code ?: 'USD')[0] ?? 0;

            if ($minCharge > 0) {
                $remainder = $orderTotal - $giftCardApplied;
                if ($remainder > 0 && $remainder < $minCharge) {
                    $giftCardApplied = max(0, $orderTotal - $minCharge);
                }
            }

            if ($giftCardApplied > 0) {
                $giftCard->decrement('remaining_amount', $giftCardApplied);
                $giftCardId = $giftCard->id;
            }
        }

        return [$giftCardId, $giftCardApplied];
    }

    private static function allocateSeats(Sale $sale, array $ticketAssignments, array $seatPrices, $seatsSubtotal, $volumeTotal, $discountTotal, $addonTotal, float $donation, $giftCardApplied, $giftCardId, $promoCodeId): array
    {
        $seatCount = count($ticketAssignments);
        $seatVolumeShares = array_fill(0, $seatCount, 0.0);
        $seatPromoShares = array_fill(0, $seatCount, 0.0);

        if ($seatsSubtotal > 0 && $seatCount > 0) {
            $volumeAccum = 0.0;
            $promoAccum = 0.0;
            for ($i = 0; $i < $seatCount - 1; $i++) {
                $share = $seatPrices[$i] / $seatsSubtotal;
                $seatVolumeShares[$i] = round((float) $volumeTotal * $share, 2);
                $seatPromoShares[$i] = round($discountTotal * $share, 2);
                $volumeAccum += $seatVolumeShares[$i];
                $promoAccum += $seatPromoShares[$i];
            }
            // Last seat absorbs rounding residual so group totals reconcile exactly
            $seatVolumeShares[$seatCount - 1] = round((float) $volumeTotal - $volumeAccum, 2);
            $seatPromoShares[$seatCount - 1] = round($discountTotal - $promoAccum, 2);
        }

        // Gift card allocation: greedy waterfall over per-seat nets (primary first).
        // Proportional shares could push a seat negative when a ticket-restricted
        // promo skews the nets; greedy sums exactly with no rounding residue.
        // The primary holds seat[0], every add-on and the donation.
        $primaryNet = $seatPrices[0] - $seatVolumeShares[0] - $seatPromoShares[0] + $addonTotal + $donation;
        $seatGiftShares = array_fill(0, $seatCount, 0.0);
        if ($giftCardApplied > 0) {
            $remainingGift = $giftCardApplied;
            $seatGiftShares[0] = round(min(max(0, $primaryNet), $remainingGift), 3);
            $remainingGift = round($remainingGift - $seatGiftShares[0], 3);
            for ($i = 1; $i < $seatCount && $remainingGift > 0; $i++) {
                $net = max(0, $seatPrices[$i] - $seatVolumeShares[$i] - $seatPromoShares[$i]);
                $seatGiftShares[$i] = round(min($net, $remainingGift), 3);
                $remainingGift = round($remainingGift - $seatGiftShares[$i], 3);
            }
        }

        // Primary holds seat[0] + all add-ons
        $sale->payment_amount = max(0, $primaryNet - $seatGiftShares[0]);
        $sale->volume_discount_amount = $seatVolumeShares[0] > 0 ? $seatVolumeShares[0] : null;
        $sale->discount_amount = $seatPromoShares[0] > 0 ? $seatPromoShares[0] : null;
        if ($promoCodeId) {
            $sale->promo_code_id = $promoCodeId;
        }
        if ($giftCardId && $seatGiftShares[0] > 0) {
            $sale->gift_card_id = $giftCardId;
            $sale->gift_card_amount = $seatGiftShares[0];
        }

        return [$seatVolumeShares, $seatPromoShares, $seatGiftShares];
    }

    private static function guestSales(Sale $sale, array $leg, Event $event, Collection $tickets, string $subdomain, $guests, array $ticketAssignments, array $seatPrices, array $seatVolumeShares, array $seatPromoShares, array $seatGiftShares, $promoCodeId, $giftCardId): void
    {
        for ($g = 1; $g < count($guests); $g++) {
            $guestData = $guests[$g];
            $guestSale = new Sale;
            $guestSale->name = strip_tags(trim($guestData['name'] ?? ''));
            $guestSale->email = strip_tags(trim($guestData['email'] ?? ''));
            $guestSale->phone = ! empty($guestData['phone']) ? strip_tags(trim($guestData['phone'])) : null;
            $guestSale->event_date = $sale->event_date;
            $guestSale->subdomain = $subdomain;
            $guestSale->event_id = $event->id;
            $guestSale->user_id = null;
            $guestSale->secret = strtolower(Str::random(32));
            $guestSale->payment_method = $sale->payment_method;
            $guestSale->payment_amount = max(0, $seatPrices[$g] - $seatVolumeShares[$g] - $seatPromoShares[$g] - $seatGiftShares[$g]);
            $guestSale->status = $sale->status ?? 'unpaid';
            $guestSale->group_id = $sale->id;
            $guestSale->promoter_link_id = $sale->promoter_link_id;
            $guestSale->language_code = $sale->language_code;
            if ($promoCodeId) {
                $guestSale->promo_code_id = $promoCodeId;
            }
            if ($seatPromoShares[$g] > 0) {
                $guestSale->discount_amount = $seatPromoShares[$g];
            }
            if ($seatVolumeShares[$g] > 0) {
                $guestSale->volume_discount_amount = $seatVolumeShares[$g];
            }
            if ($giftCardId && $seatGiftShares[$g] > 0) {
                $guestSale->gift_card_id = $giftCardId;
                $guestSale->gift_card_amount = $seatGiftShares[$g];
            }

            // Copy event-level custom values from primary sale
            for ($cv = 1; $cv <= 10; $cv++) {
                $guestSale->{"custom_value{$cv}"} = $sale->{"custom_value{$cv}"};
            }

            $guestSale->save();

            // Assign ticket to guest
            if (isset($ticketAssignments[$g])) {
                $guestSaleTicketData = [
                    'ticket_id' => $ticketAssignments[$g],
                    'quantity' => 1,
                    'seats' => json_encode([1 => null]),
                ];

                // Store per-guest ticket custom fields
                if ($event->individual_ticket_fields) {
                    $guestTicketCustomValues = $leg['guest_ticket_custom_values'];
                    $guestTicketModel = $tickets->get($ticketAssignments[$g]);
                    $guestTicketCustomFields = $guestTicketModel->custom_fields ?? [];
                    $guestTicketFallbackIndex = 1;
                    foreach ($guestTicketCustomFields as $fieldKey => $fieldConfig) {
                        $index = $fieldConfig['index'] ?? $guestTicketFallbackIndex;
                        $guestTicketFallbackIndex++;
                        if ($index >= 1 && $index <= 10) {
                            $value = $guestTicketCustomValues[$g][$fieldKey] ?? null;
                            if (is_array($value)) {
                                $value = implode(', ', array_map('trim', $value));
                            }
                            if ($value !== null) {
                                $value = trim(strip_tags($value));
                            }
                            $guestSaleTicketData["custom_value{$index}"] = $value;
                        }
                    }
                }

                $guestSale->saleTickets()->create($guestSaleTicketData);
            }
        }
    }
}
