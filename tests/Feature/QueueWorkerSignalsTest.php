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
            $this->assertStringContainsString("function_exists('{$function}')", $source);
        }
    }
}
