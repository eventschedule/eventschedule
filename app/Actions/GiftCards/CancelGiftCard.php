<?php

namespace App\Actions\GiftCards;

use App\Models\GiftCard;
use App\Services\Admin\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * A gift card is given up. The buyer backing out of Stripe or of the payment link, a purchase that could
 * not start and the 48-hour sweep (ReleaseTickets) take one that nobody has paid for; the owner takes one
 * that is issued or under review as well. The card is read again under its lock, so none of them takes
 * back a card that was paid for a moment ago. No money moves and nobody is mailed.
 */
final class CancelGiftCard
{
    /**
     * @param  string  $context  how the audit line says it: guest_abandon, payment_url_abandon, auto_expire, sales_tab
     * @param  bool  $evenIfPaid  the owner's own Cancel
     * @return bool whether this call is what cancelled it
     */
    public function handle(GiftCard $giftCard, string $context, ?int $userId = null, bool $evenIfPaid = false): bool
    {
        $previous = DB::transaction(function () use ($giftCard, $evenIfPaid): ?string {
            $locked = GiftCard::lockForUpdate()->find($giftCard->id);

            if (! $locked || ! in_array($locked->status, $evenIfPaid ? ['unpaid', 'active', 'amount_mismatch'] : ['unpaid'], true)) {
                return null;
            }

            $previous = $locked->status;
            $locked->status = 'cancelled';
            $locked->save();

            return $previous;
        });

        if ($previous === null) {
            return false;
        }

        AuditService::log(AuditService::GIFT_CARD_CANCELLED, $userId, 'GiftCard', $giftCard->id,
            ['status' => $previous], ['status' => 'cancelled'], $context.':role_id:'.$giftCard->role_id);

        return true;
    }
}
