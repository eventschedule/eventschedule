<?php

namespace App\Actions\Events;

use App\Models\Event;

/**
 * What DeleteEvent is asked to do. Each door has already decided that the caller may delete this
 * event (EventPolicy::delete() on the web, canEditEvent(), runsEvent() and the plan in the API).
 *
 * The three flags are the places where the doors did not do the same thing when they became one
 * Action (docs/REFACTOR_PLAN.md, Stage 4 for events). Each door says all three; making them one
 * rule is the owner's decision, not a refactor's.
 */
final readonly class DeleteEventInput
{
    public function __construct(
        public Event $event,
        /** Who the audit rows name. */
        public ?int $actorUserId,
        /**
         * What a booking (an appointment) gets: cancelled through its sale (the form and the API),
         * or refused and left as it is (undoing an import, which counts it kept).
         */
        public bool $cancelBooking,
        /**
         * When a booking is cancelled, whether its audit row is written before the cancel (the
         * form) or after it (the API). A cancel that throws leaves the form's row and no API row.
         */
        public bool $auditBeforeCancellingBooking,
        /**
         * Whether the feed item an event came from is dismissed, so the feed does not bring it
         * back (the form and the API), or left as it is (undoing an import).
         */
        public bool $dismissFeedItem,
    ) {}
}
