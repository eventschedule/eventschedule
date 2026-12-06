<?php

namespace App\Services\Updates;

use App\Models\User;
use App\Services\AppUpdateService;
use Codedge\Updater\UpdaterManager;
use Illuminate\Support\Facades\Cache;

/**
 * An install whose cron does not run never looked for a new version: the daily check is a scheduled
 * command, and everything that says one is out (the dashboard's card, the badges) reads only what it
 * left in the cache. So where that has run out, which takes a day of no check, an admin's page looks:
 * after it has been sent, so nobody waits on GitHub, and at most once an hour.
 */
final class PageVersionCheck
{
    public const KEY = 'app_update.page_check';

    public const SECONDS = 3600;

    public function __construct(private readonly AppUpdateService $updates, private readonly UpdaterManager $updater) {}

    public function after(?User $viewer): void
    {
        if (config('app.is_nexus') || config('app.is_testing') || ! $viewer?->isAdmin()) {
            return;
        }

        // Anything there, a failed lookup included, is an answer somebody got lately.
        if (Cache::has(AppUpdateService::CACHE_KEY) || ! Cache::add(self::KEY, 1, self::SECONDS)) {
            return;
        }

        // Once: the app keeps what it was given to do, and a process that serves more than one
        // request would do it after each of them.
        $due = true;

        app()->terminating(function () use (&$due) {
            if ($due) {
                $due = false;
                $this->updates->versionAvailable($this->updater);
            }
        });
    }
}
