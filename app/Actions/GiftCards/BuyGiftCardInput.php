<?php

namespace App\Actions\GiftCards;

use App\Models\Role;

/**
 * A gift card as its buyer asked for it (docs/REFACTOR_PLAN.md 6.2, "An Action's input"). The door has
 * read the names and the message as plain text, and shown that this schedule sells gift cards.
 *
 * @param  float  $amount  as typed; it has to be one the schedule sells
 * @param  int|null  $userId  the buyer's own account, when signed in
 */
final readonly class BuyGiftCardInput
{
    public function __construct(
        public Role $role,
        public float $amount,
        public string $purchaserName,
        public string $purchaserEmail,
        public string $recipientName,
        public string $recipientEmail,
        public ?string $message = null,
        public ?int $userId = null,
    ) {}
}
