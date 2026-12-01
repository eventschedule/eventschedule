<?php

namespace Tests\Feature;

use PDO;
use ReflectionMethod;
use Tests\TestCase;
use Tests\TestDatabase;

/**
 * The prune never drops a schema another run is using, even a run in ANOTHER checkout.
 *
 * Each run's lock file lives in its own checkout's storage/, so a run in a second worktree found
 * no file for a schema the first was using; while that first run was inside migrate:fresh its
 * schema had no tables, which the prune reads as "died before migrating", and it was dropped
 * mid-run ("Unknown database", three times in one afternoon of refactor lanes). A schema is now
 * also held by a MySQL named lock for the life of its run (TestDatabase::holdServerLock()), which
 * every run on the server can see.
 *
 * No RefreshDatabase on purpose: this works on a schema of its own, never the run's.
 */
class TestDatabasePruneLockTest extends TestCase
{
    private const SCHEMA = 'eventschedule_test_zzprunelock';

    private function connection(): PDO
    {
        $credentials = (new ReflectionMethod(TestDatabase::class, 'credentials'))->invoke(null, base_path());

        return (new ReflectionMethod(TestDatabase::class, 'connect'))->invoke(null, $credentials);
    }

    private function prune(PDO $connection): void
    {
        // A base path with no lock files: the run holding the schema is in another checkout.
        $elsewhere = sys_get_temp_dir().'/es-prune-lock-test-'.getmypid();

        (new ReflectionMethod(TestDatabase::class, 'pruneStaleDatabases'))
            ->invoke(null, $connection, $elsewhere, 'eventschedule_test', 'eventschedule_test_not_this_one');
    }

    private function exists(PDO $connection): bool
    {
        $statement = $connection->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
        $statement->execute([self::SCHEMA]);

        return (int) $statement->fetchColumn() === 1;
    }

    public function test_a_schema_held_by_a_run_in_another_checkout_is_not_reclaimed(): void
    {
        $prober = $this->connection();

        try {
            $prober->exec('CREATE DATABASE IF NOT EXISTS `'.self::SCHEMA.'`');
        } catch (\PDOException $e) {
            $this->markTestSkipped('This MySQL user cannot create a schema of its own: '.$e->getMessage());
        }

        // The other run: its own session, holding the schema while it has no tables yet.
        $otherRun = $this->connection();
        $take = $otherRun->prepare('SELECT GET_LOCK(?, 0)');
        $take->execute([TestDatabase::serverLockName(self::SCHEMA)]);
        $this->assertSame(1, (int) $take->fetchColumn());

        try {
            $this->prune($prober);
            $this->assertTrue($this->exists($prober), 'a schema another run holds must survive the prune');

            $release = $otherRun->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([TestDatabase::serverLockName(self::SCHEMA)]);

            $this->prune($prober);
            $this->assertFalse($this->exists($prober), 'once its run has ended, an empty schema is reclaimed as before');
        } finally {
            $prober->exec('DROP DATABASE IF EXISTS `'.self::SCHEMA.'`');
        }
    }
}
