<?php

use App\Services\Scheduler\ScheduledTask;
use Illuminate\Support\Facades\Schedule;

/*
 * The scheduler rail: every task of routes/tasks.php, in its order. An app update's own `migrate`
 * loads this file over the OLD version's classes, so nothing outside the closure may name one of ours.
 *
 * Every entry has a name, because Laravel gives one without it no overlap protection, and an overlap
 * time of its own: the default is a whole day, which one killed process would then cost.
 */
foreach (require __DIR__.'/tasks.php' as $name => $task) {
    $entry = Schedule::call(function () use ($task) {
        ScheduledTask::run($task);
    });

    $entry->{$task['every']}();

    if (isset($task['at'])) {
        $entry->at($task['at']);
    }

    $entry->name($name)
        ->withoutOverlapping($task['overlap'])
        ->appendOutputTo(storage_path('logs/'.($task['log'] ?? 'scheduler.log')));
}
