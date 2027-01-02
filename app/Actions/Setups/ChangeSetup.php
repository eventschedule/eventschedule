<?php

namespace App\Actions\Setups;

use App\Jobs\BuildSetup;
use App\Models\SetupRequest;
use App\Queue\UrgentQueue;
use App\Services\Setups\SetupCannotApply;
use App\Services\Setups\SetupScreen;
use App\Support\AfterCommit;
use Illuminate\Support\Facades\DB;

/**
 * "Change something", in words, on a schedule that was set up. What they ask is added to what they said
 * before and the whole goes the same way again (BuildSetup): screened together, because a request split
 * in two is harmless in each half, and written as the difference only. Who may ask, and how often, is
 * the door's to decide; how many in all is the row's (SetupRequest::isClosedToChanges()).
 */
final class ChangeSetup
{
    /** @throws SetupCannotApply when the change is not taken */
    public function handle(SetupRequest $request, string $words): void
    {
        $row = DB::transaction(function () use ($request, $words): SetupRequest {
            $row = SetupRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($row->isClosedToChanges()) {
                throw new SetupCannotApply(SetupCannotApply::CLOSED);
            }
            if (! in_array($row->status, [SetupRequest::READY, SetupRequest::LIVE], true) || $row->setup_hash === null || trim($words) === '') {
                throw new SetupCannotApply(SetupCannotApply::NOT_READY);
            }

            $before = (string) $row->words;
            $all = ($before === '' ? '' : $before."\n\n").$words;
            if (mb_strlen($all) > SetupScreen::MAX_WORDS) {
                throw new SetupCannotApply(SetupCannotApply::TOO_LONG);
            }

            $row->forceFill([
                'words' => $all,
                'status' => SetupRequest::CONFIRMED,
                'started_at' => null,
                // Where the new words begin: what is cut off again when the change is not made.
                'result' => [
                    'changed' => null,
                    'change_from' => mb_strlen($before),
                    'before' => UndoSetupChange::keep($row, mb_strlen($before)),
                ] + (array) $row->result,
            ])->save();
            AfterCommit::run(fn () => BuildSetup::dispatch($row->id)->onQueue(UrgentQueue::open()));
            AfterCommit::attempt(fn () => RunSetupNow::afterTheAnswer($row->id));

            return $row;
        });

        $request->setRawAttributes($row->getAttributes(), true);
    }
}
