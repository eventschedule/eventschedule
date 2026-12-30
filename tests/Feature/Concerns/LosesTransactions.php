<?php

namespace Tests\Feature\Concerns;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * A deadlock, the way MySQL deals one out: the statement fails AND the whole transaction it was in
 * is rolled back. The second half is what code that catches and drops the error cannot see, so a
 * fake that only threw would prove nothing.
 *
 * The transaction that is lost is the innermost one the code under test opened: RefreshDatabase's
 * own is level 1, so that one is level 2 and its savepoint is trans2.
 */
trait LosesTransactions
{
    protected int $deadlocks = 0;

    /** The next insert into this table from inside a transaction is picked as a deadlock's victim, once. */
    protected function deadlockOn(string $table): void
    {
        $this->deadlocks = 0;

        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use ($table) {
            if ($this->deadlocks > 0 || DB::transactionLevel() < 2 || ! preg_match('/^\s*insert (?:ignore )?into `?'.$table.'\b/i', $sql)) {
                return;
            }

            $this->deadlocks++;
            DB::connection()->getPdo()->exec('ROLLBACK TO SAVEPOINT trans2');

            $cause = new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
            $cause->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction'];

            throw new QueryException('mysql', $sql, $bindings, $cause);
        });
    }
}
