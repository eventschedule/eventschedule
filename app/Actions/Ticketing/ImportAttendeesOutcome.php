<?php

namespace App\Actions\Ticketing;

/**
 * What an attendee import came to: how many rows became sales and the rows it skipped, each as a
 * translated "Row n: why" line; or, when the seats ran out part way through and the whole import
 * was rolled back, the reason (`refused`), which the door shows as it is; or `failed`, when a
 * query failed inside the transaction (reported, and never shown).
 */
final readonly class ImportAttendeesOutcome
{
    /** @param  array<int, string>  $skipped */
    public function __construct(
        public int $imported = 0,
        public array $skipped = [],
        public ?string $refused = null,
        public bool $failed = false,
    ) {}
}
