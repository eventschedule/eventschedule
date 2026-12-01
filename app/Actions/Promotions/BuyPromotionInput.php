<?php

namespace App\Actions\Promotions;

use App\Models\Event;
use App\Models\Role;

/**
 * What the promotion form asks for, as the door read it (PromotionController::store()), once the
 * caller may promote this event through this schedule. The values are the request's own (the
 * budget as sent, the dates as typed), which the Action reads exactly as the door did.
 */
final readonly class BuyPromotionInput
{
    public function __construct(
        public Event $event,
        public Role $role,
        /** auth()->id(): the campaign's owner, compared strictly with a stored campaign's user_id */
        public mixed $userId,
        public mixed $budget,
        /** 'cpm' or 'cpc' */
        public string $pricingModel,
        public ?string $scheduledStart,
        public ?string $scheduledEnd,
        public ?string $headline,
        public ?string $primaryText,
        public ?array $visitorCountries,
        public ?array $scheduleTypes,
        /** the card payment confirmed in the browser before this request (hosted) */
        public ?string $paymentIntentId,
    ) {}
}
