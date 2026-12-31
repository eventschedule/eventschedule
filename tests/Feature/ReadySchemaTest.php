<?php

namespace Tests\Feature;

use App\Services\Install\ReadySchema;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use ReflectionMethod;
use RuntimeException;
use Tests\Support\SchemaPicture;
use Tests\TestCase;
use Tests\TestDatabase;

/**
 * A new install starts from ready-made tables (App\Services\Install\ReadySchema) and not from some
 * four hundred migrations. What could go wrong, and what holds each:
 *  - the tables are not the ones the migrations make: the first test migrates one empty database
 *    each way and compares everything the server says about the two, and every row;
 *  - a database that is not a new one is touched: it is not, and the file is not even read;
 *  - a load that was cut off is taken for a finished one: it is marked until its last statement,
 *    and the next `migrate` goes on with it.
 *
 * No RefreshDatabase on purpose: these work on databases of their own, never the run's.
 */
class ReadySchemaTest extends TestCase
{
    /** Migrations newer than the file run on each new install one by one. More than this, and it is written again. */
    private const MOST_NEWER = 60;

    /**
     * Migrations the file stands for that ask how the install is set up. The file gives every install
     * the same, so each must do nothing on an empty database, whatever the setting.
     */
    private const ASK_THE_SETTINGS = [
        '2026_07_01_000008_ensure_selfhost_admin' => 'makes the first account an admin; there is none',
        '2026_09_08_000001_add_paypal_to_payment_method_enums' => 'names a setting in a comment only',
        '2026_11_18_100000_add_newsletter_review_and_mail_pause' => 'counts what schedules have sent; there are none',
        '2026_11_18_120000_add_federation_invite_to_users_table' => 'asks after a stored setting; there is none',
        '2026_11_26_000000_widen_spam_watch_and_drop_edge_blocks' => 'changes a stored setting; there is none',
    ];

    /** What the migrations alone made, read once for the whole class. @var list<string>|null */
    private static ?array $byMigrations = null;

    /** @var array<string, PDO> each database made here => the session that holds it from another run's clearing up */
    private array $made = [];

    protected function tearDown(): void
    {
        foreach ($this->made as $database => $holder) {
            DB::purge($database);

            // A migration that failed inside a transaction leaves its session in the error PHPUnit
            // keeps, and the drop would wait on that session for a year. The next run drops it.
            $holder->exec('SET SESSION lock_wait_timeout = 10');
            rescue(fn () => $holder->exec("DROP DATABASE IF EXISTS `{$database}`"), report: false);
        }

        $this->made = [];

        parent::tearDown();
    }

    public function test_a_new_install_has_exactly_what_the_migrations_make(): void
    {
        $new = $this->emptyDatabase('ready');
        config(['database.ready_schema' => true]);

        $this->assertSame(0, Artisan::call('migrate', ['--database' => $new->getName(), '--force' => true]));
        $this->assertStringContainsString('The tables of a new install are in place.', Artisan::output());

        $this->assertHasWhatTheMigrationsMake($new);
    }

    public function test_the_file_is_not_older_than_it_should_be(): void
    {
        $picture = require database_path(ReadySchema::FILE);
        $onDisk = array_map(fn (string $file) => basename($file, '.php'), glob(database_path('migrations/*.php')));

        $this->assertSame([], array_values(array_diff($picture['migrations'], $onDisk)), 'The file names migrations that are gone. '.$this->remedy());
        $this->assertLessThanOrEqual(self::MOST_NEWER, count(array_diff($onDisk, $picture['migrations'])),
            'Each of these runs one by one on every new install. '.$this->remedy());
    }

    public function test_no_migration_in_it_depends_on_how_the_install_is_set_up(): void
    {
        $asking = array_filter((require database_path(ReadySchema::FILE))['migrations'], fn (string $name) => preg_match(
            '/config\((?!\'database\.)|\benv\(|\bis_hosted|\bapp\(\)->environment|Setting::set\(/',
            (string) file_get_contents(database_path("migrations/{$name}.php")),
        ));

        $this->assertSame([], array_values(array_diff($asking, array_keys(self::ASK_THE_SETTINGS))),
            'database/schema/new-install.php gives every new install the same tables. If one of these does the same on an EMPTY '
            .'database whatever the setting, list it here with the reason; if not, the file must not stand for it.');
    }

    public function test_a_database_that_is_not_new_is_left_as_it_is(): void
    {
        config(['database.ready_schema' => true]);
        // Reading the file at all is the failure.
        $file = $this->pictureFile('<?php throw new RuntimeException("read");');

        $install = $this->emptyDatabase('ready');
        $install->statement('CREATE TABLE `users` (`id` int)');
        $this->migrationsTable($install, ['0001_01_01_000000_create_users_table']);
        $before = $this->snapshot($install);

        $this->assertNull((new ReadySchema($install, $file))->load());
        $this->assertSame($before, $this->snapshot($install));
    }

    public function test_a_restored_database_with_no_migration_on_record_is_left_as_it_is(): void
    {
        config(['database.ready_schema' => true]);

        $restored = $this->emptyDatabase('ready');
        $restored->statement('CREATE TABLE `users` (`id` int)');
        $this->migrationsTable($restored, []);
        $before = $this->snapshot($restored);

        $this->assertNull((new ReadySchema($restored))->load());
        $this->assertSame($before, $this->snapshot($restored));
    }

    public function test_switched_off_or_with_other_settings_for_its_tables_the_migrations_run(): void
    {
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, []);
        $this->assertNull((new ReadySchema($new))->load(), 'phpunit.xml switches it off');

        config(['database.ready_schema' => true]);

        foreach (['prefix' => 'es_', 'collation' => 'utf8mb4_bin', 'engine' => 'MyISAM'] as $setting => $value) {
            config(['database.connections.other' => [$setting => $value] + $new->getConfig()]);
            DB::purge('other');
            $other = DB::connection('other');

            if ($setting === 'prefix') {
                $this->migrationsTable($other, []);
            }

            $this->assertNull((new ReadySchema($other))->load(), $setting);
        }

        DB::purge('other');
    }

    public function test_a_load_that_was_cut_off_is_known_for_one_and_goes_on(): void
    {
        config(['database.ready_schema' => true]);
        $picture = require database_path(ReadySchema::FILE);
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, []);

        // No time at all: marked, and not one table.
        $tables = new ReadySchema($new);
        $this->assertFalse($tables->load(0.0));
        $this->assertSame([0, count($picture['migrations'])], $tables->progress());
        $this->assertSame([ReadySchema::MARKER.md5_file(database_path(ReadySchema::FILE))], $new->table('migrations')->pluck('migration')->all());

        // A process killed a third of the way.
        $new->statement('SET SESSION foreign_key_checks = 0');
        foreach (array_slice($picture['tables'], 0, 50) as $create) {
            $new->unprepared($create);
        }
        $this->assertGreaterThan(100, $tables->progress()[0]);
        $this->assertLessThan(count($picture['migrations']), $tables->progress()[0]);

        // A version that knows no ready-made tables must not take it for an install either.
        $this->assertSame(1, $new->table('migrations')->count());

        Artisan::call('migrate', ['--database' => $new->getName(), '--force' => true]);

        $this->assertHasWhatTheMigrationsMake($new);
    }

    public function test_one_cut_off_under_another_version_starts_again(): void
    {
        config(['database.ready_schema' => true]);
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, [ReadySchema::MARKER.'another', '0001_01_01_000000_create_users_table']);
        $new->statement('CREATE TABLE `users` (`id` int)');

        $this->assertTrue((new ReadySchema($new))->load());
        Artisan::call('migrate', ['--database' => $new->getName(), '--force' => true]);

        $this->assertHasWhatTheMigrationsMake($new);
    }

    public function test_one_cut_off_and_then_switched_off_is_empty_again(): void
    {
        config(['database.ready_schema' => true]);
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, [ReadySchema::MARKER.md5_file(database_path(ReadySchema::FILE))]);
        $new->statement('CREATE TABLE `users` (`id` int)');

        config(['database.ready_schema' => false]);
        $this->assertNull((new ReadySchema($new))->load());

        $this->assertSame(['migrations'], $new->getSchemaBuilder()->getTableListing($new->getDatabaseName(), false));
        $this->assertFalse($new->table('migrations')->exists());
    }

    public function test_nothing_somebody_saved_is_ever_removed(): void
    {
        config(['database.ready_schema' => true]);
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, [ReadySchema::MARKER.'another']);
        $new->statement('CREATE TABLE `users` (`id` int)');
        $new->table('users')->insert(['id' => 7]);
        $before = $this->snapshot($new);

        try {
            (new ReadySchema($new))->load();
            $this->fail('A table with a row in it was not noticed.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('`users`', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot($new));
    }

    public function test_where_a_table_is_refused_nothing_is_left_and_the_migrations_run(): void
    {
        config(['database.ready_schema' => true]);
        Log::spy();
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, []);
        $file = $this->pictureFile(<<<'PHP'
            <?php return ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'migrations' => [], 'tables' => [
                'users' => 'CREATE TABLE `users` (`id` int)',
                'wide' => 'CREATE TABLE `wide` (`id` no_such_type)',
            ]];
            PHP);

        $this->assertNull((new ReadySchema($new, $file))->load());
        $this->assertSame(['migrations'], $new->getSchemaBuilder()->getTableListing($new->getDatabaseName(), false));
        $this->assertFalse($new->table('migrations')->exists());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_second_process_waits_for_the_first(): void
    {
        config(['database.ready_schema' => true]);
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, []);

        $first = $this->server();
        $first->query("SELECT GET_LOCK('new_install_".md5($new->getDatabaseName())."', 0)");

        $this->assertFalse((new ReadySchema($new))->load(5, wait: 0));
        $this->assertFalse($new->table('migrations')->exists());

        $this->expectExceptionMessage('Another process is making the tables');
        (new ReadySchema($new))->load(wait: 0);
    }

    public function test_a_migrate_of_some_files_or_of_none_makes_no_tables(): void
    {
        config(['database.ready_schema' => true]);
        $new = $this->emptyDatabase('ready');
        $this->migrationsTable($new, []);

        // Some migrations read what an earlier one made, so a pretended run of them all ends early.
        rescue(fn () => Artisan::call('migrate', ['--database' => $new->getName(), '--force' => true, '--pretend' => true]), report: false);
        $this->assertSame(['migrations'], $new->getSchemaBuilder()->getTableListing($new->getDatabaseName(), false));

        Artisan::call('migrate', ['--database' => $new->getName(), '--force' => true, '--path' => 'database/migrations/0001_01_01_000001_create_cache_table.php']);
        $this->assertSame(['0001_01_01_000001_create_cache_table'], $new->table('migrations')->pluck('migration')->all());
    }

    public function test_the_setup_wizard_makes_them_too(): void
    {
        $new = $this->emptyDatabase('ready');
        config([
            'database.ready_schema' => true,
            'app.hosted' => false,
            'app.is_nexus' => false,
            'app.is_testing' => false,
            'app.url' => '',
        ]);

        $fields = ['database_name' => $new->getDatabaseName()];
        foreach (['host', 'port', 'username', 'password'] as $field) {
            $fields["database_{$field}"] = (string) $new->getConfig($field);
        }

        $last = -1;

        do {
            $answer = $this->postJson(route('sign_up.migrate'), $fields)->assertOk()->json();
            $this->assertGreaterThan($last, $answer['migrated'], 'the page takes a slice that moved nothing on for a failure');
            $last = $answer['migrated'];
        } while (! $answer['done']);

        $this->assertSame($answer['total'], $answer['migrated']);
        DB::purge('mysql');
        $this->assertHasWhatTheMigrationsMake($new);
    }

    /** Everything the server says of the database, against one made by every migration in turn. */
    private function assertHasWhatTheMigrationsMake(Connection $database): void
    {
        if (self::$byMigrations === null) {
            $ready = config('database.ready_schema');
            config(['database.ready_schema' => false]);
            $plain = $this->emptyDatabase('plain');
            Artisan::call('migrate', ['--database' => $plain->getName(), '--force' => true]);
            self::$byMigrations = $this->withoutBatches($this->snapshot($plain));
            config(['database.ready_schema' => $ready]);
        }

        $made = $this->withoutBatches($this->snapshot($database));

        $this->assertGreaterThan(4000, count($made));
        $this->assertSame(
            ['only the migrations make' => [], 'only the ready-made tables have' => []],
            [
                'only the migrations make' => array_values(array_diff(self::$byMigrations, $made)),
                'only the ready-made tables have' => array_values(array_diff($made, self::$byMigrations)),
            ],
            'A new install would differ from an updated one. '.$this->remedy(),
        );
    }

    private function remedy(): string
    {
        return 'Run `php artisan app:ready-schema` (MySQL 8) and commit database/schema/new-install.php.';
    }

    /**
     * The migrations newer than the file are a second batch, in an order of their own. That they are
     * all there is what counts.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function withoutBatches(array $lines): array
    {
        return preg_replace('/^ROW migrations \{"id":\d+,("migration":"\w+"),"batch":\d+\}$/', 'ROW migrations $1', $lines);
    }

    /** @return list<string> */
    private function snapshot(Connection $database): array
    {
        return SchemaPicture::of($this->server(), $database->getDatabaseName());
    }

    private function emptyDatabase(string $name): Connection
    {
        // The prefix the developer's MySQL user may create under (CLAUDE.md, Testing).
        $database = substr(config('database.connections.mysql.database'), 0, 40).'_'.$name;
        $holder = $this->server();

        try {
            $holder->query('SELECT GET_LOCK('.$holder->quote(TestDatabase::serverLockName($database)).', 60)');
            $holder->exec("DROP DATABASE IF EXISTS `{$database}`");
            $holder->exec("CREATE DATABASE `{$database}`");
        } catch (\PDOException $e) {
            $this->markTestSkipped('This MySQL user cannot create a database of its own: '.$e->getMessage());
        }

        $this->made[$database] = $holder;
        config(["database.connections.{$database}" => ['database' => $database] + config('database.connections.mysql')]);

        return DB::connection($database);
    }

    /** @param  list<string>  $names */
    private function migrationsTable(Connection $database, array $names): void
    {
        $database->getSchemaBuilder()->create('migrations', function ($table) {
            $table->increments('id');
            $table->string('migration');
            $table->integer('batch');
        });
        $database->table('migrations')->insert(array_map(
            fn (string $name) => ['migration' => $name, 'batch' => str_starts_with($name, ReadySchema::MARKER) ? 0 : 1],
            $names,
        ));
    }

    private function pictureFile(string $php): string
    {
        $file = tempnam(sys_get_temp_dir(), 'ready-schema');
        file_put_contents($file, $php);
        $this->beforeApplicationDestroyed(fn () => @unlink($file));

        return $file;
    }

    private function server(): PDO
    {
        $credentials = (new ReflectionMethod(TestDatabase::class, 'credentials'))->invoke(null, base_path());

        return (new ReflectionMethod(TestDatabase::class, 'connect'))->invoke(null, $credentials);
    }
}
