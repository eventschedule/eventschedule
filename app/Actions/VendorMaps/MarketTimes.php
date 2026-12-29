<?php

namespace App\Actions\VendorMaps;

/** "When is the market?", as it was answered: the weekdays (0 is Sunday) or the one day, and the hours. */
final readonly class MarketTimes
{
    /** @param  list<int>  $days */
    public function __construct(
        public array $days = [],
        public ?string $name = null,
        public ?string $starts = null,
        public ?string $ends = null,
        public ?string $firstDate = null,
        public ?string $lastDate = null,
    ) {}

    /** Enough was said to make an event of it. */
    public function areGiven(): bool
    {
        return $this->days !== [] || ! empty($this->firstDate);
    }
}
