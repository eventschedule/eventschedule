<?php

namespace App\Actions\Events;

/** What DeleteEvent did when it did not refuse (shaped as CheckOutOutcome is, docs/REFACTOR_PLAN.md 6.2). */
final readonly class DeleteEventOutcome
{
    /** The row is gone (EventLifecycleService::delete(): the audit row, boosts, the webhook). */
    public const DELETED = 'deleted';

    /** A booking was cancelled through its sale instead, and the event row kept. */
    public const BOOKING_CANCELLED = 'booking_cancelled';

    public function __construct(public string $kind) {}
}
