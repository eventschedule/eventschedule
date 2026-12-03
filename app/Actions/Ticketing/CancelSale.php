<?php

namespace App\Actions\Ticketing;

use App\Services\AuditService;
use App\Services\Ticketing\CancelledBookingMail;
use App\Traits\HandlesSaleStatusActions;

/**
 * An owner cancels an unpaid or paid sale: the status, its revenue and the cascade under the
 * sale's lock (HandlesSaleStatusActions::cancelSale()), then, when the door asks, the booking mail,
 * the audit row and sale.cancelled across the order. Shared by the Sales page and the API
 * (docs/REFACTOR_PLAN.md, lane 14j); a sale already released changes nothing.
 */
final class CancelSale
{
    use HandlesSaleStatusActions;

    public function __construct(private readonly CancelledBookingMail $bookingMail) {}

    public function handle(CancelSaleInput $input): SaleStatusChange
    {
        $sale = $input->sale;
        $previousStatus = $this->cancelSale($sale);

        if ($previousStatus === null) {
            return new SaleStatusChange(null);
        }

        // The transition happened on the locked copy inside the transaction.
        $sale->refresh();

        if ($input->mail) {
            $this->bookingMail->send($sale, $previousStatus, remindOwner: true);
        }

        AuditService::log(AuditService::SALE_CHECKIN, $input->userId, 'Sale', $sale->id,
            ['status' => $previousStatus],
            ['status' => $sale->status],
            'cancel:event_id:'.$sale->event_id
        );

        $this->dispatchSaleWebhookAcrossOrder('sale.cancelled', $sale);

        return new SaleStatusChange($previousStatus);
    }
}
