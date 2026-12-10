<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Models\Role;
use App\Services\Events\PerformerAdding;
use App\Utils\UrlUtils;

/**
 * The performers a save may put on its event when the schedule that owns it has "Add performers to
 * events" off (App\Services\Events\PerformerAdding): only those already on the event, so a posted
 * row that is not ("Someone new", a name an import read, a schedule picked by id, a Duplicate's
 * lineup) is dropped before ResolveParticipants matches a name or makes a placeholder for it. One
 * already on the event that the form left out is still taken off (SyncListings), and a save that
 * names no members at all (the API, an import) leaves the event's performers alone, as always.
 * A step of App\Actions\Events\SaveEvent, the one write path for every door.
 */
final class LimitPerformers
{
    public function handle(ParticipantsChoice $choice, ?Event $event, ?Role $currentRole): ParticipantsChoice
    {
        if (! $choice->members || ! is_iterable($choice->members)) {
            return $choice;
        }

        if (! PerformerAdding::isOffForEvent($event, $currentRole)) {
            return $choice;
        }

        $onTheEvent = $event && $event->exists
            ? $event->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all()
            : [];

        $kept = [];
        foreach ($choice->members as $memberId => $member) {
            if (! $memberId || str_starts_with((string) $memberId, 'new_')) {
                continue;
            }

            if (in_array((int) UrlUtils::decodeId($memberId), $onTheEvent, true)) {
                $kept[$memberId] = $member;
            }
        }

        return new ParticipantsChoice($kept, $choice->role_type, $choice->country_code, $choice->language_code);
    }
}
