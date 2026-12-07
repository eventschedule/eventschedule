<?php

namespace App\Actions\Events;

use App\Models\AnalyticsEventsDaily;
use App\Models\Sale;
use App\Services\Admin\AuditService;
use App\Services\Events\RequestDecisionNotice;
use App\Services\Mail\EmailService;

/**
 * A schedule turns down a request to list an event (Decline on its Requests tab,
 * EventListingController::decline()). The link stays, at is_accepted = false, which every read honours
 * as declined. The door has decided the caller runs the schedule and found the event on it; it
 * resets the schedule's request counter and words the answer. The audit row is written here, as
 * AcceptEventRequest writes Accept's, for the person who pressed Decline.
 */
final class DeclineEventRequest
{
    public function __construct(private RequestDecisionNotice $notice) {}

    public function handle(DeclineEventRequestInput $input): void
    {
        $event = $input->event;
        $role = $input->role;

        $event->roles()->updateExistingPivot($role->id, ['is_accepted' => false]);

        // Appointment bookings: declining cancels the sale (frees the slot) and emails the guest.
        // A sale the organizer deleted is left alone and nobody is mailed about it, as in
        // AcceptEventRequest: it is gone from every list, and the guest's own links refuse it.
        if ($event->appointment_type_id) {
            $sale = Sale::where('event_id', $event->id)
                ->where('is_deleted', false)
                ->whereNotIn('status', ['cancelled', 'refunded', 'expired'])
                ->first();
            if ($sale) {
                $wasPaid = $sale->status === 'paid';
                $wasPaidMoney = $wasPaid && (float) $sale->payment_amount > 0;
                $sale->status = 'cancelled';
                $sale->save();
                if ($wasPaid) {
                    AnalyticsEventsDaily::decrementSale($event->id, (float) $sale->payment_amount, $sale->created_at->toDateString());
                }
                app(EmailService::class)->sendAppointmentDeclinedEmail($sale);
                if ($wasPaidMoney) {
                    // Remind the owner to refund the paid booking (manual refund via Sales/Stripe).
                    app(EmailService::class)->sendAppointmentOwnerCancellation($sale, true);
                }
            }
        }

        // Tell whoever asked this schedule for a listing - if anybody actually did.
        $this->notice->send($event, $role, false);

        AuditService::log(AuditService::EVENT_DECLINE, $input->actor->id, 'Event', $event->id, null, null, $role->name);
    }
}
