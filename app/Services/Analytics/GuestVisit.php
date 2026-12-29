<?php

namespace App\Services\Analytics;

use App\Models\User;

/**
 * What the counters (GuestFunnel, PageView::recordView(), RequestFormFunnel) need to know of one visit
 * to a guest page, as App\Support\GuestVisits read it.
 */
final readonly class GuestVisit
{
    public function __construct(
        public ?string $userAgent,
        /** where the visitor comes from (RealtimeTracker::clientIp()) */
        public ?string $address,
        /** asked for as no browser would ask (PageView::isSuspiciousRequest()) */
        public bool $suspicious,
        /** who is signed in on this host; the beacon has no session and cannot say */
        public ?User $viewer = null,
        /** the page is inside somebody else's site */
        public bool $embed = false,
        /** ...as an event opened within an embedded calendar (EmbedEventView::requested()) */
        public bool $framedEvent = false,
        /** the page the visitor came from */
        public ?string $referrer = null,
        /** @var array<string, mixed> the page's own query string: the campaign fields are read from it */
        public array $query = [],
    ) {}
}
