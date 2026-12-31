<?php

namespace App\Actions\GiftCards;

use App\Models\GiftCard;
use App\Services\Admin\AuditService;
use App\Services\Admin\UsageTrackingService;
use App\Services\Mail\EmailService;
use App\Support\LostTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A gift card is paid for: Stripe's or Invoice Ninja's webhook, the payment link's return, or the
 * owner's Mark paid. The door has shown that the word is the provider's or the owner's own (the
 * signature, the account, the secret, the team).
 *
 * The card is read again under its lock, so it is issued and mailed once however many doors say so and
 * in whatever order. A payment that is not the card's amount or currency puts it up for review, which
 * only the owner ends. So does one for a card that was given up before it was ever issued (the buyer
 * backed out of Stripe and then paid after all, or paid an invoice after the 48-hour sweep): the money
 * is with the provider, and a card that stayed cancelled would say so to nobody. As in SaleSettlementService, what cannot be undone (the mail) and what could
 * break the transaction (the usage counter) come after the commit, and the audit row inside it: a
 * deadlock there fails out loud, and the provider asks again (PaymentDeadlockTest).
 */
final class SettleGiftCard
{
    /** Each provider rounds to its own smallest unit. */
    private const AMOUNT_TOLERANCE = 0.01;

    public function __construct(private readonly EmailService $mail) {}

    /** @return bool whether this call is what issued the card */
    public function handle(SettleGiftCardInput $input): bool
    {
        $issued = DB::transaction(function () use ($input): bool {
            $giftCard = GiftCard::lockForUpdate()->find($input->giftCard->id);

            if (! $giftCard) {
                return false;
            }

            if (! $input->afterReview && $giftCard->status === 'cancelled' && $giftCard->activated_at === null) {
                $this->putUpForReview($giftCard, $input, '_after_cancel');

                return false;
            }

            if (! in_array($giftCard->status, $input->afterReview ? ['unpaid', 'amount_mismatch'] : ['unpaid'], true)) {
                return false;
            }

            if (! $this->matches($giftCard, $input)) {
                $this->putUpForReview($giftCard, $input, '_amount_mismatch');

                return false;
            }

            $previous = $giftCard->status;
            $giftCard->activate($input->reference ?? ($giftCard->transaction_reference ?: $input->referenceIfNone));
            $this->audit($giftCard, $previous, $input->context, $input->userId);

            return true;
        }, LostTransaction::TRIES);

        if ($issued) {
            // The change was made to the locked copy. The mail first: a door that asks again is told the
            // card is issued, so what is not sent now is never sent.
            $this->mail->sendGiftCardEmails($input->giftCard->refresh());

            if ($input->usageMetric) {
                UsageTrackingService::track($input->usageMetric);
            }
        }

        return $issued;
    }

    private function matches(GiftCard $giftCard, SettleGiftCardInput $input): bool
    {
        return (! $input->currency || strcasecmp($input->currency, $giftCard->currency_code) === 0)
            && ($input->received === null || abs($input->received - (float) $giftCard->amount) <= self::AMOUNT_TOLERANCE);
    }

    private function putUpForReview(GiftCard $giftCard, SettleGiftCardInput $input, string $why): void
    {
        Log::error('Gift card payment to be looked at - card NOT activated', [
            'why' => ltrim($why, '_'),
            'gift_card_id' => $giftCard->id,
            'gateway' => $input->context,
            'expected_amount' => (float) $giftCard->amount,
            'received_amount' => $input->received,
            'expected_currency' => $giftCard->currency_code,
            'received_currency' => $input->currency,
            'reference' => $input->reference ?? $giftCard->transaction_reference,
        ]);

        $previous = $giftCard->status;
        $giftCard->status = 'amount_mismatch';
        if ($input->reference !== null) {
            $giftCard->transaction_reference = $input->reference;
        }
        $giftCard->save();

        $this->audit($giftCard, $previous, $input->context.$why, $input->userId);
    }

    private function audit(GiftCard $giftCard, string $previous, string $how, ?int $userId): void
    {
        AuditService::log(AuditService::GIFT_CARD_PAID, $userId, 'GiftCard', $giftCard->id,
            ['status' => $previous], ['status' => $giftCard->status], $how.':role_id:'.$giftCard->role_id);
    }
}
