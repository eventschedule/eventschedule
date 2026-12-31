<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Scheduler\ScheduledTask;
use App\Services\Scheduler\SchedulerHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The Scheduler card on /admin/queue leaves out tasks that do nothing on this kind of install: those
 * routes/tasks.php gates, which it reads there, and those whose command returns early, which
 * SchedulerHealth::GATED_IN_COMMAND lists by hand. These tests tie that list to the commands: a
 * task listed under the wrong kind would vanish from the very installs it runs on.
 *
 * WHAT THIS CANNOT SEE: a gate in a command that nobody listed.
 */
class SchedulerTaskScopeTest extends TestCase
{
    use RefreshDatabase;

    /** What an early return in a command looks like for each kind: it bails on the other kinds. */
    private const COMMAND_GATES = [
        'nexus' => "if (! config('app.is_nexus'))",
        'not_nexus' => "if (config('app.is_nexus'))",
        'map' => 'if (! PlaceLookupService::enabled())',
    ];

    public function test_every_listed_task_is_gated_in_its_command(): void
    {
        foreach (SchedulerHealth::GATED_IN_COMMAND as $name => $kind) {
            $task = ScheduledTask::all()[$name] ?? $this->fail("{$name} is not in routes/tasks.php");

            $this->assertArrayNotHasKey('only', $task, "{$name} is gated in routes/tasks.php, which is enough");
            $this->assertStringContainsString(self::COMMAND_GATES[$kind], $this->commandSource(array_key_first($task['run'])),
                "{$name} is listed as '{$kind}', but its command does not gate it that way");
        }
    }

    public function test_the_queue_page_hides_tasks_that_do_nothing_here(): void
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->forceFill(['is_admin' => true])->save();
        $session = ['admin_password_confirmed_at' => now()->timestamp];

        // A live cron rail: while the scheduler looks stalled the card lists no tasks at all.
        Cache::put('scheduler.last_run_at', now()->timestamp, now()->addDay());
        Cache::put('scheduler.last_run_at.cron', now()->timestamp, now()->addDays(7));

        config(['app.hosted' => false, 'app.is_nexus' => false]);
        $this->withSession($session)->actingAs($admin)->get('/admin/queue')
            ->assertOk()
            ->assertSee('>process-queue<', false)
            ->assertSee('>app-check-version<', false)
            ->assertDontSee('>app-setup-demo<', false)
            ->assertDontSee('>federation-maintain<', false);

        config(['app.hosted' => true, 'app.is_nexus' => true]);
        $this->withSession($session)->actingAs($admin)->get('/admin/queue')
            ->assertOk()
            ->assertSee('>app-setup-demo<', false)
            ->assertSee('>federation-maintain<', false)
            ->assertDontSee('>app-check-version<', false);
    }

    private function commandSource(string $command): string
    {
        foreach (glob(app_path('Console/Commands/*.php')) as $file) {
            $source = file_get_contents($file);

            if (preg_match("/\\\$signature = '".preg_quote($command, '/')."[\\s']/", $source)) {
                return $source;
            }
        }

        $this->fail("No command class has the signature {$command}");
    }
}
