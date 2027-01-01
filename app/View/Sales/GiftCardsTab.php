<?php

namespace App\View\Sales;

use App\Models\GiftCard;
use App\Models\User;
use App\Utils\UrlUtils;

/**
 * The Gift cards tab of /sales: every card the signed-in person's schedules sold, with where it was
 * spent. A page view-model of the Sales tab, moved from SaleAdminController::getGiftCardsData() with
 * its body unchanged but for the user, which the door now passes in (docs/REFACTOR_PLAN.md, Stage 4).
 */
final class GiftCardsTab
{
    public function load(User $user)
    {
        return GiftCard::whereIn('role_id', $user->manageableRoles()->pluck('id'))
            ->with(['role:id,name,subdomain', 'sales' => function ($q) {
                $q->where('is_deleted', false)->whereNotNull('gift_card_amount')->with('event:id,name');
            }])
            ->orderByDesc('id')
            ->get()
            ->map(function ($giftCard) {
                return [
                    'id' => UrlUtils::encodeId($giftCard->id),
                    'code' => $giftCard->formattedCode(),
                    'schedule' => $giftCard->role->name,
                    'purchaser_name' => $giftCard->purchaser_name,
                    'purchaser_email' => $giftCard->purchaser_email,
                    'recipient_name' => $giftCard->recipient_name,
                    'recipient_email' => $giftCard->recipient_email,
                    'message' => $giftCard->message,
                    'amount' => $giftCard->amount,
                    'remaining_amount' => $giftCard->remaining_amount,
                    'currency_code' => $giftCard->currency_code,
                    'status' => $giftCard->displayStatus(),
                    'payment_method' => $giftCard->payment_method,
                    'expires_at' => $giftCard->expires_at?->localDate(withWeekday: false, shortMonth: true),
                    'created_at' => $giftCard->created_at->localDate(withWeekday: false, shortMonth: true),
                    'view_url' => $giftCard->getViewUrl(),
                    'can_mark_paid' => in_array($giftCard->status, ['unpaid', 'amount_mismatch']),
                    'can_cancel' => in_array($giftCard->status, ['unpaid', 'active', 'amount_mismatch']),
                    'can_refund' => $giftCard->status === 'active',
                    'can_resend' => $giftCard->status === 'active',
                    'redemptions' => $giftCard->sales->sortByDesc('id')->values()->map(fn ($sale) => [
                        'event' => $sale->event->name ?? '-',
                        'date' => $sale->created_at->localDate(withWeekday: false, shortMonth: true),
                        'amount' => (float) $sale->gift_card_amount,
                        'status' => $sale->status,
                    ]),
                ];
            });
    }
}
