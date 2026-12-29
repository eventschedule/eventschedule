<?php

namespace App\Actions\GiftCards;

use App\Exceptions\BusinessException;
use App\Exceptions\InvoiceMayExistException;
use App\Models\GiftCard;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Payments\GiftCardPayment;
use Illuminate\Support\Str;

/**
 * Somebody buys a gift card: the unpaid card, and the page they pay for it on. It is issued when the
 * payment's own word comes (SettleGiftCard), never here. A purchase that could not start gives its card up,
 * unless there may be an invoice for it all the same: that can be paid, and is found when it is.
 */
final class BuyGiftCard
{
    public function __construct(private readonly GiftCardPayment $payment, private readonly CancelGiftCard $cancel) {}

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

        try {
            return $this->whereItIsPaid($input->role, $giftCard);
        } catch (InvoiceMayExistException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // The buyer was sent nowhere and there is nothing they could pay.
            $this->cancel->handle($giftCard, 'checkout_failed');

            throw $e;
        }
    }

    private function whereItIsPaid(Role $role, GiftCard $giftCard): string
    {
        return match ($giftCard->payment_method) {
            'stripe' => $this->payment->stripePage($role, $giftCard),
            'invoiceninja' => $this->payment->invoicePage($role, $giftCard),
            'payment_url' => $role->user->payment_url,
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
