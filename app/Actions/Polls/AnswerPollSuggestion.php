<?php

namespace App\Actions\Polls;

use App\Models\EventPoll;
use App\Services\Events\PollVotes;
use Illuminate\Support\Facades\DB;

/** An editor answers a choice a guest suggested: a choice of the poll now, with the guest's vote on it, or dropped. */
final class AnswerPollSuggestion
{
    /**
     * @param  int  $index  its place among those waiting
     * @return EventPoll|PollRefused the poll as it is now
     */
    public function handle(EventPoll $poll, int $index, bool $approve): EventPoll|PollRefused
    {
        return DB::transaction(function () use ($poll, $index, $approve) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);

            if (! $poll) {
                return PollRefused::NotTaken;
            }

            $pending = $poll->pending_options ?? [];
            if (! isset($pending[$index])) {
                return PollRefused::NoSuchOption;
            }

            $options = $poll->options ?? [];
            if ($approve && count($options) >= SuggestPollOption::MAX_OPTIONS) {
                return PollRefused::TooManyOptions;
            }

            [$suggested] = array_splice($pending, $index, 1);
            $left = ['pending_options' => $pending === [] ? null : array_values($pending)];

            if (! $approve) {
                $poll->update($left);

                return $poll;
            }

            $options[] = $suggested['label'];
            $poll->update($left + ['options' => $options]);

            // The vote of whoever suggested it. One stored with a date that is none (before a
            // suggestion's date was looked at) adds the choice alone.
            $date = $suggested['event_date'] ?? '';
            if (! empty($suggested['user_id']) && PollVotes::isDate($date)) {
                PollVotes::cast($poll, $suggested['user_id'], count($options) - 1, $date);
            }

            return $poll;
        });
    }
}
