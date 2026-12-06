<?php

namespace App\Actions\Ticketing;

use App\Services\AuditService;
use App\Services\Ticketing\CancelledBookingMail;
use App\Traits\HandlesSaleStatusActions;

/**
 * An owner deletes a sale: a live one is cancelled first so its stock, seats and revenue go back,
 * then the whole party or order is flagged deleted (HandlesSaleStatusActions::deleteSale()); then,
 * when the door asks, the booking mail, and the audit row. A delete announces no webhook, and
 * one that finds no row is not audited. Shared by the Sales page and the API
 * (docs/REFACTOR_PLAN.md, lanes 14j and D).
 */
final class DeleteSale
{
    use HandlesSaleStatusActions;

    public function __construct(private readonly CancelledBookingMail $bookingMail) {}

    public function handle(DeleteSaleInput $input): SaleStatusChange
    {
        $sale = $input->sale;
        $previousStatus = $this->deleteSale($sale);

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
            'delete:event_id:'.$sale->event_id
        );

        return new SaleStatusChange($previousStatus);
    }
}
