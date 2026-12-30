<?php

namespace App\Actions\Polls;

use App\Models\Event;
use App\Models\EventPoll;
use Illuminate\Support\Facades\DB;

/** A poll's question and settings, and its choices for as long as nobody has voted. */
final class EditPoll
{
    /** @return bool false where the event has no such poll */
    public function handle(Event $event, ?int $pollId, PollInput $input): bool
    {
        return DB::transaction(function () use ($event, $pollId, $input) {
            // Under its lock, which a vote takes too: a vote is a choice's number, so choices written
            // over one that has just arrived would hand it to another choice.
            $poll = EventPoll::where('event_id', $event->id)->lockForUpdate()->find($pollId);

            if (! $poll) {
                return false;
            }

            $data = [
                'question' => $input->question,
                'allow_user_options' => $input->allowUserOptions,
                'require_option_approval' => $input->requireOptionApproval,
            ];

            // Asked of the table as it is now. In a transaction that has read before (an event's
            // save) a plain read answers as of then, without the vote that came since.
            if (! $poll->votes()->lockForUpdate()->value('id')) {
                $data['options'] = $input->options;
            }

            $poll->update($data);

            return true;
        });
    }
}
