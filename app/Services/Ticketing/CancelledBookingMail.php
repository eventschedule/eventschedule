<?php

namespace App\Services\Ticketing;

use App\Models\Sale;
use App\Services\Mail\EmailService;

/**
 * What the Sales page and the API tell the people of an appointment booking they cancelled,
 * refunded or deleted: the guest is told (every appointment-native cancel path does), and the owner is
 * reminded to refund real money unless the action was itself the refund. Only when the booking was
 * still live: a delete reports success even for a booking already cancelled, refunded or expired,
 * which would otherwise send the cancellation again. Moved from SaleAdminController::handleAction()
 * (docs/REFACTOR_PLAN.md, lane 14j).
 */
final class CancelledBookingMail
{
    public function send(Sale $sale, string $previousStatus, bool $remindOwner): void
    {
        if (! in_array($previousStatus, ['cancelled', 'refunded', 'expired'], true)
            && $sale->event?->appointment_type_id) {
            app(EmailService::class)->sendAppointmentGuestCancellation($sale);
            if ($remindOwner && self::moneyToGiveBack($sale, $previousStatus)) {
                // A refund action means the owner is already handling the money; cancel/delete get the reminder.
                app(EmailService::class)->sendAppointmentOwnerCancellation($sale, true);
            }
        }
    }

    /**
     * Whether a booking released from this status leaves the owner money to give back. A payment that
     * did not match the price (amount_mismatch) was never counted, but the provider holds it all the
     * same. Also what App\Actions\Appointments\CancelBooking tells the owner by.
     */
    public static function moneyToGiveBack(Sale $sale, string $previousStatus): bool
    {
        return in_array($previousStatus, ['paid', 'amount_mismatch'], true) && (float) $sale->payment_amount > 0;
    }
}
