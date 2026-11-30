<?php

namespace App\Actions\Events;

use App\Models\Event;

/**
 * What DeleteEvent is asked to do. Each door has already decided that the caller may delete this
 * event (EventPolicy::delete() on the web, canEditEvent(), runsEvent() and the plan in the API).
 *
 * The doors did not do the same thing when they became one Action (docs/REFACTOR_PLAN.md, Stage 4
 * for events): undoing an import left a booking and a feed's item alone, and the form audited a
 * cancel before making it. Until 2026-11-30 those were flags here; the owner chose one rule for
 * each, which DeleteEvent applies on every door.
 */
final readonly class DeleteEventInput
{
    public function __construct(
        public Event $event,
        /** Who the audit rows name. */
        public ?int $actorUserId,
    ) {}
}
