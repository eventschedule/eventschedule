<?php

namespace Tests\Feature\Characterization;

use App\Models\Newsletter;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The HTTP cron rail, AppController::translateData(), pinned before it is shaped into named steps
 * (docs/REFACTOR_PLAN.md, lane 14).
 *
 * Both rails read one list, routes/tasks.php (CronRailSyncTest). This holds what the HTTP rail makes
 * of it (App\Services\Scheduler\HttpRail): which tasks each tier runs, how long
 * each key is claimed for, the order of the calls, that a failure in one command is logged,
 * reported and passes on to the next, the locks the translation and the instalment charges take,
 * the private-calendar sweep waiting for a request the calendar syncs did not use, and the
 * heartbeat. This runs the endpoint with Artisan replaced by a recorder and writes down, for each
 * situation, the answer, every Artisan call with its arguments in order, every cache key with the
 * seconds it was claimed for, every log line, the number of reported exceptions and the time limit
 * the request set, with the locks each command ran under. The record is golden/translate_data.json
 * (CRON_GOLDEN_WRITE=1 writes it). Each of 77 breaks planted in the method is caught by this file
 * or by the cron tests beside it.
 *
 * AppUpdateService::finishUpdate() does nothing under test (its own is_testing check), so its
 * place, under the rail's lock and before any tier, is held by a text check at the end.
 */
class TranslateDataCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const GOLDEN = __DIR__.'/golden/translate_data.json';

    /** @var array<int, array{0: string, 1: array}> */
    private array $calls = [];

    /** Commands whose call throws, as the recorder answers them. */
    private array $failing = [];

    private object $log;

    private array $record = [];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Queue::fake();
        Exceptions::fake();

        $this->log = new class
        {
            public array $lines = [];

            public function __call($method, $arguments)
            {
                $this->lines[] = $method.': '.(is_string($arguments[0] ?? null) ? $arguments[0] : '');

                return $this;
            }
        };
        Log::swap($this->log);

        Artisan::shouldReceive('call')->andReturnUsing(function ($command, $parameters = []) {
            $this->calls[] = [$command, $parameters, $this->heldLocks()];

            if (in_array($command, $this->failing, true) || in_array('*', $this->failing, true)) {
                throw new \RuntimeException("{$command} broke");
            }

            return 0;
        });

        config([
            'app.cron_secret' => 'the-secret',
            'app.hosted' => false,
            'app.is_nexus' => false,
            'services.meta.access_token' => null,
            'ads.enabled' => false,
            'usage.translation_max_seconds' => 240,
        ]);
    }

    /** One request to the rail at $at (UTC), written down under $name. */
    private function tick(string $name, string $at): void
    {
        $this->calls = [];
        $this->log->lines = [];
        $before = count(Exceptions::reported());
        set_time_limit(0);

        $this->travelTo(Carbon::parse($at, 'UTC'));
        $response = $this->get('/translate_data?secret=the-secret');

        $this->record[$name] = [
            'status' => $response->status(),
            'json' => $response->json(),
            'calls' => array_map(fn ($call) => $call[0].' '.json_encode($call[1]).' | '.$call[2], $this->calls),
            'cache' => $this->cacheKeys(),
            'logs' => $this->log->lines,
            'reported' => count(Exceptions::reported()) - $before,
            'time_limit' => ini_get('max_execution_time'),
        ];
    }

    /** The locks held while a command runs, each with the seconds it was taken for. */
    private function heldLocks(): string
    {
        $held = [];
        foreach (Cache::getStore()->locks as $name => $lock) {
            $held[] = $name.' '.($lock['expiresAt'] ? (int) round(Carbon::now()->diffInSeconds($lock['expiresAt'])) : 'forever');
        }
        sort($held);

        return implode(', ', $held);
    }

    /** Every key in the store with the seconds it has left; the values of the rail's own keys. */
    private function cacheKeys(): array
    {
        $store = Cache::getStore();
        $storage = (fn () => $this->storage)->call($store);
        $now = Carbon::now()->getPreciseTimestamp(3) / 1000;
        $keys = [];

        foreach ($storage as $key => $item) {
            $ttl = $item['expiresAt'] ? (int) round($item['expiresAt'] - $now) : 'forever';
            $value = str_starts_with($key, 'td_') || $key === 'notified_pending_today' || str_starts_with($key, 'scheduler.last_run_at')
                ? $item['value'] : '-';
            if ($value === Carbon::now()->timestamp) {
                $value = 'now';
            }
            $keys[$key] = [$ttl, $value];
        }
        ksort($keys);

        return $keys;
    }

    private function assertGolden(): void
    {
        $json = json_encode($this->record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        $record = json_decode($json, true);
        $key = $this->name();

        $golden = file_exists(self::GOLDEN) ? json_decode(file_get_contents(self::GOLDEN), true) : [];
        if (getenv('CRON_GOLDEN_WRITE')) {
            $golden[$key] = $record;
            ksort($golden);
            @mkdir(dirname(self::GOLDEN), 0777, true);
            file_put_contents(self::GOLDEN, json_encode($golden, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        $this->assertArrayHasKey($key, $golden, 'no golden record for '.$key);
        foreach ($golden[$key] as $name => $expected) {
            $this->assertSame($expected, $record[$name] ?? null, $name);
        }
        $this->assertSame(array_keys($golden[$key]), array_keys($record));
    }

    /**
     * A selfhost install's first call runs every tier; the next minute runs the every-call block
     * and the private-calendar sweep the first one left for it; an hour on, the 5- and 15-minute
     * tiers and the hourly one run again; the next day, the daily tier before noon and the noon
     * tier after it. A newsletter that is due is handed to the newsletter runner every time.
     */
    public function test_a_selfhost_install_through_a_day(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        Newsletter::create([
            'role_id' => $role->id,
            'user_id' => $owner->id,
            'subject' => 'Due',
            'status' => 'scheduled',
            'template' => 'modern',
            'blocks' => [['id' => 'h', 'type' => 'heading', 'data' => ['text' => 'Hello']]],
            'type' => 'schedule',
            'scheduled_at' => Carbon::parse('2026-06-15 10:00:00', 'UTC'),
        ]);

        $this->tick('first call, afternoon', '2026-06-15 13:00:00');
        $this->tick('a minute later', '2026-06-15 13:01:00');
        $this->tick('six minutes later', '2026-06-15 13:06:30');
        $this->tick('an hour later', '2026-06-15 14:00:30');
        $this->tick('next morning', '2026-06-16 09:00:00');
        $this->tick('next afternoon', '2026-06-16 12:00:00');

        $this->assertGolden();
    }

    public function test_a_hosted_install(): void
    {
        config(['app.hosted' => true]);

        $this->tick('first call', '2026-06-15 13:00:00');

        $this->assertGolden();
    }

    public function test_the_nexus_with_boosts_and_ads(): void
    {
        config(['app.hosted' => true, 'app.is_nexus' => true, 'services.meta.access_token' => 'token', 'ads.enabled' => true]);

        $this->tick('first call', '2026-06-15 13:00:00');

        $this->assertGolden();
    }

    /** A failing command is logged and reported, and the tier goes on to the next. */
    public function test_every_command_failing(): void
    {
        config(['app.hosted' => true, 'app.is_nexus' => true, 'services.meta.access_token' => 'token', 'ads.enabled' => true]);
        $this->failing = ['*'];

        $this->tick('first call', '2026-06-15 13:00:00');
        $this->tick('a minute later', '2026-06-15 13:01:00');

        $this->assertGolden();
    }

    /** The queue's own pair: when queue:work fails, the retry is not asked for. */
    public function test_the_queue_failing_alone(): void
    {
        $this->failing = ['queue:work', 'app:translate'];

        $this->tick('first call', '2026-06-15 13:00:00');
        $this->tick('a minute later', '2026-06-15 13:01:00');
        $this->tick('six minutes later', '2026-06-15 13:06:30');

        $this->assertGolden();
    }

    /**
     * The translation and the instalment charges each take a lock of their own: held elsewhere,
     * the command is not run, and the translation's tier keeps its short claim so the next call
     * tries again. Released after a run, so a second taker gets them.
     */
    public function test_the_translation_and_charge_locks(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 13:00:00', 'UTC'));
        $translate = Cache::lock('app_translate_lock', 600);
        $charge = Cache::lock('app_charge_installments_lock', 300);
        $this->assertTrue($translate->get());
        $this->assertTrue($charge->get());

        $this->tick('both held', '2026-06-15 13:00:00');

        $translate->release();
        $charge->release();
        Cache::forget('td_hourly');
        $this->tick('both free', '2026-06-15 13:06:00');

        $this->record['locks after'] = [
            'translate' => Cache::lock('app_translate_lock', 1)->get(),
            'charge' => Cache::lock('app_charge_installments_lock', 1)->get(),
            'rail' => Cache::lock('translate_data_lock', 1)->get(),
        ];

        $this->assertGolden();
    }

    /** The newsletter runner failing is logged and reported, and the rail goes on to the queue. */
    public function test_the_newsletter_runner_failing(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        Newsletter::create([
            'role_id' => $role->id,
            'user_id' => $owner->id,
            'subject' => 'Due',
            'status' => 'scheduled',
            'template' => 'modern',
            'blocks' => [['id' => 'h', 'type' => 'heading', 'data' => ['text' => 'Hello']]],
            'type' => 'schedule',
            'scheduled_at' => Carbon::parse('2026-06-15 10:00:00', 'UTC'),
        ]);
        Newsletter::retrieved(function () {
            throw new \RuntimeException('the newsletters broke');
        });

        $this->tick('first call', '2026-06-15 13:00:00');

        $this->assertGolden();
    }

    /**
     * What is true at the moment a command runs: a tier's key is claimed before its commands, so a
     * request that is killed does not run them again a minute later; the newsletters that are due
     * have been handed over when the queue is drained; and the automatic update, which may replace the
     * files under the request, comes after the heartbeat.
     */
    public function test_what_has_happened_when_a_command_runs(): void
    {
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            if (str_contains($query->sql, 'from `newsletters`')) {
                $seen['newsletters'] = true;
            }
        });
        Artisan::swap(\Mockery::mock(Kernel::class)->shouldReceive('call')->andReturnUsing(function ($command) use (&$seen) {
            $seen[$command] = match ($command) {
                'queue:work' => isset($seen['newsletters']),
                'app:queue-owed-mail' => Cache::has('td_5min'),
                'caldav:sync' => Cache::has('td_15min'),
                'app:release-tickets' => Cache::has('td_hourly'),
                'app:translate' => Cache::has('td_translate'),
                'app:check-version' => Cache::has('td_daily'),
                'app:update-geoip' => Cache::has('td_monthly'),
                'app:auto-update' => Cache::has('scheduler.last_run_at.http'),
                default => null,
            };

            return 0;
        })->getMock());

        $this->get('/translate_data?secret=the-secret')->assertOk();

        $this->assertSame([], array_keys(array_filter($seen, fn ($then) => $then === false)));
        $this->assertCount(9, array_filter($seen), 'the eight commands, and the newsletters');
    }

    /** The rail's own lock: a call while it is held does nothing and says so. */
    public function test_the_rail_lock(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 13:00:00', 'UTC'));
        $lock = Cache::lock('translate_data_lock', 900);
        $this->assertTrue($lock->get());

        $this->tick('held', '2026-06-15 13:00:00');

        $this->assertGolden();
    }

    /** The doors that turn a caller away, before any tier. */
    public function test_a_wrong_or_missing_secret(): void
    {
        foreach (['wrong' => 'nope', 'empty' => ''] as $name => $secret) {
            $this->calls = [];
            $response = $this->get('/translate_data?secret='.$secret);
            $this->record[$name] = [$response->status(), $response->json(), count($this->calls)];
        }

        config(['app.cron_secret' => null]);
        foreach (['no secret configured' => '', 'no secret configured, one sent' => 'anything'] as $name => $secret) {
            $response = $this->get('/translate_data?secret='.$secret);
            $this->record[$name] = [$response->status(), $response->json(), count($this->calls)];
        }

        $this->assertGolden();
    }

    /** An update is finished before any tier runs (a no-op under test, so read from the text). */
    public function test_an_update_is_finished_before_any_tier(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AppController.php'));
        $start = strpos($controller, 'public function translateData');
        $finish = strpos($controller, 'AppUpdateService::finishUpdate();', $start);
        $lock = strpos($controller, "Cache::lock('translate_data_lock'", $start);
        $rail = strpos($controller, '$rail->run();', $start);

        $this->assertNotFalse($finish);
        $this->assertGreaterThan($lock, $finish, 'the update is finished under the rail lock');
        $this->assertLessThan($rail, $finish);
    }
}
