<?php

namespace App\Actions\Ticketing;

use App\Services\Ticketing\SaleRefundResult;

/**
 * What a change of a sale's status came to: the status it was changed from when it was changed
 * (null when the sale was not in a state the action applies to), and, for a refund, what the refund
 * service answered and whether the status-only path ran. Each door words it: the Sales page and the
 * API answer the same outcome differently (SaleStatusDoorsCharacterizationTest).
 */
final readonly class SaleStatusChange
{
    public function __construct(
        public ?string $previousStatus,
        public ?SaleRefundResult $refund = null,
        public bool $statusOnly = false,
    ) {}

    public function performed(): bool
    {
        return $this->previousStatus !== null;
    }
}
