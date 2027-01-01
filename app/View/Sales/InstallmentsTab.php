<?php

namespace App\View\Sales;

use App\Models\SaleInstallmentPlan;
use App\Models\User;

/**
 * The Installments tab of /sales. A page view-model of the Sales tab, moved from
 * SaleAdminController::getInstallmentsData() with its body unchanged but for the user, which the door
 * now passes in (docs/REFACTOR_PLAN.md, Stage 4).
 *
 * Scoped like the rest of this page: every event the signed-in user owns, across all of their
 * schedules. Two things it returns beyond the plan rows themselves:
 *
 * - Per-CURRENCY totals. /sales aggregates across schedules, so an organizer with a Rome event
 *   and a London one has two currencies and a single summed figure would simply be wrong. The
 *   gift-cards partial already solves this the same way.
 * - A cash-flow forecast by month, which is the thing an organizer selling months ahead
 *   actually wants to know and what turns this from a page you visit when something breaks
 *   into one you open on purpose.
 */
final class InstallmentsTab
{
    public function load(User $user): array
    {
        $plans = SaleInstallmentPlan::query()
            ->whereHas('sale', function ($q) use ($user) {
                $q->where('is_deleted', false)
                    ->whereHas('event', fn ($eq) => $eq->managedBy($user));
            })
            ->where(fn ($q) => $q
                // Paid sales only, matching SubscriptionsTab. An abandoned Stripe session
                // leaves an `active` plan on an `unpaid` sale, and without this it showed as a
                // live plan reading "On track, 0 / 4" and its scheduled rows inflated the
                // "Expected by month" forecast with money nobody ever committed to paying.
                ->whereHas('sale', fn ($sale) => $sale->where('status', 'paid'))
                // But for one whose first payment Stripe and the plan disagree about
                // (FirstInstallment), which only the organizer can look into.
                ->orWhereHas('installments', fn ($part) => $part->where('sequence', 1)->where('status', 'awaiting_reconciliation')))
            ->with(['installments', 'sale:id,name,email,event_id,secret', 'sale.event:id,name'])
            ->get();

        $rows = $plans->map(function ($plan) {
            $next = $plan->nextDueInstallment();
            $overdue = $plan->isDelinquent()
                || $plan->installments->contains(fn ($i) => $i->isOverdue());

            return [
                'name' => $plan->sale?->name,
                'email' => $plan->sale?->email,
                'event' => $plan->sale?->event?->name,
                'currency' => $plan->currency,
                'progress' => $plan->paidCount().' / '.$plan->installment_count,
                'collected' => (float) $plan->amount_paid,
                'outstanding' => $plan->amountRemaining(),
                'next_due' => $next?->due_at?->localDate(withWeekday: false, shortMonth: true),
                'next_amount' => $next ? (float) $next->amount : null,
                // 'delinquent' is a schema value; the organizer reads "overdue".
                'status' => $plan->status === 'delinquent' ? 'overdue' : $plan->status,
                'is_overdue' => $overdue,
                'card' => $plan->card_brand && $plan->card_last4
                    ? __('messages.installment_card_on_file', ['brand' => ucfirst($plan->card_brand), 'last4' => $plan->card_last4])
                    : null,
                'card_expiring' => $plan->cardExpiresBeforeFinalPayment(),
                'error' => $next?->humanErrorKey() ? __($next->humanErrorKey()) : null,
                // Money that arrived and could not be applied to a row: an overpayment, or a
                // payment for a plan that had already been cancelled. It is deliberately never
                // auto-applied, so it sits here until the organizer looks. Without this it was
                // written to the database and read by nothing.
                'unmatched' => (float) $plan->unmatched_amount > 0 ? (float) $plan->unmatched_amount : null,
                // A charge whose outcome we never learned. Not retried on purpose: a retry after
                // Stripe's idempotency key expires is how a timeout becomes a double charge, so
                // the resolution is a human comparing the reference against their dashboard.
                'needs_check' => $plan->installments
                    ->where('status', 'awaiting_reconciliation')
                    ->isNotEmpty(),
                // Every payment reference, one per charge. Refunding the sale walks these
                // rather than sales.transaction_reference, which is a single id and cannot
                // identify N charges - and they stay listed so an organizer can still reconcile
                // any leg by hand against their own dashboard.
                'payments' => $plan->installments->map(fn ($i) => [
                    'sequence' => $i->sequence,
                    'amount' => (float) $i->amount,
                    'due_at' => $i->due_at?->localDate(withWeekday: false, shortMonth: true),
                    'status' => $i->status,
                    'reference' => $i->transaction_reference,
                ])->values(),
            ];
        })
            // An action queue, not a ledger: the rows that need doing something about come first.
            // Money that arrived and could not be applied, and a charge with no known outcome,
            // outrank an overdue payment - they are the two the organizer alone can resolve.
            ->sortBy(fn ($r) => [
                $r['unmatched'] || $r['needs_check'] ? 0 : 1,
                $r['is_overdue'] ? 0 : 1,
                $r['next_due'] ?? '9999',
            ])
            ->values();

        $totals = $plans->groupBy('currency')->map(fn ($group, $currency) => [
            'currency' => $currency,
            'count' => $group->count(),
            'collected' => (float) $group->sum(fn ($p) => (float) $p->amount_paid),
            'outstanding' => (float) $group->sum(fn ($p) => $p->amountRemaining()),
        ])->values();

        // Everything still owed, not merely everything still on schedule. Filtering to 'scheduled'
        // silently dropped overdue and parked payments out of the figure the organizer plans
        // against, so a plan going wrong made the forecast look better rather than worse.
        $forecast = $plans->flatMap(fn ($p) => $p->installments
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->map(fn ($i) => [
                'month' => $i->due_at?->format('Y-m'),
                'label' => $i->due_at?->format('M Y'),
                'amount' => (float) $i->amount,
                'currency' => $p->currency,
            ]))
            ->filter(fn ($r) => $r['month'] !== null)
            ->groupBy(fn ($r) => $r['currency'].'|'.$r['month'])
            ->map(fn ($group) => [
                'month' => $group->first()['month'],
                'label' => $group->first()['label'],
                'currency' => $group->first()['currency'],
                'amount' => $group->sum('amount'),
                'count' => $group->count(),
            ])
            // By the month itself. Sorted by its label, "Dec 2026" came before "Nov 2026" and
            // "Jan 2027" before both: the forecast read in the order of the alphabet.
            ->sortBy(fn ($r) => $r['month'].'|'.$r['currency'])
            ->values();

        return [
            'installments' => $rows,
            'installmentTotals' => $totals,
            'installmentForecast' => $forecast,
        ];
    }
}
