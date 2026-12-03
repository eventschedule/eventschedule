<?php

namespace App\Actions\Ticketing;

use App\Models\Sale;

/**
 * An owner marking a sale paid by hand (docs/REFACTOR_PLAN.md 6.2, "An Action's input"). Built by
 * the Sales page (SaleAdminController::handleAction()) and the API (ApiSaleController::update()).
 *
 * @param  string  $reference  the sale's transaction_reference: the Sales page writes the translated
 *                             "Manual payment", the API "Manual payment (API)"
 * @param  bool  $mail  send the buyer's tickets, as the Sales page does; the API has never mailed
 */
final readonly class MarkSalePaidInput
{
    public function __construct(
        public Sale $sale,
        public ?int $userId,
        public string $reference,
        public bool $mail,
    ) {}
}
