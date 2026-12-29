<?php

namespace App\Actions\Polls;

use App\Models\Event;
use App\Models\EventPoll;

/** An event's new polls, after those it has: from the event form, or one by its own address. */
final class AddPolls
{
    /** An event's polls, in all. */
    public const MAX_POLLS = 5;

    /**
     * @param  list<PollInput>  $polls
     * @return list<EventPoll> those there was room for
     */
    public function handle(Event $event, array $polls): array
    {
        if ($polls === []) {
            return [];
        }

        $last = $event->polls()->max('sort_order') ?? 0;
        $room = max(0, self::MAX_POLLS - $event->polls()->count());

        $added = [];
        foreach (array_slice($polls, 0, $room) as $poll) {
            $added[] = EventPoll::create([
                'event_id' => $event->id,
                'question' => $poll->question,
                'options' => $poll->options,
                'is_active' => true,
                'sort_order' => ++$last,
                'allow_user_options' => $poll->allowUserOptions,
                'require_option_approval' => $poll->requireOptionApproval,
            ]);
        }

        return $added;
    }
}
