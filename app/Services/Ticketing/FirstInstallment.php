<?php

namespace App\Services\Ticketing;

use App\Models\SaleInstallment;
use App\Services\InstallmentService;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;

/**
 * The first part of a payment plan, which is paid in Stripe Checkout by the buyer and is never
 * charged to a saved card.
 *
 * It is `processing` from the moment it is created, and its webhook is what settles it. When that
 * webhook is lost (or the install has none) nothing here knows whether the money moved, and the one
 * thing that must not happen is to take it again: charging the card Checkout saved would be a second
 * charge, under an idempotency key Stripe has never seen. Stripe does know, so it is asked, about the
 * payment Checkout made, and the answer is settled as the webhook would have settled it. A webhook
 * that comes after carries the same payment and changes nothing.
 *
 * Only an answer that contradicts the plan (another amount, another currency, money given back) is
 * put before a person. A plan parked like that goes on hold after a week, so not being able to ask,
 * or being told nothing was paid, never parks it.
 *
 * FirstInstallmentTest holds each.
 */
final class FirstInstallment
{
    /** The payment was made, and is settled. */
    public const SETTLED = 'settled';

    /** Nothing was paid, as far as anybody knows. */
    public const UNPAID = 'unpaid';

    /** Stripe could not be asked. */
    public const UNREADABLE = 'unreadable';

    /** Stripe says something the plan does not, and a person has to look. */
    public const CONTRADICTED = 'contradicted';

    /** The statuses a first part waits in. `scheduled` is what an older version turned `processing` into. */
    private const WAITING = ['processing', 'scheduled'];

    /** How long the webhook is given, as ChargeInstallments gives a charge of its own. */
    private const WAIT_HOURS = 6;

    /** After which nobody asks any more. */
    private const ASK_FOR_DAYS = 30;

    /** How long a question that got no answer is put again at every run. */
    private const KEEP_ASKING_DAYS = 3;

    public function __construct(private SaleInstallment $part) {}

    /**
     * The first parts to ask about now.
     *
     * @return Builder<SaleInstallment>
     */
    public static function toAskAbout(): Builder
    {
        return SaleInstallment::query()
            ->where('sequence', 1)
            ->whereIn('status', self::WAITING)
            ->whereBetween('created_at', [now()->subDays(self::ASK_FOR_DAYS), now()->subHours(self::WAIT_HOURS)])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->whereHas('plan', fn ($q) => $q->whereIn('status', ['active', 'delinquent']))
            ->with(['plan.sale.event.creatorRole'])
            ->orderBy('next_attempt_at')
            ->orderBy('id');
    }

    /** Whether nobody has settled or parked it yet. */
    public function isWaiting(): bool
    {
        return in_array($this->part->status, self::WAITING, true);
    }

    /** Whether its webhook may still be on the way. */
    public function maybeOnItsWay(): bool
    {
        return $this->part->status === 'processing' && $this->part->created_at?->isAfter(now()->subHours(self::WAIT_HOURS));
    }

    /**
     * Ask Stripe, and settle what was paid.
     *
     * @return string one of the four above
     */
    public function ask(): string
    {
        $payment = $this->payment();

        if (! $payment instanceof PaymentIntent) {
            return $payment;
        }

        if ($why = $this->contradiction($payment)) {
            return $this->park($payment, $why);
        }

        $outcome = app(InstallmentService::class)->settle($this->part->plan, $this->part, false, $this->received($payment), $payment->id, $payment);

        if (! in_array($outcome, ['settled', 'already_settled'], true)) {
            return self::UNPAID;
        }

        Log::warning('Settled the first payment of an installment plan that no webhook had reported', [
            'plan_id' => $this->part->sale_installment_plan_id,
            'reference' => $payment->id,
        ]);

        return self::SETTLED;
    }

    /**
     * When to ask next, after an answer that settled nothing: at the next run while Stripe cannot be
     * read, for a few days, and otherwise after as long again as the part has been waiting, so that a
     * checkout nobody finished is asked about a handful of times in all.
     */
    public function askAgain(string $answer): void
    {
        $waited = $this->part->created_at->diffInSeconds(now(), true);
        $soon = $answer === self::UNREADABLE && $waited < self::KEEP_ASKING_DAYS * 86400;

        SaleInstallment::whereKey($this->part->id)
            ->whereIn('status', self::WAITING)
            ->update(['next_attempt_at' => $soon ? null : now()->addSeconds((int) $waited)]);
    }

    /**
     * The payment Checkout made for this part, or why there is none to look at.
     *
     * The return from Stripe stamps the payment on the sale. A buyer who paid and never came back left
     * only the Checkout Session, which the checkout stored on the part itself (StripeGateway).
     */
    private function payment(): PaymentIntent|string
    {
        $plan = $this->part->plan;
        $stripe = app(InstallmentService::class);
        $paymentId = $this->reference('pi_', $plan->sale?->transaction_reference) ?? $this->reference('pi_', $this->part->transaction_reference);

        if (! $paymentId && $sessionId = $this->reference('cs_', $this->part->transaction_reference)) {
            $session = $stripe->retrieveCheckoutSession($plan, $sessionId);

            if (! $session) {
                return self::UNREADABLE;
            }

            $paymentId = $session->payment_status === 'paid' ? $session->payment_intent : null;
        }

        if (! $paymentId) {
            return self::UNPAID;
        }

        $payment = $stripe->retrievePaymentWithCharge($plan, $paymentId);

        if (! $payment) {
            return self::UNREADABLE;
        }

        // Another part's payment, or another sale's, says nothing about this one.
        $isItsOwn = (string) ($payment->metadata->installment_id ?? '') === UrlUtils::encodeId($this->part->id);

        return $isItsOwn && $payment->status === 'succeeded' ? $payment : self::UNPAID;
    }

    private function reference(string $kind, ?string $reference): ?string
    {
        return str_starts_with((string) $reference, $kind) ? $reference : null;
    }

    private function received(PaymentIntent $payment): float
    {
        return ($payment->amount_received ?? $payment->amount) / MoneyUtils::getSmallestUnitMultiplier($this->part->plan->currency);
    }

    private function contradiction(PaymentIntent $payment): ?string
    {
        $charge = $payment->latest_charge ?? null;

        return match (true) {
            strcasecmp((string) $payment->currency, $this->part->plan->currency) !== 0 => 'currency_mismatch',
            abs($this->received($payment) - (float) $this->part->amount) > 0.01 => 'amount_mismatch',
            is_object($charge) && ($charge->refunded || $charge->amount_refunded > 0) => 'refunded',
            default => null,
        };
    }

    private function park(PaymentIntent $payment, string $why): string
    {
        Log::error('The first payment of an installment plan contradicts the plan - NOT credited', [
            'plan_id' => $this->part->sale_installment_plan_id,
            'reference' => $payment->id,
            'reason' => $why,
        ]);

        // Never over a webhook that has settled it meanwhile.
        SaleInstallment::whereKey($this->part->id)
            ->whereIn('status', self::WAITING)
            ->update(['status' => 'awaiting_reconciliation', 'last_error' => $why, 'next_attempt_at' => null]);

        return self::CONTRADICTED;
    }
}
