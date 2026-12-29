<?php

namespace App\Actions\Ticketing;

use App\Jobs\SendFeedbackEmail;
use App\Models\User;
use App\Services\Ticketing\FeedbackRequests;

/**
 * Asks the buyers whose wait is over for feedback: every schedule's from the hourly run
 * (app:send-feedback-requests), or the events one person runs from Send now on the Sales page.
 */
final class SendFeedbackRequests
{
    public function __construct(private readonly FeedbackRequests $requests) {}

    /** @return int how many were queued */
    public function handle(?User $user = null): int
    {
        $sent = 0;

        foreach ($this->requests->waiting($user) as $request) {
            if ($request->from->isFuture()) {
                continue;
            }

            $sale = $request->sale;

            try {
                $sale->feedback_sent_at = now();
                $sale->save();

                SendFeedbackEmail::dispatch(
                    $sale->id,
                    $request->event->id,
                    $request->role->id,
                    $request->role->language_code ?? app()->getLocale()
                );

                $sent++;
            } catch (\Throwable $e) {
                // Asked at the next run instead.
                $sale->feedback_sent_at = null;
                $sale->save();
                report($e);
            }
        }

        return $sent;
    }
}
