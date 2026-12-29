<?php

namespace App\Actions\Polls;

use App\Models\EventPoll;
use App\Models\User;
use App\Services\Events\PollVotes;
use Illuminate\Support\Facades\DB;

/** A guest suggests a choice: added with their vote on it, or left waiting where an editor approves them. */
final class SuggestPollOption
{
    /** The choices of a poll, those waiting among them. */
    public const MAX_OPTIONS = 10;

    /**
     * @param  string  $date  the date their vote is for, '' for none (PollVotes::dateOf())
     * @return EventPoll|PollRefused the poll as it is now
     */
    public function handle(EventPoll $poll, User $user, string $label, string $date): EventPoll|PollRefused
    {
        return DB::transaction(function () use ($poll, $user, $label, $date) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);

            if (! $poll || ! $poll->is_active || ! $poll->allow_user_options) {
                return PollRefused::NotTaken;
            }

            $options = $poll->options ?? [];
            $pending = $poll->pending_options ?? [];

            if (count($options) + count($pending) >= self::MAX_OPTIONS) {
                return PollRefused::TooManyOptions;
            }

            if (in_array(mb_strtolower($label), array_map(mb_strtolower(...), [...$options, ...array_column($pending, 'label')]), true)) {
                return PollRefused::SameOption;
            }

            if ($poll->require_option_approval) {
                $pending[] = ['label' => $label, 'user_id' => $user->id, 'event_date' => $date, 'created_at' => now()->toIso8601String()];
                $poll->update(['pending_options' => $pending]);

                return $poll;
            }

            $options[] = $label;
            $poll->update(['options' => $options]);
            PollVotes::cast($poll, $user->id, count($options) - 1, $date);

            return $poll;
        });
    }
}
