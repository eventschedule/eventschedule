<?php

namespace App\Console\Commands;

use App\Services\Support\SelfhostSupport;
use Illuminate\Console\Command;

/**
 * Support chat for selfhost admins: looks for Event Schedule's answer while a question is open,
 * so the sidebar's Support link can show it before anybody opens the page.
 *
 * Does nothing at all, and makes no request, unless the feature is switched on
 * (SELFHOST_SUPPORT_CHAT), this install has written to Event Schedule, and an admin sent a message
 * in the last SelfhostSupport::ACTIVE_DAYS days. It never counts as the admin looking at the page
 * (no `looking` flag), so it does not hold back the answer's email. Every 15 minutes on both rails.
 */
class SupportChatSync extends Command
{
    protected $signature = 'app:support-chat-sync';

    protected $description = 'Check for answers to an open selfhost support question';

    public function handle(SelfhostSupport $support): int
    {
        if (! SelfhostSupport::switchedOn() || ! SelfhostSupport::registered() || ! SelfhostSupport::active()
            || ! SelfhostSupport::worthChecking()) {
            return self::SUCCESS;
        }

        $support->thread();

        return self::SUCCESS;
    }
}
