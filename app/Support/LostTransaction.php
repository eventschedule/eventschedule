<?php

namespace App\Support;

use Closure;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The one error that bookkeeping must not drop.
 *
 * The audit trail and the usage counter catch everything, so neither can disturb what it records.
 * Inside a transaction a deadlock is different: MySQL has already rolled the WHOLE transaction back,
 * so what is being recorded is gone, and a caller that never hears of it goes on to commit nothing,
 * say it was done and, for a payment, tell the gateway not to ask again. Let through, the caller
 * fails, its own transaction is closed, and the gateway's retry books the payment.
 *
 * CounterUtils keeps the same rule for the counters it writes.
 *
 * Where a person waits for the answer, the outermost transaction is made again instead (again()):
 * MySQL has ended one of two, the other goes on, and the second try finds it gone. Every closure
 * handed to it keeps three rules. It asks nobody outside the database for anything: no gateway, no
 * mail, no job, no session (what must follow a stored row waits for the commit, AfterCommit). It reads
 * what it decides on inside itself. And whatever it leaves in a variable of its caller is set back as
 * its first line, because the rows of a lost try are gone and PHP's memory of them is not.
 */
final class LostTransaction
{
    use DetectsConcurrencyErrors;

    /** The first try, and two more. */
    private const TRIES = 3;

    /**
     * DB::transaction(), made again when MySQL ended it in a deadlock, which it tells at once.
     *
     * Not when a lock was waited for and never came. That took the server's whole patience (50 seconds
     * as MySQL ships), whoever holds the row is still there, and DB::transaction() with a number of
     * attempts would wait it out twice more while the person has long been told that the page failed.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function again(Closure $work): mixed
    {
        for ($try = 1; ; $try++) {
            try {
                return DB::transaction($work);
            } catch (Throwable $e) {
                // Inside somebody else's transaction it is theirs to make again: all of it is gone.
                if ($try === self::TRIES || DB::transactionLevel() > 0 || ! str_contains($e->getMessage(), 'Deadlock found when trying to get lock')) {
                    throw $e;
                }
            }
        }
    }

    /** Throw $e again when it has taken an open transaction with it; otherwise the caller may drop it. */
    public static function rethrow(Throwable $e): void
    {
        if (DB::transactionLevel() > 0 && (new self)->causedByConcurrencyError($e)) {
            throw $e;
        }
    }
}
