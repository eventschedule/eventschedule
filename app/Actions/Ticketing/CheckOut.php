<?php

namespace App\Actions\Ticketing;

use App\Exceptions\BusinessException;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Services\AuditService;
use App\Services\SaleSettlementService;
use App\Services\SeatHoldService;
use App\Services\SeatingMapService;
use App\Services\Ticketing\AudienceOptIn;
use App\Services\Ticketing\Checkout\LegStock;
use App\Services\Ticketing\Checkout\PriceLeg;
use App\Services\WebhookService;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Open an order for legs LegGate has passed: one sale per event, each checked against its stock,
 * priced and given its seats inside one transaction, then the audit row and the sale.created
 * webhooks, and an order with nothing to collect settled on the spot. Anything still to pay is the
 * door's to hand to a gateway. Built out of TicketCheckoutController::checkout() and
 * OpenLegSale (docs/REFACTOR_PLAN.md, Stage 4).
 */
final class CheckOut
{
    public function handle(CheckOutInput $input): CheckOutOutcome|CheckOutRefused
    {
        // Order-level fields below read from the first leg's event, which LegGate has proven
        // shares its owner, currency and payment method with every other leg.
        $event = $input->legs[0]['event'];

        // In payment link mode, quantities are selected on the Invoice Ninja purchase page
        $isPaymentLink = $event->payment_method === 'invoiceninja'
            && $event->user->invoiceninja_mode === 'payment_link';

        // Allocated seating cannot work in payment-link mode: the quantities are chosen on the
        // Invoice Ninja page, so there is nothing to size a seat claim against until the webhook
        // fires - and the webhook creates the SaleTickets long after the buyer's holds would have
        // lapsed. Refused here rather than only at save time because invoiceninja_mode is a
        // per-user setting that can change after the event was configured.
        if ($isPaymentLink) {
            foreach ($input->legs as $leg) {
                if ($leg['event']->hasAllocatedSeating()) {
                    return new CheckOutRefused(CheckOutRefused::SEATING_PAYMENT_LINK_UNSUPPORTED);
                }
            }
        }

        // Use database transaction with row locking to prevent race conditions
        // that could lead to overselling tickets
        try {
            $sale = DB::transaction(fn () => $this->openOrder($input, $isPaymentLink));
        } catch (QueryException $e) {
            report($e);

            return new CheckOutRefused(CheckOutRefused::ERROR);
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
        // events were bought at all.
        foreach ($sale->orderLegs() as $leg) {
            WebhookService::dispatch('sale.created', $leg);
            foreach ($leg->guestSales()->get() as $gs) {
                WebhookService::dispatch('sale.created', $gs);
            }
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
     * together, and the audience opt-in. Returns the order primary.
     */
    private function openOrder(CheckOutInput $input, bool $isPaymentLink): Sale
    {
        $legs = $input->legs;
        $sales = [];

        // Locked once for the whole order, then drawn down leg by leg. See the method.
        $giftCard = PriceLeg::resolveOrderGiftCard($input->giftCardCode, $legs);

        foreach ($legs as $leg) {
            LegStock::assertLegTicketsAvailable($leg, $leg['event'], $isPaymentLink);

            $legSale = $this->newSaleForLeg($input, $leg, $leg['event']);
            $legSale->save();

            PriceLeg::priceSaleLeg($legSale, $leg, $leg['event'], $input->subdomain, $isPaymentLink, $giftCard);

            $legSale->save();

            // Stage two of the seat claim, inside this transaction and before any payment
            // page: the buyer's held seats become sold and are bound to their sale rows.
            $this->claimSeatsForLeg($input->seatHoldToken, $legSale, $leg['event']);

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

        // Every distinct schedule in the basket, which is what the cart's own label
        // promises ("these schedules"). Deduped inside; a single-event checkout is
        // unchanged.
        AudienceOptIn::captureAudienceOptIn($input->audienceOptIn, array_column($legs, 'event'), $sales[0]->email, $sales[0]->name, $input->subdomain);

        return $sales[0];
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
        $utmParams = $input->utm;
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
        $sale->promoter_link_id = $input->promoterLinkIds[$event->id] ?? null;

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
                throw new BusinessException(__('messages.seating_seats_no_longer_held'));
            }
        }
    }
}
