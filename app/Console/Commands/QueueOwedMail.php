<?php

namespace App\Console\Commands;

use App\Actions\Ticketing\QueueOwedMail as Sweep;
use Illuminate\Console\Command;

/**
 * Queues the buyer's mail of a paid sale whose process was stopped before it got that far
 * (App\Actions\Ticketing\QueueOwedMail). On both cron rails, every five minutes; on a quiet one it is
 * a single read of an index.
 */
class QueueOwedMail extends Command
{
    protected $signature = 'app:queue-owed-mail';

    protected $description = 'Queue the tickets or confirmation of a sale that was paid and never mailed';

    public function handle(Sweep $sweep): int
    {
        $sent = $sweep->handle();

        $this->info($sent ? 'Queued the mail of sales '.implode(', ', $sent).'.' : 'No paid sale is waiting for its mail.');

        return self::SUCCESS;
    }
}
