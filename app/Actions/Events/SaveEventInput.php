<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\EventFields;
use App\Actions\Events\Save\FaqRows;
use App\Actions\Events\Save\ListingChoice;
use App\Actions\Events\Save\ParticipantsChoice;
use App\Actions\Events\Save\RecurrenceChoice;
use App\Actions\Events\Save\TicketSetup;
use App\Actions\Events\Save\VenueChoice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * What a door asks SaveEvent to save (docs/REFACTOR_PLAN.md 6.2, "An Action's input"): the schedule
 * it saves through, what was sent (Save\EventFields, never the Request), who saves (`actor`, null
 * for a visitor nobody signed in), and the typed parts a door hands over instead of the fields.
 */
final readonly class SaveEventInput
{
    public function __construct(
        public mixed $schedule,
        public EventFields $fields,
        /** Who saves: the request's user as the door had it. Null for a guest, whose event borrows the schedule's owner. */
        public ?User $actor,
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
        /** The event's FAQ as the event form or the API sent it; null leaves it as stored. */
        public ?FaqRows $faqs = null,
        /**
         * Whether what was sent of a performer or a venue that is already here is written to it, where
         * nobody runs it, and a new performer goes to the account of the address typed for it. False for
         * an event sent in by a visitor: theirs is put on the event as stored, and a new one is nobody's.
         */
        public bool $writesExistingSchedules = true,
        /** A picture that waits in storage/app/temp under this name, as the request had it: the event's flyer, or left out where it cannot be (EventFlyer::putWaiting()). */
        public mixed $waitingFlyer = null,
    ) {}

    /**
     * The input a door that saves from a request of its own makes: what it sent and its user, as
     * of now, and the rest as named. The event form's toInput() and every importer use this.
     */
    public static function fromRequest(mixed $schedule, Request $request, mixed ...$rest): self
    {
        return new self($schedule, EventFields::fromRequest($request), $request->user(), ...$rest);
    }
}
