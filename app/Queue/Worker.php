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
 * And it takes the urgent queue's jobs before the default queue's, whoever started it (UrgentQueue).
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

    /** Every pcntl function the framework's worker calls once it decides it has signals. */
    private const SIGNAL_FUNCTIONS = ['pcntl_async_signals', 'pcntl_signal', 'pcntl_alarm'];

    /** @var array<string, int> When it last said which queues it reads (UrgentQueue::reading()). */
    private array $saidSo = [];

    /** Asked again for every job, so one that is put on the urgent queue during a long drain goes next. */
    protected function getNextJob($connection, $queue)
    {
        $name = $connection->getConnectionName();
        $queue = UrgentQueue::ahead($name, (string) $queue);

        // Once a minute at most: one that never stops asks every few seconds.
        if (($this->saidSo[$name.' '.$queue] ?? 0) <= time() - 60) {
            $this->saidSo[$name.' '.$queue] = time();
            UrgentQueue::reading($name, $queue);
        }

        return parent::getNextJob($connection, $queue);
    }

    protected function supportsAsyncSignals()
    {
        if (! $this->pcntlLoaded()) {
            return false;
        }

        foreach (self::SIGNAL_FUNCTIONS as $function) {
            if (! $this->canCall($function)) {
                return false;
            }
        }

        return true;
    }

    /** The framework's own test. A seam, so a test can stand in for a host without pcntl. */
    protected function pcntlLoaded(): bool
    {
        return parent::supportsAsyncSignals();
    }

    /** False for a function disable_functions turned off. A seam, so a test can turn one off. */
    protected function canCall(string $function): bool
    {
        return function_exists($function);
    }
}
