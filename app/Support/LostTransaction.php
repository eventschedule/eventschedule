<?php

namespace App\Support;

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
 * Where a person waits for the answer, the outermost transaction is made again instead: MySQL has
 * ended one of two, the other goes on, and the second try finds it gone. DB::transaction() does that
 * when it is handed TRIES, and every closure handed it keeps three rules. It asks nobody outside the
 * database for anything: no gateway, no mail, no job, no session (what must follow a stored row waits
 * for the commit, AfterCommit). It reads what it decides on inside itself. And whatever it leaves in
 * a variable of its caller is set back as its first line, because the rows of a lost try are gone and
 * PHP's memory of them is not.
 */
final class LostTransaction
{
    use DetectsConcurrencyErrors;

    /** The first try, and two more when MySQL ends the transaction in a deadlock. */
    public const TRIES = 3;

    /** Throw $e again when it has taken an open transaction with it; otherwise the caller may drop it. */
    public static function rethrow(Throwable $e): void
    {
        if (DB::transactionLevel() > 0 && (new self)->causedByConcurrencyError($e)) {
            throw $e;
        }
    }
}
