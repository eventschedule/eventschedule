<?php

namespace Tests\Feature\Concerns;

use App\Support\AfterCommit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\QueryGuard;

/**
 * Two runs of the same act from the same start, compared by every value of every row, one of them with
 * a transaction that MySQL has ended and that was made again. For a test that commits for real: the
 * rows of the run before go, and so do the numbers it used up, a lost try's too.
 */
trait ComparesWhatIsStored
{
    /** @var list<string> the tables that hold rows in a database nobody has used */
    private array $filled = [];

    /** @var array<string, string> the tables whose numbers were used */
    private array $written = [];

    private function compareWhatIsStored(): void
    {
        // No word comes twice, or a file of one run would be the file of the next.
        $words = 0;
        Str::createRandomStringsUsing(function (int $length) use (&$words) {
            return substr(str_repeat('x', $length).(++$words), -$length);
        });
        $this->filled = array_keys($this->storedRows());
        // An earlier test, whose rows were taken back, has used some numbers up.
        DB::statement('SET SESSION information_schema_stats_expiry = 0');
        $used = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->where('auto_increment', '>', 1)->pluck('TABLE_NAME')->diff($this->filled)->all();
        $this->written = array_combine($used, $used);

        DB::connection()->beforeExecuting(function (string $sql) {
            if (preg_match('/^\s*insert\b(?: ignore)?(?: into)? `?(\w+)/i', $sql, $match)) {
                $this->written[$match[1]] = $match[1];
            }
        });
    }

    /** @return array<string, list<string>> every row of every table, a random word as the word it is and not as which */
    private function storedRows(): array
    {
        $rows = [];
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            // What is stored encrypted is another string every time, and a random word a new one.
            if ($stored = DB::table($table)->get()->map(fn ($row) => $this->withoutWords(json_encode($this->schedulesInOneOrder((array) $row))))->sort()->values()->all()) {
                $rows[$table] = $stored;
            }
        }

        return $rows;
    }

    /** Nothing says in which order a webhook names an event's schedules, and the database does not keep to one. */
    private function schedulesInOneOrder(array $row): array
    {
        $payload = json_decode($row['payload'] ?? '', true);
        if (is_array($payload['data']['schedules'] ?? null)) {
            $payload['data']['schedules'] = collect($payload['data']['schedules'])->sortBy('id')->values()->all();
            $row['payload'] = json_encode($payload);
        }

        return $row;
    }

    private function withoutWords(string $stored): string
    {
        // The colours of a page made for a new performer or place are drawn, and how long a webhook
        // took to answer is read off a clock.
        return preg_replace(['/"eyJpdiI6[^"]+"/', '#\$2y\$[\w./\\\\$]+#', '/x+\d+/', '/"background_colors":"[^"]*","background_rotation":\d+/', '/"duration_ms":\d+/'], ['"encrypted"', 'hashed', 'random', '"background":"drawn"', '"duration_ms":"measured"'], $stored);
    }

    /** @return array<string, list<string>> the rows of the one that the other does not have */
    private function besides(array $rows, array $others): array
    {
        return array_filter(array_map(fn ($table) => array_values(array_diff($rows[$table], $others[$table] ?? [])), array_combine(array_keys($rows), array_keys($rows))));
    }

    private function assertSameStored(array $expected, array $rows, string $message): void
    {
        $this->assertSame($this->besides($expected, $rows), $this->besides($rows, $expected), $message);
        $this->assertSame(array_map('count', $expected), array_map('count', $rows), $message);
    }

    /** MySQL ends the transaction and every row of it is gone. */
    private function loseTheTransaction(string $sql, array $bindings): never
    {
        if (! AfterCommit::waits()) {
            throw new \LogicException('there is no transaction to lose');
        }

        DB::connection()->getPdo()->exec('ROLLBACK');
        $this->countFromTheEnd();

        // Each try is held to the number of its own queries.
        QueryGuard::push('measure', 'another try');

        $lost = new \PDOException('Deadlock found when trying to get lock; try restarting transaction');
        $lost->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

        throw new QueryException('mysql', $sql, $bindings, $lost);
    }

    private function countFromTheEnd(): void
    {
        foreach ($this->written as $table) {
            // Through PDO, so that nobody who counts the statements of a run sees it.
            DB::connection()->getPdo()->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        }
    }

    /** Everything stored since goes, and the next run has the same numbers. */
    private function fromTheSameStart(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_diff(array_keys($this->storedRows()), $this->filled) as $table) {
            DB::table($table)->delete();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        $this->countFromTheEnd();
        $this->written = [];
        // What a run put off until its answer had gone would run again after the next one, whose rows have its numbers.
        (fn () => $this->terminatingCallbacks = [])->call($this->app);

        fake()->unique(true);
        // A generator of an earlier test draws a new seed when it is let go, which could come after ours.
        gc_collect_cycles();
        fake()->seed(1);
    }

    private function randomAgain(): void
    {
        Str::createRandomStringsNormally();
    }
}
