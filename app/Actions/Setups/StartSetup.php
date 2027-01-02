<?php

namespace App\Actions\Setups;

use App\Jobs\BuildSetup;
use App\Models\SetupRequest;
use App\Queue\UrgentQueue;
use App\Support\AfterCommit;
use Illuminate\Support\Facades\DB;

/**
 * Starts a request: once its address is confirmed (confirmed()), or once the operator has read a held
 * one and lets it through (released()). Both only from the one status they belong to, under the row's
 * lock, so a double press starts one job.
 */
final class StartSetup
{
    /** The address was proven just now and the account is known. */
    public function confirmed(SetupRequest $request, int $userId): bool
    {
        return $this->start($request, SetupRequest::SENT, ['user_id' => $userId, 'confirmed_at' => now()], watched: true);
    }

    public function released(SetupRequest $request): bool
    {
        return $this->start($request, SetupRequest::HELD, ['screen' => ['released' => true] + (array) $request->screen]);
    }

    /**
     * @param  array<string, mixed>  $columns
     * @param  bool  $watched  the person is on the page, so it does not wait for the queue as well (RunSetupNow)
     */
    private function start(SetupRequest $request, string $from, array $columns, bool $watched = false): bool
    {
        return DB::transaction(function () use ($request, $from, $columns, $watched): bool {
            $row = SetupRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $row || $row->status !== $from) {
                return false;
            }
            $row->forceFill($columns + ['status' => SetupRequest::CONFIRMED])->save();
            $request->setRawAttributes($row->getAttributes(), true);
            AfterCommit::run(fn () => BuildSetup::dispatch($row->id)->onQueue(UrgentQueue::open()));
            if ($watched) {
                AfterCommit::attempt(fn () => RunSetupNow::afterTheAnswer($row->id));
            }

            return true;
        });
    }
}
