<?php

namespace App\Actions\GiftCards;

use App\Models\GiftCard;

/**
 * One door's word that a gift card has been paid for (docs/REFACTOR_PLAN.md 6.2, "An Action's input").
 *
 * @param  string  $context  how the audit line says it was paid: stripe, invoiceninja, payment_url, sales_tab
 * @param  string|null  $reference  the payment's own id; null leaves the one the card has
 * @param  string|null  $referenceIfNone  what a card with no reference is given
 * @param  float|null  $received  what the provider says arrived, in major units; null where nobody says
 * @param  string|null  $currency  the currency it says so in; null where it names none
 * @param  int|null  $userId  who marked it paid; null for a provider
 * @param  bool  $afterReview  the owner has looked at the payment, so a card under review is issued too
 * @param  string|null  $usageMetric  a UsageTrackingService constant, for a door that is counted
 */
final readonly class SettleGiftCardInput
{
    public function __construct(
        public GiftCard $giftCard,
        public string $context,
        public ?string $reference = null,
        public ?string $referenceIfNone = null,
        public ?float $received = null,
        public ?string $currency = null,
        public ?int $userId = null,
        public bool $afterReview = false,
        public ?string $usageMetric = null,
    ) {}
}
