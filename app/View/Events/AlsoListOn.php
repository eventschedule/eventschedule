<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * The event form's "Also list on" boxes (event/edit.blade.php). Left out: the event's own venue
 * and participants, which their own tabs decide, and a curator the saver only FOLLOWS that lists
 * the event through its own sources (pulled in automatically). That one is not theirs to tick or
 * untick, so it is named in a line and only its own team takes the event off. Until 2026-12 it sat
 * here unticked on every new event, and a save read that as a removal.
 */
final class AlsoListOn
{
    /**
     * The schedules to offer as boxes, and the names of those listing the event automatically.
     *
     * @param  Collection<int, Role>  $schedules  the saver's schedules and followed curators, with their pivot level
     * @param  array<int, int>  $ownPlaceIds  the event's own venue and participants
     * @return array{0: Collection<int, Role>, 1: array<int, string>}
     */
    public static function schedules(Event $event, Collection $schedules, array $ownPlaceIds): array
    {
        $automatic = $event->exists
            ? $event->roles->filter(fn ($role) => $role->pivot->is_auto_sourced && $role->pivot->is_accepted)
            : collect();

        $automaticIds = $schedules
            ->filter(fn ($schedule) => ($schedule->pivot->level ?? null) === 'follower' && $automatic->contains('id', $schedule->id))
            ->pluck('id')
            ->all();

        return [
            $schedules->reject(fn ($schedule) => in_array($schedule->id, $ownPlaceIds) || in_array($schedule->id, $automaticIds))->values(),
            $automatic->whereIn('id', $automaticIds)->pluck('name')->values()->all(),
        ];
    }
}
