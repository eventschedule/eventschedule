<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Work outside the database that belongs to a row being saved: a mail, a file taken off the disk, a
 * cache entry forgotten. Done while a transaction is open it cannot be taken back when the
 * transaction is, and it holds the rows locked for as long as somebody else's server takes to
 * answer.
 *
 * With no transaction open it is done at once, and what it throws is the caller's. Inside one it
 * waits for the OUTERMOST commit, is dropped with a rollback, and what it throws is reported and no
 * more: the rows are stored by then, and Laravel would otherwise skip everything still waiting
 * behind it and tell the caller that the save had failed.
 */
final class AfterCommit
{
    /** @param  Closure(): mixed  $work */
    public static function run(Closure $work): void
    {
        if (! self::waits()) {
            $work();

            return;
        }

        DB::afterCommit(static function () use ($work) {
            try {
                $work();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * One of several things a save does once its rows are stored: what it throws is reported and no
     * more, with a transaction open or without, so it neither undoes the save nor keeps the next one
     * from being done.
     *
     * @param  Closure(): mixed  $work
     */
    public static function attempt(Closure $work): void
    {
        self::run(static function () use ($work) {
            try {
                $work();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Whether a transaction is open that work has to wait for. Not DB::transactionLevel(): the one
     * a test runs inside never commits, and Laravel's own afterCommit() does not wait for it either.
     */
    public static function waits(): bool
    {
        return app()->bound('db.transactions')
            && app('db.transactions')->callbackApplicableTransactions()->isNotEmpty();
    }
}
