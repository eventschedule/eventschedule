<?php

namespace App\Services\Docs;

/** The page Help is asked from, as App\Support\HelpLink read it. */
final readonly class HelpPage
{
    public function __construct(
        /** its address, decoded, without a leading slash */
        public string $path,
        /** the schedule the address is under, or null */
        public ?string $subdomain = null,
        /** the part of the guide the page itself named, which goes before its address */
        public ?string $chosen = null,
    ) {}
}
