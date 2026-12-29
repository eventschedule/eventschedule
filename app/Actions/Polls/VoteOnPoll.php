<?php

namespace App\Actions\Polls;

use App\Models\EventPoll;
use App\Models\User;
use App\Services\Events\PollVotes;
use Illuminate\Support\Facades\DB;

/** A guest votes: once on a poll, or once a date where the event is a series. The first vote stands. */
final class VoteOnPoll
{
    /**
     * @param  string  $date  the date it is for, '' for none (PollVotes::dateOf())
     */
    public function handle(EventPoll $poll, User $user, int $option, string $date): ?PollRefused
    {
        return DB::transaction(function () use ($poll, $user, $option, $date) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);

            if (! $poll || ! $poll->is_active) {
                return PollRefused::Closed;
            }

            if ($option >= count($poll->options)) {
                return PollRefused::NoSuchOption;
            }

            PollVotes::cast($poll, $user->id, $option, $date);

            return null;
        });
    }
}
