<?php

namespace App\Actions\Events;

use App\Models\EventFeedItem;
use App\Services\Admin\AuditService;
use App\Services\Events\EventLifecycleService;

/**
 * Delete an event, for the three doors that do: deleting it by hand (EventLifecycleController::delete()),
 * taking back an import (EventImportController::importUndo()) and the API
 * (ApiEventController::destroy()). Each door has already decided the caller may; this holds the
 * rules every one of them repeated, in the order they ran:
 *
 *  1. A booking is never deleted: that would cascade-delete its Sale, the refund trail. It is
 *     cancelled instead (EventLifecycleService::cancelBooking() frees the slot and tells the
 *     guest), on every door: until 2026-11-30 undoing an import left it as it was (the owner's
 *     decision, docs/REFACTOR_PLAN.md).
 *  2. An event with sales is refused. sales.event_id cascades on delete, so deleting would destroy
 *     the buyers' rows outright: no refund trail, no inventory released, nobody told. Not just
 *     'paid': 'amount_mismatch' means money was taken and waits on an admin, an 'unpaid' leg may
 *     belong to a cart order whose Stripe session is still open (deleting nulls the survivors'
 *     order_id and leaves the buyer able to pay for a row that is gone), and refunded and
 *     cancelled rows ARE the trail. One the organizer removed from the Sales list does not count
 *     (Event::sales() leaves those out), as on the form. Cancelling keeps the records.
 *  3. Deleted on purpose: the feed that made it must not bring it back, on every door (until
 *     2026-11-30 undoing an import left the feed's item imported).
 *  4. EventLifecycleService::delete(): the audit row, its boosts stopped, the webhook with what
 *     the event was, then the row.
 *
 * docs/REFACTOR_PLAN.md, Stage 4 for events. Where the doors differed, the owner chose the rule
 * (2026-11-30): the form's, except that the audit row follows the cancel, as in the API.
 */
final class DeleteEvent
{
    public function __construct(private EventLifecycleService $lifecycle) {}

    public function handle(DeleteEventInput $input): DeleteEventOutcome|DeleteEventRefused
    {
        $event = $input->event;

        if ($event->appointment_type_id) {
            // The audit row records a cancel that happened, so it is written once the cancel has
            // gone through: until 2026-11-30 the form wrote it first, and a cancel that failed
            // left a row for something that never happened (the owner's decision).
            $this->lifecycle->cancelBooking($event);
            $this->auditCancel($input);

            return new DeleteEventOutcome(DeleteEventOutcome::BOOKING_CANCELLED);
        }

        if ($event->sales()->exists()) {
            return new DeleteEventRefused(DeleteEventRefused::HAS_SALES);
        }

        EventFeedItem::dismissFor($event);

        $this->lifecycle->delete($event, $input->actorUserId);

        return new DeleteEventOutcome(DeleteEventOutcome::DELETED);
    }

    private function auditCancel(DeleteEventInput $input): void
    {
        $event = $input->event;

        AuditService::log(AuditService::EVENT_CANCEL, $input->actorUserId, 'Event', $event->id, null, null, $event->name);
    }
}
