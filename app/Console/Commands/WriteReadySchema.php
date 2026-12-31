<?php

namespace App\Console\Commands;

use App\Services\Install\ReadySchema;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;

/**
 * Writes database/schema/new-install.php, the tables a new install is given in one go
 * (App\Services\Install\ReadySchema): every migration is run, one by one, on an empty database of
 * its own, and the tables are read back from it.
 *
 * Not needed with each new migration, which simply runs after the file's. ReadySchemaTest says when
 * it is: when the two ways no longer give the same tables, or too many migrations are newer than
 * the file. Never run by the scheduler.
 *
 * The file holds no rows. A migration that puts one in an empty database is refused here: what it
 * writes may be a date, a key or a setting of the one install.
 */
class WriteReadySchema extends Command
{
    protected $signature = 'app:ready-schema {--build-in=eventschedule_test_readyschema : An empty database to build in, made and dropped here}';

    protected $description = 'Write database/schema/new-install.php, the tables a new install starts with, from the migrations';

    /**
     * The database it is built in has a collation nothing here asks for, so a table that has it got
     * it from its database (one a migration writes out in SQL), and will on a new install too.
     */
    private const DATABASE_COLLATION = 'utf8mb4_swedish_ci';

    public function handle(Migrator $migrator): int
    {
        $database = (string) $this->option('build-in');
        $settings = config('database.connections.mysql');

        $server = DB::connection('mysql');

        if (! $server instanceof MySqlConnection || $server->isMaria() || version_compare($server->getServerVersion(), '8.0', '<')) {
            // MariaDB writes a JSON column as text with a check, which MySQL would keep as text.
            $this->error('Run this on MySQL 8: what it writes is read by MariaDB too, and not the other way round.');

            return self::FAILURE;
        }

        if ($server->scalar('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?', [$database])) {
            $this->error("There is a database called {$database} already. Drop it, or name another with --build-in.");

            return self::FAILURE;
        }

        // A migration that reads a setting must not leave what it read in this machine's cache.
        config(['cache.default' => 'array', 'database.ready_schema' => false, 'database.connections.ready_schema' => ['database' => $database] + $settings]);

        // The name under which a test run holds a schema: another run's clearing up leaves it alone.
        $server->scalar('SELECT GET_LOCK(?, 0)', ['es_test_schema:'.$database]);
        $server->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE ".self::DATABASE_COLLATION);

        try {
            $this->callSilent('migrate', ['--database' => 'ready_schema', '--force' => true]);

            return $this->write(DB::connection('ready_schema'), array_keys($migrator->getMigrationFiles([database_path('migrations')])), $settings);
        } finally {
            $server->statement("DROP DATABASE `{$database}`");
        }
    }

    /**
     * @param  list<string>  $migrations
     * @param  array<string, mixed>  $settings
     */
    private function write(Connection $connection, array $migrations, array $settings): int
    {
        $tables = [];

        foreach ($connection->select('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name') as $row) {
            if ($row->name === 'migrations') {
                continue;
            }

            if ($connection->table($row->name)->exists()) {
                $this->error("A migration puts rows in `{$row->name}` on an empty database. The file holds none, so new installs would lack them.");

                return self::FAILURE;
            }

            $tables[$row->name] = $this->createStatement($connection, $row->name, $settings['collation']);
        }

        $file = "<?php\n\n"
            ."// Written by `php artisan app:ready-schema`, never by hand: the tables as the migrations named here\n"
            ."// leave them, for the empty database of a new install (App\\Services\\Install\\ReadySchema).\n\n"
            ."return [\n"
            ."    'charset' => '{$settings['charset']}',\n"
            ."    'collation' => '{$settings['collation']}',\n"
            ."    'migrations' => [\n"
            .implode('', array_map(fn (string $name) => "        '{$name}',\n", $migrations))
            ."    ],\n"
            ."    'tables' => [\n";

        foreach ($tables as $name => $create) {
            $file .= "        '{$name}' => <<<'SQL'\n            ".str_replace("\n", "\n            ", $create)."\n            SQL,\n";
        }

        file_put_contents(database_path(ReadySchema::FILE), $file."    ],\n];\n");
        $this->info(count($tables).' tables, as '.count($migrations).' migrations leave them.');

        return self::SUCCESS;
    }

    /**
     * What the server says would make the table, less what the migrations leave to others: the engine
     * and the row format to the server, and a collation to the database, or on a column to the table
     * (said out loud there, MySQL would keep it as the column's own).
     */
    private function createStatement(Connection $connection, string $table, string $collation): string
    {
        $create = ((array) $connection->selectOne("SHOW CREATE TABLE `{$table}`"))['Create Table'];
        $create = (string) preg_replace('/^\) ENGINE=\w+(?: AUTO_INCREMENT=\d+)? /m', ') ', $create);

        // The connection's own character set, which MySQL writes out before each text of an expression
        // and MariaDB would keep as part of it.
        $create = str_replace("_utf8mb4'", "'", $create);

        if (str_ends_with($create, ' COLLATE='.self::DATABASE_COLLATION)) {
            $create = (string) preg_replace('/ DEFAULT CHARSET=\w+ COLLATE=\w+$/', '', $create);
            $collation = self::DATABASE_COLLATION;
        }

        return (string) preg_replace('/^(  `\w+` (?:(?! CHARACTER SET | COLLATE ).)+) COLLATE '.$collation.'(?= |,|$)/m', '$1', $create);
    }
}
