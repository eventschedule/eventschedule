<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One scheduled payment within a plan. Installment 1 is taken at checkout; the rest are charged
 * off-session by app:charge-installments.
 *
 * Its status is an enum widened by a raw ALTER TABLE, which Larastan's migration reader does not see.
 *
 * @property string $status
 */
class SaleInstallment extends Model
{
    /**
     * Retry backoff in days after a genuine decline, indexed by attempt number.
     *
     * Three retries spanning nine days: the first charge on the due date, then +1, +3 and +5.
     */
    public const RETRY_DAYS = [1, 3, 5];

    /**
     * Total attempts before the plan goes on hold - the initial charge plus one per RETRY_DAYS
     * entry.
     *
     * Must stay at 1 + count(RETRY_DAYS); a constant expression cannot call count(), so
     * InstallmentScheduleTest pins the relationship instead. It was 3, which stopped the ladder
     * after two retries on day four and left RETRY_DAYS[2] as dead config - four days, not the
     * nine the buyer-facing copy promised.
     */
    public const MAX_ATTEMPTS = 4;

    protected $fillable = [
        'sale_installment_plan_id',
        'sequence',
        'amount',
        'due_at',
        'status',
        'paid_at',
        'transaction_reference',
        'attempts',
        'next_attempt_at',
        'last_error',
        'reminder_sent_at',
        'failed_notice_sent_at',
    ];

    protected $casts = [
        'sequence' => 'integer',
        'attempts' => 'integer',
        'due_at' => 'datetime',
        'next_attempt_at' => 'datetime',
        'paid_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'failed_notice_sent_at' => 'datetime',
    ];

    // `amount` is deliberately uncast - see the note in SaleInstallmentPlan.

    /**
     * Refund attempts against THIS leg's own charge.
     *
     * A plan is N separate PaymentIntents, so a refund is metered per leg rather than against the
     * sale's balance - and this relation is what lets a retried plan refund skip the legs it has
     * already claimed instead of aborting on the first one.
     *
     * @return HasMany<SaleRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(SaleRefund::class, 'sale_installment_id');
    }

    /** @return BelongsTo<SaleInstallmentPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaleInstallmentPlan::class, 'sale_installment_plan_id');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isOverdue(): bool
    {
        return ! in_array($this->status, ['paid', 'cancelled'], true)
            && $this->due_at
            && $this->due_at->isPast();
    }

    /**
     * Whether the cron may still retry this automatically. An SCA challenge is deliberately NOT
     * retryable: it fails identically every time, so the only way forward is the buyer opening
     * the payment link.
     */
    public function canRetry(): bool
    {
        return $this->status === 'scheduled' && $this->attempts < self::MAX_ATTEMPTS;
    }

    /**
     * Maps a Stripe decline code to a short phrase an organizer can act on. Never show
     * `last_error` raw: "Waiting for the buyer to confirm with their bank" and "Card declined"
     * call for completely different responses, and the raw string buries the difference.
     */
    public function humanErrorKey(): ?string
    {
        // Keyed on the RECORDED REASON, not on the status. `awaiting_customer` is reached both by
        // an SCA challenge and by the organizer revoking Stripe access, and reporting the latter
        // as "waiting for the buyer to confirm with their bank" sent organizers chasing a buyer
        // who had done nothing wrong while their own Stripe connection was the problem.
        if ($this->last_error === 'connect_revoked') {
            return 'messages.installment_error_connect_revoked';
        }

        if ($this->status === 'awaiting_reconciliation') {
            return 'messages.installment_error_reconcile';
        }

        if ($this->status === 'awaiting_customer') {
            return 'messages.installment_error_auth';
        }

        if (! $this->last_error) {
            return null;
        }

        return match (true) {
            str_contains($this->last_error, 'expired_card') => 'messages.installment_error_expired',
            str_contains($this->last_error, 'insufficient_funds') => 'messages.installment_error_funds',
            default => 'messages.installment_error_declined',
        };
    }
}
