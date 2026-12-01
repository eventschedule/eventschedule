<?php

namespace App\Services\Ticketing\Checkout;

/**
 * Each seat's part of a leg's volume discount, promo discount and gift card (PriceLeg), seat i
 * being the i-th attendee's (AttendeeSeats). The discounts are shared by list price, the last
 * seat taking the rounding; the card pays the seats in order, the buyer's first.
 */
final readonly class SeatShares
{
    /**
     * @param  list<float>  $volume
     * @param  list<float>  $promo
     * @param  list<float>  $gift
     */
    public function __construct(
        public array $volume,
        public array $promo,
        public array $gift,
    ) {}
}
