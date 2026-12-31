<?php

namespace App\Services\Payments\Gateways;

use App\Exceptions\InvoiceNinjaException;
use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\User;
use App\Queries\Events\EventStock;
use App\Services\Admin\AuditService;
use App\Services\Payments\CheckoutContext;
use App\Services\Payments\InvoiceNinja;
use App\Services\Payments\NextPage;
use App\Services\Payments\PaymentGatewayDriver;
use App\Services\Ticketing\EventTickets;
use App\Support\LostTransaction;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;

/**
 * Invoice Ninja, in either of its two modes.
 *
 * `invoice` raises an invoice per checkout and sends the buyer to its payment page. `payment_link`
 * hands the whole quantity selection to an Invoice Ninja subscription page and learns what was bought
 * from the post-purchase webhook. Both are per event, which is why this rail cannot be carted.
 */
class InvoiceNinjaGateway extends PaymentGatewayDriver
{
    public function key(): string
    {
        return 'invoiceninja';
    }

    /**
     * Not for appointments: in payment-link mode the driver creates a product and a subscription
     * per event, and every booking is its own event, so each booking would leave a subscription in
     * the owner's Invoice Ninja account.
     */
    public function supportsAppointments(): bool
    {
        return false;
    }

    public function label(?User $owner): string
    {
        if ($owner?->invoiceninja_company_name) {
            return 'Invoice Ninja - '.$owner->invoiceninja_company_name;
        }

        return 'Invoice Ninja';
    }

    public function isConfiguredFor(?User $owner): bool
    {
        return (bool) $owner?->invoiceninja_api_key;
    }

    public function referenceUrl(Sale $sale): ?string
    {
        $reference = $sale->transaction_reference;

        if (! $reference) {
            return null;
        }

        // A payment-link sale stores 'sub:<subscription id>' rather than an invoice id, so there is
        // no invoice page to link to. Falls back to showing the raw reference.
        if (str_starts_with($reference, 'sub:')) {
            return null;
        }

        // Deliberately the hosted Invoice Ninja app rather than the owner's own
        // invoiceninja_api_url: this preserves the behaviour the sales table has always had. Owners
        // running their own instance get an unhelpful link here, which is worth revisiting, but not
        // as a silent side effect of this refactor.
        return 'https://app.invoicing.co/#/invoices/'.$reference.'/edit';
    }

    /**
     * Custom UI: connecting is not a credentials form here.
     */
    public function settingsView(): ?string
    {
        return 'profile.partials.payments.invoiceninja';
    }

    /**
     * Invoice Ninja checkout, in whichever mode the owner configured. Moved here from
     * TicketCheckoutController unchanged.
     */
    public function startCheckout(CheckoutContext $context): NextPage
    {
        return $this->invoiceninjaCheckout($context->subdomain, $context->sale, $context->event, $context->isEmbed, $context->visitor);
    }

    private function invoiceninjaCheckout($subdomain, $sale, $event, $isEmbed = false, ?User $visitor = null): NextPage
    {
        $user = $event->user;

        if ($user->invoiceninja_mode === 'payment_link') {
            return $this->invoiceninjaPaymentLinkCheckout($subdomain, $sale, $event, $isEmbed, $visitor);
        }

        return $this->invoiceninjaInvoiceCheckout($subdomain, $sale, $event, $isEmbed, $visitor);
    }

    private function invoiceninjaInvoiceCheckout($subdomain, $sale, $event, $isEmbed = false, ?User $visitor = null): NextPage
    {
        $placed = false;
        $invoiceAskedFor = false;

        try {
            $user = $event->user;
            $invoiceNinja = new InvoiceNinja($user->invoiceninja_api_key, $user->invoiceninja_api_url);
            $company = null;

            $foundClient = false;
            $clientMachesEmail = false;
            $requirePassword = false;
            $sendEmail = false;

            $client = $invoiceNinja->findClient($sale->email, $event->ticket_currency_code);

            if ($client) {
                $foundClient = true;
                if ($visitor && $visitor->email_verified_at) {
                    foreach ($client['contacts'] as $contact) {
                        if ($contact['email'] == $visitor->email) {
                            $clientMachesEmail = true;
                        }
                    }
                }
                if (! $clientMachesEmail) {
                    $company = $invoiceNinja->getCompany();
                    $requirePassword = $company['settings']['enable_client_portal_password'];
                }
            } else {
                $client = $invoiceNinja->createClient($sale->name, $sale->email, $event->ticket_currency_code);
            }

            if ($foundClient && ! $clientMachesEmail && ! $requirePassword) {
                $sendEmail = true;
            }

            // For grouped sales, aggregate SaleTickets across all sales in the group
            if ($sale->group_id && $sale->isPrimarySale()) {
                $allGroupSales = Sale::where('group_id', $sale->group_id)->with('saleTickets.ticket')->get();
                $aggregatedTickets = [];
                foreach ($allGroupSales as $gs) {
                    foreach ($gs->saleTickets as $st) {
                        $tid = $st->ticket_id;
                        if (isset($aggregatedTickets[$tid])) {
                            $aggregatedTickets[$tid]['quantity'] += $st->quantity;
                        } else {
                            $aggregatedTickets[$tid] = [
                                'ticket_id' => $tid,
                                'quantity' => $st->quantity,
                                'ticket' => $st->ticket,
                            ];
                        }
                    }
                }
                $invoiceSaleTickets = collect($aggregatedTickets)->map(function ($item) {
                    $st = new SaleTicket(['ticket_id' => $item['ticket_id'], 'quantity' => $item['quantity']]);
                    $st->setRelation('ticket', $item['ticket']);

                    return $st;
                });
            } else {
                $invoiceSaleTickets = $sale->saleTickets;
            }

            $lineItems = [];
            foreach ($invoiceSaleTickets as $saleTicket) {
                $lineItems[] = [
                    'product_key' => $saleTicket->ticket->type ?: ($saleTicket->ticket->is_addon ? __('messages.add_on') : __('messages.tickets')),
                    'notes' => $saleTicket->ticket->description ?: ($saleTicket->ticket->type ?: ($saleTicket->ticket->is_addon ? __('messages.add_on') : __('messages.tickets'))),
                    'quantity' => $saleTicket->quantity,
                    'cost' => $saleTicket->ticket->price,
                ];
            }

            // For grouped primaries, sum discounts across the whole group; otherwise use this sale's own values
            $isGroupedPrimary = $sale->group_id && $sale->isPrimarySale();
            $volumeDiscount = $isGroupedPrimary
                ? (float) Sale::where('group_id', $sale->group_id)->sum('volume_discount_amount')
                : (float) ($sale->volume_discount_amount ?? 0);
            if ($volumeDiscount > 0) {
                $lineItems[] = [
                    'product_key' => __('messages.volume_discount'),
                    'notes' => __('messages.volume_discount'),
                    'quantity' => 1,
                    'cost' => -$volumeDiscount,
                ];
            }

            $promoDiscount = $sale->legTotalDiscount();
            if ($promoDiscount > 0 && $sale->promoCode) {
                $lineItems[] = [
                    'product_key' => __('messages.discount'),
                    'notes' => $sale->promoCode->code,
                    'quantity' => 1,
                    'cost' => -$promoDiscount,
                ];
            }

            $giftTotal = $sale->legTotalGiftCard();
            if ($giftTotal > 0) {
                // The primary can carry no share while a guest does; resolve the card from any group row
                $giftCardRef = $sale->giftCard
                    ?: ($isGroupedPrimary ? Sale::where('group_id', $sale->group_id)->whereNotNull('gift_card_id')->first()?->giftCard : null);
                $lineItems[] = [
                    'product_key' => __('messages.gift_card'),
                    'notes' => $giftCardRef?->formattedCode() ?: __('messages.gift_card'),
                    'quantity' => 1,
                    'cost' => -$giftTotal,
                ];
            }

            $qrCodeUrl = route('ticket.qr_code', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]);
            $invoiceAskedFor = true;
            $invoice = $invoiceNinja->createInvoice($client['id'], $lineItems, $qrCodeUrl, $sendEmail);

            $sale->transaction_reference = $invoice['id'];
            // Preserve per-seat payment_amount on grouped primaries; only overwrite for ungrouped sales
            if (! $isGroupedPrimary) {
                $sale->payment_amount = $invoice['amount'];
            }
            $sale->save();

            // An invoice has been issued: the order is placed, whichever page the buyer sees next.
            // This rail leaves by its own redirects, so it says so itself.
            $placed = true;

            if ($sendEmail) {
                $url = route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]);
                if ($isEmbed) {
                    $url .= '?embed=true';
                }

                return NextPage::at($url)->withOrderPlaced($sale);
            } else {
                return NextPage::at($invoice['invitations'][0]['link'])->withOrderPlaced($sale);
            }
        } catch (\Exception $e) {
            return $this->invoiceFailed($e, $sale, $event, $invoiceAskedFor, $placed);
        }
    }

    /**
     * The buyer goes back to the form, told. An invoice is payable the moment it exists, mailed to them
     * or open in their client portal, and a payment that finds its seats given back buys nothing. So
     * the seats are given back only when it is certain there is no invoice; otherwise the sale keeps
     * them, and is found again by what the invoice says when it is paid (saleOfUnheardInvoice()).
     */
    private function invoiceFailed(\Exception $e, Sale $sale, Event $event, bool $askedFor, bool $placed): NextPage
    {
        $mayExist = $askedFor && ! ($e instanceof InvoiceNinjaException && $e->nothingWasMade());

        \Log::error('Invoice Ninja invoice checkout failed', [
            'sale_id' => $sale->id,
            'event_id' => $event->id,
            'error' => $e->getMessage(),
            'invoice_may_exist' => $mayExist,
        ]);

        if (! $mayExist) {
            return $this->refuseCheckout($sale, 'invoiceninja_invoice_failed', __('messages.error'));
        }

        $refused = NextPage::refused(__('messages.error'));

        return $placed ? $refused->withOrderPlaced($sale) : $refused;
    }

    /**
     * The sale a paid invoice was made for, when we never heard that the invoice was made (the answer
     * was cut off or timed out, invoiceFailed()) and so hold no reference to find it by.
     *
     * Each invoice carries the address of its own ticket's QR code in its public notes, put there by
     * invoiceninjaInvoiceCheckout(), and Invoice Ninja sends the invoice along with the payment. The
     * address holds the sale's secret, so nothing is guessed from a name or an amount. Only a sale of
     * this owner that has no invoice yet: a copy of an invoice carries the same notes.
     *
     * @param  array  $payload  the webhook's body, already shown to be this owner's Invoice Ninja's
     */
    public function saleOfUnheardInvoice(array $payload, string $invoiceId, User $owner): ?Sale
    {
        $notes = InvoiceNinja::invoiceIn($payload, $invoiceId)['public_notes'] ?? null;

        if (! is_string($notes) || ! preg_match('#/ticket/qr_code/([\w=-]+)/([A-Za-z0-9]+)#', $notes, $found)) {
            return null;
        }

        return Sale::where('payment_method', $this->key())
            ->whereNull('transaction_reference')
            ->where('event_id', UrlUtils::decodeId($found[1]))
            ->where('secret', $found[2])
            ->whereHas('event', fn ($query) => $query->where('user_id', $owner->id))
            ->first();
    }

    private function invoiceninjaPaymentLinkCheckout($subdomain, $sale, $event, $isEmbed = false, ?User $visitor = null): NextPage
    {
        try {
            $user = $event->user;
            $invoiceNinja = new InvoiceNinja($user->invoiceninja_api_key, $user->invoiceninja_api_url);

            // Lazy-create the shared subscription for this event
            if (! $event->invoiceninja_subscription_id) {
                // Create an IN product for each ticket on the event
                foreach ($event->tickets as $ticket) {
                    if (! $ticket->invoiceninja_product_id) {
                        $productKey = $ticket->type ?: __('messages.tickets');
                        $product = $invoiceNinja->createProduct(
                            $productKey,
                            $ticket->description ?: $productKey,
                            $ticket->price
                        );
                        $ticket->invoiceninja_product_id = $product['id'];
                        $ticket->save();
                    }
                }

                // Create IN products for add-ons
                foreach ($event->addons as $addon) {
                    if (! $addon->invoiceninja_product_id) {
                        $productKey = $addon->type ?: __('messages.add_on');
                        $product = $invoiceNinja->createProduct(
                            $productKey,
                            $addon->description ?: $productKey,
                            $addon->price
                        );
                        $addon->invoiceninja_product_id = $product['id'];
                        $addon->save();
                    }
                }

                $optionalProductIds = $event->tickets->pluck('invoiceninja_product_id')
                    ->merge($event->addons->pluck('invoiceninja_product_id'))
                    ->filter()->values()->toArray();

                $encodedEventId = UrlUtils::encodeId($event->id);
                $subscriptionName = 'ES-'.($event->name ?: $encodedEventId).'-'.time();

                $webhookConfig = [
                    'post_purchase_url' => route('invoiceninja.event_purchase_webhook', ['event' => $encodedEventId]),
                    'post_purchase_rest_method' => 'post',
                    'post_purchase_headers' => ['X-Webhook-Secret' => $user->invoiceninja_webhook_secret],
                ];

                $promoCode = $event->promoCodes()->where('is_active', true)->first();

                $subscription = $invoiceNinja->createSubscription(
                    $subscriptionName,
                    $optionalProductIds,
                    $webhookConfig,
                    'auth.login-or-register,cart',
                    $promoCode?->code,
                    $promoCode ? (float) $promoCode->value : 0,
                    $promoCode ? ($promoCode->type !== 'percentage') : true
                );

                $event->invoiceninja_subscription_id = $subscription['id'];
                $event->invoiceninja_subscription_url = $subscription['purchase_page'];
                $event->save();
            }

            $sale->transaction_reference = 'sub:'.$event->invoiceninja_subscription_id;
            $sale->save();

            $purchaseUrl = $event->invoiceninja_subscription_url.'/v3';

            return NextPage::at($purchaseUrl);
        } catch (\Exception $e) {
            \Log::warning('Invoice Ninja payment link checkout failed, falling back to invoice mode', [
                'sale_id' => $sale->id,
                'event_id' => $event->id,
                'error' => $e->getMessage(),
            ]);

            return $this->invoiceninjaInvoiceCheckout($subdomain, $sale, $event, $isEmbed, $visitor);
        }
    }

    /**
     * A paid payment link, made ready to settle (InvoiceNinjaController::eventPurchaseWebhook()):
     * under the sale's lock, a sale with no tickets yet is given the ones the invoice's line items
     * name, each capped at what is left on the sale's date, alone or out of a combined house, and
     * the discount the invoice carries; then its total is checked against the invoice's, and a sale
     * that does not match is parked as amount_mismatch for a person. Answers whether the sale is
     * ready to settle.
     */
    public function preparePaymentLinkSale(Sale $sale, Event $event, ?array $payload): bool
    {
        $readyToSettle = false;

        // Mark sale as paid with row locking
        \DB::transaction(function () use ($sale, $event, $payload, &$readyToSettle) {
            $readyToSettle = false;
            $sale = Sale::lockForUpdate()->find($sale->id);
            if ($sale->status !== 'unpaid') {
                return;
            }

            // Create SaleTickets from webhook line items (payment link mode)
            if ($sale->saleTickets()->count() === 0) {
                $lineItems = $payload['line_items'] ?? [];

                // Lock ticket rows to prevent overselling, as a checkout does (EventTickets)
                EventTickets::lock($event->id);
                $lockedTickets = $event->tickets()->lockForUpdate()->get()
                    ->merge($event->addons()->lockForUpdate()->get());

                foreach ($lineItems as $lineItem) {
                    $productId = $lineItem['product_id'] ?? null;
                    $quantity = (int) ($lineItem['quantity'] ?? 0);
                    if (! $productId || $quantity <= 0) {
                        continue;
                    }

                    $ticket = $lockedTickets->where('invoiceninja_product_id', $productId)->first();
                    if (! $ticket) {
                        continue;
                    }

                    // Check availability - cap quantity to what's remaining (customer already paid)
                    if ($ticket->quantity > 0) {
                        if (! $ticket->is_addon && $event->total_tickets_mode === 'combined' && (new EventStock($event))->hasSameTicketQuantities()) {
                            $totalSold = $lockedTickets->filter(fn ($t) => ! $t->is_addon && ! $t->is_pass)->sum(function ($t) use ($sale) {
                                $ticketSold = $t->sold ? (json_decode($t->sold, true) ?? []) : [];

                                return $ticketSold[$sale->event_date] ?? 0;
                            });
                            // Pass holders who booked this occurrence in advance occupy shared seats too.
                            $totalSold += $sale->event_date ? (new EventStock($event))->passReservedSeats($sale->event_date) : 0;
                            $totalQuantity = (new EventStock($event))->getSameTicketQuantity();
                            $remaining = $totalQuantity - $totalSold;
                        } else {
                            $sold = $ticket->sold ? json_decode($ticket->sold, true) : [];
                            $soldCount = $sold[$sale->event_date] ?? 0;
                            $remaining = $ticket->quantity - $soldCount;
                            // Honor pass advance-bookings against the shared per-occurrence
                            // house for regular seat tickets (combined+equal handled above).
                            if (! $ticket->is_addon && ! $ticket->is_pass && $sale->event_date) {
                                $event->setRelation('tickets', $lockedTickets->reject(fn ($t) => $t->is_addon)->values());
                                $houseRemaining = (new EventStock($event))->occurrenceSeatsRemaining($sale->event_date);
                                if ($houseRemaining !== null) {
                                    $remaining = min($remaining, $houseRemaining);
                                }
                            }
                        }
                        if ($quantity > $remaining) {
                            \Log::warning('Invoice Ninja payment link oversell prevented', [
                                'event_id' => $event->id,
                                'ticket_id' => $ticket->id,
                                'requested' => $quantity,
                                'remaining' => $remaining,
                                'sale_id' => $sale->id,
                            ]);
                            $quantity = max(0, $remaining);
                            if ($quantity <= 0) {
                                continue;
                            }
                        }
                    }

                    $sale->saleTickets()->create([
                        'ticket_id' => $ticket->id,
                        'quantity' => $quantity,
                        'seats' => json_encode(array_fill(1, $quantity, null)),
                    ]);
                }

                $sale->payment_amount = $sale->calculateTotal();

                // Check if a discount was applied on the IN purchase page.
                // The payload doesn't include the promo code string, so we can't
                // reliably match to a specific PromoCode row - record the discount
                // amount for reporting but leave promo_code_id null.
                $invoiceDiscount = (float) ($payload['discount'] ?? 0);
                if ($invoiceDiscount > 0) {
                    $isAmountDiscount = $payload['is_amount_discount'] ?? true;
                    if ($isAmountDiscount) {
                        $discountAmount = $invoiceDiscount;
                    } else {
                        $decimals = MoneyUtils::decimalsFor($event->ticket_currency_code);
                        $discountAmount = round($sale->payment_amount * ($invoiceDiscount / 100), $decimals);
                    }

                    if ($discountAmount > 0) {
                        $sale->discount_amount = $discountAmount;
                        $sale->payment_amount = max(0, $sale->payment_amount - $discountAmount);
                    }
                }
            }

            // Reconcile the server-computed payment_amount against the invoice
            // total from the webhook payload. This defends against a tampered
            // payload (e.g. inflated discount or dropped line items) that would
            // otherwise mark the sale paid for less than we charged.
            $invoiceTotal = null;
            foreach (['amount', 'total', 'balance'] as $field) {
                if (isset($payload[$field]) && is_numeric($payload[$field])) {
                    $invoiceTotal = (float) $payload[$field];
                    break;
                }
            }

            if ($invoiceTotal !== null && abs($invoiceTotal - (float) $sale->payment_amount) > 0.01) {
                \Log::warning('Invoice Ninja event purchase webhook amount mismatch', [
                    'sale_id' => $sale->id,
                    'event_id' => $event->id,
                    'expected_amount' => $sale->payment_amount,
                    'invoice_total' => $invoiceTotal,
                ]);

                $sale->status = 'amount_mismatch';
                $sale->save();

                AuditService::log(AuditService::SALE_PAID, $sale->user_id, 'Sale', $sale->id,
                    ['status' => 'unpaid'], ['status' => 'amount_mismatch'], 'invoiceninja_event_purchase_amount_mismatch:event_id:'.$sale->event_id);

                return;
            }

            // Persist the figures derived above, still unpaid. This has to be its own save: the
            // settlement below re-reads the row under its own lock, so anything left only in memory
            // here would be silently discarded and the sale would settle against a stale total.
            $sale->save();
            $readyToSettle = true;
        }, LostTransaction::TRIES);

        return $readyToSettle;
    }
}
