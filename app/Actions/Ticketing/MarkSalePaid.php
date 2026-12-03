<?php

namespace App\Actions\Ticketing;

use App\Services\AuditService;
use App\Services\EmailService;
use App\Traits\HandlesSaleStatusActions;

/**
 * An owner marks an unpaid sale paid: the status and its revenue under the sale's lock
 * (HandlesSaleStatusActions::markSalePaid()), then the audit row, sale.paid across the order and,
 * when the door asks, the buyer's tickets. Shared by the Sales page and the API (docs/REFACTOR_PLAN.md,
 * lane 14j); a sale that is not unpaid changes nothing, and each door words that.
 */
final class MarkSalePaid
{
    use HandlesSaleStatusActions;

    public function handle(MarkSalePaidInput $input): SaleStatusChange
    {
        $sale = $input->sale;
        $previousStatus = $this->markSalePaid($sale, $input->reference);

        if ($previousStatus === null) {
            return new SaleStatusChange(null);
        }

        // The transition happened on the locked copy inside the transaction.
        $sale->refresh();

        AuditService::log(AuditService::SALE_CHECKIN, $input->userId, 'Sale', $sale->id,
            ['status' => $previousStatus],
            ['status' => $sale->status],
            'mark_paid:event_id:'.$sale->event_id
        );

        $this->dispatchSaleWebhookAcrossOrder('sale.paid', $sale);

        if ($input->mail) {
            (new EmailService)->sendSaleConfirmationEmails($sale->refresh());
        }

        return new SaleStatusChange($previousStatus);
    }
}
