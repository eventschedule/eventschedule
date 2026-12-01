<?php

namespace App\Services\Ticketing\Checkout;

/**
 * The seats of a leg sold one sale per attendee (PriceLeg): seat i goes to the i-th attendee, the
 * first to the buyer's own sale. Each seat is one ticket of its type at that type's list price.
 * The subtotal is the seats' alone, before any add-on, which is what each seat's share of the
 * leg's discounts is worked out against.
 */
final readonly class AttendeeSeats
{
    /**
     * @param  list<int>  $ticketIds  the ticket type of each seat
     * @param  list<float>  $prices  the list price of each seat
     */
    public function __construct(
        public array $ticketIds,
        public array $prices,
        public int|float $subtotal,
    ) {}
}
