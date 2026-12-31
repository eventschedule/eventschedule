<?php

namespace App\Support;

use Closure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\DB;
use PDOException;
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
     * DB::transaction(), made again when the database ended it because of somebody else's, which it
     * tells at once (endedBySomebodyElse()).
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
                if ($try === self::TRIES || DB::transactionLevel() > 0 || ! self::endedBySomebodyElse($e)) {
                    throw $e;
                }
            }
        }
    }

    /**
     * A deadlock (1213, SQLSTATE 40001), MariaDB's "Record has changed since last read" (1020, which its
     * newer versions answer where the older ones went on with the row as it was) or a Galera node's
     * conflict; never a lock wait that timed out (1205). By its number first: the server says the
     * sentence in the language it is set to.
     */
    public static function endedBySomebodyElse(Throwable $e): bool
    {
        // What an inner transaction threw on is kept inside, with the number that Laravel leaves behind.
        while ($e instanceof DeadlockException && $e->getPrevious()) {
            $e = $e->getPrevious();
        }

        return match ($e instanceof PDOException ? (int) ($e->errorInfo[1] ?? 0) : 0) {
            1213, 1020 => true,
            1205 => false,
            default => (new self)->causedByConcurrencyError($e) && ! str_contains($e->getMessage(), 'Lock wait timeout exceeded'),
        };
    }

    /** Throw $e again when it has taken an open transaction with it; otherwise the caller may drop it. */
    public static function rethrow(Throwable $e): void
    {
        if (DB::transactionLevel() > 0 && (self::endedBySomebodyElse($e) || (new self)->causedByConcurrencyError($e))) {
            throw $e;
        }
    }
}
