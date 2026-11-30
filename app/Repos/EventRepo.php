<?php

namespace App\Repos;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Group;
use App\Models\Role;
use App\Models\Ticket;
use App\Queries\Events\GuestEventLookup;
use App\Queries\Events\UpcomingEvents;
use App\Utils\AiImageIssuance;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

class EventRepo
{
    /** Number of attendees notified by the most recent saveEvent() call (drives the AP toast); null if none. */
    public ?int $lastNotifiedCount = null;

    /** How many of lastNotifiedCount are interest-list rows rather than ticket holders. */
    public ?int $lastNotifiedInterestCount = null;

    /**
     * Whether the most recent saveEvent() call ignored a posted ai_flyer_image, which was not a
     * name issued to the schedule it saved under (AiImageIssuance). Drives the AP toast.
     */
    public bool $aiImageRejected = false;

    /** Moved to SaveEvent (S2.7(b)); kept for the code that reads it here. */
    public const SERVER_OWNED_FIELDS = SaveEvent::SERVER_OWNED_FIELDS;

    /** Moved to SaveEvent (S2.7(b)); kept for the code that reads it here. */
    public const TICKET_PANEL_FIELDS = SaveEvent::TICKET_PANEL_FIELDS;

    /**
     * Which schedule each row of the last saveEvent()'s `members` became, keyed as posted (copied
     * back from SaveEvent). Read by EventController to link a booking picked in the participant
     * picker (ParticipantBookings).
     *
     * @var array<string, int>
     */
    private array $memberKeyMap = [];

    private ?SaveEvent $saver = null;

    /** @return array<string, int> */
    public function memberKeyMap(): array
    {
        return $this->memberKeyMap;
    }

    /**
     * Moved to App\Actions\Events\SaveEvent (S2.7(b)). The doors call this until each builds a
     * SaveEventInput; one Action per repository, so what a save reports persists between calls as
     * it did, and is copied back here for the doors that read it.
     */
    public function saveEvent($currentRole, $request, $event = null, $followNewRoles = true, ?string $timezoneOverride = null, bool $allowExistingVenueClaim = false, ?string $importSource = null, ?string $importBatch = null, ?string $externalId = null, ?UploadedFile $flyer = null)
    {
        $this->saver ??= app(SaveEvent::class);

        try {
            return $this->saver->handle(SaveEventInput::fromRequest($currentRole, $request, $event, $followNewRoles, $timezoneOverride, $allowExistingVenueClaim, $importSource, $importBatch, $externalId, $flyer))->event;
        } finally {
            $this->lastNotifiedCount = $this->saver->lastNotifiedCount;
            $this->lastNotifiedInterestCount = $this->saver->lastNotifiedInterestCount;
            $this->aiImageRejected = $this->saver->aiImageRejected;
            $this->memberKeyMap = $this->saver->memberKeyMap();
        }
    }

    /** Moved to App\Queries\Events\UpcomingEvents (S3.1); kept for RoleController's callers until they call it. */
    public function upcomingForGuest(Role $role, ?Group $group = null, int $limit = 50, int $seriesHorizonDays = 60, ?\Closure $narrow = null, ?Carbon $oneOffFrom = null, ?\Closure $narrowOneOff = null): Collection
    {
        return app(UpcomingEvents::class)->upcomingForGuest($role, $group, $limit, $seriesHorizonDays, $narrow, $oneOffFrom, $narrowOneOff);
    }

    /** Moved to App\Queries\Events\GuestEventLookup (S3.1); kept for RoleController's callers until they call it. */
    public function getEvent($subdomain, $slug, $date = null, $eventId = null, ?Role $role = null)
    {
        return app(GuestEventLookup::class)->getEvent($subdomain, $slug, $date, $eventId, $role);
    }
}
