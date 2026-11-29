<?php

namespace App\Actions\Ticketing;

use App\Models\User;

/**
 * What a buyer asked to check out, as values (docs/REFACTOR_PLAN.md 6.2, "An Action's input").
 * The web checkout builds it in one place, TicketCheckoutRequest::toInput(), after LegGate has
 * passed the legs and after a stub account, if any, has been opened.
 *
 * The buyer's fields are `mixed` on purpose: they are what the form posted, and a phone the form
 * did not ask for reaches the sale exactly as before (strip_tags() included).
 */
final readonly class CheckOutInput
{
    /**
     * @param  list<array>  $legs  one per event, through LegGate: each holds its Event under 'event', sorted by event id
     * @param  array  $utm  the attribution the sale records: the session's, else the cookie's, read after a stub account has used the session's up
     * @param  array<int, int|null>  $promoterLinkIds  event id => the promoter link that brought the buyer (PromoterLinks::linkFor())
     * @param  string|null  $seatHoldToken  this visitor's seat-hold token, read only when a leg has allocated seating
     */
    public function __construct(
        public string $subdomain,
        public array $legs,
        public ?User $user,
        public mixed $name,
        public mixed $email,
        public mixed $phone,
        public ?string $language,
        public bool $adConsent,
        public array $utm,
        public array $promoterLinkIds,
        public ?string $seatHoldToken,
        public bool $audienceOptIn,
        public mixed $giftCardCode,
    ) {}
}
