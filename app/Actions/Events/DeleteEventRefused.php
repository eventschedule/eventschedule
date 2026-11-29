<?php

namespace App\Actions\Events;

/**
 * Why DeleteEvent left an event where it was. Each door words it: the form as a flash, the API in
 * the strings it already promises, the import undo as one more event kept.
 */
final readonly class DeleteEventRefused
{
    /** Somebody holds a sale for it (any status the event's sales() returns, refunded included). */
    public const HAS_SALES = 'has_sales';

    /** It is a booking, and the door asked for a booking to be refused rather than cancelled. */
    public const IS_BOOKING = 'is_booking';

    public function __construct(public string $code) {}
}
