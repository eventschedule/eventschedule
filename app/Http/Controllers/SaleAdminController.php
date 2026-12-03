<?php

namespace App\Http\Controllers;

use App\Actions\Ticketing\CancelSale;
use App\Actions\Ticketing\CancelSaleInput;
use App\Actions\Ticketing\DeleteSale;
use App\Actions\Ticketing\DeleteSaleInput;
use App\Actions\Ticketing\MarkSalePaid;
use App\Actions\Ticketing\MarkSalePaidInput;
use App\Actions\Ticketing\RefundSale;
use App\Actions\Ticketing\RefundSaleInput;
use App\Jobs\SendFeedbackEmail;
use App\Mail\FeedbackRequest;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\TicketWaitlist;
use App\Services\EmailService;
use App\Services\RoleMailerService;
use App\Services\SaleRefundResult;
use App\Services\UsageTrackingService;
use App\Traits\HandlesSaleStatusActions;
use App\Utils\UrlUtils;
use App\View\Sales\FeedbackTab;
use App\View\Sales\GiftCardsTab;
use App\View\Sales\InstallmentsTab;
use App\View\Sales\SalesExport;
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
        $export = SalesExport::for(auth()->user(), $filter, $includePast);

        $filename = 'sales-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($export) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            foreach ($export->lines() as $line) {
                fputcsv($handle, $line);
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

        // Each action is an Action shared with the API (docs/REFACTOR_PLAN.md, lane 14j). The Sales
        // page mails: the tickets on mark paid, and an appointment booking's guest and owner on a
        // cancel, refund or delete. A sale the action does not apply to is still answered as done.
        switch ($request->action) {
            case 'mark_paid':
                $outcome = app(MarkSalePaid::class)->handle(new MarkSalePaidInput($sale, $user->id, __('messages.manual_payment'), mail: true));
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

                $outcome = app(RefundSale::class)->handle(new RefundSaleInput(
                    $sale,
                    $user->id,
                    $request->filled('refund_amount') ? (float) $request->input('refund_amount') : null,
                    $request->input('idempotency_key'),
                    mail: true,
                ));
                break;

            case 'cancel':
                $outcome = app(CancelSale::class)->handle(new CancelSaleInput($sale, $user->id, mail: true));
                break;

            case 'delete':
                $outcome = app(DeleteSale::class)->handle(new DeleteSaleInput($sale, $user->id, mail: true));
                break;

            default:
                $outcome = null;
        }

        $refundResult = $outcome?->refund;

        // A refund that reached the gateway and did not move money must not report success. The
        // message is already translated and deliberately generic: SaleRefundService reported the
        // underlying exception to Sentry rather than handing it to an owner. A rail that cannot
        // send money back (the status-only fallback) is answered as done, whatever it came to.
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
