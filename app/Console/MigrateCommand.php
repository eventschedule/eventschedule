<?php

namespace App\Console;

use App\Services\Install\ReadySchema;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Console\Migrations\MigrateCommand as LaravelMigrateCommand;

/**
 * Laravel's `migrate`, which on the empty database of a new install makes the tables in one go
 * before it runs what is left (App\Services\Install\ReadySchema). Any other database is migrated
 * as before.
 */
class MigrateCommand extends LaravelMigrateCommand
{
    public static function wrap(LaravelMigrateCommand $command, Dispatcher $events): self
    {
        return new self($command->migrator, $events);
    }

    protected function prepareDatabase()
    {
        parent::prepareDatabase();

        // With a path only those files are wanted, and with --step each in a batch of its own.
        if ($this->option('pretend') || $this->option('path') || $this->option('step')) {
            return;
        }

        $connection = $this->migrator->resolveConnection($this->option('database'));

        if ($connection instanceof Connection && (new ReadySchema($connection))->load()) {
            $this->components->info('The tables of a new install are in place.');
        }
    }
}
