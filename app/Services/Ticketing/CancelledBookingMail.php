<?php

namespace App\Services\Ticketing;

use App\Models\Sale;
use App\Services\EmailService;

/**
 * What the Sales page tells the people of an appointment booking it cancelled, refunded or
 * deleted: the guest is told (every appointment-native cancel path does), and the owner is
 * reminded to refund real money unless the action was itself the refund. Only when the booking was
 * still live: a delete reports success even for a booking already cancelled, refunded or expired,
 * which would otherwise send the cancellation again. Moved from SaleAdminController::handleAction()
 * (docs/REFACTOR_PLAN.md, lane 14j); the API has never sent it.
 */
final class CancelledBookingMail
{
    public function send(Sale $sale, string $previousStatus, bool $remindOwner): void
    {
        if (! in_array($previousStatus, ['cancelled', 'refunded', 'expired'], true)
            && $sale->event?->appointment_type_id) {
            $wasPaidMoney = $previousStatus === 'paid' && (float) $sale->payment_amount > 0;
            app(EmailService::class)->sendAppointmentGuestCancellation($sale);
            if ($wasPaidMoney && $remindOwner) {
                // A refund action means the owner is already handling the money; cancel/delete get the reminder.
                app(EmailService::class)->sendAppointmentOwnerCancellation($sale, true);
            }
        }
    }
}
