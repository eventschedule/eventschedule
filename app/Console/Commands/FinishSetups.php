<?php

namespace App\Console\Commands;

use App\Actions\Setups\EndSetup;
use Illuminate\Console\Command;

/**
 * Ends the setup requests ("Describe it") that nothing else would: one whose worker was killed or whose
 * job was lost, and one that waited for the operator too long. The page says "we will email you either
 * way", and it is the end of a request that mails (App\Observers\SetupRequestObserver).
 *
 * Every minute on both cron rails, so one whose process was killed is ended within four (routes/tasks.php).
 */
class FinishSetups extends Command
{
    protected $signature = 'app:finish-setups';

    protected $description = 'End setup requests that were left half done, and those held for the operator for three days';

    public function handle(): int
    {
        $this->info(sprintf('Ended %d that had stopped and %d that nobody answered.', EndSetup::stuck(), EndSetup::unanswered()));

        return self::SUCCESS;
    }
}
