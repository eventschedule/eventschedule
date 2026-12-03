<?php

namespace App\Actions\Ticketing;

use App\Services\AuditService;
use App\Services\SaleRefundResult;
use App\Services\SaleRefundService;
use App\Services\Ticketing\CancelledBookingMail;
use App\Traits\HandlesSaleStatusActions;

/**
 * An owner refunds a sale: the money goes back through SaleRefundService, or, on a rail that never
 * held any, the status alone moves (HandlesSaleStatusActions::refundSale()); a full refund is then
 * announced (the booking mail when the door asks, the audit row, sale.refunded across the order),
 * a partial one only audited. Shared by the Sales page and the API (docs/REFACTOR_PLAN.md, lane
 * 14j). The outcome carries the service's answer, and each door words a refund that did not move
 * money in its own way (SaleStatusDoorsCharacterizationTest).
 */
final class RefundSale
{
    use HandlesSaleStatusActions;

    public function __construct(
        private readonly SaleRefundService $refunds,
        private readonly CancelledBookingMail $bookingMail,
    ) {}

    public function handle(RefundSaleInput $input): SaleStatusChange
    {
        $sale = $input->sale;
        // The status this refund is issued against, read before the service call, which is the
        // same instant the trait methods capture for the other actions. REFUNDABLE_STATUSES also
        // accepts amount_mismatch, so quoting 'paid' would log a transition that never happened.
        $statusBefore = $sale->status;

        $result = $this->refunds->refund($sale, $input->amount, $input->userId, null, null, $input->idempotencyKey);

        // The second clause is the belt-and-braces one. UNSUPPORTED normally means "this rail never
        // held any money", but the installment walk can also raise it after some legs have already
        // been refunded - and flipping the status there would hand back every seat and the whole
        // gift card on a sale we had just paid out on.
        if ($result->shouldFallBackToStatusOnly() && ! $sale->refunds()->exists()) {
            // Cash, an RSVP, or a sale marked paid by hand: nothing is held at a gateway, so this
            // stays the status-only transition it has always been.
            return $this->announce($input, $this->refundSale($sale), $result, statusOnly: true);
        }

        if ($result->status === SaleRefundResult::PARTIALLY_REFUNDED) {
            // Not announced. The sale is still paid, so it must not reach the sale.refunded
            // webhook, the appointment cancellation mail, or Sale::booted's released branch - that
            // branch hands back every seat, the whole promo redemption and the entire gift card,
            // all of which assume the sale is dead. Audited here instead.
            AuditService::log(AuditService::SALE_REFUND, $input->userId, 'Sale', $sale->id,
                null,
                ['refunded' => $result->refund?->amount],
                'partial_refund:event_id:'.$sale->event_id
            );

            return new SaleStatusChange(null, $result);
        }

        if ($result->status === SaleRefundResult::REFUNDED) {
            return $this->announce($input, $statusBefore, $result);
        }

        return new SaleStatusChange(null, $result);
    }

    private function announce(RefundSaleInput $input, ?string $previousStatus, SaleRefundResult $result, bool $statusOnly = false): SaleStatusChange
    {
        if ($previousStatus === null) {
            return new SaleStatusChange(null, $result, $statusOnly);
        }

        $sale = $input->sale;
        // The transition happened on the locked copy inside the transaction.
        $sale->refresh();

        if ($input->mail) {
            $this->bookingMail->send($sale, $previousStatus, remindOwner: false);
        }

        AuditService::log(AuditService::SALE_REFUND, $input->userId, 'Sale', $sale->id,
            ['status' => $previousStatus],
            ['status' => $sale->status],
            'refund:event_id:'.$sale->event_id
        );

        $this->dispatchSaleWebhookAcrossOrder('sale.refunded', $sale);

        return new SaleStatusChange($previousStatus, $result, $statusOnly);
    }
}
