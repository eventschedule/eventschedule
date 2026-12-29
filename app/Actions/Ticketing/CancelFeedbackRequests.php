<?php

namespace App\Actions\Ticketing;

use App\Models\User;
use App\Services\Ticketing\FeedbackRequests;
use Carbon\Carbon;

/**
 * Cancel all on the Sales page: the buyers of the events a person runs who were still to be asked for
 * feedback never are. Kept as a date long gone, which the Feedback tab tells from one that was sent.
 */
final class CancelFeedbackRequests
{
    public function __construct(private readonly FeedbackRequests $requests) {}

    /** @return int how many were called off */
    public function handle(User $user): int
    {
        $requests = $this->requests->waiting($user);
        $never = Carbon::create(2000, 1, 1);

        foreach ($requests as $request) {
            $request->sale->feedback_sent_at = $never;
            $request->sale->save();
        }

        return $requests->count();
    }
}
