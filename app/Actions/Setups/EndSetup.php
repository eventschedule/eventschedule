<?php

namespace App\Actions\Setups;

use App\Models\SetupRequest;
use App\Services\Setups\SetupResult;
use App\Services\Setups\SetupVerdict;
use Illuminate\Support\Facades\DB;

/**
 * The ends of a run that made nothing: a page can say each of them, and no row says `working` for ever.
 * Each is one save of the row, its status with the rest, because what follows from a status hangs on
 * that save.
 *
 * Once there is a schedule no run ends in `refused` or `failed` any more: the schedule and what the page
 * says of it stay, and `changed` is false.
 */
final class EndSetup
{
    /** From its start, longer than any run takes: one stops asking at 100 seconds and is killed at 120. */
    public const STUCK_MINUTES = 3;

    /** One whose job never ran: the queue may be slow, and it is not lost until this long. */
    public const LOST_MINUTES = 60;

    /** How long one waits for the operator before the person is told to set it up themselves. */
    public const HELD_DAYS = 3;

    /** It could not be made: the person is offered the ordinary ways (`why`, one of SetupResult::WHY). */
    public static function failed(SetupRequest $request, string $why): void
    {
        $columns = self::isChange($request) ? self::asItWas($request) : [
            'status' => SetupRequest::FAILED,
            'result' => ['why' => in_array($why, SetupResult::WHY, true) ? $why : 'error'] + (array) $request->result,
        ];

        $request->forceFill($columns + ['finished_at' => now()])->save();
    }

    /** What the screen would not let through: refused, or held for the operator. */
    public static function stopped(SetupRequest $request, SetupVerdict $verdict): void
    {
        // Nobody was asked, so nothing was said against it.
        if ($verdict->rule === SetupVerdict::NO_ANSWER && self::isChange($request)) {
            self::failed($request, 'no_answer');

            return;
        }

        $columns = self::isChange($request) ? self::setAside($request) : [
            'status' => $verdict->refuses() ? SetupRequest::REFUSED : SetupRequest::HELD,
            'screen' => $verdict->toArray(),
        ];

        $request->forceFill($columns + ['finished_at' => $verdict->refuses() || self::isChange($request) ? now() : null])->save();
    }

    /**
     * Ends what a killed worker left behind, for a command on both cron rails: ready when the schedule
     * was made (that is one transaction, so it is whole), failed otherwise. Returns how many.
     */
    public static function stuck(): int
    {
        $rows = SetupRequest::where('status', SetupRequest::WORKING)->where('started_at', '<', now()->subMinutes(self::STUCK_MINUTES))
            ->orWhere(fn ($lost) => $lost->where('status', SetupRequest::CONFIRMED)->where('updated_at', '<', now()->subMinutes(self::LOST_MINUTES)))
            ->get();
        $rows->each(fn (SetupRequest $request) => self::failed($request, 'error'));

        return $rows->count();
    }

    /** The operator's no to one that was held. False when it is not held any more. */
    public static function refused(SetupRequest $request): bool
    {
        return DB::transaction(function () use ($request): bool {
            $row = SetupRequest::whereKey($request->id)->lockForUpdate()->first();
            if ($row?->status !== SetupRequest::HELD) {
                return false;
            }
            $row->forceFill(['status' => SetupRequest::REFUSED, 'finished_at' => now()])->save();

            return true;
        });
    }

    /** Held and never answered. Returns how many. */
    public static function unanswered(): int
    {
        return SetupRequest::where('status', SetupRequest::HELD)->where('updated_at', '<', now()->subDays(self::HELD_DAYS))->get()
            ->filter(self::refused(...))->count();
    }

    /** The status a request with a schedule rests in. */
    public static function restsAt(SetupRequest $request): string
    {
        return $request->live_at ? SetupRequest::LIVE : SetupRequest::READY;
    }

    private static function isChange(SetupRequest $request): bool
    {
        return $request->setup_hash !== null && $request->role_id !== null;
    }

    /** @return array<string, mixed> */
    private static function asItWas(SetupRequest $request): array
    {
        $result = (array) $request->result;
        $from = $result['change_from'] ?? null;

        return [
            'status' => self::restsAt($request),
            'words' => $from === null ? $request->words : rtrim(mb_substr((string) $request->words, 0, $from)),
            // A first build that broke once its schedule was made is no change that failed.
            'result' => (array_key_exists('changed', $result) ? ['changed' => false] : []) + ($request->isClosedToChanges() ? ['closed' => true] : []) + array_diff_key($result, ['change_from' => 1, 'before' => 1]),
        ];
    }

    /** The change out of their words, and kept where only the screen reads it again. */
    private static function setAside(SetupRequest $request): array
    {
        $refused = $request->refused_changes + 1;
        $from = $request->result['change_from'] ?? null;
        $new = $from === null ? '' : trim(mb_substr((string) $request->words, $from));
        $columns = self::asItWas($request);
        if ($refused >= SetupRequest::MAX_REFUSED_CHANGES) {
            $columns['result']['closed'] = true;
        }

        return ['refused_words' => trim($request->refused_words."\n\n".$new), 'refused_changes' => $refused] + $columns;
    }
}
