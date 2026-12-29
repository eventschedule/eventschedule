<?php

namespace App\Services\Ticketing;

/**
 * What a request says of the promoter link its visitor came through, as
 * App\Http\Sessions\PromoterTrails read it: the address, the ticket form, this visit and the cookie.
 */
final readonly class PromoterTrail
{
    /**
     * @param  ?string  $pageSchedule  the subdomain of the schedule whose page it is
     * @param  ?string  $pageCode  ?via= in that page's address
     * @param  ?int  $postedEventId  the event the ticket form was printed for
     * @param  ?string  $postedCode  the code that form carried
     * @param  array<int, int>  $followed  schedule id => link id, followed in this visit
     * @param  array<int, int>  $remembered  the same from an earlier one, while the visitor allows it
     */
    public function __construct(
        public ?string $pageSchedule = null,
        public ?string $pageCode = null,
        public ?int $postedEventId = null,
        public ?string $postedCode = null,
        public array $followed = [],
        public array $remembered = [],
    ) {}
}
