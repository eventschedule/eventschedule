<?php

namespace App\Observers;

use App\Jobs\NotifyWaitlist;
use App\Models\AnalyticsEventsDaily;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\Sale;
use App\Models\TicketWaitlist;
use App\Services\Appointments\AppointmentService;
use App\Services\Seating\SeatHoldService;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\SaleLines;
use App\Support\AfterCommit;
use App\Utils\PhoneUtils;

/**
 * Sale's model hooks, moved verbatim from Sale::booted() (REFACTOR_PLAN.md rule 5(f), P16; A7):
 * the `saving` closure is saving(), and the `updated` closure is updated(), whose two branches (a
 * sale that became paid, a sale that was released) are a private method each, called in the order
 * the closure ran them. The two cannot both run for one save: a status is paid or it is one of the
 * released three. Registered by #[ObservedBy] on Sale, which Eloquent runs as soon as the model has
 * booted, so each listener still registers when the closures did, one listener per model event.
 * saveQuietly() and withoutEvents() skip these exactly as they skipped the closures. Every door that
 * changes a sale (checkout, the Sales page, the API, the payment webhooks, the expiry sweep, the
 * group and order cascades below) reaches them, which is why the waitlist is told from here.
 */
class SaleObserver
{
    /**
     * Set while a release cascades to the rest of an order or a group: a single process-global
     * flag, so a group cascade nested inside an order cascade is swallowed (Sale::statusCascadeQuery()).
     */
    private static bool $cascadingGroup = false;

    public function saving(Sale $sale): void
    {
        if ($sale->phone) {
            $sale->phone = PhoneUtils::normalize($sale->phone);
        }

        // Stamp the moment this sale became paid. Done here rather than at the dozen-odd
        // paid-transition call sites (cash checkout, mark-paid, the Stripe / Invoice Ninja
        // webhooks, payment-url success, appointments, the API) so no path can be missed.
        // Covers both creation-as-paid (RSVP, free, appointments) and later transitions.
        if ($sale->status === 'paid' && ! $sale->paid_at) {
            $sale->paid_at = now();
        } elseif ($sale->isDirty('status') && $sale->status === 'paid' && $sale->paid_at) {
            // Re-paid after a refund or cancellation: re-stamp, or the sale would keep the
            // original month's timestamp and never consume the allowance of the month it was
            // actually paid in.
            $original = $sale->getOriginal('status');

            if (in_array($original, ['cancelled', 'refunded', 'expired'], true)) {
                $sale->paid_at = now();
            }
        }
    }

    public function updated(Sale $sale): void
    {
        $this->paid($sale);
        $this->released($sale);
    }

    private function paid(Sale $sale): void
    {
        if ($sale->isDirty('status') && $sale->status === 'paid') {
            TicketWaitlist::where('event_id', $sale->event_id)
                ->where('event_date', $sale->event_date)
                ->where('email', $sale->email)
                ->whereIn('status', ['waiting', 'notified'])
                ->update(['status' => 'purchased']);

            // Cascade paid status to the rest of the order, or of the group.
            //
            // An order primary covers everything in one query because guest rows carry
            // order_id too, so this never nests an order cascade around a group one.
            $siblings = $sale->statusCascadeQuery();

            if ($siblings) {
                // Never revive a row that was already released. Expiry, cancellation and refund
                // each gave the seats back and restored any gift-card balance, and this raw
                // update does not re-take them - so paying over the top of one oversells the
                // event. Reachable on an order: an owner can cancel a single leg while the rest
                // is still unpaid and the buyer's payment session is open. Mirrors the
                // whereNotIn on the cancel cascade below.
                $payable = (clone $siblings)->whereNotIn('status', ['cancelled', 'refunded', 'expired']);

                // Raw update, so paid_at has to be set explicitly here - the saving() hook
                // that normally stamps it does not run for a query-builder update.
                (clone $payable)->where('status', '!=', 'paid')
                    ->update(['status' => 'paid', 'paid_at' => $sale->paid_at ?? now()]);

                // Clear their waitlist entries (the raw update above skips booted hooks).
                // Matched per row's OWN event and date: inside a group those equal the
                // primary's, but the legs of a multi-event order sit on different events.
                $rows = (clone $payable)->get(['email', 'event_id', 'event_date']);
                foreach ($rows->groupBy(fn ($row) => $row->event_id.'|'.$row->event_date) as $occurrence) {
                    TicketWaitlist::where('event_id', $occurrence->first()->event_id)
                        ->where('event_date', $occurrence->first()->event_date)
                        ->whereIn('email', $occurrence->pluck('email'))
                        ->whereIn('status', ['waiting', 'notified'])
                        ->update(['status' => 'purchased']);
                }
            }
        }
    }

    private function released(Sale $sale): void
    {
        if ($sale->isDirty('status') && in_array($sale->status, ['cancelled', 'refunded', 'expired'])) {
            // Stop charging the buyer's card. This hook rather than the trait methods,
            // because all of the ways a sale can die converge here and only here: the admin
            // handleAction, the API, deleteSale(), the ReleaseTickets expiry, and the
            // group/order cascades below - the last of which is a raw query-builder update
            // that fires no model events, so the cascade re-saves each sibling individually
            // to land back in this branch.
            //
            // Refunding the money already collected is SaleRefundService's job, and it has
            // already run by the time the status reaches this branch. Stopping the FUTURE
            // charges is this hook's, and it is not optional: miss it and a refunded four-part
            // plan keeps debiting the card monthly for seats that are already back in
            // inventory.
            // One query, not two: cancelPlan() is nullable-typed and no-ops on null, so the
            // exists() guard only cost an extra round trip per row - and the group/order
            // cascade re-saves every sibling individually.
            app(InstallmentService::class)
                ->cancelPlan($sale->installmentPlan, 'sale_'.$sale->status);

            // Appointment bookings: releasing the sale frees the slot by soft-cancelling the
            // backing event. The service is re-entrant safe (skips an already-cancelled event)
            // and defers the calendar-sync delete + guest mail to DB::afterCommit.
            if ($sale->event && $sale->event->appointment_type_id && ! $sale->event->is_cancelled) {
                app(AppointmentService::class)->cancelFromSale($sale);
            }

            if ($sale->payment_method === 'rsvp' && $sale->event) {
                $sale->event->updateRsvpSold($sale->event_date, -1);

                // Only decrement analytics for primary/ungrouped sales (1 sale = 1 analytics entry)
                if (! $sale->group_id || $sale->isPrimarySale()) {
                    AnalyticsEventsDaily::decrementSale($sale->event_id, 0, $sale->created_at->toDateString());
                }
            } elseif (! $this->ticketsWentBackAtItsDelete($sale)) {
                SaleLines::putBack($sale);
            }

            // Allocated seats go back to the map. Here rather than in the trait methods for the
            // same reason the rest of this block is: the admin action, the API, deleteSale(),
            // the expiry sweep and the group/order cascades all converge on this hook, and the
            // cascade's raw update fires no model events, so it re-saves each sibling to land
            // back here. A no-op for a sale that holds no seats.
            app(SeatHoldService::class)->releaseForSale($sale);

            // Give the redemption back once per LEG, matching how checkout takes it:
            // priceSaleLeg() increments times_used once per leg, but this hook runs for every
            // row, and the cancel cascade saves each guest row individually so its inventory is
            // released. Ungated, a four-seat order took 1 and gave back 4, driving the counter
            // negative and letting a max_uses-capped code be redeemed past its cap.
            if ($sale->promo_code_id && (! $sale->group_id || $sale->isPrimarySale())) {
                PromoCode::where('id', $sale->promo_code_id)
                    ->lockForUpdate()
                    ->decrement('times_used');
            }

            // Restore the redeemed amount to the gift card. Guarded so a
            // cancelled→refunded transition doesn't credit twice, and only
            // active cards are credited (never cancelled/refunded ones).
            // The face-value cap protects against any residual double-fire.
            if ($sale->gift_card_id && $sale->gift_card_amount > 0
                && ! in_array($sale->getOriginal('status'), ['cancelled', 'refunded', 'expired'])) {
                $giftCard = GiftCard::where('id', $sale->gift_card_id)->lockForUpdate()->first();
                if ($giftCard && $giftCard->status === 'active') {
                    $restore = min(
                        (float) $sale->gift_card_amount,
                        (float) $giftCard->amount - (float) $giftCard->remaining_amount
                    );
                    if ($restore > 0) {
                        $giftCard->increment('remaining_amount', $restore);
                    }
                }
            }

            // Only dispatch waitlist notification from primary or ungrouped sales. Told once the
            // release is stored: with no queue worker the job runs where it is dispatched, and it
            // mailed the next in line for tickets that were still locked and could yet be kept.
            if (! $sale->group_id || $sale->isPrimarySale()) {
                [$eventId, $date] = [$sale->event_id, $sale->event_date];
                AfterCommit::run(static fn () => NotifyWaitlist::dispatch($eventId, $date));
            }

            // Cascade cancel/refund/expired to the rest of the order, or of the group.
            //
            // Unlike the paid cascade this saves each row so its own booted hooks run and
            // release that row's inventory - which is why the order case must select every row
            // in one flat query: $cascadingGroup is a single process-global flag, so a group
            // cascade nested inside an order cascade would be silently swallowed.
            $siblings = $sale->statusCascadeQuery();

            if ($siblings && ! self::$cascadingGroup) {
                self::$cascadingGroup = true;
                try {
                    $affected = $siblings
                        ->whereNotIn('status', ['cancelled', 'refunded', 'expired'])
                        // Expiry releases what nobody has paid for; cancel and refund
                        // deliberately do reach a paid row. Without this an order whose legs
                        // diverged - the buyer paid one leg in cash at the door while the rest
                        // stayed unpaid - had the collected leg flipped to 'expired' by the
                        // ReleaseTickets cron: seats handed back, gift-card share re-credited,
                        // no refund, and the revenue left on the books.
                        ->when($sale->status === 'expired', fn ($query) => $query->where('status', 'unpaid'))
                        // What each sibling's save reads in the branch above, loaded once for
                        // the order. Safe to read ahead: updateRsvpSold() re-reads its row
                        // under a lock, and cancelFromSale() skips an event an earlier leg
                        // already cancelled. Not its lines, which are read when they are locked.
                        ->with(['installmentPlan', 'event'])
                        ->get();
                    foreach ($affected as $sibling) {
                        $sibling->status = $sale->status;
                        $sibling->save();
                    }
                } finally {
                    self::$cascadingGroup = false;
                }
            }
        }
    }

    /**
     * A sale whose payment did not match keeps its status when it is deleted, and its delete put its
     * tickets back on sale (HandlesSaleStatusActions::putMismatchedTicketsBack()). The gateway still
     * holds the money, so it is refunded later, and the tickets must not come off `sold` again: by
     * then somebody else may hold them. Its promo code, gift card and appointment were left alone by
     * the delete, so those are still this release's to give back.
     *
     * What the row was BEFORE this save, because every other delete releases first and marks the row
     * deleted after.
     */
    private function ticketsWentBackAtItsDelete(Sale $sale): bool
    {
        return $sale->getOriginal('status') === 'amount_mismatch' && $sale->getOriginal('is_deleted');
    }
}
