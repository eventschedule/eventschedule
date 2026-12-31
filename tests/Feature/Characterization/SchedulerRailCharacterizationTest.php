<?php

namespace Tests\Feature\Characterization;

use App\Services\Updates\BackgroundUpdate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The scheduler rail, routes/console.php, as it runs: every entry in its order, with its name, its
 * hours, its overlap time and its log, and what it does on each kind of install (the Artisan calls
 * with their arguments and the locks they ran under). TranslateDataCharacterizationTest is the
 * same for the HTTP rail. The record is golden/scheduler_rail.json (CRON_GOLDEN_WRITE=1 writes it).
 */
class SchedulerRailCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    private const GOLDEN = __DIR__.'/golden/scheduler_rail.json';

    private const INSTALLS = [
        'selfhost' => ['app.hosted' => false, 'app.is_nexus' => false, 'services.meta.access_token' => null, 'ads.enabled' => false],
        'hosted' => ['app.hosted' => true, 'app.is_nexus' => false, 'services.meta.access_token' => null, 'ads.enabled' => false],
        'nexus with boosts and ads' => ['app.hosted' => true, 'app.is_nexus' => true, 'services.meta.access_token' => 'token', 'ads.enabled' => true],
    ];

    /** @var list<string> */
    private array $did = [];

    private ?string $failing = null;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Queue::fake();
        config(['usage.translation_max_seconds' => 240]);

        Artisan::shouldReceive('call')->andReturnUsing(function ($command, $parameters = []) {
            $this->did[] = trim($command.' '.json_encode($parameters).' '.$this->heldLocks());

            if ($command === $this->failing) {
                throw new \RuntimeException($command.' broke');
            }

            return 0;
        });
        $this->app->instance(BackgroundUpdate::class, new class($this->did)
        {
            public function __construct(private array &$did) {}

            public function run(): void
            {
                $this->did[] = 'BackgroundUpdate::run()';
            }
        });
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'from `newsletters`')) {
                $this->did[] = 'reads the newsletters that are due';
            }
        });
    }

    /** The locks a command runs under, each with its seconds; the scheduler's own is the overlap time. */
    private function heldLocks(): string
    {
        $held = [];
        foreach (Cache::getStore()->locks as $name => $lock) {
            if (! str_contains($name, 'framework')) {
                $held[] = $name.' '.(int) round(now()->diffInSeconds($lock['expiresAt']));
            }
        }

        return implode(', ', $held);
    }

    public function test_every_entry_does_what_it_did(): void
    {
        $record = [];

        foreach (app(Schedule::class)->events() as $event) {
            $entry = [$event->expression, $event->timezone, 'overlap '.($event->withoutOverlapping ? $event->expiresAt : 'none'), basename($event->output)];

            foreach (self::INSTALLS as $install => $config) {
                config($config);
                $this->did = [];
                $event->run($this->app);
                $this->assertSame(0, $event->exitCode, $event->description);
                $entry[$install] = $this->did;
            }

            $record[] = ['name' => $event->description] + $entry;
        }

        $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        if (getenv('CRON_GOLDEN_WRITE')) {
            file_put_contents(self::GOLDEN, $json);
        }

        $golden = json_decode(file_get_contents(self::GOLDEN), true);
        $this->assertSame(array_column($golden, 'name'), array_column($record, 'name'), 'the entries and their order');
        foreach ($golden as $i => $expected) {
            $this->assertSame($expected, json_decode($json, true)[$i], $expected['name']);
        }
    }

    /** What fails is the scheduler's to record: the error leaves the entry, and its locks with it. */
    public function test_a_failure_ends_its_entry(): void
    {
        foreach (['app-notify-pending-changes' => 'app:notify-request-changes', 'charge-installments' => 'app:charge-installments'] as $name => $this->failing) {
            $this->did = [];
            $event = collect(app(Schedule::class)->events())->firstOrFail(fn ($event) => $event->description === $name);

            try {
                $event->run($this->app);
                $this->fail($name.' hid its error');
            } catch (\RuntimeException $e) {
                $this->assertSame($this->failing.' broke', $e->getMessage());
            }

            $this->assertCount(1, $this->did, $name);
            $this->assertSame(1, $event->exitCode);
            $this->assertSame('', $this->heldLocks(), $name);
        }
    }

    /** A lock another run holds: the entry does nothing, and lets go of nothing. */
    public function test_a_held_lock_is_left_alone(): void
    {
        foreach (['app-translate' => 'app_translate_lock', 'charge-installments' => 'app_charge_installments_lock'] as $name => $key) {
            $event = collect(app(Schedule::class)->events())->firstOrFail(fn ($event) => $event->description === $name);
            $lock = Cache::lock($key, 600);
            $this->assertTrue($lock->get());

            $event->run($this->app);
            $this->assertSame([], $this->did, $name);
            $this->assertFalse(Cache::lock($key, 1)->get(), $name.' let go of a lock it did not hold');

            $lock->release();
            $event->run($this->app);
            $this->assertCount(1, $this->did, $name);
            $this->assertTrue(Cache::lock($key, 1)->get(), $name.' kept its lock');
            $this->did = [];
        }
    }
}
