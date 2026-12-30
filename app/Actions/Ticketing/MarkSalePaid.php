<?php

namespace App\Actions\Ticketing;

use App\Services\Admin\AuditService;
use App\Services\Ticketing\PaidSaleNews;
use App\Traits\HandlesSaleStatusActions;

/**
 * An owner marks an unpaid sale paid: the status and its revenue under the sale's lock
 * (HandlesSaleStatusActions::markSalePaid()), then the audit row, the buyer's tickets and sale.paid
 * across the order. Shared by the Sales page and the API (docs/REFACTOR_PLAN.md, lanes 14j and
 * D); a sale that is not unpaid changes nothing, and each door words that.
 */
final class MarkSalePaid
{
    use HandlesSaleStatusActions;

    public function __construct(private readonly PaidSaleNews $news) {}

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

        $this->news->tell($sale, fn () => $this->dispatchSaleWebhookAcrossOrder('sale.paid', $sale));

        return new SaleStatusChange($previousStatus);
    }
}
