<?php

namespace App\Actions\GiftCards;

use App\Models\GiftCard;
use App\Services\Admin\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * The owner has given a gift card's money back: an issued card stops working. It says so and no more, no
 * provider is asked to move anything (the user guide says the same).
 */
final class RefundGiftCard
{
    /** @return bool whether the card was one to refund */
    public function handle(GiftCard $giftCard, int $userId): bool
    {
        $refunded = DB::transaction(function () use ($giftCard): bool {
            $locked = GiftCard::lockForUpdate()->find($giftCard->id);

            if (! $locked || $locked->status !== 'active') {
                return false;
            }

            $locked->status = 'refunded';
            $locked->save();

            return true;
        });

        if ($refunded) {
            AuditService::log(AuditService::GIFT_CARD_REFUNDED, $userId, 'GiftCard', $giftCard->id,
                ['status' => 'active'], ['status' => 'refunded'], 'sales_tab:role_id:'.$giftCard->role_id);
        }

        return $refunded;
    }
}
