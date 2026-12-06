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
 */
final class LostTransaction
{
    use DetectsConcurrencyErrors;

    /** Throw $e again when it has taken an open transaction with it; otherwise the caller may drop it. */
    public static function rethrow(Throwable $e): void
    {
        if (DB::transactionLevel() > 0 && (new self)->causedByConcurrencyError($e)) {
            throw $e;
        }
    }
}
