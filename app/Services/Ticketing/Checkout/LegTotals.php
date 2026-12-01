<?php

namespace App\Services\Ticketing\Checkout;

/**
 * What one leg of a checkout comes to beyond its tickets (PriceLeg): the volume discount and the
 * promo code's discount, the add-ons, the donation and what the order's gift card paid, with the
 * code and the card they came from (null when neither applied). A leg sold one sale per attendee
 * shares these out seat by seat (SeatShares).
 */
final readonly class LegTotals
{
    public function __construct(
        public int|float $volume,
        public int|float $promo,
        public ?int $promoCodeId,
        public int|float $addons,
        public float $donation,
        public int|float $giftCard,
        public ?int $giftCardId,
    ) {}
}
