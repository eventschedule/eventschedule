<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the script of the schedule form's Gift cards row starts from (Tickets > Gift cards in role/edit.blade.php,
 * resources/js/pages/role-edit/gift-cards.js): whether the row is drawn (the Tickets tab is a saved schedule's
 * only) and the word its Copy button says once the purchase link is on the clipboard.
 */
final class GiftCardsEditor
{
    public function __construct(private Role $role) {}

    public function on(): bool
    {
        return $this->role->exists;
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        return [
            'giftCardsOn' => $this->on(),
            't' => ['copied' => __('messages.copied')],
        ];
    }
}
