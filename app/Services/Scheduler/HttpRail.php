<?php

namespace App\Services\Scheduler;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The HTTP cron rail: the tasks of routes/tasks.php for an install whose cron calls /translate_data
 * once a minute (AppController::translateData(), which holds the door and the lock).
 *
 * Each tier claims its key BEFORE it runs, so two calls cannot both run it, and a request that is
 * killed on the way loses the rest of that tier until the key expires. That is why a failure is
 * written down and never ends the tier (every Throwable: an \Error would come back every day at the
 * same place), and why what is slow comes last in it.
 */
final class HttpRail
{
    private const PLACES = ['first' => -1, 'last' => 1];

    /** @var array<string, array<string, mixed>> */
    private array $tasks;

    public function __construct()
    {
        $this->tasks = collect(ScheduledTask::all())
            ->sortBy(fn (array $task) => self::PLACES[$task['http_place'] ?? ''] ?? 0)
            ->all();
    }

    /** Everything that is due, except the automatic update. */
    public function run(): void
    {
        $this->runTier('everyMinute');
        $this->claim('td_5min', now()->addMinutes(5), 'everyFiveMinutes');

        // The private-calendar sweep reads a window of event text. It waits for the next call when
        // this one ran the calendar syncs, so the two never share a request's time.
        if (! $this->claim('td_15min', now()->addMinutes(15), 'everyFifteenMinutes')) {
            $this->claim('td_exposures', now()->addMinutes(15), 'exposures');
        }

        $this->claim('td_hourly', now()->addHour(), 'hourly');
        $this->runTranslation();
        $this->claim('td_daily', now()->endOfDay(), 'daily');
        $this->runNoon();
        $this->claim('td_monthly', now()->addMonth(), 'monthly');
    }

    /**
     * The automatic update, hourly. Where no scheduler runs here to hand it to, it copies a release in
     * during this request, whose process still holds the old classes: nothing may come after it.
     */
    public function runLast(): void
    {
        $this->claim('td_auto_update', now()->addHour(), 'last');
    }

    /** Runs a tier whose key has expired; whether it did. */
    private function claim(string $key, Carbon $until, string $tier): bool
    {
        if (Cache::has($key)) {
            return false;
        }

        Cache::put($key, true, $until);
        $this->runTier($tier);

        return true;
    }

    /** @return bool whether every task of the tier ran */
    private function runTier(string $tier): bool
    {
        $ran = true;

        foreach ($this->tasks as $task) {
            if (($task['http'] ?? $task['every']) === $tier) {
                $ran = ScheduledTask::run($task, $this->failed(...)) && $ran;
            }
        }

        return $ran;
    }

    /**
     * Every 15 minutes, but claimed for five until the command has returned: it is the slowest one
     * here, and a run that is killed is tried again soon instead of losing its turn. It goes on with
     * the longest-waiting rows, so each run that is cut short still gets further.
     */
    private function runTranslation(): void
    {
        if (Cache::has('td_translate')) {
            return;
        }

        Cache::put('td_translate', true, now()->addMinutes(5));

        if ($this->runTier('translation')) {
            Cache::put('td_translate', true, now()->addMinutes(15));
        }
    }

    /** Once a day from 12:00 UTC, claimed when it is done. */
    private function runNoon(): void
    {
        if (now()->hour >= 12 && ! Cache::has('notified_pending_today')) {
            $this->runTier('noon');
            Cache::put('notified_pending_today', true, now()->endOfDay());
        }
    }

    /** One command failing is recorded, and never stops the ones after it. */
    private function failed(string $command, \Throwable $e): void
    {
        Log::error('Scheduled command '.$command.' failed: '.$e->getMessage());
        report($e);
    }
}
