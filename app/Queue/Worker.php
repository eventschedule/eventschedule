<?php

namespace App\Queue;

use Illuminate\Queue\Worker as LaravelWorker;

/**
 * Laravel's queue worker, asking whether it can use signals the way a shared host needs.
 *
 * The framework decides by extension_loaded('pcntl') alone. Many shared hosts load the extension
 * and turn its functions off in disable_functions, so the worker then calls pcntl_signal() and
 * dies with "Call to undefined function Illuminate\Queue\pcntl_signal()" on every run: one
 * selfhost install sent that over six thousand times, once a minute from the scheduler's
 * process-queue entry, and drained no queue at all. Without signals the worker runs as it does
 * where pcntl is missing altogether: no per-job timeout alarm and no graceful stop on a signal,
 * which the scheduler's --max-time and --stop-when-empty bound anyway.
 *
 * Bound over the framework's in AppServiceProvider (`queue.worker`).
 */
class Worker extends LaravelWorker
{
    /** The framework's worker, rebuilt as this one with what it was built with. */
    public static function from(LaravelWorker $worker): self
    {
        return new self($worker->manager, $worker->events, $worker->exceptions, $worker->isDownForMaintenance, $worker->resetScope);
    }

    protected function supportsAsyncSignals()
    {
        return parent::supportsAsyncSignals()
            && function_exists('pcntl_async_signals')
            && function_exists('pcntl_signal')
            && function_exists('pcntl_alarm');
    }
}
