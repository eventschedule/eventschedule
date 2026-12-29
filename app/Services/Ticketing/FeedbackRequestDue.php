<?php

namespace App\Services\Ticketing;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use Carbon\Carbon;

/** A buyer who will be asked for feedback, and from when (FeedbackRequests). */
final readonly class FeedbackRequestDue
{
    public function __construct(
        public Sale $sale,
        public Event $event,
        public Role $role,
        public Carbon $from,
    ) {}
}
