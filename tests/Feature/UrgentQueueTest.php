<?php

namespace Tests\Feature;

use App\Http\Controllers\AppController;
use App\Queue\UrgentQueue;
use App\Services\Admin\AdminAlertService;
use App\View\Admin\QueuePage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\NullQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\WorksInALongTestRun;
use Tests\Support\QueueProbe;
use Tests\TestCase;

/**
 * Everything that drains the default queue drains the urgent one first (App\Queue\UrgentQueue). The one
 * that matters most is the plain `queue:work` an owner keeps running: a drain that read the default queue
 * only would leave what is put on the other one, tickets, waiting for ever.
 *
 * Real rows in `jobs` and the real worker: Queue::fake() never asks a worker anything.
 */
class UrgentQueueTest extends TestCase
{
    use RefreshDatabase, WorksInALongTestRun;

    protected function setUp(): void
    {
        parent::setUp();

        // after_commit off: the test's own transaction never commits, so nothing would be queued.
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false]);
        QueueProbe::$ran = [];
    }

    public static function drains(): array
    {
        return [
            "the scheduler's own" => [fn () => self::scheduled('process-queue')],
            'the HTTP rail' => [fn () => (new \ReflectionMethod(AppController::class, 'runEveryCall'))->invoke(app(AppController::class))],
            "an owner's queue:work, as the user guide has it" => [fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])],
            'one that names the connection' => [fn () => Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0])],
            'one that names the default queue' => [fn () => Artisan::call('queue:work', ['--queue' => 'default', '--stop-when-empty' => true, '--sleep' => 0])],
            'one that names both' => [fn () => Artisan::call('queue:work', ['--queue' => 'urgent,default', '--stop-when-empty' => true, '--sleep' => 0])],
            'one job at a time (queue:listen)' => [function () {
                Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);
                Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);
                Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);
            }],
        ];
    }

    #[DataProvider('drains')]
    public function test_every_drain_takes_the_urgent_queue_first_and_then_the_default_one(\Closure $drain): void
    {
        QueueProbe::dispatch('newsletter 1');
        QueueProbe::dispatch('newsletter 2');
        QueueProbe::dispatch('ticket')->onQueue('urgent');

        $drain();

        $this->assertSame(['ticket', 'newsletter 1', 'newsletter 2'], QueueProbe::$ran);
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_one_that_arrives_during_a_long_drain_is_next(): void
    {
        QueueProbe::dispatch('newsletter 1', 'ticket', 'urgent');
        QueueProbe::dispatch('newsletter 2');

        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);

        $this->assertSame(['newsletter 1', 'ticket', 'newsletter 2'], QueueProbe::$ran);
    }

    /** The third drain: it works through what it has just pushed back, which stays on its own queue. */
    public function test_a_failed_job_keeps_its_queue_and_is_retried_and_run_from_it(): void
    {
        Exceptions::fake();
        QueueProbe::dispatch('ticket', fails: true)->onQueue('urgent');

        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);
        $this->assertSame(['ticket failed'], QueueProbe::$ran);
        $this->assertSame(['urgent'], DB::table('failed_jobs')->pluck('queue')->all());

        QueueProbe::dispatch('newsletter');
        Artisan::call('app:retry-failed-jobs');

        $this->assertSame(['ticket failed', 'ticket', 'newsletter'], QueueProbe::$ran);
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_a_worker_for_another_queue_leaves_the_urgent_one_to_others(): void
    {
        QueueProbe::dispatch('ticket')->onQueue('urgent');
        QueueProbe::dispatch('export')->onQueue('exports');

        Artisan::call('queue:work', ['--queue' => 'exports', '--stop-when-empty' => true, '--sleep' => 0]);

        $this->assertSame(['export'], QueueProbe::$ran);
        $this->assertSame('exports,urgent,default', UrgentQueue::ahead('database', 'exports,urgent,default'), 'its own order is kept');
        $this->assertSame('urgent,exports,default', UrgentQueue::ahead('database', 'exports,default'));
    }

    /** Two installs on one table, each with a queue name of its own: neither may take the other's mail. */
    public function test_a_renamed_default_queue_has_an_urgent_one_of_its_own(): void
    {
        config(['queue.connections.database.queue' => 'site-b']);

        QueueProbe::dispatch('our newsletter');
        QueueProbe::dispatch('our ticket')->onQueue(UrgentQueue::name('database'));
        QueueProbe::dispatch("the other install's ticket")->onQueue('urgent');

        self::scheduled('process-queue');

        $this->assertSame(['our ticket', 'our newsletter'], QueueProbe::$ran);
        $this->assertSame('site-b-urgent', UrgentQueue::name('database'));
        $this->assertSame(['urgent'], DB::table('jobs')->pluck('queue')->all());
    }

    /** DB_QUEUE= in .env, with nothing after it, is the queue with no name, and it is drained like any other. */
    public function test_a_blank_name_is_an_install_like_any_other(): void
    {
        config(['queue.connections.database.queue' => '']);
        QueueProbe::dispatch('newsletter')->onQueue('');
        QueueProbe::dispatch('ticket')->onQueue('urgent');

        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);

        $this->assertSame(['ticket', 'newsletter'], QueueProbe::$ran);
    }

    /** A pop from an SQS queue nobody created throws, and the worker would never get to the default one. */
    public function test_a_driver_whose_queues_must_exist_first_is_not_asked_for_it(): void
    {
        foreach (['database' => 'urgent', 'redis' => 'urgent', 'beanstalkd' => 'urgent', 'sqs' => null, 'sync' => null, 'none' => null] as $connection => $name) {
            $this->assertSame($name, UrgentQueue::name($connection), $connection);
            $this->assertSame($name ? 'urgent,default' : 'default', UrgentQueue::ahead($connection, 'default'), $connection);
        }

        config(['queue.connections.sqs.queue' => 'https://sqs.example.com/1/jobs']);
        $this->assertSame('https://sqs.example.com/1/jobs', UrgentQueue::ahead('sqs', 'https://sqs.example.com/1/jobs'));
    }

    public function test_a_worker_on_sqs_still_gets_to_its_jobs(): void
    {
        $asked = new \ArrayObject;
        config(['queue.connections.sqs.queue' => 'default']);
        app('queue')->addConnector('sqs', fn () => new class($asked) implements ConnectorInterface
        {
            public function __construct(private \ArrayObject $asked) {}

            public function connect(array $config)
            {
                return new class($this->asked) extends NullQueue
                {
                    public function __construct(private \ArrayObject $asked) {}

                    public function pop($queue = null)
                    {
                        $this->asked->append($queue);

                        throw_unless($queue === 'default', new \RuntimeException('AWS.SimpleQueueService.NonExistentQueue'));
                    }
                };
            }
        });

        Artisan::call('queue:work', ['connection' => 'sqs', '--stop-when-empty' => true, '--sleep' => 0]);

        $this->assertSame(['default'], $asked->getArrayCopy());
    }

    public function test_the_admin_sees_what_waits_on_either_queue(): void
    {
        QueueProbe::dispatch('newsletter 1');
        QueueProbe::dispatch('newsletter 2');
        QueueProbe::dispatch('ticket')->onQueue('urgent');

        $page = app(QueuePage::class)->load();
        $this->assertSame(3, $page['pendingJobsCount']);
        $this->assertSame(['default' => 2, 'urgent' => 1], collect($page['pendingByQueue'])->pluck('count', 'queue')->all());

        // One ticket left waiting for an hour is a stalled queue, however quick the other one is.
        config(['app.is_testing' => false]);
        cache()->forever('scheduler.last_run_at', now()->timestamp);
        $this->assertSame(0, $this->stalled());
        DB::table('jobs')->where('queue', 'urgent')->update(['available_at' => now()->subHour()->timestamp]);
        $this->assertSame(1, $this->stalled());
        $this->assertTrue(app(QueuePage::class)->load()['oldestJobAge']->lt(now()->subMinutes(59)));
    }

    private function stalled(): int
    {
        AdminAlertService::flush();

        return (int) (AdminAlertService::items()->firstWhere('type', 'jobs_stalled')['count'] ?? 0);
    }

    private static function scheduled(string $name): void
    {
        collect(app(Schedule::class)->events())->sole(fn ($event) => $event->description === $name)->run(app());
    }
}
