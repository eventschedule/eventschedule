<?php

namespace App\Actions\Events;

use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Admin\AuditService;
use App\Services\Appointments\AppointmentService;
use App\Services\Events\RequestDecisionNotice;

/**
 * A schedule accepts a request to list an event, for the two doors on its Requests tab that do:
 * Accept (EventListingController::accept()) and Accept all (::acceptAll(), once per waiting event). Each
 * door has decided the caller runs the schedule and found the event on it; each resets the
 * schedule's request counter and words the answer itself.
 *
 * Until 2026-12 the two doors carried their own copies of these steps, which had drifted in two
 * places: Accept confirmed a booking's sale the organizer had deleted (fixed before they met), and
 * only Accept wrote the audit row, so an event accepted with Accept all left no trace of who did.
 */
final class AcceptEventRequest
{
    public function __construct(private RequestDecisionNotice $notice) {}

    public function handle(AcceptEventRequestInput $input): ?AcceptEventRequestRefused
    {
        $event = $input->event;
        $role = $input->role;

        // Approving a booking whose time has already passed would mail the guest "You're booked!"
        // for a slot in the past. cancelBooking() has always guarded this; accept() did not, and the
        // one-click Approve on the bookings list makes it easy to hit.
        if ($event->appointment_type_id && $event->getStartDateTime()->isPast()) {
            return new AcceptEventRequestRefused(AcceptEventRequestRefused::PAST_BOOKING);
        }

        $event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);

        $this->acceptThePlaceThatCameWith($event);

        // Appointment bookings confirm on acceptance: calendar sync + guest AppointmentConfirmed.
        // Unpaid online payments (AppointmentType::paysOnline()) defer confirmation to the payment so
        // the guest never gets "Confirmed" for a booking that can still expire unpaid.
        if ($event->appointment_type_id) {
            $sale = Sale::where('event_id', $event->id)
                ->where('is_deleted', false)
                ->whereNotIn('status', ['cancelled', 'refunded', 'expired'])
                ->first();
            if ($sale && ($sale->status === 'paid' || ! AppointmentType::paysOnline($sale->payment_method))) {
                app(AppointmentService::class)->confirm($sale);
            }
        }

        // Tell whoever asked this schedule for a listing - if anybody actually did. Same rule as
        // decline(): events.user_id is the creator, not a record of who requested THIS schedule.
        $this->notice->send($event, $role, true);

        AuditService::log(AuditService::EVENT_ACCEPT, $input->actor->id, 'Event', $event->id, null, null, $role->name);

        return null;
    }

    /**
     * A booking-form request brings its place with it: a venue nobody owns, attached as waiting so
     * that the request is not public before it is answered (see
     * BookingRequestController::bookingRequest()). Nobody could ever accept on that venue's
     * behalf (ScheduleAccess::autoAcceptsEventFrom(), rule 2), so accepting the request is what lists the
     * event there. Venues only, and only ones with no owner: a waiting link to a schedule somebody
     * runs is theirs to answer.
     */
    private function acceptThePlaceThatCameWith(Event $event): void
    {
        $event->roles()->where('roles.type', 'venue')->whereNull('roles.user_id')->wherePivotNull('is_accepted')->get()
            ->each(fn (Role $place) => $event->roles()->updateExistingPivot($place->id, ['is_accepted' => true]));
    }
}
