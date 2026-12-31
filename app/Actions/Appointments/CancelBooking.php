<?php

namespace App\Actions\Appointments;

use App\Models\AnalyticsEventsDaily;
use App\Models\Sale;
use App\Services\Mail\EmailService;
use App\Services\Ticketing\BookedRevenue;
use App\Services\Ticketing\CancelledBookingMail;
use App\Support\LostTransaction;
use Illuminate\Support\Facades\DB;

/**
 * An appointment booking is cancelled, by its guest on the manage page or by the owner in the Bookings
 * list, on the event (EventLifecycleService::cancelBooking()) or on the Requests tab
 * (DeclineEventRequest). The door has said who may, and which bookings its page still offers this for.
 *
 * What the sale was is read under its lock, so a payment that arrives while the page is open is seen:
 * it comes off the figures and the owner is told to give it back, as they are of a payment that is
 * under review. A booking already cancelled, refunded or expired is left as it is, and nobody is told
 * twice.
 *
 * SaleObserver frees the time and cancels the event. No webhook goes out, as the developer guide says.
 * A sale cancelled on the Sales page or through the API is App\Actions\Ticketing\CancelSale's, a
 * booking's included.
 */
final class CancelBooking
{
    public function __construct(private readonly EmailService $mail) {}

    /** @return bool whether this call is what cancelled it */
    public function handle(Sale $sale, BookingCancelledBy $by): bool
    {
        $bookedOn = null;
        $previous = DB::transaction(function () use ($sale, &$bookedOn): ?string {
            $bookedOn = null;
            $locked = Sale::whereKey($sale->id)->lockForUpdate()->first();

            if (! $locked || in_array($locked->status, ['cancelled', 'refunded', 'expired'], true)) {
                return null;
            }

            $previous = $locked->status;
            $bookedOn = $previous === 'paid' ? BookedRevenue::dayOf($locked) : null;
            $locked->status = 'cancelled';
            $locked->save();

            return $previous;
        }, LostTransaction::TRIES);

        if ($previous === null) {
            return false;
        }

        // The change was made to the locked copy.
        $sale->refresh();

        if ($bookedOn !== null) {
            AnalyticsEventsDaily::decrementSale($sale->event_id, (float) $sale->payment_amount, $bookedOn);
        }

        $this->tell($sale, $by, refund: CancelledBookingMail::moneyToGiveBack($sale, $previous));

        return true;
    }

    /** A guest's cancel is news to the owner; the owner's own is news to the guest, with a reminder where money is to go back. */
    private function tell(Sale $sale, BookingCancelledBy $by, bool $refund): void
    {
        if ($by === BookingCancelledBy::Guest) {
            $this->mail->sendAppointmentOwnerCancellation($sale, $refund);

            return;
        }

        if ($by === BookingCancelledBy::OwnerDeclining) {
            $this->mail->sendAppointmentDeclinedEmail($sale);
        } else {
            $this->mail->sendAppointmentGuestCancellation($sale);
        }

        if ($refund) {
            $this->mail->sendAppointmentOwnerCancellation($sale, true);
        }
    }
}
