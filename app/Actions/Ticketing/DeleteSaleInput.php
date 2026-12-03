<?php

namespace App\Actions\Ticketing;

use App\Models\Sale;

/**
 * An owner deleting a sale from the Sales page (SaleAdminController::handleAction();
 * docs/REFACTOR_PLAN.md 6.2).
 *
 * The API's DELETE /api/sales/{id} (ApiSaleController::destroy()) deletes through the same
 * HandlesSaleStatusActions::deleteSale() but is not on this Action yet: it writes its own audit
 * row (one even when the locked read found no row, with is_deleted in the new values) and asks no
 * money rule beyond the read gate. Which of the two is right is the owner's decision (lane 14j).
 *
 * @param  bool  $mail  tell a live appointment booking's guest and owner (CancelledBookingMail)
 */
final readonly class DeleteSaleInput
{
    public function __construct(
        public Sale $sale,
        public ?int $userId,
        public bool $mail,
    ) {}
}
