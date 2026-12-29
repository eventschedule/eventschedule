<?php

namespace App\Actions\Promotions;

/** What a check of a boost partner's Page and ad account found. */
final readonly class PartnerCheck
{
    public function __construct(
        public bool $passed,
        /** @var array<string, bool> each check by its name, for the settings page */
        public array $checks,
    ) {}
}
