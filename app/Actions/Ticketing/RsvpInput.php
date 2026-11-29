<?php

namespace App\Actions\Ticketing;

use App\Models\Event;
use App\Models\User;

/**
 * What a guest asked to register for, as values (docs/REFACTOR_PLAN.md 6.2, "An Action's input").
 * The web door builds it in TicketCheckoutController::rsvpInput(), after the form's validation,
 * the event's visibility and any stub account. The posted fields are `mixed`: they reach the
 * sale exactly as the form sent them.
 */
final readonly class RsvpInput
{
    /**
     * @param  array  $utm  the attribution the sale records (the session's, else the cookie's), read after a stub account has used the session's up
     */
    public function __construct(
        public Event $event,
        public mixed $eventDate,
        public string $subdomain,
        public ?User $user,
        public mixed $name,
        public mixed $email,
        public mixed $phone,
        public mixed $guests,
        public mixed $eventCustomValues,
        public ?string $language,
        public bool $adConsent,
        public array $utm,
        public ?int $promoterLinkId,
        public bool $audienceOptIn,
    ) {}
}
