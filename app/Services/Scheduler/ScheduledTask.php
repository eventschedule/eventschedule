<?php

namespace App\Services\Scheduler;

use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * One task of routes/tasks.php, which says what each key means: what both cron rails do to run it.
 */
final class ScheduledTask
{
    /** @return array<string, array<string, mixed>> every task by its name, in the scheduler's order */
    public static function all(): array
    {
        return require base_path('routes/tasks.php');
    }

    /**
     * Runs the task, if it is for this install and nobody else holds its lock.
     *
     * Without $failed an error ends the task and is the caller's, which is what the scheduler records.
     * With it each command that fails is handed over, and the next one still runs.
     *
     * @param  array<string, mixed>  $task
     * @param  (Closure(string, \Throwable): void)|null  $failed
     * @return bool whether it ran, and all of it
     */
    public static function run(array $task, ?Closure $failed = null): bool
    {
        if (! self::isFor($task['only'] ?? null)) {
            return false;
        }

        $lock = isset($task['lock']) ? Cache::lock(...$task['lock']) : null;

        if ($lock && ! $lock->get()) {
            return false;
        }

        $done = true;

        try {
            foreach ($task['run'] as $command => $arguments) {
                try {
                    $arguments instanceof Closure ? $arguments() : Artisan::call($command, $arguments);
                } catch (\Throwable $e) {
                    $failed ? $failed($command, $e) : throw $e;
                    $done = false;
                }
            }
        } finally {
            $lock?->release();
        }

        return $done;
    }

    /** Whether something that is `only` for a kind of install is for this one. */
    public static function isFor(string|Closure|null $kind): bool
    {
        return match ($kind) {
            null => true,
            'hosted' => (bool) config('app.hosted'),
            'not_hosted' => ! config('app.hosted'),
            'nexus' => (bool) config('app.is_nexus'),
            'not_nexus' => ! config('app.is_nexus'),
            default => (bool) $kind(),
        };
    }
}
