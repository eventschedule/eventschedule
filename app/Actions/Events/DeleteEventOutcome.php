<?php

namespace App\Actions\Events;

/** What DeleteEvent did when it did not refuse. */
enum DeleteEventOutcome: string
{
    /** The row is gone (EventLifecycleService::delete(): the audit row, boosts, the webhook). */
    case Deleted = 'deleted';

    /** A booking was cancelled through its sale instead, and the event row kept. */
    case BookingCancelled = 'booking_cancelled';
}
