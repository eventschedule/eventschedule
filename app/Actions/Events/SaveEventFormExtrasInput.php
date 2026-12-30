<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\EventFields;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;

/**
 * What SaveEventFormExtras is handed by the event form's save (SaveEventForm), once the event's own rows are written.
 */
final readonly class SaveEventFormExtrasInput
{
    /**
     * @param  Role  $role  the schedule in the address the form was saved from
     * @param  Event  $event  the event as the save left it
     * @param  EventFields  $fields  what the form sent, as the save left it (SaveEventInput::$fields)
     * @param  ?User  $actor  who saved (SaveEventInput::$actor)
     * @param  bool  $isNew  the event was created by this save (EventController::store())
     * @param  int[]  $talentBefore  the participants on the event before the save
     * @param  array<string, int>  $memberKeyMap  posted performer key => the schedule id it became (SaveEventOutcome)
     */
    public function __construct(
        public Role $role,
        public Event $event,
        public EventFields $fields,
        public ?User $actor,
        public bool $isNew,
        public array $talentBefore,
        public array $memberKeyMap,
    ) {}
}
