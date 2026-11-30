<?php

namespace App\Actions\Events;

use App\Models\Event;

/**
 * What DeleteEvent is asked to do. Each door has already decided that the caller may delete this
 * event (EventPolicy::delete() on the web, canEditEvent(), runsEvent() and the plan in the API).
 *
 * The flags are the places where the doors did not do the same thing when they became one Action
 * (docs/REFACTOR_PLAN.md, Stage 4 for events). The owner chose one rule for each (2026-11-30); a
 * flag goes as its rule is made one.
 */
final readonly class DeleteEventInput
{
    public function __construct(
        public Event $event,
        /** Who the audit rows name. */
        public ?int $actorUserId,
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
