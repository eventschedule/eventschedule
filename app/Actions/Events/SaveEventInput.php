<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\ListingChoice;
use App\Actions\Events\Save\ParticipantsChoice;
use App\Actions\Events\Save\RecurrenceChoice;
use App\Actions\Events\Save\TicketSetup;
use App\Actions\Events\Save\VenueChoice;
use Illuminate\Http\UploadedFile;

/**
 * What a door asks SaveEvent to save (docs/REFACTOR_PLAN.md 6.2, "An Action's input"). For now the
 * request rides along whole: the sections read it as they did inside EventRepo::saveEvent(), and
 * each becomes a typed part of this input in its own commit (S2.7(b)).
 */
final readonly class SaveEventInput
{
    public function __construct(
        public mixed $schedule,
        public mixed $request,
        public mixed $event = null,
        public mixed $followNewRoles = true,
        public ?string $timezoneOverride = null,
        public bool $allowExistingVenueClaim = false,
        public ?string $importSource = null,
        public ?string $importBatch = null,
        public ?string $externalId = null,
        public ?UploadedFile $flyer = null,
        public ?VenueChoice $venue = null,
        public ?ParticipantsChoice $participants = null,
        public ?TicketSetup $tickets = null,
        public ?ListingChoice $listing = null,
        public ?RecurrenceChoice $recurrence = null,
        /** @var list<string>|null The sections the door did not send (Save\KeepUnsent::SECTIONS); null for a door that sends them all. */
        public ?array $keep = null,
    ) {}
}
