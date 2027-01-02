<?php

namespace App\Actions\Setups;

use App\Jobs\SendQueuedEmail;
use App\Mail\SetupTopicBuilt;
use App\Models\SetupTopic;
use App\Models\User;
use App\Services\Setups\SetupTopics;

/**
 * The third mail of "Describe it": something people asked for is built, to each person who ticked
 * that they want to hear of it, once. Sent when the operator presses it, and only for a topic that is
 * marked built. Who they are is forgotten with it; that they asked stays counted.
 */
final class TellTopicIsBuilt
{
    /** Returns how many were written to. */
    public function handle(string $topic): int
    {
        $link = SetupTopics::builtLink($topic);
        if ($link === null) {
            return 0;
        }

        $few = SetupTopic::where('topic', $topic)->count() > 1;
        $people = User::whereIn('id', SetupTopics::waitingFor($topic)->select('user_id'))->whereNull('blocked_at')->get(['id', 'email', 'language_code']);

        return $people->filter(function (User $user) use ($topic, $link, $few): bool {
            // Two presses, one mail: whoever takes the rows writes it.
            if (! SetupTopics::waitingFor($topic)->where('user_id', $user->id)->update(['told_at' => now(), 'user_id' => null])) {
                return false;
            }
            SendQueuedEmail::dispatch(new SetupTopicBuilt($topic, $link, $few), $user->email, null, $user->language_code);

            return true;
        })->count();
    }
}
