<?php

namespace App\Actions\Ticketing;

use App\Models\Sale;

/**
 * An owner cancelling a sale (docs/REFACTOR_PLAN.md 6.2). Built by the Sales page
 * (SaleAdminController::handleAction()) and the API (ApiSaleController::update()).
 */
final readonly class CancelSaleInput
{
    public function __construct(
        public Sale $sale,
        public ?int $userId,
    ) {}
}
