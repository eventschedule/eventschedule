<?php

namespace Tests\Feature;

use App\Queue\Worker;
use Tests\TestCase;

/**
 * The queue worker asks for pcntl's functions, not only the extension: a shared host that loads
 * pcntl and disables pcntl_signal() in disable_functions crashed every queue run with "Call to
 * undefined function Illuminate\Queue\pcntl_signal()" (a selfhost install, 6,429 times).
 */
class QueueWorkerSignalsTest extends TestCase
{
    public function test_the_app_runs_its_own_worker(): void
    {
        $this->assertInstanceOf(Worker::class, app('queue.worker'));
    }

    public function test_it_uses_signals_only_when_every_function_it_calls_exists(): void
    {
        $worker = app('queue.worker');
        $asks = (fn () => $this->supportsAsyncSignals())->call($worker);

        $expected = extension_loaded('pcntl')
            && function_exists('pcntl_async_signals')
            && function_exists('pcntl_signal')
            && function_exists('pcntl_alarm');
        $this->assertSame($expected, $asks);

        // And the method is the guarded one, not the framework's extension_loaded() alone.
        $source = file_get_contents(app_path('Queue/Worker.php'));
        foreach (['pcntl_async_signals', 'pcntl_signal', 'pcntl_alarm'] as $function) {
            $this->assertStringContainsString("'{$function}'", $source);
        }
    }

    /**
     * The host the guard was written for: pcntl loaded, one of its functions turned off in
     * disable_functions. Each one the worker calls (pcntl_async_signals and pcntl_signal in
     * listenForSignals(), pcntl_signal and pcntl_alarm for a job's timeout) is taken away in turn.
     */
    public function test_a_host_that_disables_any_pcntl_function_runs_without_signals(): void
    {
        $this->assertTrue($this->workerWhere(true, [])->asks(), 'Everything there: signals are used.');
        $this->assertFalse($this->workerWhere(false, [])->asks(), 'No pcntl at all: none.');

        foreach (['pcntl_async_signals', 'pcntl_signal', 'pcntl_alarm'] as $disabled) {
            $this->assertFalse($this->workerWhere(true, [$disabled])->asks(), $disabled.' is disabled, so the worker must not use signals.');
        }
    }

    /** @param  list<string>  $disabled */
    private function workerWhere(bool $loaded, array $disabled): Worker
    {
        $base = app('queue.worker');

        return new class($loaded, $disabled, $base) extends Worker
        {
            /** @param  list<string>  $disabled */
            public function __construct(private bool $loaded, private array $disabled, Worker $base)
            {
                parent::__construct($base->manager, $base->events, $base->exceptions, $base->isDownForMaintenance, $base->resetScope);
            }

            public function asks(): bool
            {
                return $this->supportsAsyncSignals();
            }

            protected function pcntlLoaded(): bool
            {
                return $this->loaded;
            }

            protected function canCall(string $function): bool
            {
                return ! in_array($function, $this->disabled, true);
            }
        };
    }
}
