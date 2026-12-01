<?php

namespace App\Actions\Promotions;

use App\Models\Event;
use App\Models\Role;

/**
 * What the boost form asks for, as the door read it (BoostController::store()), once the caller
 * may boost this event through this schedule. The ids are the decoded ones the form sent, and
 * each optional field is null when the form left it empty, which takes the generated default.
 */
final readonly class BuyBoostInput
{
    public function __construct(
        public Event $event,
        public Role $role,
        public mixed $eventId,
        public mixed $roleId,
        /** auth()->id(): the campaign's owner, compared strictly with a stored campaign's user_id */
        public mixed $userId,
        public float $budget,
        /** 'daily' or 'lifetime' */
        public string $budgetType,
        public ?string $objective,
        /** the targeting and placements as the form posts them, JSON text */
        public ?string $targeting,
        public ?string $placements,
        public ?string $scheduledStart,
        public ?string $scheduledEnd,
        public ?string $headline,
        public ?string $primaryText,
        public ?string $description,
        public ?string $callToAction,
        /** the card payment confirmed in the browser before this request (hosted) */
        public ?string $paymentIntentId,
    ) {}
}
