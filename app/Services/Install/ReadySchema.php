<?php

namespace App\Services\Install;

use Illuminate\Database\Connection;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The tables of a new install, made in one go instead of by some four hundred migrations.
 *
 * The migrations take three seconds of work on an empty database and wait on the disk some eight
 * thousand times, so a first start took minutes on a small server. database/schema/new-install.php
 * holds every table as they leave it and the names of the migrations it stands for; `migrate` then
 * runs what is newer. `php artisan app:ready-schema` writes that file, ReadySchemaTest holds it to
 * the migrations.
 *
 * Laravel's own database/schema/mysql-schema.sql is not used: it is loaded with the `mysql` command
 * line program, which a shared host often lacks, and then `migrate` fails. This needs PDO alone.
 *
 * Only for a database with none of these tables and no migration on record. Until the last table
 * stands, `migrations` holds one row that is no migration (MARKER), written before the first table
 * and swapped for the real names in one transaction. So a load that was cut off is known for one:
 * the next goes on where it stopped, and nothing takes the database for a finished one. Where a
 * table cannot be made, what was made is taken away and the migrations run as they always did.
 */
class ReadySchema
{
    use DetectsLostConnections;

    public const FILE = 'schema/new-install.php';

    /** Followed by the picture's hash. No migration file is ever called this. */
    public const MARKER = 'unfinished_new_install:';

    /** @var array{charset: string, collation: string, migrations: list<string>, tables: array<string, string>}|null */
    private ?array $picture = null;

    public function __construct(private Connection $connection, private ?string $file = null)
    {
        $this->file ??= database_path(self::FILE);
    }

    /**
     * Makes the tables where this database is a new one, or goes on with a load that was cut off.
     *
     * @param  float|null  $seconds  start no table after this long; null for no limit
     * @param  int  $wait  how many seconds to wait for another process doing the same
     * @return bool|null true: the tables stand; false: more to do, call again; null: nothing done
     *                   here, the migrations are to run as always
     */
    public function load(?float $seconds = null, int $wait = 600): ?bool
    {
        $until = $seconds === null ? INF : microtime(true) + $seconds;

        if (! $this->isFor()) {
            return null;
        }

        // Two processes of one first start (the app and its scheduler, a wizard pressed twice).
        $lock = 'new_install_'.md5($this->connection->getDatabaseName());

        if (! $this->scalar('SELECT GET_LOCK(?, ?)', [$lock, $wait])) {
            if ($seconds !== null) {
                return false;
            }

            throw new RuntimeException('Another process is making the tables of this new install, and has not finished. Try again in a few minutes.');
        }

        try {
            // Asked again: the process that held the lock may have finished, or given up.
            return match (true) {
                ! $this->isFor() => null,
                $this->fits() => $this->make($until),
                // Cut off, and since then switched off or not for these settings any more.
                default => $this->takeAway(),
            };
        } finally {
            rescue(fn () => $this->scalar('SELECT RELEASE_LOCK(?)', [$lock]), report: false);
        }
    }

    /** @return array{int, int} how many of the picture's migrations the tables made so far stand for, and how many it has */
    public function progress(): array
    {
        $names = count($this->picture()['migrations']);
        $tables = count($this->picture()['tables']) + 1;
        $made = count($this->standing());

        return [intdiv($names * $made, $tables), $names];
    }

    /**
     * Whether this is a new database, or one whose load was cut off. An install costs two short queries here.
     *
     * @phpstan-impure
     */
    private function isFor(): bool
    {
        if (! in_array($this->connection->getDriverName(), ['mysql', 'mariadb'], true) || ! is_file((string) $this->file)) {
            return false;
        }

        if ($this->marker() !== null) {
            return true;
        }

        return ! $this->connection->table($this->migrationsTable())->useWritePdo()->exists()
            && $this->fits()
            && $this->standing() === [];
    }

    /** Whether the picture is of the tables this install's own migrations would make. */
    private function fits(): bool
    {
        if (! config('database.ready_schema')) {
            return false;
        }

        $picture = $this->picture();

        return (string) $this->connection->getTablePrefix() === ''
            && $this->connection->getConfig('charset') === $picture['charset']
            && $this->connection->getConfig('collation') === $picture['collation']
            // An engine named in the settings is given to every table the migrations make.
            && ! $this->connection->getConfig('engine')
            && array_filter($picture['migrations'], fn (string $name) => ! is_file(database_path("migrations/{$name}.php"))) === [];
    }

    private function make(float $until): ?bool
    {
        $marker = self::MARKER.md5_file((string) $this->file);
        $found = $this->marker();

        // Cut off, and another version of the app was put in before the next start: its picture, or, by
        // one that knows no picture, some of the migrations.
        if ($found !== null && ($found !== $marker || $this->connection->table($this->migrationsTable())->useWritePdo()->count() > 1)) {
            $this->takeAway();
            $found = null;
        }

        if ($found === null) {
            $this->connection->table($this->migrationsTable())->insert(['migration' => $marker, 'batch' => 0]);
        }

        $table = '';

        try {
            // The tables name each other in no order that suits them all.
            $this->connection->statement('SET SESSION foreign_key_checks = 0');

            foreach (array_diff_key($this->picture()['tables'], array_flip($this->standing())) as $table => $create) {
                if (microtime(true) >= $until) {
                    return false;
                }

                $this->connection->unprepared($create);
            }

            $this->finish();
        } catch (Throwable $e) {
            // The server went away: the next call goes on from here.
            if ($this->causedByLostConnection($e)) {
                throw $e;
            }

            Log::warning('The ready-made tables could not be used'.($table === '' ? '' : " (at {$table})").', so the migrations run one by one: '.$e->getMessage());

            return $this->takeAway();
        } finally {
            rescue(fn () => $this->connection->statement('SET SESSION foreign_key_checks = 1'), report: false);
        }

        return true;
    }

    /** The one moment the database becomes a finished one. */
    private function finish(): void
    {
        $this->connection->transaction(function () {
            $migrations = $this->connection->table($this->migrationsTable());

            $migrations->clone()->delete();
            $migrations->clone()->insert(array_map(
                fn (string $name, int $i) => ['id' => $i + 1, 'migration' => $name, 'batch' => 1],
                $this->picture()['migrations'],
                array_keys($this->picture()['migrations']),
            ));
        });
    }

    /** Back to an empty database. Only ever after the marker was found or written, and never with a row in a table. */
    private function takeAway(): null
    {
        $standing = $this->standing();

        foreach ($standing as $table) {
            if ($this->connection->table($table)->useWritePdo()->exists()) {
                throw new RuntimeException("The making of this new install's tables was cut off, and since then something was saved in `{$table}`. Nothing was removed. Empty the database to start again.");
            }
        }

        $this->connection->statement('SET SESSION foreign_key_checks = 0');

        foreach ($standing as $table) {
            $this->connection->unprepared("DROP TABLE `{$table}`");
        }

        $this->connection->statement('SET SESSION foreign_key_checks = 1');
        $this->connection->table($this->migrationsTable())->delete();

        return null;
    }

    private function marker(): ?string
    {
        return $this->connection->table($this->migrationsTable())->useWritePdo()
            ->where('batch', 0)->where('migration', 'like', self::MARKER.'%')->value('migration');
    }

    /** @return list<string> the picture's tables that are in the database */
    private function standing(): array
    {
        $tables = array_map(
            fn (object $row) => strtolower($row->name),
            $this->connection->select('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()', [], false),
        );

        return array_values(array_intersect(array_keys($this->picture()['tables']), $tables));
    }

    /** @return array{charset: string, collation: string, migrations: list<string>, tables: array<string, string>} */
    private function picture(): array
    {
        return $this->picture ??= require $this->file;
    }

    private function migrationsTable(): string
    {
        $table = config('database.migrations');

        return is_array($table) ? $table['table'] : $table;
    }

    /** @param  list<mixed>  $bindings */
    private function scalar(string $query, array $bindings): mixed
    {
        return $this->connection->scalar($query, $bindings, false);
    }
}
