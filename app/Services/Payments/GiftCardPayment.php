<?php

namespace App\Services\Payments;

use App\Exceptions\InvoiceMayExistException;
use App\Exceptions\InvoiceNinjaException;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\User;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Stripe\StripeClient;

/**
 * Where the buyer of a gift card pays for it. The gateways' drivers start the checkout of a sale; a card
 * is not one, and is sold through two of them only.
 */
final class GiftCardPayment
{
    private const NOTE = 'gift_card_id: ';

    /**
     * Stripe's page: on the owner's own account where they have connected one (hosted), on the install's
     * otherwise.
     */
    public function stripePage(Role $role, GiftCard $giftCard): string
    {
        $data = [
            'gift_card_id' => UrlUtils::encodeId($giftCard->id),
            'subdomain' => $role->subdomain,
        ];

        $unitAmountCents = (int) round($giftCard->amount * MoneyUtils::getSmallestUnitMultiplier($giftCard->currency_code));

        $sessionData = [
            'line_items' => [[
                'price_data' => [
                    'currency' => $giftCard->currency_code,
                    'product_data' => [
                        'name' => __('messages.gift_card').' - '.$role->name,
                    ],
                    'unit_amount' => $unitAmountCents,
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            'customer_email' => $giftCard->purchaser_email,
            'metadata' => [
                'gift_card_id' => UrlUtils::encodeId($giftCard->id),
            ],
            'payment_intent_data' => [
                'metadata' => [
                    'gift_card_id' => UrlUtils::encodeId($giftCard->id),
                ],
            ],
        ];

        // Determine if using Stripe Connect (hosted mode) or direct payments (selfhosted)
        $useConnect = config('app.hosted') && $role->user->stripe_account_id;

        if ($useConnect) {
            $stripe = new StripeClient(config('services.stripe.key'));

            $sessionData['success_url'] = custom_domain_url(route('gift_card.success', $data).'?session_id={CHECKOUT_SESSION_ID}');
            $sessionData['cancel_url'] = custom_domain_url(route('gift_card.cancel', $data).'?secret='.$giftCard->secret);

            $session = $stripe->checkout->sessions->create($sessionData, [
                'stripe_account' => $role->user->stripe_account_id,
            ]);
        } else {
            $stripe = new StripeClient(config('services.stripe_platform.secret'));

            $sessionData['success_url'] = custom_domain_url(route('gift_card.success', $data).'?session_id={CHECKOUT_SESSION_ID}&direct=1');
            $sessionData['cancel_url'] = custom_domain_url(route('gift_card.cancel', $data).'?secret='.$giftCard->secret);

            $session = $stripe->checkout->sessions->create($sessionData);
        }

        return $session->url;
    }

    /**
     * The page of an invoice made for the card. Its id is how the paid notice finds the card, or, when we
     * never heard that id, the card's in the notes only the owner reads (cardOfUnheardInvoice()).
     *
     * @throws InvoiceMayExistException when something failed and there may be an invoice all the same
     */
    public function invoicePage(Role $role, GiftCard $giftCard): string
    {
        $user = $role->user;
        $invoiceNinja = new InvoiceNinja($user->invoiceninja_api_key, $user->invoiceninja_api_url);

        $client = $invoiceNinja->findClient($giftCard->purchaser_email, $giftCard->currency_code)
            ?: $invoiceNinja->createClient($giftCard->purchaser_name, $giftCard->purchaser_email, $giftCard->currency_code);

        $sold = __('messages.gift_card').' - '.$role->name;
        $lineItems = [[
            'product_key' => __('messages.gift_card'),
            'notes' => $sold,
            'quantity' => 1,
            'cost' => (float) $giftCard->amount,
        ]];

        try {
            $invoice = $invoiceNinja->createInvoice($client['id'], $lineItems, null, false, $sold, self::NOTE.UrlUtils::encodeId($giftCard->id));

            $giftCard->transaction_reference = $invoice['id'];
            $giftCard->save();

            return $invoice['invitations'][0]['link'];
        } catch (\Throwable $e) {
            throw $e instanceof InvoiceNinjaException && $e->nothingWasMade() ? $e : new InvoiceMayExistException($e);
        }
    }

    /**
     * The card a paid invoice was made for, when we never heard that the invoice was made (as
     * InvoiceNinjaGateway::saleOfUnheardInvoice() does for a sale). Nobody but the owner writes those notes,
     * so the id is enough; the card's secret, which shows its code, is told to nobody. Only a card of this
     * owner's schedules that has no invoice yet: a copy of an invoice carries the same notes.
     *
     * @param  array  $payload  the webhook's body, already shown to be this owner's Invoice Ninja's
     */
    public function cardOfUnheardInvoice(array $payload, string $invoiceId, User $owner): ?GiftCard
    {
        $notes = InvoiceNinja::invoiceIn($payload, $invoiceId)['private_notes'] ?? null;

        if (! is_string($notes) || ! preg_match('/'.self::NOTE.'([\w=-]+)/', $notes, $found)) {
            return null;
        }

        return GiftCard::where('id', UrlUtils::decodeId($found[1]))
            ->where('payment_method', 'invoiceninja')
            ->whereNull('transaction_reference')
            ->whereHas('role', fn ($query) => $query->where('user_id', $owner->id))
            ->first();
    }
}
