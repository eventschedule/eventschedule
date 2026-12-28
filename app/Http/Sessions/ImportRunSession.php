<?php

namespace App\Http\Sessions;

use App\Models\Role;
use App\Services\Imports\ImportRun;

/**
 * The import sittings of one visitor, one a schedule, and the last one each schedule finished.
 *
 * The batch id lives in the session and is handed to SaveEvent by the controller. It
 * is never read from the request: the import page saves one event per fetch, and an id the
 * browser supplied would let one account tag its events into another's batch.
 */
final class ImportRunSession
{
    private static function key(Role $role): string
    {
        return 'import_run.'.$role->id;
    }

    /** The run that was last finished: what "Undo this import" removes. */
    private static function lastKey(Role $role): string
    {
        return 'import_last.'.$role->id;
    }

    /**
     * Called when an import page is opened. Returns the batch of the run in progress, starting
     * one when there is none: a reload half way through an import stays in the same batch.
     */
    public static function begin(Role $role): string
    {
        $run = ImportRun::fromStored(session(self::key($role)));

        if (! $run?->goesOn()) {
            $run = ImportRun::start();
            session([self::key($role) => $run->toArray()]);
        }

        return $run->batch;
    }

    /** The batch to stamp on an event being saved now, or null outside an import page visit. */
    public static function batch(Role $role): ?string
    {
        $run = ImportRun::fromStored(session(self::key($role)));

        return $run?->isOpen() ? $run->batch : null;
    }

    /**
     * Close the run in progress and keep it as the last one. Returns its batch, or null when
     * there was no run to close. The next visit to an import page starts a fresh batch, so
     * undoing one import never reaches back into the one before it.
     */
    public static function finish(Role $role): ?string
    {
        $run = ImportRun::fromStored(session(self::key($role)));

        if (! $run?->isOpen() || $run->batch === null) {
            return null;
        }

        session([self::lastKey($role) => $run->finish()->toArray()]);
        session()->forget(self::key($role));

        return $run->batch;
    }

    /**
     * Forget the run in progress and leave the last finished one as it is. For a sitting that
     * added nothing: closing it as a run would put an empty batch where the previous import's
     * Undo was.
     */
    public static function abandon(Role $role): void
    {
        session()->forget(self::key($role));
    }

    /** The batch of the last finished run, while it can still be undone. */
    public static function last(Role $role): ?string
    {
        $run = ImportRun::fromStored(session(self::lastKey($role)));

        return $run?->canBeUndone() ? $run->batch : null;
    }

    public static function forgetLast(Role $role): void
    {
        session()->forget(self::lastKey($role));
    }
}
