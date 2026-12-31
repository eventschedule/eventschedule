<?php

namespace App\Http\Controllers\Api;

use App\Actions\Ticketing\CancelSale;
use App\Actions\Ticketing\CancelSaleInput;
use App\Actions\Ticketing\CheckOut;
use App\Actions\Ticketing\CheckOutInput;
use App\Actions\Ticketing\DeleteSale;
use App\Actions\Ticketing\DeleteSaleInput;
use App\Actions\Ticketing\MarkSalePaid;
use App\Actions\Ticketing\MarkSalePaidInput;
use App\Actions\Ticketing\RefundSale;
use App\Actions\Ticketing\RefundSaleInput;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Sale;
use App\Services\Ticketing\Checkout\LegGate;
use App\Services\Ticketing\Checkout\RecordedSaleGate;
use App\Services\Ticketing\CheckOutRefused;
use App\Services\Ticketing\SaleRefundResult;
use App\Traits\HandlesSaleStatusActions;
use App\Utils\UrlUtils;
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

        // The Sales page's Actions (docs/REFACTOR_PLAN.md, lane 14j), which mail as the page does
        // (a buyer must not hear differently by which door the organizer used), with this API's
        // own reference.
        switch ($request->action) {
            case 'mark_paid':
                $outcome = app(MarkSalePaid::class)->handle(new MarkSalePaidInput($sale, auth()->id(), 'Manual payment (API)'));
                break;

            case 'refund':
                $outcome = app(RefundSale::class)->handle(new RefundSaleInput(
                    $sale,
                    auth()->id(),
                    $request->filled('amount') ? (float) $request->input('amount') : null,
                    $request->input('idempotency_key'),
                ));

                // A status-only refund (nothing is held at a gateway for this rail) is answered
                // below like the other actions. Any other refund that did not move money is an
                // error, including a rail that cannot refund the rest of a sale some legs of which
                // were already refunded.
                if (! $outcome->statusOnly && ! $outcome->refund->moved()) {
                    return response()->json(
                        ['error' => $outcome->refund->message ?? 'Refund failed'],
                        in_array($outcome->refund->status, [
                            SaleRefundResult::NEEDS_RECONCILIATION,
                            SaleRefundResult::IN_PROGRESS,
                        ], true) ? 409 : 422,
                    );
                }

                if ($outcome->refund->status === SaleRefundResult::PARTIALLY_REFUNDED) {
                    // A partial refund leaves the sale `paid` on purpose: answered here, not as an
                    // action that could not be performed.
                    $sale->refresh()->load(['saleTickets.ticket', 'event']);

                    return response()->json([
                        'data' => $sale->toApiData(),
                        'meta' => ['message' => 'Partial refund sent'],
                    ], 200, [], JSON_PRETTY_PRINT);
                }
                break;

            case 'cancel':
                $outcome = app(CancelSale::class)->handle(new CancelSaleInput($sale, auth()->id()));
                break;

            default:
                $outcome = null;
        }

        if (! $outcome?->performed()) {
            // Report the status the refusal was actually based on. The decision is made against a
            // lockForUpdate re-read inside the trait, so quoting the copy we held before the
            // request can contradict itself - "cannot mark_paid, status is unpaid" - when a webhook
            // paid the sale in between. fresh(), not refresh(), so a vanished row does not throw.
            $current = $sale->fresh() ?? $sale;

            return response()->json([
                'error' => 'Action "'.$request->action.'" cannot be performed on a sale with status "'.$current->status.'"',
            ], 422);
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

        // A delete cancels the sale and gives its seats back, so it is the money rule, as in update().
        if (! $this->userMayMoveMoneyOn($sale, auth()->user())) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if ($sale->group_id && ! $sale->isPrimarySale()) {
            return response()->json(['error' => 'Cannot delete non-primary grouped sales'], 403);
        }

        app(DeleteSale::class)->handle(new DeleteSaleInput($sale, auth()->id()));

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

        // The checks before the order, the API's own (RecordedSaleGate), each refused in this
        // API's words.
        $leg = RecordedSaleGate::check($event, $request->event_date, $request->tickets, (array) $request->input('addons', []));

        if ($leg instanceof CheckOutRefused) {
            return $this->refused($leg);
        }

        ['eventDate' => $eventDate, 'tickets' => $tickets, 'subdomain' => $subdomain] = $leg;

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
            return $this->refused($outcome, pastTheGate: true);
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
     *
     * @param  bool  $pastTheGate  the order was refused after its wait: a date that passed the gate is
     *                             the event's no more, and the caller may have sent none
     */
    private function refused(CheckOutRefused $refusal, bool $pastTheGate = false): JsonResponse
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
            CheckOutRefused::INVALID_DATE => $pastTheGate ? 'The date of the event has changed. Read the event again.' : 'The event does not take place on this event_date',
            CheckOutRefused::GIFT_CARD_INVALID => 'Gift card not found or cannot be used for this event',
            CheckOutRefused::DONATION_NOT_AVAILABLE => 'This event does not accept this donation',
            CheckOutRefused::DONATION_OUT_OF_RANGE => 'Donation must be between '.$params['min'].' and '.$params['max'].' '.$params['currency'],
            CheckOutRefused::EVENT_PAST => 'Cannot sell tickets for events in the past',
            CheckOutRefused::DATE_REQUIRED => 'The event_date parameter is required for recurring events',
            CheckOutRefused::NO_START_DATE => 'Event has no start date. Please provide event_date parameter.',
            CheckOutRefused::NOT_SELLING => 'Event does not have tickets enabled or is not a Pro account',
            CheckOutRefused::NO_SUCH_TICKET => 'Ticket not found',
            CheckOutRefused::SALES_ENDED => 'Ticket sales have ended',
            CheckOutRefused::SALES_NOT_STARTED => 'Ticket sales have not started',
            CheckOutRefused::TICKET_NOT_SELLABLE => 'Ticket is not available for sale',
            CheckOutRefused::ADDON_NOT_SELLABLE => 'Add-on is not available for sale',
            CheckOutRefused::NO_SUBDOMAIN => 'Unable to determine subdomain for event',
            CheckOutRefused::RULE => $refusal->message,
            CheckOutRefused::ERROR => null,
            default => 'Sale could not be created',
        };

        return $words === null
            ? response()->json(['error' => 'An unexpected error occurred'], 500)
            : response()->json(['error' => $words], 422);
    }
}
