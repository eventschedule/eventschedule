<?php

namespace App\Actions\Events;

use App\Models\Role;
use App\Models\User;

/**
 * A booking request a visitor sent a schedule, as EventSubmissionController::bookingRequest() has
 * validated it: the door has already turned a bot away (the honeypot), checked that the schedule
 * takes booking requests and has room today, validated the fields by the schedule's own form and
 * made and signed in the account the visitor asked for.
 *
 * The values are the posted ones. A field the form did not ask for is still carried as posted
 * (or null), because what the Action does with it depends on the schedule (the Online box, the
 * phone), and the ones that are never validated stay `mixed`, as the request held them.
 */
final readonly class SubmitBookingRequestInput
{
    public function __construct(
        public Role $role,
        /** Who is signed in once the form's own account is made, or null for an anonymous request. */
        public ?User $submitter,
        public ?string $eventName,
        /** Y-m-d and H:i, in the schedule's timezone. The start is built only from both. */
        public ?string $date,
        public ?string $startTime,
        /** H:i, only when it was filled: it is stored as the event's length. */
        public ?string $endTime,
        public ?string $description,
        /** The Online box; it counts only where the schedule's form offers it. */
        public bool $wantsOnline,
        public mixed $eventUrl,
        public ?string $venueName,
        public mixed $venueNameEn,
        public ?string $venueAddress1,
        public ?string $venueCity,
        public ?string $venueState,
        public ?string $venuePostalCode,
        public ?string $venueCountryCode,
        /** What an anonymous visitor typed (null for a signed-in submitter, whose account says). */
        public ?string $contactName,
        public ?string $contactEmail,
        /** Only when it was filled; kept only where the form asks for a phone. */
        public mixed $contactPhone,
        /**
         * The custom fields this form asked (the door validated against them; none off Pro), and
         * the answers as posted, of which only those fields' own options survive.
         */
        public array $requestFields,
        public mixed $customFieldValues,
    ) {}
}
