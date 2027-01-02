<?php

namespace App\Observers;

use App\Actions\Setups\TellHowItEnded;
use App\Models\SetupRequest;
use App\Support\AfterCommit;

/** What follows when a setup request reaches its end, whoever brought it there: the build, the operator or a command. */
class SetupRequestObserver
{
    public function updated(SetupRequest $request): void
    {
        if ($request->wasChanged('status')) {
            AfterCommit::attempt(fn () => app(TellHowItEnded::class)->handle($request));
        }
    }
}
