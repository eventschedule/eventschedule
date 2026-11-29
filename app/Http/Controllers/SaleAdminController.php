<?php

namespace App\Http\Controllers;

use App\Jobs\SendFeedbackEmail;
use App\Mail\FeedbackRequest;
use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleInstallmentPlan;
use App\Models\SaleTicket;
use App\Models\SeatingSeat;
use App\Models\TicketWaitlist;
use App\Services\AuditService;
use App\Services\EmailService;
use App\Services\Payments\PaymentGatewayDriver;
use App\Services\RoleMailerService;
use App\Services\SaleRefundResult;
use App\Services\SaleRefundService;
use App\Services\UsageTrackingService;
use App\Traits\HandlesSaleStatusActions;
use App\Utils\CsvUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class SaleAdminController extends Controller
{
    use HandlesSaleStatusActions;

    /** Orders a page of the Sales tab shows. */
    public const SALES_PER_PAGE = 20;

    public function sales()
    {
        $filter = strtolower(request()->filter ?? '');
        $includePast = request()->query('include_past') == 1;
        $query = $this->salesQuery($filter, includePast: $includePast);

        $sortBy = request()->get('sort_by', '');
        $sortDir = strtolower(request()->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSortColumns = ['name', 'status', 'created_at', 'payment_amount', 'transaction_reference', 'event_name'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = '';
        }

        $count = $query->count();

        if ($sortBy) {
            if ($sortBy === 'event_name') {
                $query->orderBy(
                    Event::select('name')->whereColumn('events.id', 'sales.event_id'),
                    $sortDir
                );
            } else {
                $query->orderBy($sortBy, $sortDir);
            }
        } else {
            // Newest first by the day the row prints (created_at), id breaking a tie, so the
            // dates read down in order even where a sale was imported or backfilled later.
            $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');
        }

        // Twenty a page, as the design draws it: fifty made the page almost four screens long.
        $sales = $query->paginate(self::SALES_PER_PAGE, ['*'], 'page')->withQueryString();

        // Eager-load guest sales for grouped primaries
        $sales->load(['guestSales' => function ($q) {
            $q->where('is_deleted', false)->with('saleTickets.ticket', 'feedback');
        }]);

        // Derive group counts from eager-loaded guests
        $groupCounts = $sales->filter(fn ($s) => $s->isPrimarySale())
            ->mapWithKeys(fn ($s) => [$s->id => $s->guestSales->count()])
            ->filter(fn ($count) => $count > 0);

        if (request()->ajax()) {
            $user = auth()->user();
            $tab = request()->query('tab');
            if ($tab === 'feedback') {
                $hasPro = $user->manageableRoles()->contains(fn ($role) => $role->isPro());
                if (! $hasPro) {
                    abort(403);
                }

                return view('ticket.feedback_table', $this->getFeedbackData());
            }

            return view('ticket.sales_table', compact('sales', 'groupCounts', 'sortBy', 'sortDir'))
                ->with('planBlockedRoles', $user->planBlockedRoles());
        } else {
            $user = auth()->user();
            $waitlistCount = TicketWaitlist::whereHas('event', fn ($q) => $q->managedBy($user))
                ->whereIn('status', ['waiting', 'notified'])->count();

            $waitlistEntries = collect();

            $hasPro = $user->manageableRoles()->contains(fn ($role) => $role->isPro());

            // Every list on this page is scoped by managedBy(), so a schedule the plan filter
            // dropped contributes nothing and the table falls through to "No sales found. Create
            // events to start selling tickets." Name the schedules instead of implying there is
            // nothing to see.
            $planBlockedRoles = $user->planBlockedRoles();

            $subscriptions = $this->getSubscriptionsData();
            $subscriptionsCount = $subscriptions->count();

            $giftCards = $this->getGiftCardsData();
            $giftCardsCount = $giftCards->count();

            $installmentData = $this->getInstallmentsData();
            $installments = $installmentData['installments'];
            $installmentsCount = $installments->count();
            $installmentTotals = $installmentData['installmentTotals'];
            $installmentForecast = $installmentData['installmentForecast'];

            return view('ticket.sales', compact('sales', 'count', 'waitlistCount', 'waitlistEntries', 'hasPro', 'planBlockedRoles', 'groupCounts', 'sortBy', 'sortDir', 'subscriptions', 'subscriptionsCount', 'giftCards', 'giftCardsCount', 'installments', 'installmentsCount', 'installmentTotals', 'installmentForecast'));
        }
    }

    /**
     * Build the rows for the Gift cards tab: every card sold on schedules the
     * user owns, its balance, and where it has been redeemed.
     */
    private function getGiftCardsData()
    {
        $user = auth()->user();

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
                    'expires_at' => $giftCard->expires_at ? $giftCard->expires_at->format('M j, Y') : null,
                    'created_at' => $giftCard->created_at->format('M j, Y'),
                    'view_url' => $giftCard->getViewUrl(),
                    'can_mark_paid' => in_array($giftCard->status, ['unpaid', 'amount_mismatch']),
                    'can_cancel' => in_array($giftCard->status, ['unpaid', 'active', 'amount_mismatch']),
                    'can_refund' => $giftCard->status === 'active',
                    'can_resend' => $giftCard->status === 'active',
                    'redemptions' => $giftCard->sales->sortByDesc('id')->values()->map(fn ($sale) => [
                        'event' => $sale->event?->name ?? '-',
                        'date' => $sale->created_at->format('M j, Y'),
                        'amount' => (float) $sale->gift_card_amount,
                        'status' => $sale->status,
                    ]),
                ];
            });
    }

    /**
     * Build the per-subscriber subscription/pass usage rows for the Subscriptions
     * tab: who holds a pass, how many visits they've used, and at which events.
     */
    private function getSubscriptionsData()
    {
        $user = auth()->user();

        $saleTickets = SaleTicket::whereHas('ticket', fn ($q) => $q->where('is_pass', true))
            ->whereHas('sale', function ($q) use ($user) {
                $q->where('is_deleted', false)
                    ->where('status', 'paid')
                    ->whereHas('event', fn ($eq) => $eq->managedBy($user));
            })
            ->with(['sale:id,name,email,event_id,secret', 'ticket:id,type,pass_usage_type,pass_max_uses'])
            ->get();

        // Resolve names for every event referenced in a usage log, in one query.
        $eventIds = $saleTickets->flatMap(fn ($st) => collect($st->pass_usages ?? [])
            ->map(fn ($u) => (int) ($u['event_id'] ?? 0)))->filter()->unique();
        $eventNames = Event::whereIn('id', $eventIds)->pluck('name', 'id');

        return $saleTickets->map(function ($st) use ($eventNames) {
            $usages = collect($st->pass_usages ?? [])->sortByDesc('at')->values();
            $count = $usages->count();
            $type = $st->ticket->pass_usage_type;
            $max = $st->ticket->pass_max_uses;

            if ($type === 'total' && $max) {
                $limitLabel = $count.' / '.$max;
            } else {
                $limitLabel = trans_choice('messages.visits_count', $count, ['count' => $count]);
            }

            if ($st->passIsExpired()) {
                $status = 'expired';
            } elseif ($type === 'total' && $max && $count >= $max) {
                $status = 'used_up';
            } else {
                $status = 'active';
            }

            return [
                'name' => $st->sale->name,
                'email' => $st->sale->email,
                'ticket_type' => $st->ticket->type,
                'limit_label' => $limitLabel,
                'expires_at' => $st->pass_expires_at ? $st->pass_expires_at->format('M j, Y') : null,
                'status' => $status,
                'ticket_url' => route('ticket.view', [
                    'event_id' => UrlUtils::encodeId($st->sale->event_id),
                    'secret' => $st->sale->secret,
                ]),
                'usages' => $usages->map(fn ($u) => [
                    'event' => $eventNames[(int) ($u['event_id'] ?? 0)] ?? '—',
                    'date' => $u['date'] ?? '',
                    'time' => isset($u['at']) ? Carbon::createFromTimestamp((int) $u['at'])->format('M j, g:i A') : '',
                    'kind' => match ($u['kind'] ?? 'redemption') {
                        'booking' => 'booked',
                        'forfeited' => 'forfeited',
                        default => 'attended',
                    },
                ])->values(),
            ];
        })->sortBy('name')->values();
    }

    /**
     * The Installments tab.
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
    private function getInstallmentsData(): array
    {
        $user = auth()->user();

        $plans = SaleInstallmentPlan::query()
            ->whereHas('sale', function ($q) use ($user) {
                // Paid sales only, matching getSubscriptionsData(). An abandoned Stripe session
                // leaves an `active` plan on an `unpaid` sale, and without this it showed as a
                // live plan reading "On track, 0 / 4" and its scheduled rows inflated the
                // "Expected by month" forecast with money nobody ever committed to paying.
                $q->where('is_deleted', false)
                    ->where('status', 'paid')
                    ->whereHas('event', fn ($eq) => $eq->managedBy($user));
            })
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
                'next_due' => $next?->due_at?->format('M j, Y'),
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
                    'due_at' => $i->due_at?->format('M j, Y'),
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
            ->filter(fn ($r) => $r['month'])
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

    private function salesQuery(?string $filter, bool $primaryOnly = true, bool $includePast = false)
    {
        $user = auth()->user();

        // event.user, not just event.creatorRole: sales_table.blade.php calls
        // PaymentGatewayDriver::referenceUrl() once per row, and PayPal's is the first that has to
        // read the OWNER (for the sandbox flag, which decides whether the deep link points at
        // paypal.com or sandbox.paypal.com). Without this it lazy-loads the owner per row.
        // event.roles: a row names its event's venue and links its page, and Event::venue and the
        // guest URL each load the event's schedules when they are not there (PageQueryScalingTest).
        $query = Sale::with('event.creatorRole', 'event.user', 'event.roles', 'saleTickets.ticket', 'promoCode', 'feedback', 'refunds', 'installmentPlan')
            ->where('is_deleted', false)
            ->whereHas('event', fn ($query) => $query->managedBy($user));

        if (! $includePast) {
            $query->where(function ($q) {
                $q->where(function ($q2) {
                    $q2->where('event_date', '>=', now()->subDay()->startOfDay())
                        ->whereHas('event', function ($eq) {
                            $eq->where('starts_at', '>=', now()->subDay()->startOfDay());
                        });
                })->orWhereHas('event', function ($eq) {
                    $eq->where('duration', '>=', 24)
                        ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                });
            });
        }

        if ($primaryOnly) {
            $query->where(function ($q) {
                $q->whereNull('group_id')
                    ->orWhereColumn('group_id', 'id');
            });
        }

        if ($filter) {
            $query->where(function ($q) use ($filter, $primaryOnly) {
                $q->where('status', 'LIKE', "%{$filter}%")
                    ->orWhere('transaction_reference', 'LIKE', "%{$filter}%")
                    ->orWhere('email', 'LIKE', "%{$filter}%")
                    ->orWhere('name', 'LIKE', "%{$filter}%")
                    ->orWhere('phone', 'LIKE', "%{$filter}%")
                    ->orWhereHas('event', function ($q) use ($filter) {
                        $q->where('name', 'LIKE', "%{$filter}%");
                    });

                if ($primaryOnly) {
                    $q->orWhereExists(function ($sub) use ($filter) {
                        $sub->select(DB::raw(1))
                            ->from('sales as guest')
                            ->whereColumn('guest.group_id', 'sales.id')
                            ->whereColumn('guest.id', '!=', 'guest.group_id')
                            ->where('guest.is_deleted', false)
                            ->where(function ($gq) use ($filter) {
                                $gq->where('guest.name', 'LIKE', "%{$filter}%")
                                    ->orWhere('guest.email', 'LIKE', "%{$filter}%")
                                    ->orWhere('guest.phone', 'LIKE', "%{$filter}%");
                            });
                    });
                }
            });
        }

        return $query;
    }

    private function getFeedbackData()
    {
        $user = auth()->user();

        // --- Submitted feedback (existing) ---
        $sortBy = request()->get('sort_by', 'created_at');
        $sortDir = strtolower(request()->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSortColumns = ['rating', 'created_at', 'event_date', 'event_name', 'attendee_name'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'created_at';
        }

        $feedbackQuery = EventFeedback::whereHas('event', fn ($q) => $q->managedBy($user))
            ->whereHas('sale', fn ($q) => $q->where('is_deleted', false))
            ->with(['event', 'sale']);

        if ($sortBy === 'event_name') {
            $feedbackQuery->orderBy(
                Event::select('name')->whereColumn('events.id', 'event_feedbacks.event_id'),
                $sortDir
            );
        } elseif ($sortBy === 'attendee_name') {
            $feedbackQuery->orderBy(
                Sale::select('name')->whereColumn('sales.id', 'event_feedbacks.sale_id'),
                $sortDir
            );
        } else {
            $feedbackQuery->orderBy($sortBy, $sortDir);
        }

        $feedbacks = $feedbackQuery->paginate(50, ['*'], 'feedback_page')->withQueryString();

        $stats = EventFeedback::whereHas('event', fn ($q) => $q->managedBy($user))
            ->whereHas('sale', fn ($q) => $q->where('is_deleted', false)->where('status', 'paid'))
            ->selectRaw('COUNT(*) as feedback_count, AVG(rating) as avg_rating')
            ->first();

        $feedbackCount = $stats->feedback_count;
        $averageRating = $stats->avg_rating ? round($stats->avg_rating, 1) : null;

        $totalEligibleSales = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->where(function ($q) {
                $q->where(fn ($q2) => $q2->whereNotNull('feedback_sent_at')->where('feedback_sent_at', '>', '2000-01-02'))
                    ->orWhereHas('feedback');
            })
            ->whereHas('event', fn ($q) => $q->managedBy($user))
            ->count();

        $responseRate = $totalEligibleSales > 0 ? round(($feedbackCount / $totalEligibleSales) * 100) : 0;

        // --- Pending sales (eligible but not yet sent) ---
        // Pre-load roles by subdomain for eligibility checks (mirrors SendFeedbackRequests command)
        $rolesBySubdomain = Role::where('is_deleted', false)
            ->get()
            ->filter(fn ($r) => $r->isPro())
            ->keyBy('subdomain');

        $pendingSales = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->whereNull('feedback_sent_at')
            ->whereDoesntHave('feedback')
            ->where(fn ($q) => $q->whereNull('group_id')->orWhereColumn('group_id', 'id'))
            ->excludeTestEmails()
            ->whereHas('event', fn ($q) => $q->managedBy($user))
            ->with(['event.creatorRole'])
            ->get();

        $pendingGroups = collect();
        $nextSendAt = null;

        foreach ($pendingSales as $sale) {
            $event = $sale->event;
            if (! $event) {
                continue;
            }

            // Resolve role from sale's subdomain (same as command)
            $saleRole = $rolesBySubdomain->get($sale->subdomain);
            if (! $saleRole) {
                continue;
            }

            if (is_demo_role($saleRole)) {
                continue;
            }

            // Check email sending capability (same as command)
            if (config('app.hosted')) {
                if (! $saleRole->hasEmailSettings()) {
                    continue;
                }
            } else {
                $mailer = config('mail.default');
                if (in_array($mailer, ['log', 'array'])) {
                    continue;
                }
            }

            // Check feedback enabled using event's own setting or role fallback
            if (! is_null($event->feedback_enabled)) {
                if (! $event->feedback_enabled) {
                    continue;
                }
            } else {
                if (! $saleRole->feedback_enabled) {
                    continue;
                }
            }

            $endDateTime = $event->getEndDateTime($sale->event_date, true, $event->scheduleTimezone());
            if ($endDateTime->isFuture() || $endDateTime->copy()->addDays(30)->isPast()) {
                continue;
            }

            $delayHours = (int) ($saleRole->feedback_delay_hours ?? 24);
            $estimatedSendAt = $endDateTime->copy()->addHours($delayHours);

            // Ceil to next hour boundary (cron runs hourly)
            if ($estimatedSendAt->minute > 0 || $estimatedSendAt->second > 0) {
                $estimatedSendAt->startOfHour()->addHour();
            }

            $groupKey = $event->id.'-'.($sale->event_date ?? 'default');

            if (! $pendingGroups->has($groupKey)) {
                $pendingGroups[$groupKey] = (object) [
                    'event_name' => $event->name,
                    'event_date' => $sale->event_date,
                    'estimated_send_at' => $estimatedSendAt,
                    'count' => 0,
                    'sales' => collect(),
                ];
            }

            $pendingGroups[$groupKey]->count++;
            if ($pendingGroups[$groupKey]->sales->count() < 100) {
                $pendingGroups[$groupKey]->sales->push($sale);
            }

            if (! $nextSendAt || $estimatedSendAt->lt($nextSendAt)) {
                $nextSendAt = $estimatedSendAt;
            }
        }

        $pendingGroups = $pendingGroups->sortBy('estimated_send_at')->values();
        $pendingCount = $pendingGroups->sum('count');
        $readyToSendCount = $pendingGroups->filter(fn ($g) => $g->estimated_send_at->isPast())->sum('count');

        // --- Sent awaiting response (exclude cancelled with sentinel date) ---
        $awaitingQuery = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->whereNotNull('feedback_sent_at')
            ->where('feedback_sent_at', '>', '2000-01-02')
            ->whereDoesntHave('feedback')
            ->whereHas('event', fn ($q) => $q->managedBy($user));

        $awaitingCount = $awaitingQuery->count();

        $awaitingSales = (clone $awaitingQuery)
            ->with('event')
            ->orderByDesc('feedback_sent_at')
            ->limit(50)
            ->get();

        // --- Excluded count (for debugging) ---
        // Only count exclusions for events that have feedback enabled
        $feedbackEnabledEventIds = $pendingGroups->flatMap(fn ($g) => $g->sales->pluck('event_id'))
            ->merge($awaitingSales->pluck('event_id'))
            ->unique();

        $excludedCount = 0;
        if ($feedbackEnabledEventIds->isNotEmpty()) {
            $excludedCount = Sale::where('status', 'paid')
                ->where('is_deleted', false)
                ->whereNull('feedback_sent_at')
                ->whereDoesntHave('feedback')
                ->whereIn('event_id', $feedbackEnabledEventIds)
                ->where(function ($q) {
                    $q->whereNull('email')
                        ->orWhere('email', '')
                        ->orWhere('email', 'like', '%@example.com')
                        ->orWhere('email', 'like', '%@example.org')
                        ->orWhere('email', 'like', '%@example.net')
                        ->orWhere('email', 'like', '%@test.com')
                        ->orWhere('email', 'like', '%@test.org')
                        ->orWhere('email', 'like', '%@test.net')
                        ->orWhere('email', 'like', '%@localhost')
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('group_id')
                                ->whereColumn('group_id', '!=', 'id');
                        });
                })
                ->count();
        }

        return compact(
            'feedbacks', 'feedbackCount', 'averageRating', 'responseRate', 'sortBy', 'sortDir',
            'pendingGroups', 'pendingCount', 'readyToSendCount', 'nextSendAt',
            'awaitingSales', 'awaitingCount',
            'excludedCount'
        );
    }

    public function sendFeedbackNow()
    {
        $user = auth()->user();
        $count = 0;

        $rolesBySubdomain = Role::where('is_deleted', false)
            ->get()
            ->filter(fn ($r) => $r->isPro())
            ->keyBy('subdomain');

        $pendingSales = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->whereNull('feedback_sent_at')
            ->whereDoesntHave('feedback')
            ->where(fn ($q) => $q->whereNull('group_id')->orWhereColumn('group_id', 'id'))
            ->excludeTestEmails()
            ->whereHas('event', fn ($q) => $q->managedBy($user))
            ->with(['event'])
            ->get();

        foreach ($pendingSales as $sale) {
            try {
                $event = $sale->event;
                if (! $event) {
                    continue;
                }

                $saleRole = $rolesBySubdomain->get($sale->subdomain);
                if (! $saleRole) {
                    continue;
                }

                if (is_demo_role($saleRole)) {
                    continue;
                }

                if (config('app.hosted')) {
                    if (! $saleRole->hasEmailSettings()) {
                        continue;
                    }
                } else {
                    $mailer = config('mail.default');
                    if (in_array($mailer, ['log', 'array'])) {
                        continue;
                    }
                }

                // Check feedback enabled
                if (! is_null($event->feedback_enabled)) {
                    if (! $event->feedback_enabled) {
                        continue;
                    }
                } else {
                    if (! $saleRole->feedback_enabled) {
                        continue;
                    }
                }

                $endDateTime = $event->getEndDateTime($sale->event_date, true, $event->scheduleTimezone());
                if ($endDateTime->isFuture() || $endDateTime->copy()->addDays(30)->isPast()) {
                    continue;
                }

                $delayHours = (int) ($saleRole->feedback_delay_hours ?? 24);
                if ($endDateTime->copy()->addHours($delayHours)->isFuture()) {
                    continue;
                }

                $sale->feedback_sent_at = now();
                $sale->save();

                SendFeedbackEmail::dispatch(
                    $sale->id,
                    $event->id,
                    $saleRole->id,
                    $saleRole->language_code ?? app()->getLocale()
                );

                $count++;
            } catch (\Exception $e) {
                $sale->feedback_sent_at = null;
                $sale->save();
                report($e);
            }
        }

        return redirect()->route('sales', ['tab' => 'feedback'])->with('message', __('messages.feedback_sent_count', ['count' => $count]));
    }

    public function cancelFeedback()
    {
        $user = auth()->user();
        $count = 0;

        $rolesBySubdomain = Role::where('is_deleted', false)
            ->get()
            ->filter(fn ($r) => $r->isPro())
            ->keyBy('subdomain');

        $pendingSales = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->whereNull('feedback_sent_at')
            ->whereDoesntHave('feedback')
            ->where(fn ($q) => $q->whereNull('group_id')->orWhereColumn('group_id', 'id'))
            ->excludeTestEmails()
            ->whereHas('event', fn ($q) => $q->managedBy($user))
            ->with(['event'])
            ->get();

        // Use a sentinel date to distinguish cancelled from actually sent
        $cancelledAt = Carbon::create(2000, 1, 1);

        foreach ($pendingSales as $sale) {
            $event = $sale->event;
            if (! $event) {
                continue;
            }

            $saleRole = $rolesBySubdomain->get($sale->subdomain);
            if (! $saleRole || is_demo_role($saleRole)) {
                continue;
            }

            if (config('app.hosted')) {
                if (! $saleRole->hasEmailSettings()) {
                    continue;
                }
            } else {
                $mailer = config('mail.default');
                if (in_array($mailer, ['log', 'array'])) {
                    continue;
                }
            }

            if (! is_null($event->feedback_enabled)) {
                if (! $event->feedback_enabled) {
                    continue;
                }
            } elseif (! $saleRole->feedback_enabled) {
                continue;
            }

            // Only cancel feedback for events that have already ended
            $endDateTime = $event->getEndDateTime($sale->event_date, true, $event->scheduleTimezone());
            if ($endDateTime->isFuture() || $endDateTime->copy()->addDays(30)->isPast()) {
                continue;
            }

            $sale->feedback_sent_at = $cancelledAt;
            $sale->save();
            $count++;
        }

        return redirect()->route('sales', ['tab' => 'feedback'])->with('message', __('messages.feedback_cancelled_count', ['count' => $count]));
    }

    public function exportSales()
    {
        // Pro only. The export already carries Pro-only columns (promo code, discount, gift card,
        // check-in status, pass usage), and it needed no gate while only Pro schedules had sales to
        // export. $hasPro here is user-level on purpose, matching the Sales page it is reached from:
        // the export spans every schedule the user owns or administers, so a per-schedule check has
        // nothing to bind to. It is the same shape as the Feedback tab guard above.
        //
        // manageableRoles(), not roles(): the latter includes 'follower' pivots, so following any
        // Pro schedule used to unlock this export over your own free schedule's sales.
        $hasPro = auth()->user()->manageableRoles()->contains(fn ($role) => $role->isPro());

        if (! $hasPro) {
            abort(403);
        }

        $filter = strtolower(request()->filter ?? '');
        $includePast = request()->query('include_past') == 1;
        $sales = $this->salesQuery($filter, primaryOnly: false, includePast: $includePast)->with('promoterLink')->orderBy('created_at', 'DESC')->get();

        // First pass: collect unique custom field names
        $customFieldNames = [];
        foreach ($sales as $sale) {
            if ($sale->event->custom_fields && count($sale->event->custom_fields) > 0) {
                $fallbackIdx = 1;
                foreach ($sale->event->custom_fields as $fieldConfig) {
                    $idx = $fieldConfig['index'] ?? $fallbackIdx;
                    $fallbackIdx++;
                    if ($idx >= 1 && $idx <= 10 && ! in_array($fieldConfig['name'], $customFieldNames)) {
                        $customFieldNames[] = $fieldConfig['name'];
                    }
                }
            }
            foreach ($sale->saleTickets as $saleTicket) {
                if ($saleTicket->ticket && $saleTicket->ticket->custom_fields && count($saleTicket->ticket->custom_fields) > 0) {
                    $fallbackIdx = 1;
                    foreach ($saleTicket->ticket->custom_fields as $fieldConfig) {
                        $idx = $fieldConfig['index'] ?? $fallbackIdx;
                        $fallbackIdx++;
                        if ($idx >= 1 && $idx <= 10 && ! in_array($fieldConfig['name'], $customFieldNames)) {
                            $customFieldNames[] = $fieldConfig['name'];
                        }
                    }
                }
            }
        }

        // Allocated seats, batched once for the whole export rather than per line - this runs over
        // every sale the user owns. Pass seats carry no sale_ticket_id (the pass line is reused
        // across occurrences), so they are keyed by sale instead.
        $seatLabels = [];
        $seatedSaleIds = $sales->filter(fn ($s) => $s->event && $s->event->seating_plan_id)->pluck('id');

        // Chunked, because this export is not capped: a venue with a year of seated shows produces
        // an IN list long enough to run into max_allowed_packet, and one unbounded hydrate of every
        // seat row on top of the sales already held in memory.
        foreach ($seatedSaleIds->chunk(1000) as $chunk) {
            SeatingSeat::with(['section', 'seatingTable'])
                ->whereIn('sale_id', $chunk)
                ->orderBy('row_position')->orderBy('position')
                ->get()
                ->groupBy('sale_id')
                ->each(function ($group, $saleId) use (&$seatLabels) {
                    $seatLabels[$saleId] = $group->map(fn ($seat) => $seat->fullLabel())->filter()->implode(', ');
                });
        }

        $filename = 'sales-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($sales, $customFieldNames, $seatLabels) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            // Header row
            $headers = ['Name', 'Email', 'Phone', 'Event', 'Event Date', 'Tickets', 'Add-ons', 'Quantity', 'Amount', 'Currency', 'Promo Code', 'Discount', 'Gift Card', 'Gift Card Amount', 'Donation', 'Promoter', 'Transaction Reference', 'Payment Method', 'Status', 'Date', 'Group ID', 'Order ID', 'Check-in Status', 'Check-in Time', 'Pass Type', 'Pass Visits Used', 'Pass Expires', 'Seats'];
            $headers = array_merge($headers, $customFieldNames);
            fputcsv($handle, $headers);

            // Second pass: write data rows
            foreach ($sales as $sale) {
                $tickets = $sale->saleTickets->filter(fn ($st) => $st->ticket && ! $st->ticket->is_addon)->map(function ($st) {
                    return ($st->ticket->type ?: '').' x'.$st->quantity;
                })->implode(', ');

                $addons = $sale->saleTickets->filter(fn ($st) => $st->ticket && $st->ticket->is_addon)->map(function ($st) {
                    return ($st->ticket->type ?: '').' x'.$st->quantity;
                })->implode(', ');

                // Free-text cells (attendee-supplied or owner-supplied) are run
                // through CsvUtils::sanitizeCell to neutralize CSV/formula injection
                // when the export is opened in a spreadsheet app. App-formatted
                // numeric/date/encoded columns are left as-is.
                $row = [
                    CsvUtils::sanitizeCell($sale->name),
                    CsvUtils::sanitizeCell($sale->email),
                    CsvUtils::sanitizeCell($sale->phone),
                    CsvUtils::sanitizeCell($sale->event->name),
                    $sale->event_date,
                    CsvUtils::sanitizeCell($tickets),
                    CsvUtils::sanitizeCell($addons),
                    $sale->quantity(),
                    number_format($sale->payment_amount, 2, '.', ''),
                    $sale->event->ticket_currency_code,
                    CsvUtils::sanitizeCell($sale->promoCode ? $sale->promoCode->code : ''),
                    $sale->discount_amount ? number_format($sale->discount_amount, 2, '.', '') : '',
                    CsvUtils::sanitizeCell($sale->giftCard ? $sale->giftCard->formattedCode() : ''),
                    $sale->gift_card_amount ? number_format($sale->gift_card_amount, 2, '.', '') : '',
                    $sale->donation_amount ? number_format($sale->donation_amount, 2, '.', '') : '',
                    CsvUtils::sanitizeCell($sale->promoterLink?->name ?? ''),
                    CsvUtils::sanitizeCell($sale->transaction_reference),
                    CsvUtils::sanitizeCell($sale->payment_method),
                    $sale->status,
                    $sale->created_at->timezone($sale->event->creatorRole?->timezone ?? config('app.timezone'))->format('Y-m-d H:i'),
                    $sale->group_id ? UrlUtils::encodeId($sale->group_id) : '',
                    $sale->order_id ? UrlUtils::encodeId($sale->order_id) : '',
                ];

                // Check-in: find the first non-null timestamp across all SaleTicket seats
                $checkinTimestamp = null;
                foreach ($sale->saleTickets as $saleTicket) {
                    $seats = $saleTicket->seats ? json_decode($saleTicket->seats, true) : [];
                    if (is_array($seats)) {
                        foreach ($seats as $timestamp) {
                            if ($timestamp !== null && ($checkinTimestamp === null || $timestamp < $checkinTimestamp)) {
                                $checkinTimestamp = $timestamp;
                            }
                        }
                    }
                }
                $row[] = $checkinTimestamp !== null ? 'Yes' : 'No';
                $row[] = $checkinTimestamp !== null
                    ? Carbon::createFromTimestamp($checkinTimestamp)->timezone($sale->event->creatorRole?->timezone ?? config('app.timezone'))->format('Y-m-d H:i')
                    : '';

                // Pass / subscription columns
                $passSt = $sale->saleTickets->first(fn ($st) => $st->ticket && $st->ticket->is_pass);
                $row[] = $passSt ? $passSt->ticket->pass_usage_type : '';
                $row[] = $passSt ? $passSt->passUsageCount() : '';
                $row[] = ($passSt && $passSt->pass_expires_at) ? $passSt->pass_expires_at->format('Y-m-d') : '';

                // Allocated seats. Owner-authored labels, so sanitized like any other free text.
                $row[] = CsvUtils::sanitizeCell($seatLabels[$sale->id] ?? '');

                // Build custom field values
                $customValues = array_fill(0, count($customFieldNames), '');

                // Event-level custom fields
                if ($sale->event->custom_fields && count($sale->event->custom_fields) > 0) {
                    $fallbackIdx = 1;
                    foreach ($sale->event->custom_fields as $fieldConfig) {
                        $idx = $fieldConfig['index'] ?? $fallbackIdx;
                        $fallbackIdx++;
                        if ($idx >= 1 && $idx <= 10) {
                            $value = $sale->{"custom_value{$idx}"};
                            if ($value) {
                                $colIndex = array_search($fieldConfig['name'], $customFieldNames);
                                if ($colIndex !== false) {
                                    $customValues[$colIndex] = $value;
                                }
                            }
                        }
                    }
                }

                // Ticket-level custom fields
                foreach ($sale->saleTickets as $saleTicket) {
                    if (! $saleTicket->ticket || ! $saleTicket->ticket->custom_fields) {
                        continue;
                    }
                    $fallbackIdx = 1;
                    foreach ($saleTicket->ticket->custom_fields as $fieldConfig) {
                        $idx = $fieldConfig['index'] ?? $fallbackIdx;
                        $fallbackIdx++;
                        if ($idx >= 1 && $idx <= 10) {
                            $value = $saleTicket->{"custom_value{$idx}"};
                            if ($value) {
                                $colIndex = array_search($fieldConfig['name'], $customFieldNames);
                                if ($colIndex !== false) {
                                    if ($customValues[$colIndex] !== '') {
                                        $customValues[$colIndex] .= '; '.$value;
                                    } else {
                                        $customValues[$colIndex] = $value;
                                    }
                                }
                            }
                        }
                    }
                }

                $row = array_merge($row, array_map([CsvUtils::class, 'sanitizeCell'], $customValues));
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function handleAction(Request $request, $sale_id)
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));
        $user = auth()->user();

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $sale->event || ! $user->canViewEventData($sale->event)) {
            return response()->json(['error' => __('messages.unauthorized')], 403);
        }

        $statusActions = ['mark_paid', 'refund', 'cancel', 'delete'];

        // Every status change is the money rule, not only the refund: marking paid, cancelling
        // and deleting rewrite the event creator's sales, revenue and seats. See
        // userMayMoveMoneyOn(); GHSA-4pvq-gfvr-g847 was the three left on the read gate above.
        if (in_array($request->action, $statusActions, true) && ! $this->userMayMoveMoneyOn($sale, $user)) {
            return response()->json(['error' => __('messages.unauthorized')], 403);
        }

        // Block status-changing actions on non-primary grouped sales
        if ($sale->group_id && ! $sale->isPrimarySale()) {
            if (in_array($request->action, $statusActions)) {
                return response()->json(['error' => __('messages.error')], 403);
            }
        }

        // Each status-changing action re-fetches the sale under lockForUpdate and re-asserts its
        // precondition INSIDE the transaction. Without this, a concurrent transition (a webhook
        // marking the sale paid, or the ReleaseTickets cron expiring it) between this request's
        // read and its save would let a stale-status overwrite fire the Sale::booted restore hook
        // a second time - double-crediting a redeemed gift card (and misreporting analytics).
        // $previousStatus captures the locked pre-transition status for the audit log.
        $previousStatus = $sale->status;
        $actionPerformed = false;
        $refundResult = null;

        switch ($request->action) {
            case 'mark_paid':
                $prev = $this->markSalePaid($sale, __('messages.manual_payment'));
                if ($prev !== null) {
                    $previousStatus = $prev;
                    $actionPerformed = true;
                }
                break;

            case 'refund':
                // Validated rather than cast. `(float)` on an array is 1.0 in PHP 8 with no error,
                // so an unvalidated refund_amount[]=100 quietly refunds a dollar; the API path has
                // always validated its equivalent and these two must not disagree on a money route.
                try {
                    $request->validate([
                        'refund_amount' => 'sometimes|numeric|min:0.01',
                        // Charset-constrained, not just length-capped. This value is concatenated into the
                        // key sent as PayPal's PayPal-Request-Id header and Stripe's idempotency_key.
                        // Guzzle rejects CR/LF outright, so this is not header injection - but the
                        // InvalidArgumentException it throws is a plain \Throwable, which
                        // SaleRefundService's conservative arm PARKS. A parked claim holds its amount
                        // against refundableRemaining() for ever and is never retried, so one malformed
                        // call would take a sale out of the refund path permanently.
                        'idempotency_key' => ['sometimes', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.:-]+$/'],
                    ]);
                } catch (ValidationException $e) {
                    return response()->json(['error' => __('messages.refund_amount_invalid')], 422);
                }

                $refundResult = app(SaleRefundService::class)->refund(
                    $sale,
                    $request->filled('refund_amount') ? (float) $request->input('refund_amount') : null,
                    $user->id,
                    null,
                    null,
                    $request->input('idempotency_key'),
                );

                // The second clause is the belt-and-braces one. UNSUPPORTED normally means "this
                // rail never held any money", but the installment walk can also raise it after
                // some legs have already been refunded - and flipping the status there would hand
                // back every seat and the whole gift card on a sale we had just paid out on.
                if ($refundResult->shouldFallBackToStatusOnly() && ! $sale->refunds()->exists()) {
                    // Cash, an RSVP, or a sale marked paid by hand: nothing is held at a gateway,
                    // so this stays the status-only transition it has always been. The button that
                    // got here says "Mark as Refunded" rather than "Refund".
                    $prev = $this->refundSale($sale);
                    if ($prev !== null) {
                        $previousStatus = $prev;
                        $actionPerformed = true;
                    }
                    break;
                }

                if ($refundResult->status === SaleRefundResult::PARTIALLY_REFUNDED) {
                    // Deliberately NOT $actionPerformed. The sale is still paid, so it must not
                    // reach the sale.refunded webhook, the appointment cancellation mail, or
                    // Sale::booted's released branch - that branch hands back every seat, the whole
                    // promo redemption and the entire gift card, all of which assume the sale is
                    // dead. Audited here instead, since nothing below will do it.
                    AuditService::log(AuditService::SALE_REFUND, $user->id, 'Sale', $sale->id,
                        null,
                        ['refunded' => $refundResult->refund?->amount],
                        'partial_refund:event_id:'.$sale->event_id
                    );
                    break;
                }

                if ($refundResult->status === SaleRefundResult::REFUNDED) {
                    $actionPerformed = true;
                }
                break;

            case 'cancel':
                $prev = $this->cancelSale($sale);
                if ($prev !== null) {
                    $previousStatus = $prev;
                    $actionPerformed = true;
                }
                break;

            case 'delete':
                $prev = $this->deleteSale($sale);
                if ($prev !== null) {
                    $previousStatus = $prev;
                    $actionPerformed = true;
                }
                break;
        }

        // A refund that reached the gateway and did not move money must not report success. The
        // message is already translated and deliberately generic: SaleRefundService reported the
        // underlying exception to Sentry rather than handing it to an owner.
        if ($refundResult && ! $refundResult->moved() && ! $refundResult->shouldFallBackToStatusOnly()) {
            $status = in_array($refundResult->status, [
                SaleRefundResult::NEEDS_RECONCILIATION,
                SaleRefundResult::IN_PROGRESS,
            ], true) ? 409 : 422;

            if ($request->ajax()) {
                return response()->json(['error' => $refundResult->message ?? __('messages.error')], $status);
            }

            return back()->with('error', $refundResult->message ?? __('messages.error'));
        }

        // Reflect the committed status change on the outer instance for the audit/webhook/email below.
        if ($actionPerformed) {
            $sale->refresh();
        }

        // Appointment bookings cancelled/refunded from the generic Sales page: tell the guest
        // (every appointment-native cancel path does) and remind the owner to refund real money.
        // Only when the booking was still live: 'delete' reports success even for an already
        // cancelled/refunded/expired sale, which would otherwise re-send the cancellation email.
        if ($actionPerformed
            && in_array($request->action, ['cancel', 'refund', 'delete'], true)
            && ! in_array($previousStatus, ['cancelled', 'refunded', 'expired'], true)
            && $sale->event?->appointment_type_id) {
            $wasPaidMoney = $previousStatus === 'paid' && (float) $sale->payment_amount > 0;
            app(EmailService::class)->sendAppointmentGuestCancellation($sale);
            if ($wasPaidMoney && $request->action !== 'refund') {
                // A refund action means the owner is already handling the money; cancel/delete get the reminder.
                app(EmailService::class)->sendAppointmentOwnerCancellation($sale, true);
            }
        }

        if ($actionPerformed) {
            $auditAction = match ($request->action) {
                'refund' => AuditService::SALE_REFUND,
                default => AuditService::SALE_CHECKIN,
            };
            AuditService::log($auditAction, $user->id, 'Sale', $sale->id,
                ['status' => $previousStatus],
                ['status' => $sale->status],
                $request->action.':event_id:'.$sale->event_id
            );

            $webhookEvent = match ($request->action) {
                'mark_paid' => 'sale.paid',
                'refund' => 'sale.refunded',
                'cancel' => 'sale.cancelled',
                default => null,
            };
            if ($webhookEvent) {
                $this->dispatchSaleWebhookAcrossOrder($webhookEvent, $sale);
            }

            if ($request->action === 'mark_paid') {
                (new EmailService)->sendSaleConfirmationEmails($sale->refresh());
            }
        }

        if ($request->ajax()) {
            return response()->json(array_filter([
                'success' => true,
                // Lets the toast distinguish a full refund from a partial one, and a real refund
                // from a status-only "mark as refunded", without the JS re-deriving any of it.
                'message' => $refundResult?->message,
            ], fn ($value) => $value !== null));
        }

        return back()->with('message', $refundResult?->message ?: __('messages.action_completed'));
    }

    /**
     * Resend ticket email
     */
    public function resendEmail($sale_id): JsonResponse
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));
        $user = auth()->user();

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $sale->event || ! $user->canViewEventData($sale->event)) {
            return response()->json(['error' => __('messages.unauthorized')], 403);
        }

        try {
            $event = $sale->event;

            $role = $event->getRoleWithEmailSettings();

            if (! $role) {
                return response()->json(['error' => __('messages.error')], 400);
            }

            $emailService = new EmailService;

            $result = $emailService->sendTicketEmail($sale, $role, queue: false);

            if ($result === true) {
                return response()->json(['success' => true, 'message' => __('messages.email_sent_successfully')]);
            } elseif ($result === EmailService::ERROR_NOT_CONFIGURED) {
                return response()->json(['error' => __('messages.email_not_configured')], 422);
            } else {
                return response()->json(['error' => __('messages.failed_to_send_email')], 500);
            }
        } catch (\Exception $e) {
            // Log the full error server-side but return generic message to user
            \Log::error('Resend ticket email failed: '.$e->getMessage(), [
                'sale_id' => $sale->id ?? null,
            ]);

            return response()->json(['error' => __('messages.failed_to_send_email')], 500);
        }
    }

    /**
     * Resend a post-event feedback request email to a single attendee.
     */
    public function resendFeedbackEmail($sale_id): JsonResponse
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));
        $user = auth()->user();

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $sale->event || ! $user->canViewEventData($sale->event)) {
            return response()->json(['error' => __('messages.unauthorized')], 403);
        }

        // Don't re-ask someone who already submitted feedback (page may be stale)
        if ($sale->feedback()->exists()) {
            return response()->json(['error' => __('messages.feedback_already_responded')], 422);
        }

        // Defensive: an awaiting row should always have a real email, but guard anyway
        if (! $sale->email) {
            return response()->json(['error' => __('messages.email_not_configured')], 422);
        }

        try {
            $event = $sale->event;

            // Resolve the role the same way the feedback pipeline does (by subdomain) so the
            // from-address, branding, and List-Unsubscribe header match the original send.
            // (getRoleWithEmailSettings() is venue-first and picks the wrong schedule for curator events.)
            $role = Role::where('subdomain', $sale->subdomain)->where('is_deleted', false)->first();

            // Feedback is Pro-gated; mirror the bulk-send eligibility (SendFeedbackRequests / sendFeedbackNow).
            // isPro() is always true on selfhosted, so this does not block selfhosted resends.
            if (! $role || ! $role->isPro()) {
                return response()->json(['error' => __('messages.email_not_configured')], 422);
            }
            if (config('app.hosted')) {
                if (! $role->hasEmailSettings()) {
                    return response()->json(['error' => __('messages.email_not_configured')], 422);
                }
            } elseif (in_array(config('mail.default'), ['log', 'array'])) {
                return response()->json(['error' => __('messages.email_not_configured')], 422);
            }

            $originalLocale = app()->getLocale();

            try {
                app()->setLocale($sale->mailLocale($role->language_code ?? $originalLocale));

                $mailable = new FeedbackRequest($sale, $event, $role);
                $sent = app(RoleMailerService::class)->sendForRole($role, $sale->email, $mailable);
            } finally {
                app()->setLocale($originalLocale);
            }

            if (! $sent) {
                return response()->json(['error' => __('messages.email_not_configured')], 422);
            }

            UsageTrackingService::track(UsageTrackingService::EMAIL_TICKET, $role->id);

            // Refresh the timestamp so the column reflects the latest send and the
            // row re-sorts to the top on reload (matches the bulk-send semantics).
            $sale->feedback_sent_at = now();
            $sale->save();

            return response()->json(['success' => true, 'message' => __('messages.email_sent_successfully')]);
        } catch (\Exception $e) {
            // Never leak raw exception text to the user; report and return a generic message.
            report($e);
            \Log::error('Resend feedback email failed: '.$e->getMessage(), [
                'sale_id' => $sale->id ?? null,
            ]);

            return response()->json(['error' => __('messages.failed_to_send_email')], 500);
        }
    }
}
