<?php

namespace App\Services\Payments;

use App\Models\GiftCard;
use App\Models\Role;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Stripe\StripeClient;

/**
 * Where the buyer of a gift card pays for it. The gateways' drivers start the checkout of a sale; a card
 * is not one, and is sold through two of them only.
 */
final class GiftCardPayment
{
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

    /** The page of an invoice made for the card. Its id is how the paid notice finds the card. */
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

        $invoice = $invoiceNinja->createInvoice($client['id'], $lineItems, null, false, $sold);

        $giftCard->transaction_reference = $invoice['id'];
        $giftCard->save();

        return $invoice['invitations'][0]['link'];
    }
}
