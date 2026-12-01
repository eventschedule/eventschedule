<?php

namespace App\Actions\Events;

/**
 * Why AcceptEventRequest left a request waiting. Each door words it: Accept as an error on the page
 * it lands on, Accept all as a count of bookings it skipped.
 */
final readonly class AcceptEventRequestRefused
{
    /** A booking whose time has already passed: confirming it would tell the guest they are booked. */
    public const PAST_BOOKING = 'past_booking';

    public function __construct(public string $code) {}
}
