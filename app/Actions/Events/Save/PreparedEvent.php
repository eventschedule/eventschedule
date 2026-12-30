<?php

namespace App\Actions\Events\Save;

use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Models\User;

/**
 * An event's save once everything that can be asked first has been: what was sent, who saves, what
 * the plan and the ticket presets let them change, the answers of the map service and the translator
 * (kept where the steps look for them) and the new pictures, stored. WriteEvent writes it.
 */
final readonly class PreparedEvent
{
    /**
     * @param  mixed  $currentRole  the schedule the save runs through
     * @param  ?User  $user  who the rows are written for: the person saving, or the schedule's owner standing in for a guest
     * @param  ?Event  $event  the stored event, or null for a new one
     * @param  ?Role  $venue  the venue picked by id
     * @param  mixed  $captureTimezone  the timezone the entered time is anchored to, and any schedule made along the way inherits
     * @param  list<int>  $keptNotNamed  the schedules the door's keeps carried rather than named (KeepUnsent)
     * @param  array<int|string, string>  $addonPictures  the stored names of the add-ons' new pictures, by the row's place
     */
    public function __construct(
        public SaveEventInput $input,
        public mixed $currentRole,
        public EventFields $fields,
        public ?User $actor,
        public ?User $user,
        public bool $isGuestSubmission,
        public ?Event $event,
        public mixed $captureTimezone,
        public VenueChoice $venueChoice,
        public ?Role $venue,
        public bool $postedVenueIsGone,
        public bool $wantsClaim,
        public bool $mayClaimExisting,
        public ParticipantsChoice $participants,
        public TicketSetup $tickets,
        public bool $mayEditTickets,
        public bool $ticketExtrasAllowed,
        public bool $seatingAllowed,
        public bool $presetLocked,
        public ?TicketPreset $appliedPreset,
        public ?Role $presetOwningRole,
        public array $keptNotNamed,
        public PreparedPictures $pictures,
        public array $addonPictures,
    ) {}
}
