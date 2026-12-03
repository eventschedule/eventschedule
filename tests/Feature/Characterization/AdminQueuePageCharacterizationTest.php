<?php

namespace Tests\Feature\Characterization;

use App\Console\Commands\Translate;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\TestCase;

/**
 * The platform admin's queue page (/admin/queue), held before its reads move to a page view-model
 * (lane 14h): the job counts, the oldest job that is due, the scheduler's heartbeat per rail and
 * what the cache can see of it, every scheduled task with its state in the order the page shows
 * them, the work waiting, and the pending, failed and batched jobs as the tables print them.
 * A golden master: see AdminReportGolden.
 */
class AdminQueuePageCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => true, 'app.is_nexus' => true, 'app.scheduler_stale_minutes' => 10, 'app.scheduler_rail' => 'worker', 'cache.default' => 'array']);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        $this->goldenVolatile[] = 'referral_code';
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_queue_page_shows_what_it_did(): void
    {
        $admin = $this->goldenAdmin();
        $at = fn (string $when) => Carbon::parse($when)->timestamp;

        $job = fn (string $queue, string $class, string $created, string $available, int $attempts = 0, bool $display = true) => DB::table('jobs')->insertGetId([
            'queue' => $queue, 'attempts' => $attempts, 'reserved_at' => null, 'created_at' => $at($created), 'available_at' => $at($available),
            'payload' => json_encode($display ? ['displayName' => 'App\\Jobs\\'.$class, 'data' => ['commandName' => 'App\\Jobs\\Other']] : ['data' => ['commandName' => 'App\\Jobs\\'.$class]]),
        ]);
        $job('default', 'SendTicket', '2026-12-02 13:00:00', '2026-12-02 13:30:27', 1);
        // Queued first, due later: the oldest DUE job is the one above.
        $job('default', 'SendReminder', '2026-12-02 12:30:00', '2026-12-02 14:20:00');
        $job('default', 'SendTicket', '2026-12-02 14:00:00', '2026-12-02 14:00:00');
        $job('emails', 'SendNewsletter', '2026-12-02 12:00:00', '2026-12-03 12:00:00');
        $job('emails', 'TranslateRole', '2026-12-02 14:30:00', '2026-12-02 14:30:00', 0, false);
        $job('default', 'SyncCalendar', '2026-12-02 14:40:00', '2026-12-02 14:40:00');
        foreach (['14:41', '14:42', '14:43', '14:44'] as $minute) {
            $job('emails', 'SendMail', '2026-12-02 '.$minute.':00', '2026-12-02 '.$minute.':00');
        }
        DB::table('jobs')->insert(['queue' => 'default', 'attempts' => 0, 'created_at' => $at('2026-12-02 14:50:00'), 'available_at' => $at('2026-12-02 14:50:00'), 'payload' => '{}']);

        $failed = fn (string $uuid, string $class, string $when, string $exception) => DB::table('failed_jobs')->insert([
            'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'failed_at' => $when, 'exception' => $exception,
            'payload' => json_encode(['displayName' => 'App\\Jobs\\'.$class]),
        ]);
        $failed('uuid-1', 'SendTicket', '2026-12-01 10:00:00', 'RuntimeException: '.str_repeat('a long trace ', 30));
        $failed('uuid-2', 'SyncCalendar', '2026-12-02 10:00:00', 'Short failure');

        DB::table('job_batches')->insert([
            ['id' => 'batch-1', 'name' => 'Import', 'total_jobs' => 9, 'pending_jobs' => 2, 'failed_jobs' => 1, 'failed_job_ids' => '[]', 'options' => '', 'cancelled_at' => null, 'created_at' => $at('2026-12-02 09:00:00'), 'finished_at' => null],
            ['id' => 'batch-2', 'name' => 'Empty', 'total_jobs' => 0, 'pending_jobs' => 0, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'options' => '', 'cancelled_at' => null, 'created_at' => $at('2026-12-02 10:00:00'), 'finished_at' => $at('2026-12-02 10:05:00')],
            ['id' => 'batch-3', 'name' => 'Done', 'total_jobs' => 3, 'pending_jobs' => 0, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'options' => '', 'cancelled_at' => null, 'created_at' => $at('2026-12-01 10:00:00'), 'finished_at' => $at('2026-12-01 10:01:00')],
        ]);

        $run = fn (string $name, array $attrs) => DB::table('scheduled_task_runs')->insert($attrs + ['name' => $name, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-12-02 14:00:00']);
        $run('process-queue', ['last_started_at' => '2026-12-02 14:59:00', 'last_finished_at' => '2026-12-02 14:59:10', 'last_status' => 'success', 'last_runtime_seconds' => 10, 'last_via' => 'worker', 'last_host' => 'worker-1']);
        $run('retry-failed-jobs', ['last_started_at' => '2026-12-02 14:00:00', 'last_finished_at' => '2026-12-02 14:00:05', 'last_status' => 'failed', 'last_error' => 'boom', 'consecutive_failures' => 2, 'last_via' => 'worker', 'last_host' => 'worker-1']);
        $run('app-translate', ['last_started_at' => '2026-12-02 10:00:00', 'last_status' => null, 'last_via' => 'cron', 'last_host' => 'web-1']);
        $run('app-check-version', ['last_started_at' => '2026-11-20 10:00:00', 'last_finished_at' => '2026-11-20 10:00:05', 'last_status' => 'success', 'last_via' => 'worker', 'last_host' => 'worker-2']);
        $run('realtime-prune', ['last_started_at' => '2026-12-02 14:58:00', 'last_finished_at' => '2026-12-02 14:58:01', 'last_status' => 'success', 'last_via' => 'worker', 'last_host' => 'worker-1']);

        Cache::put(Translate::LAST_RUN_CACHE_KEY, ['at' => $at('2026-12-02 14:45:00'), 'translated' => 12]);
        Cache::put('scheduler.last_run_at', $at('2026-12-02 14:59:00'));
        Cache::put('scheduler.last_run_at.worker', $at('2026-12-02 14:59:00'));
        Cache::put('scheduler.last_run_at.http', $at('2026-12-02 13:00:00'));

        $this->goldenLabel(['users', 'jobs', 'failed_jobs']);
        $hints = ['pendingJobsTable' => 'jobs', 'failedJobs' => 'failed_jobs'];

        $this->goldenRecordResponse('/admin/queue', $this->goldenGet($admin, '/admin/queue'), $hints);

        // The heartbeat gone quiet: every inferred task state reads unknown, and the banner speaks.
        Cache::put('scheduler.last_run_at', $at('2026-12-02 13:00:00'));
        Cache::put('scheduler.last_run_at.worker', $at('2026-12-02 13:00:00'));
        $this->goldenRecordResponse('/admin/queue stalled', $this->goldenGet($admin, '/admin/queue'), $hints);

        // Only a job that is not due yet: nothing is waiting too long.
        DB::table('jobs')->delete();
        $job('emails', 'SendNewsletter', '2026-12-02 12:00:00', '2026-12-03 12:00:00');
        $this->goldenRecordResponse('/admin/queue only delayed', $this->goldenGet($admin, '/admin/queue'), $hints);

        DB::table('jobs')->delete();
        $this->goldenRecordResponse('/admin/queue empty', $this->goldenGet($admin, '/admin/queue'), $hints);

        $this->goldenAssert('admin_queue_page.json');
    }
}
