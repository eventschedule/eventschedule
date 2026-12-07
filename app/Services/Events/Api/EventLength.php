<?php

namespace App\Services\Events\Api;

use App\Models\Event;
use App\Services\Events\Occurrences;
use App\Services\Imports\ImportedTime;
use Carbon\Carbon;

/** How long an event is, where the API is told when it ends. */
final class EventLength
{
    /**
     * `ends_at` is a second way to say how long an event is. An event stores a start and a
     * length, so the request goes on with a `duration` and the save never sees `ends_at`.
     *
     * Both are UTC here, which is why this runs before the start is turned into the schedule's
     * wall-clock for saveEvent(): the length is the time that passes, and an event that runs
     * across a clock change must not gain or lose the hour.
     *
     * The event object carries both, so a client that reads an event and writes it back sends
     * both, and after it changed one of them they disagree. That is not an error: the one that
     * differs from what is stored is the one the caller changed. When neither differs (the
     * caller moved the start and sent the rest back) the length is kept, as it is for a start
     * moved on its own. Only when both were changed and say different things is there nothing
     * to choose between, and on a new event nothing is stored to compare with.
     *
     * A null `ends_at` says nothing: it is what an event with no length reads as. To take the
     * length off an event, send `duration` as null or 0.
     *
     * $sentDuration is the length the request also names, null when it names none.
     *
     * @return float|string|null the length in hours; why it is refused; null when nothing new is said
     */
    public static function fromEnd(string $endsAt, mixed $startsAt, mixed $sentDuration, ?Event $event): float|string|null
    {
        if (! $startsAt) {
            return 'An end time needs a start. Send starts_at as well.';
        }

        $end = Carbon::createFromFormat('Y-m-d H:i:s', $endsAt, 'UTC');

        // The end as it was read, sent back untouched: it says nothing new. A client that reads
        // an event, moves its start to the next day and writes the object back sends the old end
        // with it, and the event moves whole. Asked before anything is measured, because that old
        // end is before the new start and would be refused as "must be after starts_at".
        if ($event && (new Occurrences($event))->endsAtUtc() === $end->format('Y-m-d H:i:s')) {
            return null;
        }

        $hours = ImportedTime::hoursBetween(Carbon::parse($startsAt, 'UTC'), $end);

        if ($hours === null) {
            return 'The ends_at must be after starts_at.';
        }

        if ($hours > 8760) {
            return 'An event can be at most 8760 hours long.';
        }

        if ($sentDuration !== null) {
            $duration = round((float) $sentDuration, 3);

            if (abs($duration - $hours) >= 0.0005) {
                $durationChanged = ! $event || abs(round((float) $event->duration, 3) - $duration) >= 0.0005;
                $endChanged = ! $event || (new Occurrences($event))->endsAtUtc() !== $end->format('Y-m-d H:i:s');

                if ($durationChanged && $endChanged) {
                    return 'The ends_at and duration disagree: '.$endsAt.' is '.$hours.' hours after the start. Send one of them.';
                }

                if (! $endChanged) {
                    return null;
                }
            }
        }

        return $hours;
    }
}
