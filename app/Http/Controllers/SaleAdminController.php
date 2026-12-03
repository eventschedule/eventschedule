<?php

namespace App\Http\Controllers;

use App\Jobs\SendFeedbackEmail;
use App\Mail\FeedbackRequest;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\SeatingSeat;
use App\Models\TicketWaitlist;
use App\Services\AuditService;
use App\Services\EmailService;
use App\Services\RoleMailerService;
use App\Services\SaleRefundResult;
use App\Services\SaleRefundService;
use App\Services\UsageTrackingService;
use App\Traits\HandlesSaleStatusActions;
use App\Utils\CsvUtils;
use App\Utils\UrlUtils;
use App\View\Sales\FeedbackTab;
use App\View\Sales\GiftCardsTab;
use App\View\Sales\InstallmentsTab;
use App\View\Sales\SalesQuery;
use App\View\Sales\SalesTable;
use App\View\Sales\SubscriptionsTab;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class SaleAdminController extends Controller
{
    use HandlesSaleStatusActions;

    public function sales()
    {
        $user = auth()->user();
        $filter = strtolower(request()->filter ?? '');
        $includePast = request()->query('include_past') == 1;
        $sortBy = request()->get('sort_by', '');
        $sortDir = strtolower(request()->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        ['sales' => $sales, 'count' => $count, 'groupCounts' => $groupCounts, 'sortBy' => $sortBy, 'sortDir' => $sortDir]
            = (new SalesTable)->load($user, $filter, $includePast, $sortBy, $sortDir);

        if (request()->ajax()) {
            $tab = request()->query('tab');
            if ($tab === 'feedback') {
                $hasPro = $user->manageableRoles()->contains(fn ($role) => $role->isPro());
                if (! $hasPro) {
                    abort(403);
                }

                return view('ticket.feedback_table', (new FeedbackTab)->load(
                    $user,
                    request()->get('sort_by', 'created_at'),
                    strtolower(request()->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc',
                ));
            }

            return view('ticket.sales_table', compact('sales', 'groupCounts', 'sortBy', 'sortDir'))
                ->with('planBlockedRoles', $user->planBlockedRoles());
        } else {
            $waitlistCount = TicketWaitlist::whereHas('event', fn ($q) => $q->managedBy($user))
                ->whereIn('status', ['waiting', 'notified'])->count();

            $waitlistEntries = collect();

            $hasPro = $user->manageableRoles()->contains(fn ($role) => $role->isPro());

            // Every list on this page is scoped by managedBy(), so a schedule the plan filter
            // dropped contributes nothing and the table falls through to "No sales found. Create
            // events to start selling tickets." Name the schedules instead of implying there is
            // nothing to see.
            $planBlockedRoles = $user->planBlockedRoles();

            $subscriptions = (new SubscriptionsTab)->load($user);
            $subscriptionsCount = $subscriptions->count();

            $giftCards = (new GiftCardsTab)->load($user);
            $giftCardsCount = $giftCards->count();

            $installmentData = (new InstallmentsTab)->load($user);
            $installments = $installmentData['installments'];
            $installmentsCount = $installments->count();
            $installmentTotals = $installmentData['installmentTotals'];
            $installmentForecast = $installmentData['installmentForecast'];

            return view('ticket.sales', compact('sales', 'count', 'waitlistCount', 'waitlistEntries', 'hasPro', 'planBlockedRoles', 'groupCounts', 'sortBy', 'sortDir', 'subscriptions', 'subscriptionsCount', 'giftCards', 'giftCardsCount', 'installments', 'installmentsCount', 'installmentTotals', 'installmentForecast'));
        }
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
            // event.creatorRole: the end-time check reads the schedule's timezone through it, once
            // per sale, and without it each sale loaded its event's schedule on its own.
            ->with(['event.creatorRole'])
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
            // event.creatorRole: the end-time check reads the schedule's timezone through it, once
            // per sale, and without it each sale loaded its event's schedule on its own.
            ->with(['event.creatorRole'])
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
        $sales = (new SalesQuery)->build(auth()->user(), $filter, primaryOnly: false, includePast: $includePast)->with('promoterLink', 'giftCard')->orderBy('created_at', 'DESC')->get();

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
