<?php

namespace Tests\Feature;

use App\Support\LostTransaction;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which of the database's answers a transaction is made again after: every one that ends it because of
 * somebody else's, however the server words it, and not a lock that was waited for and never came.
 */
class LostTransactionTest extends TestCase
{
    /** @return array<string, array{0: string, 1: ?int, 2: string, 3: int}> SQLSTATE, the server's number, its words, how often the work is done */
    public static function answers(): array
    {
        return [
            'a deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction', 3],
            'a deadlock, told in German' => ['40001', 1213, 'Beim Versuch, eine Sperre anzufordern, ist ein Deadlock aufgetreten', 3],
            'a deadlock with its number and no state' => ['HY000', 1213, 'Trovato deadlock', 3],
            'a serialization failure of any other number' => ['40001', 3101, 'Plugin instructed the server to rollback', 3],
            'MariaDB: the row has changed' => ['HY000', 1020, "Record has changed since last read in table 'event_seating_maps'", 3],
            'MariaDB: the same, told in French' => ['HY000', 1020, "Enregistrement modifié depuis sa dernière lecture dans la table 'x'", 3],
            'Galera, with the number of a deadlock' => ['40001', 1213, 'WSREP detected deadlock/conflict and aborted the transaction. Try restarting the transaction', 3],
            'Galera, without one' => ['HY000', null, 'WSREP detected deadlock/conflict and aborted the transaction. Try restarting the transaction', 3],
            'a lock that never came' => ['HY000', 1205, 'Lock wait timeout exceeded; try restarting transaction', 1],
            'a lock that never came, told in Spanish' => ['HY000', 1205, 'Tiempo de bloqueo de espera excedido', 1],
            'a lock that never came, under the state of a deadlock' => ['40001', 1205, 'Lock wait timeout exceeded; try restarting transaction', 1],
            'a lock that never came, without its number' => ['HY000', null, 'Lock wait timeout exceeded; try restarting transaction', 1],
            'a duplicate' => ['23000', 1062, "Duplicate entry 'x' for key 'y'", 1],
        ];
    }

    #[DataProvider('answers')]
    public function test_what_somebody_else_ended_is_done_again(string $state, ?int $number, string $words, int $times): void
    {
        $this->assertSame($times, $this->done(fn () => throw $this->answer($state, $number, $words)));
    }

    /** Laravel says a deadlock again on its way out of an inner transaction, and drops its number. */
    #[DataProvider('answers')]
    public function test_the_same_out_of_a_transaction_inside_it(string $state, ?int $number, string $words, int $times): void
    {
        $this->assertSame($times, $this->done(function () use ($state, $number, $words) {
            DB::transaction(fn () => throw $this->answer($state, $number, $words));
        }));
    }

    /** Bookkeeping drops its own errors, and must not drop the one that took the caller's rows with it. */
    #[DataProvider('answers')]
    public function test_bookkeeping_lets_a_lost_transaction_through(string $state, ?int $number, string $words, int $times): void
    {
        $lost = $times > 1 || $number === 1205 && $state === '40001' || str_starts_with($words, 'Lock wait timeout exceeded');
        $thrown = false;

        DB::beginTransaction();
        try {
            LostTransaction::rethrow($this->answer($state, $number, $words));
        } catch (QueryException) {
            $thrown = true;
        } finally {
            DB::rollBack();
        }

        $this->assertSame($lost, $thrown);
        LostTransaction::rethrow($this->answer($state, $number, $words));
    }

    private function answer(string $state, ?int $number, string $words): QueryException
    {
        $pdo = new PDOException('SQLSTATE['.$state.']: '.($number ? $number.' ' : '').$words);
        $pdo->errorInfo = [$state, $number, $words];
        (new \ReflectionProperty(\Exception::class, 'code'))->setValue($pdo, $state);

        return new QueryException('mysql', 'update `seats` set `x` = ?', [1], $pdo);
    }

    private function done(\Closure $work): int
    {
        $times = 0;

        try {
            LostTransaction::again(function () use ($work, &$times) {
                $times++;
                $work();
            });
            $this->fail('the last try is thrown on');
        } catch (QueryException|DeadlockException) {
            $this->assertSame(0, DB::transactionLevel());
        }

        return $times;
    }
}
