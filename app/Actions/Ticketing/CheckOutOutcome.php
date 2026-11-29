<?php

namespace App\Actions\Ticketing;

use App\Models\Event;
use App\Models\Sale;

/**
 * An order CheckOut opened: its primary sale, the event its order-level fields come from, what it
 * owes, and whether it was settled on the spot (nothing to collect) or goes on to a gateway.
 */
final readonly class CheckOutOutcome
{
    public function __construct(
        public Sale $sale,
        public Event $event,
        public mixed $total,
        public bool $isPaymentLink,
        public bool $settled,
    ) {}
}
