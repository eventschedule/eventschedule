<?php

namespace App\Console\Commands;

use App\Services\Updates\AutomaticUpdates;
use Illuminate\Console\Command;

/**
 * Automatic updates (App\Services\Updates\AutomaticUpdates): tells the admins how the last one
 * ended, and in its hour of the night starts the next, when an admin turned them on.
 *
 * Hourly on both cron rails (routes/console.php and AppController::translateData()). On the HTTP
 * rail it may install the update itself, so there it is the last thing the request does.
 */
class AutoUpdate extends Command
{
    protected $signature = 'app:auto-update';

    protected $description = 'Install a new release by itself, once a day at night, where an admin turned automatic updates on';

    public function handle(AutomaticUpdates $automatic): int
    {
        $this->line('Automatic updates: '.$automatic->tick());

        return self::SUCCESS;
    }
}
