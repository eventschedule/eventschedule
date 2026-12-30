<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;

/**
 * A save of the event form, a new event or an update: the event (SaveEvent, which every door shares)
 * and what only the form writes beside it (SaveEventFormExtras), stored together or not at all.
 */
final class SaveEventForm
{
    public function __construct(private readonly SaveEvent $saveEvent, private readonly SaveEventFormExtras $saveExtras) {}

    /** @return array{0: SaveEventOutcome, 1: SaveEventFormExtrasOutcome} */
    public function handle(Role $role, SaveEventInput $input): array
    {
        // Who was on the event before this save, so the Participants tab can tell who is new.
        $talentBefore = $input->event?->roles()->where('roles.type', 'talent')->pluck('roles.id')->all() ?? [];
        $extras = null;

        $saved = $this->saveEvent->handle($input, function (Event $event, array $memberKeyMap) use ($role, $input, $talentBefore, &$extras) {
            $extras = $this->saveExtras->handle(new SaveEventFormExtrasInput($role, $event, $input->fields, $input->actor, ! $input->event, $talentBefore, $memberKeyMap));
        });

        return [$saved, $extras];
    }
}
