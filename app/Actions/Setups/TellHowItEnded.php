<?php

namespace App\Actions\Setups;

use App\Jobs\SendQueuedEmail;
use App\Mail\SetupNotMade;
use App\Mail\SetupReady;
use App\Models\SetupRequest;
use App\Queue\UrgentQueue;
use App\Services\Setups\SetupTopics;

/**
 * The second mail of "Describe it": the schedule is ready to look at, or it is one to set up
 * yourself. The page promised it ("we email you either way"), so a request held for the operator is
 * told of when it is let through or not, and app:finish-setups sees to it that it does not wait for ever.
 *
 * Once a request: a schedule is `ready` again after every change, which the person is looking at.
 * A refused request reads the same as one that failed, or the mail would say what the screen found.
 */
final class TellHowItEnded
{
    private const TOLD = [SetupRequest::READY, SetupRequest::REFUSED, SetupRequest::FAILED];

    public function handle(SetupRequest $request): void
    {
        $ready = $request->status === SetupRequest::READY;
        if ($ready) {
            SetupTopics::note($request);
        }

        if (! in_array($request->status, self::TOLD, true) || ! $request->isConfirmed() || blank($request->email) || $request->user?->isBlocked()) {
            return;
        }
        if ($ready && ! SetupReady::hasSomethingToShow($request)) {
            return;
        }
        // Taken by one of two processes that see the same end.
        if (! SetupRequest::whereKey($request->id)->whereNull('told_at')->update(['told_at' => now()])) {
            return;
        }

        SendQueuedEmail::dispatch($ready ? new SetupReady($request->withoutRelations()) : new SetupNotMade, $request->email, null, $request->language_code)
            ->onQueue(UrgentQueue::open());
    }
}
