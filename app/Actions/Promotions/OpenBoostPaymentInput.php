<?php

namespace App\Actions\Promotions;

use App\Models\Event;
use App\Models\Role;

/**
 * What a boost form is about to pay for (BoostController::createPaymentIntent()).
 */
final readonly class OpenBoostPaymentInput
{
    /**
     * @param  Role|null  $role  the schedule it is bought through
     * @param  string|null  $previousPaymentIntentId  the payment this form opened before, as it was sent
     */
    public function __construct(
        public Event $event,
        public ?Role $role,
        public int $userId,
        public float $budget,
        public ?string $previousPaymentIntentId,
    ) {}
}
