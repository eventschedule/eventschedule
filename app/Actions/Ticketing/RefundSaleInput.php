<?php

namespace App\Actions\Ticketing;

use App\Models\Sale;

/**
 * An owner refunding a sale (docs/REFACTOR_PLAN.md 6.2). Built by the Sales page
 * (SaleAdminController::handleAction()) and the API (ApiSaleController::update()), each after its
 * own validation of the amount and the key.
 *
 * @param  float|null  $amount  null is the whole remaining balance
 * @param  string|null  $idempotencyKey  a retry carrying the same key returns the first attempt's outcome
 */
final readonly class RefundSaleInput
{
    public function __construct(
        public Sale $sale,
        public ?int $userId,
        public ?float $amount,
        public ?string $idempotencyKey,
    ) {}
}
