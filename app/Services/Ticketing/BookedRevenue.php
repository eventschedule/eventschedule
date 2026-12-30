<?php

namespace App\Services\Ticketing;

use App\Models\Sale;

/**
 * The day a paid sale's money stands under in analytics_events_daily, which is where it is taken off
 * when the sale is cancelled or refunded.
 *
 * It is booked as the sale becomes paid (AnalyticsEventsDaily::incrementSale() writes today), and a
 * cash order is often paid days after it was made: taken off the day of the order it stayed on the
 * day of the payment for good, and came out of another buyer's money where there was some.
 *
 * A sale entered paid by its schedule, an import or one from the box office, is not booked at all, so
 * it takes nothing off. Marked paid later it was booked then, like any other.
 */
final class BookedRevenue
{
    /** The doors that enter a sale already paid and book nothing for it. */
    public const ENTERED_PAID = ['import', 'box_office'];

    /** An entered sale is written and paid in one breath; anything later is somebody pressing Mark paid. */
    public const ENTERED_WITHIN_SECONDS = 5;

    /** The day the sale was booked under, for a sale that is paid; null when it never was. */
    public static function dayOf(Sale $sale): ?string
    {
        $paid = $sale->paid_at ?? $sale->created_at;

        if (! $paid) {
            return null;
        }

        $enteredPaid = in_array($sale->payment_method, self::ENTERED_PAID, true)
            && $sale->created_at && $paid <= $sale->created_at->copy()->addSeconds(self::ENTERED_WITHIN_SECONDS);

        return $enteredPaid ? null : $paid->toDateString();
    }
}
