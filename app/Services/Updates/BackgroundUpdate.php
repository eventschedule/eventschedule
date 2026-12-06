<?php

namespace App\Services\Updates;

use App\Services\AppUpdateService;
use Codedge\Updater\UpdaterManager;
use Illuminate\Support\Facades\Cache;

/**
 * An update the scheduler runs, asked for from a page. The scheduler is a command line: no time
 * limit, no proxy in front of it that gives up, and often the user the app's files belong to, where
 * the website's is not. So Update leaves a request and answers at once, and the scheduler's next
 * run does the rest, while the page watches (UpdateProgress).
 *
 * Only where the scheduler is seen to run here: the same server and the same copy of the app, in
 * the last few minutes, as a user that can write it. Everywhere else (no scheduler, the HTTP cron,
 * a scheduler in a container of its own) the page's own request runs the update, as before; the
 * HTTP cron is a request too, with the same limits, so it is never given one.
 */
class BackgroundUpdate
{
    /** What the scheduler's last run left: when, where, and whether it can write the app. */
    public const SCHEDULER_KEY = 'app_update.scheduler';

    /** An update asked for and not begun. */
    public const REQUEST_KEY = 'app_update.request';

    /**
     * The scheduler began one and did not see it through: it failed, or was killed (a host that ends
     * what runs long). The next is run from the page, whose server may well be able to; longer than
     * an update's lock stands after a kill, or the next one would be the scheduler's again.
     */
    public const FAILED_KEY = 'app_update.scheduler_failed';

    public const FAILED_SECONDS = 7200;

    /** A scheduler that has not run for this long is not counted on, nor a request it left waited for. */
    public const SECONDS = 300;

    public function __construct(private readonly UpdateProgress $progress) {}

    /** Whether the scheduler would run an update asked for now. */
    public function available(): bool
    {
        $seen = Cache::get(self::SCHEDULER_KEY);

        return is_array($seen)
            && time() - (int) ($seen['at'] ?? 0) <= self::SECONDS
            && ($seen['place'] ?? null) === $this->place()
            && ($seen['writes'] ?? false) === true
            && ! Cache::has(self::FAILED_KEY)
            // The last one it was asked for, it did not begin: this one is run from the page.
            && ! (($this->progress->current()['step'] ?? null) === 'queued' && ! $this->pending());
    }

    /** Whether an update is asked for and not yet begun. */
    public function pending(): bool
    {
        return Cache::has(self::REQUEST_KEY);
    }

    /** Asks for an update; false when the request could not be left. */
    public function ask(string $from, string $to): bool
    {
        try {
            Cache::put(self::REQUEST_KEY, $this->place(), self::SECONDS);
            $this->progress->start('queued', ['from' => $from, 'to' => $to]);

            return $this->pending();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** The request is being seen to, by whoever runs an update now. */
    public function forget(): void
    {
        Cache::forget(self::REQUEST_KEY);
    }

    /**
     * Each run of the scheduler: leaves word that it runs here, and runs the update asked for, if
     * one is. Last of everything a run does (routes/console.php): the app's files are replaced
     * under this process, which must have nothing left to do.
     */
    public function run(AppUpdateService $updates, UpdaterManager $updater): void
    {
        Cache::put(self::SCHEDULER_KEY, [
            'at' => time(),
            'place' => $this->place(),
            'writes' => $updates->filesBlocked(thorough: false) === null,
        ], self::SECONDS * 2);

        // Asked of this copy of the app: two servers may share a cache.
        if (Cache::get(self::REQUEST_KEY) !== $this->place()) {
            return;
        }

        Cache::put(self::FAILED_KEY, 1, self::FAILED_SECONDS);

        // In this order: a page asking in between finds an update that is pending or under way.
        $this->progress->step('checking');
        $this->forget();

        $result = $updates->performUpdate($updater, forConsole: true);

        if ($result['status'] !== 'error') {
            Cache::forget(self::FAILED_KEY);
        }
    }

    /** This copy of the app on this server: a scheduler elsewhere would update a copy of its own. */
    private function place(): string
    {
        // A host that disables a function leaves it undefined.
        return implode('|', [function_exists('gethostname') ? gethostname() : '', realpath(base_path()), (int) @fileinode(base_path('config/self-update.php'))]);
    }
}
