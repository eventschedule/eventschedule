<?php

namespace App\Actions\Ticketing;

use App\Exceptions\BusinessException;
use App\Models\AnalyticsEventsDaily;
use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Services\Admin\AuditService;
use App\Services\Outbound\WebhookService;
use App\Services\Seating\SeatHoldService;
use App\Services\Seating\SeatingMapService;
use App\Services\Ticketing\AudienceOptIn;
use App\Services\Ticketing\Checkout\LegsNow;
use App\Services\Ticketing\Checkout\LegStock;
use App\Services\Ticketing\Checkout\PriceLeg;
use App\Services\Ticketing\CheckOutRefusal;
use App\Services\Ticketing\CheckOutRefused;
use App\Services\Ticketing\SaleIdentity;
use App\Services\Ticketing\SaleSettlementService;
use App\Support\LostTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Open an order for legs LegGate has passed: one sale per event, each asked again of its event as it
 * is once the tickets are locked (LegsNow), checked against its stock, priced and given its seats
 * inside one transaction, then the audit row and the sale.created webhooks, and an order with
 * nothing to collect settled on the spot. Anything still to pay is the door's to hand to a gateway. Built out of TicketCheckoutController::checkout() and
 * OpenLegSale (docs/REFACTOR_PLAN.md, Stage 4); the API's POST /api/sales came onto it in S2.10,
 * recorded rather than collected and seated on the best seats left (CheckOutInput).
 */
final class CheckOut
{
    public function handle(CheckOutInput $input): CheckOutOutcome|CheckOutRefused
    {
        // Use database transaction with row locking to prevent race conditions
        // that could lead to overselling tickets
        try {
            [$sale, $event, $isPaymentLink] = DB::transaction(fn () => $this->openOrder($input), LostTransaction::TRIES);
        } catch (QueryException $e) {
            report($e);

            return new CheckOutRefused(CheckOutRefused::ERROR);
        } catch (CheckOutRefusal $e) {
            return $e->refusal;
        } catch (BusinessException $e) {
            return new CheckOutRefused(CheckOutRefused::RULE, message: $e->getMessage());
        } catch (\Exception $e) {
            report($e);

            return new CheckOutRefused(CheckOutRefused::ERROR);
        }

        // The free-order check below must consider the whole group: a gift card can zero out the
        // primary seat while guest seats still owe, and marking the primary paid would cascade
        // paid status to the unpaid guests.
        // Across a multi-event order this has to be the order total for the same reason: a gift
        // card can zero out one leg while another still owes, and taking the free path would mark
        // the order primary paid and cascade that to legs nobody has paid for.
        $total = $sale->isOrderPrimary() ? $sale->orderTotalPayment() : $sale->legTotalPayment();

        AuditService::log(AuditService::SALE_CHECKOUT, $sale->user_id, 'Sale', $sale->id, null, null, 'event_id:'.$event->id);

        // Dispatch sale.created webhook (outside transaction). One delivery per row, across every
        // leg of the order - a subscriber told only about the anchoring leg never learns the other
        // events were bought at all. One that fails keeps nobody from their tickets: a free order is
        // settled below, and only that sends them.
        rescue(function () use ($sale) {
            foreach ($sale->orderLegs() as $leg) {
                WebhookService::dispatch('sale.created', $leg);
                foreach ($leg->guestSales()->get() as $gs) {
                    WebhookService::dispatch('sale.created', $gs);
                }
            }
        });

        if ($input->recordOnly) {
            // Marked paid inside the order when there was nothing to pay (recordFreeLeg()), so the
            // sale.created above already said so.
            $settled = $sale->status === 'paid';
            if ($settled) {
                WebhookService::dispatch('sale.paid', $sale);
            }

            return new CheckOutOutcome($sale, $event, $total, false, $settled);
        }

        $settled = $total == 0 && ! $isPaymentLink;

        if ($settled) {
            // Nothing to collect, so this settles immediately. No reference (there is no gateway to
            // get one from) and no amount to reconcile against.
            //
            // The revenue booked is still zero, exactly as the hand-written version's literal 0 was:
            // every payment_amount write is max(0, ...), so a zero order total forces every leg in the
            // order to zero, and legTotalPayment() therefore returns 0 for all of them. What this does
            // add is an audit row and, on a boosted event, a zero-value conversion - both of which a
            // free registration should have been recording all along.
            app(SaleSettlementService::class)->settle($sale, null, null, 'free');
        }

        return new CheckOutOutcome($sale, $event, $total, $isPaymentLink, $settled);
    }

    /**
     * The order's rows, inside the transaction: one sale per leg, the order id that ties several
     * together, and the audience opt-in. Everything is decided on the legs' events as they are once
     * their tickets are locked (LegsNow), not on the ones the door read. Returns the order primary,
     * the event the order-level fields come from, and whether it is paid on an Invoice Ninja page.
     *
     * @return array{0: Sale, 1: Event, 2: bool}
     */
    private function openOrder(CheckOutInput $input): array
    {
        $legs = LegsNow::underLock($input->legs, $input->isCart, $input->recordOnly);
        $sales = [];

        // Order-level fields below read from the first leg's event, which LegGate has proven
        // shares its owner, currency and payment method with every other leg.
        $event = $legs[0]['event'];
        $isPaymentLink = $this->isPaymentLink($input, $legs);

        // Locked once for the whole order, then drawn down leg by leg. See the method. After the
        // tickets, as a cancelled order takes them when it gives the card its money back.
        $giftCard = PriceLeg::resolveOrderGiftCard($input->giftCardCode, $legs);

        foreach ($legs as $leg) {
            LegStock::assertLegTicketsAvailable($leg, $leg['event'], $isPaymentLink);

            $legSale = $this->newSaleForLeg($input, $leg, $leg['event']);
            $legSale->save();

            PriceLeg::priceSaleLeg($legSale, $leg, $leg['event'], $input->subdomain, $isPaymentLink, $giftCard);

            $legSale->save();

            if ($input->bestAvailableSeats) {
                // No seat picker on this door, so the best seats left. Its lines' seats were
                // written by row, so the loaded lines are dropped and read again when next asked.
                app(SeatHoldService::class)->assignBestAvailableForSale($leg['event'], $legSale);
                $legSale->unsetRelation('saleTickets');
            } else {
                // Stage two of the seat claim, inside this transaction and before any payment
                // page: the buyer's held seats become sold and are bound to their sale rows.
                $this->claimSeatsForLeg($input->seatHoldToken, $legSale, $leg['event']);
            }

            if ($input->recordOnly) {
                $this->recordFreeLeg($legSale, $leg['event']);
            }

            $sales[] = $legSale;
        }

        // A single-event checkout stays exactly as it was: no order_id, nothing to group.
        if (count($sales) > 1) {
            $legIds = array_map(fn ($legSale) => $legSale->id, $sales);
            $primaryId = $sales[0]->id;

            // Guest rows carry order_id too - priceSaleLeg() nested them under their leg
            // via group_id, and the cascades need one flat set.
            Sale::where(function ($query) use ($legIds) {
                $query->whereIn('id', $legIds)->orWhereIn('group_id', $legIds);
            })->update(['order_id' => $primaryId]);

            $sales[0]->order_id = $primaryId;
        }

        if (! $input->recordOnly && ! $isPaymentLink) {
            $this->assertCanBePaid($sales[0], $event);
        }

        // Every distinct schedule in the basket, which is what the cart's own label
        // promises ("these schedules"). Deduped inside; a single-event checkout is
        // unchanged.
        AudienceOptIn::captureAudienceOptIn($input->audienceOptIn, array_column($legs, 'event'), $sales[0]->email, $sales[0]->name, $input->subdomain);

        return [$sales[0], $event, $isPaymentLink];
    }

    /**
     * In payment link mode, quantities are selected on the Invoice Ninja purchase page. A sale
     * that is only recorded is never collected, so it has no purchase page to go to.
     *
     * Allocated seating cannot work there: the quantities are chosen on the Invoice Ninja page, so
     * there is nothing to size a seat claim against until the webhook fires - and the webhook
     * creates the SaleTickets long after the buyer's holds would have lapsed. Refused here rather
     * than only at save time because invoiceninja_mode is a per-user setting that can change after
     * the event was configured.
     */
    private function isPaymentLink(CheckOutInput $input, array $legs): bool
    {
        $event = $legs[0]['event'];

        if ($input->recordOnly || $event->payment_method !== 'invoiceninja' || $event->user->invoiceninja_mode !== 'payment_link') {
            return false;
        }

        foreach ($legs as $leg) {
            if ($leg['event']->hasAllocatedSeating()) {
                throw CheckOutRefusal::because(CheckOutRefused::SEATING_PAYMENT_LINK_UNSUPPORTED);
            }
        }

        return true;
    }

    /**
     * An order that owes something needs somewhere to pay it. The owner can take that away while an
     * event still names it; thrown here, the order rolls back whole: no seats, promo use or gift
     * card money taken, and no sale.created announced for it. Asked after pricing, because an order
     * that comes to nothing needs no gateway.
     */
    private function assertCanBePaid(Sale $sale, Event $event): void
    {
        if (payment_gateways()->get($event->payment_method)?->canSendToPay($event->user) !== false) {
            return;
        }

        if (($sale->isOrderPrimary() ? $sale->orderTotalPayment() : $sale->legTotalPayment()) > 0) {
            throw CheckOutRefusal::because(CheckOutRefused::TICKETS_NOT_AVAILABLE);
        }
    }

    /**
     * The identity half of a sale row for one event: buyer details, attribution and the
     * event-level custom field answers. Unsaved; the caller saves it, then prices it.
     */
    private function newSaleForLeg(CheckOutInput $input, array $leg, Event $event): Sale
    {
        $sale = new Sale;
        $sale->language_code = $input->language;
        $sale->name = $input->name;
        $sale->email = $input->email;
        $sale->phone = $input->phone ? strip_tags(trim($input->phone)) : null;
        $sale->event_date = $leg['event_date'];
        $sale->subdomain = $input->subdomain;
        $sale->event_id = $event->id;
        $sale->user_id = $input->user ? $input->user->id : null;
        $sale->secret = strtolower(Str::random(32));
        $sale->payment_method = $event->payment_method;

        // Whether Meta may hear about this purchase (MetaAdsService::sendSaleConversion): the
        // buyer's marketing consent at checkout, the same choice that gates the browser Pixel.
        $sale->ad_consent = $input->adConsent;

        // Capture UTM attribution
        SaleIdentity::attribute($sale, $input->utm);

        // The promoter whose link brought the buyer, for the event's own schedule only.
        $sale->promoter_link_id = $input->promoterLinkIds[$event->id] ?? null;

        if (! $sale->event_date) {
            $sale->event_date = $event->saleEventDateFromStartsAt();
        }

        // Said outright rather than left to the column's default (also unpaid), because the sale
        // in hand is what sale.created reports and what the API answers with: left to the default,
        // every web checkout announced its sale with `status: null`.
        $sale->status = 'unpaid';

        if ($input->origin !== null) {
            // Placed by the owner's API key, not by the buyer: not an opt-in (AudienceMailGuard),
            // even once it is marked paid.
            $sale->origin = $input->origin;
        }

        // Store event-level custom field values using stable indices
        SaleIdentity::answers($sale, $event, $leg['event_custom_values']);

        return $sale;
    }

    /**
     * A recorded sale with nothing to pay is paid: marked so where it is written, and counted as a
     * sale (and a promo sale) of nothing, which is what the API's sale door has always done.
     */
    private function recordFreeLeg(Sale $sale, Event $event): void
    {
        if ($sale->payment_amount != 0) {
            return;
        }

        $sale->status = 'paid';
        $sale->save();

        AnalyticsEventsDaily::incrementSale($event->id, 0);
        if ($sale->discount_amount > 0) {
            AnalyticsEventsDaily::incrementPromoSale($event->id, $sale->discount_amount);
        }
    }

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
    private function claimSeatsForLeg(?string $holdToken, Sale $sale, Event $event): void
    {
        if (! $event->hasAllocatedSeating()) {
            return;
        }

        $holds = app(SeatHoldService::class);
        $map = app(SeatingMapService::class)->mapFor($event, $sale->event_date);

        $counts = $map ? $holds->claimForSale($map, (string) $holdToken, $sale) : [];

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
                throw CheckOutRefusal::because(CheckOutRefused::SEATS_NO_LONGER_HELD);
            }
        }
    }
}
