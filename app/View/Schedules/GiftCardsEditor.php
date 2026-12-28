<?php

namespace App\View\Schedules;

/**
 * What the script of the schedule form's Gift cards row starts from (Tickets > Gift cards in role/edit.blade.php,
 * resources/js/pages/role-edit/gift-cards.js): the word its Copy button says once
 * the purchase link is on the clipboard.
 */
final class GiftCardsEditor
{
    /** @return array<string, mixed> */
    public function setup(): array
    {
        return [
            't' => ['copied' => __('messages.copied')],
        ];
    }
}
