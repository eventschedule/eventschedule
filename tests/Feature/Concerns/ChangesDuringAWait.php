<?php

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * What somebody else stores while the code under test waits for a row they hold. It is stored on the
 * one connection a test has, at the moment the lock is asked for, so whatever the code read before
 * that is old and whatever it reads after is not.
 */
trait ChangesDuringAWait
{
    /** Somebody else's change was made: false at the end of a test means that the code never waited there. */
    protected bool $changed = false;

    /** The first lock the code takes on a row of this table inside a transaction of its own (RefreshDatabase's is level 1). The table may be a pattern. */
    protected function whileWaitingFor(string $table, callable $change): void
    {
        $this->changed = false;

        DB::connection()->beforeExecuting(function (string $sql) use ($table, $change) {
            if (! $this->changed && DB::transactionLevel() > 1 && preg_match('/^(?:select .* from `'.$table.'`.* (?:for update|for share|lock in share mode)|update `'.$table.'`.*)$/', $sql)) {
                $this->changed = true;
                $change();
            }
        });
    }
}
