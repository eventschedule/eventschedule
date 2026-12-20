<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * The database queue's retry_after is how long a job held by a worker that died stays locked
 * before another worker may run it. Too long, and a job the hosted scheduler held when its
 * container restarted waits that long (2026-12: half an hour, a newsletter sent late and a
 * translation out of tries). Too short, and a job still running past it is handed out again and
 * runs twice. So it sits just above the longest $timeout any job declares.
 */
class QueueRetryWindowTest extends TestCase
{
    public function test_the_retry_window_outlasts_every_job_and_not_by_much(): void
    {
        $longest = 0;
        $longestJob = null;

        foreach (glob(app_path('Jobs/*.php')) ?: [] as $file) {
            if (preg_match('/public\s+(?:int\s+)?\$timeout\s*=\s*(\d+)\s*;/', (string) file_get_contents($file), $m) && (int) $m[1] > $longest) {
                $longest = (int) $m[1];
                $longestJob = basename($file, '.php');
            }
        }

        $retryAfter = (int) config('queue.connections.database.retry_after');

        $this->assertGreaterThan($longest, $retryAfter, "retry_after must outlast {$longestJob}'s {$longest} s timeout, or it can run twice");
        $this->assertLessThanOrEqual($longest + 120, $retryAfter, 'a job held by a worker that died waits this long: keep it close to the longest timeout');
    }
}
