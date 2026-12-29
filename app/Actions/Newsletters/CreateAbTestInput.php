<?php

namespace App\Actions\Newsletters;

/** How a test is run, as the form asked it and the door validated it. */
final readonly class CreateAbTestInput
{
    public function __construct(
        /** What the two versions differ in: subject or blocks. */
        public string $field,
        /** The share of the audience that gets one of the two first. */
        public int $samplePercentage,
        /** open_rate or click_rate. */
        public string $winnerCriteria,
        public int $waitHours,
    ) {}
}
