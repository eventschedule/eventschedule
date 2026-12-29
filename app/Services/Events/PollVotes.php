<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use Illuminate\Database\QueryException;

/** A poll's votes: one an account, or one an account and date where the event is a series. */
final class PollVotes
{
    /**
     * The date a vote is kept under. '' for an event on one date, and for a series where none was
     * named (the schedule's page asks about the series).
     *
     * @return ?string null for a date the event is not on: taken as it was sent, one account could
     *                 vote as often as it could name a date
     */
    public static function dateOf(Event $event, mixed $sent): ?string
    {
        if (! $event->days_of_week || $sent === null || $sent === '') {
            return '';
        }

        return Event::isOccurrenceDate($sent) && $event->matchesDate($sent, $event->scheduleTimezone()) ? $sent : null;
    }

    /** What the column holds: a date, or '' for none. */
    public static function isDate(mixed $date): bool
    {
        return $date === '' || Event::isOccurrenceDate($date);
    }

    /** A vote, unless there is one already: the first stands. */
    public static function cast(EventPoll $poll, int $userId, int $option, string $date): void
    {
        try {
            EventPollVote::create([
                'event_poll_id' => $poll->id,
                'user_id' => $userId,
                'option_index' => $option,
                'event_date' => $date,
            ]);
        } catch (QueryException $e) {
            if ($e->errorInfo[1] !== 1062) {
                throw $e;
            }
        }
    }
}
