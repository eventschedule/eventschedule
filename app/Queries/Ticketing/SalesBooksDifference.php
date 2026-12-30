<?php

namespace App\Queries\Ticketing;

/** One count that is not what the sales behind it add up to (SalesBooks). */
final readonly class SalesBooksDifference
{
    /**
     * @param  string  $check  one of SalesBooks::CHECKS
     * @param  int  $id  the ticket type, or for the other two the event
     */
    public function __construct(
        public string $check,
        public int $id,
        public string $message,
    ) {}
}
