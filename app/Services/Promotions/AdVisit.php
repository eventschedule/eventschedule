<?php

namespace App\Services\Promotions;

/**
 * What an ad, a paid promotion or the Stay22 map needs to know of one visit to a guest page before it
 * may show there, as App\Support\AdVisits read it.
 */
final readonly class AdVisit
{
    public function __construct(
        public ?string $userAgent,
        /** where the visitor comes from (PageView::clientIp()): what every spend cap is kept by */
        public ?string $address,
        /** asked for as no browser would ask (PageView::isSuspiciousRequest()) */
        public bool $suspicious,
        /** the page is inside somebody else's site, or is being drawn as a picture to share */
        public bool $elsewhere = false,
        /** the page is on a schedule's own domain (ResolveCustomDomain) */
        public bool $customDomain = false,
        /** ?preview_ads: one of the schedule's own people asking to see what visitors see */
        public bool $preview = false,
        /** the browser sends Global Privacy Control */
        public bool $privacySignal = false,
        /** the date in the page's address, for an event that repeats */
        public mixed $occurrence = null,
    ) {}
}
