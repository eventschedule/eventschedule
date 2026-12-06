<?php

namespace App\Actions\Ticketing;

use App\Models\Sale;

/**
 * An owner deleting a sale (docs/REFACTOR_PLAN.md 6.2). Built by the Sales page
 * (SaleAdminController::handleAction()) and the API (ApiSaleController::destroy()), both after the
 * money rule (HandlesSaleStatusActions::userMayMoveMoneyOn()).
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
