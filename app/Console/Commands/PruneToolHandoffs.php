<?php

namespace App\Console\Commands;

use App\Services\Events\FlyerHandoff;
use Illuminate\Console\Command;

/**
 * Deletes the flyers the flyer maker's "Publish as a live event" left waiting (FlyerHandoff) once
 * their two hours are up: a flyer nobody signed up for, or whose form was never saved. A save that
 * uses one deletes it at once; this is for the rest.
 *
 * Hourly on both cron rails (routes/console.php and AppController::translateData()).
 */
class PruneToolHandoffs extends Command
{
    protected $signature = 'app:prune-tool-handoffs';

    protected $description = 'Delete flyers handed over by the flyer maker whose time has passed';

    public function handle(): int
    {
        $deleted = FlyerHandoff::prune();

        $this->info("Deleted {$deleted} expired flyer hand-offs.");

        return Command::SUCCESS;
    }
}
