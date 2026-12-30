<?php

namespace Tests\Feature\Concerns;

use App\Queue\Worker;

/**
 * A queue worker that does not measure the memory of the test run it is in. The real one stops after a
 * job when its process holds more than 128 MB (`--memory`), which a run of a few hundred tests does: a
 * drain of several jobs then ends after the first, on CI and never in a run of the one file.
 */
trait WorksInALongTestRun
{
    protected function setUpWorksInALongTestRun(): void
    {
        $this->app->extend('queue.worker', fn (Worker $worker) => (fn () => new class($this->manager, $this->events, $this->exceptions, $this->isDownForMaintenance, $this->resetScope) extends Worker
        {
            public function memoryExceeded($memoryLimit)
            {
                return false;
            }
        })->call($worker));
    }
}
