<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;

/**
 * "Add performers to events" (Settings > New events, NewEventSetting::add_performers). A curator
 * that makes most of its events by Duplicate or by AI import ended up with the wrong performers on
 * them: a copy carried its source's lineup, and an import linked the names it read to same-name
 * schedules. With the switch off, the events the schedule OWNS (events.creator_role_id, or the
 * schedule a new event is made on) are given no new performers by any door: the event form offers
 * none (it shows the ones already on the event, to be removed), Duplicate copies none, the AI import
 * links none, and App\Actions\Events\Save\LimitPerformers holds SaveEvent to it. Events the schedule
 * only lists are another schedule's to decide, and performers already on an event stay until removed.
 */
final class PerformerAdding
{
    /** Whether adding performers is off for the events this schedule owns. */
    public static function isOffFor(?Role $owner): bool
    {
        return $owner !== null && ! $owner->newEventSetting->add_performers;
    }

    /**
     * The schedule whose switch decides it for an event: the one that owns it, or for a new event
     * the one it is being made on. An event from before events.creator_role_id has no owner on
     * record and is left as it was.
     */
    public static function decidingSchedule(?Event $event, ?Role $current): ?Role
    {
        if (! $event || ! $event->exists) {
            return $current;
        }

        if (! $event->creator_role_id) {
            return null;
        }

        if ($current && (int) $current->id === (int) $event->creator_role_id) {
            return $current;
        }

        return $event->creatorRole;
    }

    /** Whether adding performers is off for this event (decidingSchedule()). */
    public static function isOffForEvent(?Event $event, ?Role $current): bool
    {
        return self::isOffFor(self::decidingSchedule($event, $current));
    }

    /**
     * An import preview with no performers in it, for a schedule whose switch is off: the page then
     * draws no performer rows and looks up no videos, and its save posts no members. Takes either
     * shape the import page reads: a list of events, or a preview whose `parsed` is one.
     */
    public static function withoutPerformers(mixed $preview): mixed
    {
        if (! is_array($preview)) {
            return $preview;
        }

        if (array_key_exists('parsed', $preview)) {
            $preview['parsed'] = self::withoutPerformers($preview['parsed']);

            return $preview;
        }

        if (! array_is_list($preview)) {
            return self::eventWithoutPerformers($preview);
        }

        return array_map(fn ($event) => is_array($event) ? self::eventWithoutPerformers($event) : $event, $preview);
    }

    private static function eventWithoutPerformers(array $event): array
    {
        unset($event['performers'], $event['talent_id'], $event['performer_name'], $event['performer_name_en'], $event['performer_email'], $event['performer_website']);

        return $event;
    }
}
