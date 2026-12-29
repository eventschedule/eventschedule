<?php

namespace App\Actions\GiftCards;

use App\Exceptions\BusinessException;
use App\Models\GiftCard;
use App\Services\Admin\AuditService;
use App\Services\Payments\GiftCardPayment;
use Illuminate\Support\Str;

/**
 * Somebody buys a gift card: the unpaid card, and the page they pay for it on. It is issued when the
 * payment's own word comes (SettleGiftCard), never here.
 */
final class BuyGiftCard
{
    public function __construct(private readonly GiftCardPayment $payment) {}

    /**
     * @return string the address the buyer goes to next
     *
     * @throws BusinessException when the schedule does not sell a card of that amount
     */
    public function handle(BuyGiftCardInput $input): string
    {
        if (! in_array($input->amount, array_map('floatval', $input->role->gift_card_amounts ?? []))) {
            throw new BusinessException(__('messages.gift_card_invalid_amount'));
        }

        $giftCard = $this->unpaidCard($input);

        AuditService::log(AuditService::GIFT_CARD_CREATED, $input->userId, 'GiftCard', $giftCard->id,
            null, null, 'role_id:'.$input->role->id);

        return match ($giftCard->payment_method) {
            'stripe' => $this->payment->stripePage($input->role, $giftCard),
            'invoiceninja' => $this->payment->invoicePage($input->role, $giftCard),
            'payment_url' => $input->role->user->payment_url,
            // Cash: the card stays unpaid until the owner marks it paid
            default => $giftCard->getViewUrl(),
        };
    }

    private function unpaidCard(BuyGiftCardInput $input): GiftCard
    {
        $role = $input->role;

        $giftCard = new GiftCard;
        $giftCard->role_id = $role->id;
        $giftCard->code = GiftCard::generateCode();
        $giftCard->secret = strtolower(Str::random(32));
        $giftCard->amount = $input->amount;
        $giftCard->remaining_amount = $input->amount;
        $giftCard->currency_code = strtoupper($role->gift_card_currency_code ?: 'USD');
        $giftCard->status = 'unpaid';
        $giftCard->payment_method = $role->gift_card_payment_method ?: 'cash';
        $giftCard->valid_days = $role->gift_card_valid_days;
        $giftCard->purchaser_name = $input->purchaserName;
        $giftCard->purchaser_email = $input->purchaserEmail;
        $giftCard->recipient_name = $input->recipientName;
        $giftCard->recipient_email = $input->recipientEmail;
        $giftCard->message = $input->message;
        $giftCard->save();

        return $giftCard;
    }
}
