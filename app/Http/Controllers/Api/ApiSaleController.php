<?php

namespace App\Http\Controllers\Api;

use App\Actions\Ticketing\CheckOut;
use App\Actions\Ticketing\CheckOutInput;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Sale;
use App\Services\AuditService;
use App\Services\SaleRefundResult;
use App\Services\SaleRefundService;
use App\Services\Ticketing\Checkout\LegGate;
use App\Services\Ticketing\CheckOutRefused;
use App\Traits\HandlesSaleStatusActions;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ApiSaleController extends Controller
{
    use HandlesSaleStatusActions;

    protected const MAX_PER_PAGE = 500;

    protected const DEFAULT_PER_PAGE = 100;

    public function index(Request $request)
    {
        try {
            $request->validate([
                'event_id' => 'nullable|string',
                'subdomain' => 'nullable|string',
                'status' => 'nullable|string|in:unpaid,paid,cancelled,refunded,expired',
                'email' => 'nullable|string|email',
                'event_date' => 'nullable|date_format:Y-m-d',
                'per_page' => 'nullable|integer|min:1|max:500',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $perPage = min(
            (int) $request->input('per_page', self::DEFAULT_PER_PAGE),
            self::MAX_PER_PAGE
        );

        // Same rule as the web Sales page and as this controller's own show/update/destroy.
        // It used to be a bare owner|admin pivot pluck, which listed sales that show() then
        // refused: no curator exception, no events.user_id arm, no hosted-Enterprise filter.
        $sales = Sale::with(['saleTickets.ticket', 'event'])
            ->where('is_deleted', false)
            ->whereHas('event', fn ($q) => $q->managedBy(auth()->user()))
            ->whereHas('event.roles', function ($q) {
                $q->wherePro();
            });

        if ($request->has('event_id')) {
            $sales->where('event_id', UrlUtils::decodeId($request->event_id));
        }

        if ($request->has('subdomain')) {
            $sales->where('subdomain', $request->subdomain);
        }

        if ($request->has('status')) {
            $sales->where('status', $request->status);
        }

        if ($request->has('email')) {
            $sales->where('email', $request->email);
        }

        if ($request->has('event_date')) {
            $sales->where('event_date', $request->event_date);
        }

        $sales = $sales->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'data' => $sales->map(function ($sale) {
                return $sale->toApiData();
            })->values(),
            'meta' => [
                'current_page' => $sales->currentPage(),
                'from' => $sales->firstItem(),
                'last_page' => $sales->lastPage(),
                'per_page' => $sales->perPage(),
                'to' => $sales->lastItem(),
                'total' => $sales->total(),
                'path' => $request->url(),
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function show(Request $request, $id)
    {
        $sale = Sale::with(['saleTickets.ticket', 'event'])->where('is_deleted', false)->find(UrlUtils::decodeId($id));

        if (! $sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $sale->event || ! auth()->user()->canViewEventData($sale->event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $sale->event->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        return response()->json([
            'data' => $sale->toApiData(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function update(Request $request, $id)
    {
        $sale = Sale::with(['saleTickets.ticket', 'event'])->where('is_deleted', false)->find(UrlUtils::decodeId($id));

        if (! $sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $sale->event || ! auth()->user()->canViewEventData($sale->event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $sale->event->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        try {
            $request->validate([
                'action' => 'required|string|in:mark_paid,refund,cancel',
                // Optional, and only meaningful with action=refund. Omitted means the whole
                // remaining balance, which is what this endpoint has always implied.
                'amount' => 'sometimes|numeric|min:0.01',
                // Send one to make a retry safe: a repeat carrying the same key returns the first
                // attempt's outcome instead of issuing a second refund. Without it a retried
                // request is a second refund, because the fallback key is generated per attempt.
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
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        // Every action here changes the event creator's sales, so every one is the money rule,
        // not the read gate above. See HandlesSaleStatusActions::userMayMoveMoneyOn();
        // GHSA-4pvq-gfvr-g847 was mark_paid and cancel left on the read gate.
        if (! $this->userMayMoveMoneyOn($sale, auth()->user())) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if ($sale->group_id && ! $sale->isPrimarySale()) {
            return response()->json(['error' => 'Cannot modify non-primary grouped sales'], 403);
        }

        $previousStatus = $sale->status;
        $actionPerformed = false;
        $refundResult = null;

        switch ($request->action) {
            case 'mark_paid':
                $prev = $this->markSalePaid($sale, 'Manual payment (API)');
                break;

            case 'refund':
                $refundResult = app(SaleRefundService::class)->refund(
                    $sale,
                    $request->filled('amount') ? (float) $request->input('amount') : null,
                    auth()->id(),
                    null,
                    null,
                    $request->input('idempotency_key'),
                );

                // The second clause guards the installment walk raising UNSUPPORTED after some
                // legs have already been refunded; flipping the status there would release the
                // seats and the gift card on a sale we had just paid out on.
                if ($refundResult->shouldFallBackToStatusOnly() && ! $sale->refunds()->exists()) {
                    // Nothing is held at a gateway for this rail, so the status flip is the whole
                    // job - the behaviour this endpoint had before refunds moved money.
                    $prev = $this->refundSale($sale);
                    break;
                }

                if (! $refundResult->moved()) {
                    return response()->json(
                        ['error' => $refundResult->message ?? 'Refund failed'],
                        in_array($refundResult->status, [
                            SaleRefundResult::NEEDS_RECONCILIATION,
                            SaleRefundResult::IN_PROGRESS,
                        ], true) ? 409 : 422,
                    );
                }

                if ($refundResult->status === SaleRefundResult::PARTIALLY_REFUNDED) {
                    // Returns early rather than falling through to $prev. A partial refund leaves
                    // the sale `paid` on purpose, and the code below reads a null $prev as "the
                    // action could not be performed" and would 422 a refund that just succeeded.
                    AuditService::log(AuditService::SALE_REFUND, auth()->id(), 'Sale', $sale->id,
                        null,
                        ['refunded' => $refundResult->refund?->amount],
                        'partial_refund:event_id:'.$sale->event_id
                    );

                    $sale->refresh()->load(['saleTickets.ticket', 'event']);

                    return response()->json([
                        'data' => $sale->toApiData(),
                        'meta' => ['message' => 'Partial refund sent'],
                    ], 200, [], JSON_PRETTY_PRINT);
                }

                // The status this refund was actually issued against, not a hardcoded 'paid'.
                // REFUNDABLE_STATUSES also accepts amount_mismatch, so quoting 'paid' logged a
                // transition that never happened. Read before the service call, which is the same
                // instant the trait methods capture for the other actions.
                $prev = $previousStatus;
                break;

            case 'cancel':
                $prev = $this->cancelSale($sale);
                break;

            default:
                $prev = null;
        }

        if ($prev !== null) {
            $previousStatus = $prev;
            $actionPerformed = true;
            // The transition happened on the locked copy inside the transaction.
            $sale->refresh();
        }

        if (! $actionPerformed) {
            // Report the status the refusal was actually based on. The decision is made against a
            // lockForUpdate re-read inside the trait, so quoting the copy we held before the
            // request can contradict itself - "cannot mark_paid, status is unpaid" - when a webhook
            // paid the sale in between. fresh(), not refresh(), so a vanished row does not throw.
            $current = $sale->fresh() ?? $sale;

            return response()->json([
                'error' => 'Action "'.$request->action.'" cannot be performed on a sale with status "'.$current->status.'"',
            ], 422);
        }

        $auditAction = match ($request->action) {
            'refund' => AuditService::SALE_REFUND,
            default => AuditService::SALE_CHECKIN,
        };
        AuditService::log($auditAction, auth()->id(), 'Sale', $sale->id,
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

        $sale->load(['saleTickets.ticket', 'event']);

        return response()->json([
            'data' => $sale->toApiData(),
            'meta' => [
                'message' => 'Sale updated successfully',
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function destroy(Request $request, $id)
    {
        $sale = Sale::with('event')->where('is_deleted', false)->find(UrlUtils::decodeId($id));

        if (! $sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $sale->event || ! auth()->user()->canViewEventData($sale->event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $sale->event->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        if ($sale->group_id && ! $sale->isPrimarySale()) {
            return response()->json(['error' => 'Cannot delete non-primary grouped sales'], 403);
        }

        $prev = $this->deleteSale($sale);
        $previousStatus = $prev ?? $sale->status;

        // Only refresh when the locked read found the row; refresh() ends in firstOrFail().
        if ($prev !== null) {
            $sale->refresh();
        }

        AuditService::log(AuditService::SALE_CHECKIN, auth()->id(), 'Sale', $sale->id,
            ['status' => $previousStatus],
            ['status' => $sale->status, 'is_deleted' => true],
            'delete:event_id:'.$sale->event_id
        );

        return response()->json([
            'data' => [
                'message' => 'Sale deleted successfully',
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function store(Request $request)
    {
        try {
            $request->validate([
                'event_id' => 'required|string',
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255',
                'tickets' => 'required|array',
                'tickets.*' => 'required|integer|min:1',
                // Note: status parameter is intentionally not accepted from API input for security
                // Sales are always created as 'unpaid' and must go through proper payment flow
                'event_date' => 'nullable|date_format:Y-m-d',
                'addons' => 'nullable|array',
                'addons.*' => 'integer|min:0',
                'promo_code' => 'nullable|string|max:255',
                'gift_card_code' => 'nullable|string|max:255',
                'donation_amount' => 'nullable|numeric|min:0',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::with(['roles', 'tickets', 'addons', 'creatorRole'])->find($eventId);

        if (! $event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        // Verify the user owns this event's data (owner/admin on an associated schedule, with a
        // curator only counting for events it created - a sale settles into the event owner's
        // account, so a curator that merely lists it must not be able to create one).
        if (! auth()->user()->canViewEventData($event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // Check if non-recurring event is in the past
        if (! $event->days_of_week && $event->starts_at) {
            if ($event->sell_after_start) {
                if ($event->getEndDateTime(null, true)->isPast()) {
                    return response()->json(['error' => 'Cannot sell tickets for events in the past'], 422);
                }
            } elseif ($event->is_multi_day) {
                if ($event->getEndDateTime(null, true)->isPast()) {
                    return response()->json(['error' => 'Cannot sell tickets for events in the past'], 422);
                }
            } elseif (Carbon::parse($event->starts_at)->isPast()) {
                return response()->json(['error' => 'Cannot sell tickets for events in the past'], 422);
            }
        }

        // Require event_date for recurring events
        if ($event->days_of_week && ! $request->event_date) {
            return response()->json(['error' => 'The event_date parameter is required for recurring events'], 422);
        }

        // Determine event_date. Resolved BEFORE the gate below rather than after the ticket loop,
        // because canSellTickets() resolves the past-occurrence check against it; without it a
        // recurring event answers for its recurrence anchor, which is in the past.
        $eventDate = $request->event_date;
        if (! $eventDate) {
            if (! $event->starts_at) {
                return response()->json(['error' => 'Event has no start date. Please provide event_date parameter.'], 422);
            }
            $eventDate = $event->saleEventDateFromStartsAt();
        } elseif (! Event::isOccurrenceDate($eventDate) || ! $event->matchesDate($eventDate, $event->scheduleTimezone())) {
            // The date a sale is for is decided by the event, never by the request: stock is kept
            // per date string, so a date the event does not happen on had a full allotment of its
            // own and a sold-out ticket type sold again under it. The same test as checkout's
            // SaleDate::assertIsTheEvents().
            return response()->json(['error' => 'The event does not take place on this event_date'], 422);
        }

        // Verify event has tickets enabled and may sell
        if (! $event->canSellTickets($eventDate)) {
            return response()->json(['error' => 'Event does not have tickets enabled or is not a Pro account'], 422);
        }

        // Validate tickets - support both ticket ID and ticket type
        $tickets = [];
        foreach ($request->tickets as $ticketIdentifier => $quantity) {
            $ticket = null;

            // Try to decode as ticket ID first
            try {
                $decodedTicketId = UrlUtils::decodeId($ticketIdentifier);
                $ticket = $event->tickets()->where('id', $decodedTicketId)->where('is_deleted', false)->first();
            } catch (\Exception $e) {
                // Not a valid encoded ID, treat as ticket type
            }

            // If not found by ID, try to find by type
            if (! $ticket) {
                $ticket = $event->tickets()->where('type', $ticketIdentifier)->where('is_deleted', false)->first();

                if (! $ticket) {
                    return response()->json(['error' => 'Ticket not found'], 422);
                }
            }

            if ($ticket->isSalesEnded()) {
                return response()->json(['error' => 'Ticket sales have ended'], 422);
            }

            if ($ticket->isSalesNotStarted()) {
                return response()->json(['error' => 'Ticket sales have not started'], 422);
            }

            // Per-row plan gate. canSellTickets() above answers "is this event selling at all",
            // which stays true while a $0 row survives; this refuses the PAID rows a free schedule
            // may not sell. The web path does the same in LegGate::check(). Without it
            // a free schedule adds one $0 row and sells priced tickets through the API unchecked.
            if (! $ticket->isSellable()) {
                return response()->json(['error' => 'Ticket is not available for sale'], 422);
            }

            $tickets[UrlUtils::encodeId($ticket->id)] = (int) $quantity;
        }

        // ADD-ONS ARE A SEPARATE PASS, and must be: $event->tickets is scoped
        // where('is_addon', false), so an add-on never appears in the loop above. Add-ons are a Pro
        // feature resolved through the creator schedule (EventSelling::canSellAddons()), and the persist
        // loop further down does not gate them, so without this a free schedule could sell an
        // arbitrarily priced add-on beside a $0 admission row. Mirrors LegGate::check().
        foreach ((array) $request->input('addons', []) as $addonId => $addonQty) {
            if ((int) $addonQty < 1) {
                continue;
            }

            try {
                $addon = $event->addons->firstWhere('id', UrlUtils::decodeId($addonId));
            } catch (\Exception $e) {
                $addon = null;
            }

            if (! $addon) {
                return response()->json(['error' => 'Add-on not found: '.$addonId], 422);
            }

            if (! $addon->setRelation('event', $event)->isSellable()) {
                return response()->json(['error' => 'Add-on is not available for sale'], 422);
            }
        }

        // Check if recurring event occurrence is in the past. Resolve it in the venue's
        // timezone, not the authenticated API user's.
        if ($event->days_of_week) {
            $eventTz = $event->scheduleTimezone();
            if ($event->sell_after_start) {
                if ($event->getEndDateTime($eventDate, true, $eventTz)->isPast()) {
                    return response()->json(['error' => 'Cannot sell tickets for events in the past'], 422);
                }
            } elseif ($event->getStartDateTime($eventDate, true, $eventTz)->isPast()) {
                return response()->json(['error' => 'Cannot sell tickets for events in the past'], 422);
            }
        }

        // Get subdomain from event
        $subdomain = null;
        if ($event->creatorRole) {
            $subdomain = $event->creatorRole->subdomain;
        } elseif ($event->venue) {
            $subdomain = $event->venue->subdomain;
        } elseif ($event->roles->count() > 0) {
            $subdomain = $event->roles->first()->subdomain;
        }

        if (! $subdomain) {
            return response()->json(['error' => 'Unable to determine subdomain for event'], 422);
        }

        // A donation, on the same terms as the event's own checkout (LegGate::donation()).
        $donation = 0.0;
        if ((float) $request->input('donation_amount', 0) > 0) {
            $donation = LegGate::donation($event, $tickets, (float) $request->input('donation_amount'), false);

            if ($donation instanceof CheckOutRefused) {
                return $this->refused($donation);
            }
        }

        // The order itself is the web checkout's (S2.10): stock under row locks, the web's pricing
        // (volume discount, promo code, add-ons, donation, gift card), then the sale.created
        // webhook. Recorded, never collected: a sale with nothing to pay is marked paid.
        $outcome = app(CheckOut::class)->handle($this->checkOutInput($request, $event, $eventDate, $tickets, $donation, $subdomain));

        if ($outcome instanceof CheckOutRefused) {
            return $this->refused($outcome);
        }

        // Reload sale with relationships for API response
        $sale = $outcome->sale->load(['saleTickets.ticket', 'event']);

        return response()->json([
            'data' => $sale->toApiData(),
            'meta' => [
                'message' => 'Sale created successfully',
            ],
        ], 201, [], JSON_PRETTY_PRINT);
    }

    /**
     * The one place this door builds the CheckOut Action's input: one leg, no attendee list or
     * custom answers (the API asks for none), the key's owner as the sale's user, no attribution,
     * no consent asked, and the three values that make it the API's sale.
     *
     * @param  array<string, int>  $tickets  encoded ticket id => quantity, resolved by store()
     */
    private function checkOutInput(Request $request, Event $event, string $eventDate, array $tickets, float $donation, string $subdomain): CheckOutInput
    {
        return new CheckOutInput(
            subdomain: $subdomain,
            legs: [[
                'event' => $event,
                'event_date' => $eventDate,
                'tickets' => $tickets,
                'addons' => (array) $request->input('addons', []),
                'guests' => [],
                'event_custom_values' => [],
                'ticket_custom_values' => [],
                'guest_ticket_custom_values' => [],
                'promo_code' => $request->input('promo_code'),
                'donation' => $donation,
            ]],
            user: auth()->user(),
            name: $request->name,
            email: $request->email,
            phone: null,
            language: null,
            adConsent: null,
            utm: [],
            promoterLinkIds: [],
            seatHoldToken: null,
            audienceOptIn: false,
            giftCardCode: $request->input('gift_card_code'),
            origin: 'api',
            bestAvailableSeats: true,
            recordOnly: true,
        );
    }

    /**
     * Why CheckOut said no, in this API's own words and status: English, and the row and the count
     * left where a shortfall names them, as the answers were before S2.10.
     */
    private function refused(CheckOutRefused $refusal): JsonResponse
    {
        $params = $refusal->params;

        $words = match ($refusal->code) {
            CheckOutRefused::TICKETS_NOT_AVAILABLE => match (true) {
                isset($params['addon']) => 'Add-on not available: '.$params['addon'].'. Remaining: '.$params['remaining'],
                isset($params['ticket']) => 'Tickets not available for ticket '.$params['ticket'].'. Remaining: '.$params['remaining'],
                isset($params['remaining']) => 'Tickets not available. Remaining: '.$params['remaining'],
                default => 'Tickets not available.',
            },
            CheckOutRefused::TICKET_NOT_FOUND => isset($params['addon']) ? 'Add-on not found: '.$params['addon'] : 'Ticket no longer available',
            CheckOutRefused::EXCEEDED_MAX_PER_ORDER => 'Quantity exceeds the maximum per order. Maximum: '.$params['max'],
            CheckOutRefused::PASS_CANNOT_COMBINE => 'A pass cannot be combined with other tickets in one sale',
            CheckOutRefused::INVALID_DATE => 'The event does not take place on this event_date',
            CheckOutRefused::GIFT_CARD_INVALID => 'Gift card not found or cannot be used for this event',
            CheckOutRefused::DONATION_NOT_AVAILABLE => 'This event does not accept this donation',
            CheckOutRefused::DONATION_OUT_OF_RANGE => 'Donation must be between '.$params['min'].' and '.$params['max'].' '.$params['currency'],
            CheckOutRefused::RULE => $refusal->message,
            CheckOutRefused::ERROR => null,
            default => 'Sale could not be created',
        };

        return $words === null
            ? response()->json(['error' => 'An unexpected error occurred'], 500)
            : response()->json(['error' => $words], 422);
    }
}
