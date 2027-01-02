<?php

namespace App\Actions\Setups;

use App\Models\SetupRequest;
use App\Services\Setups\SetupCannotApply;
use App\Services\Setups\SetupFile;
use App\Services\Setups\SetupFileRefused;
use App\Services\Setups\SetupGround;
use App\Services\Setups\SetupPictures;
use Illuminate\Support\Facades\DB;

/**
 * Takes the last change (ChangeSetup) back: the setup file from before it is applied again, so what they
 * have changed by hand elsewhere stays, and the words that asked for it are cut off. No model is asked. For
 * a day, because a file is read against today and an event whose day is over by then is not in it.
 */
final class UndoSetupChange
{
    private const HOURS = 24;

    /** What stands on the row before a change is made, as ChangeSetup keeps it in the result. */
    public static function keep(SetupRequest $request, int $words): array
    {
        return ['setup' => $request->setup, 'words' => $words, 'said' => array_intersect_key((array) $request->result, array_flip(['phrases', 'check', 'you', 'topics']))];
    }

    public static function canBeUndone(SetupRequest $request): bool
    {
        return in_array($request->status, [SetupRequest::READY, SetupRequest::LIVE], true)
            && isset($request->result['undo']['setup']) && $request->finished_at?->gt(now()->subHours(self::HOURS));
    }

    public function __construct(private ApplySetup $apply) {}

    /** False when there is nothing to take back (any more): a second press finds it done. */
    public function handle(SetupRequest $request): bool
    {
        return DB::transaction(function () use ($request): bool {
            $row = SetupRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! self::canBeUndone($row)) {
                return false;
            }
            $undo = $row->result['undo'];
            $pictures = SetupPictures::of($row);
            $standing = array_column($undo['setup']['events'] ?? [], 'n');

            try {
                $file = SetupFile::from($undo['setup'], SetupGround::of($row, $pictures), standing: $undo['setup']['events'] ?? []);
                if (array_diff($standing, array_column($file->events(), 'n'))) {
                    return false;
                }
                $this->apply->handle($row, $file, $pictures);
            } catch (SetupFileRefused|SetupCannotApply) {
                return false;
            }

            $row->forceFill([
                'words' => rtrim(mb_substr((string) $row->words, 0, $undo['words'])),
                'result' => $undo['said'] + array_diff_key((array) $row->result, ['undo' => 1, 'changed' => 1]),
            ])->save();

            return true;
        });
    }
}
