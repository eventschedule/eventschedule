<?php

namespace Tests\Feature;

use App\Services\Scheduler\ScheduledTask;
use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Tests\TestCase;

/**
 * routes/tasks.php, the one list both cron rails read: the scheduler (routes/console.php) and the
 * HTTP rail (App\Services\Scheduler\HttpRail). Until 2026-12-31 each rail had a list of its own,
 * kept equal by hand and by a reading of their text here, which could not see half the ways they might
 * differ.
 *
 * A task in the list runs on both rails, with the same command, arguments, gate and lock. What is
 * left to hold is that the list can be read, and that where the rails differ is said on purpose.
 * What each rail makes of it is written down in SchedulerRailCharacterizationTest and
 * TranslateDataCharacterizationTest.
 */
class CronRailSyncTest extends TestCase
{
    private const KEYS = ['run', 'every', 'at', 'overlap', 'only', 'lock', 'log', 'http', 'http_place'];

    /** `every` => the tier of the HTTP rail it runs in. */
    private const TIERS = ['everyMinute', 'everyFiveMinutes', 'everyFifteenMinutes', 'hourly', 'daily', 'monthly'];

    /**
     * A raw DB::beginTransaction() must be recovered on \Throwable, not \Exception.
     *
     * Both cron rails continue to the next task after a failure - ScheduleRunCommand catches
     * Throwable per event, and translateData catches it per command - so an \Error that escapes a
     * raw transaction's recovery leaves that transaction OPEN, and every write the rest of the tick
     * makes is rolled back at teardown while the cache-backed tier keys survive to mark the work
     * done. Silent, and repeats every tick.
     *
     * DB::transaction(closure) is safe (it catches Throwable itself), so only hand-rolled
     * transactions need this. There is exactly one such file reachable from either rail today.
     */
    public function test_raw_transactions_recover_on_throwable(): void
    {
        foreach (['app/Services/Newsletters/NewsletterService.php'] as $path) {
            $source = file_get_contents(base_path($path));

            foreach (['DB::beginTransaction()', '->beginTransaction()'] as $needle) {
                $offset = 0;

                while (($at = strpos($source, $needle, $offset)) !== false) {
                    $offset = $at + 1;
                    $recovery = substr($source, $at, 4000);

                    $this->assertStringContainsString('catch (\Throwable', $recovery,
                        "{$path}: the recovery for a raw {$needle} must catch \Throwable - an ".
                        '\Error would otherwise leave the transaction open for the rest of the cron tick'
                    );
                }
            }
        }
    }

    /** A misspelled key would be a gate, a lock or a place that nobody reads. */
    public function test_every_task_says_what_it_needs_to_and_nothing_unknown(): void
    {
        foreach (ScheduledTask::all() as $name => $task) {
            $this->assertIsString($name);
            $this->assertSame([], array_diff(array_keys($task), self::KEYS), $name);
            $this->assertContains($task['every'] ?? null, self::TIERS, $name);
            $this->assertIsInt($task['overlap'] ?? null, $name);
            $this->assertNotEmpty($task['run'] ?? null, $name);
            $this->assertContains($task['http_place'] ?? 'last', ['first', 'last'], $name);

            $only = $task['only'] ?? null;
            $this->assertTrue($only === null || $only instanceof Closure || in_array($only, ['hosted', 'not_hosted', 'nexus', 'not_nexus'], true), $name);
        }
    }

    /** With the options it is given: an unknown one is refused only when the task runs, at night. */
    public function test_every_command_exists_and_takes_what_it_is_given(): void
    {
        $commands = $this->app->make(Kernel::class)->all();

        foreach (ScheduledTask::all() as $name => $task) {
            foreach ($task['run'] as $command => $arguments) {
                if ($arguments instanceof Closure) {
                    continue;
                }

                $this->assertArrayHasKey($command, $commands, $name);
                foreach (array_keys($arguments) as $argument) {
                    $definition = $commands[$command]->getDefinition();
                    $this->assertTrue(str_starts_with($argument, '--')
                        ? $definition->hasOption(substr($argument, 2))
                        : $definition->hasArgument($argument), "{$name}: {$command} has no {$argument}");
                }
            }
        }
    }

    /**
     * Where the HTTP rail does otherwise than the scheduler. A task that is on one rail alone never runs
     * on an install that has the other, so an entry here is a decision, with its reason in the list.
     */
    public function test_the_rails_differ_only_where_it_was_decided(): void
    {
        $this->assertSame([
            // Its cap and cooldown are the command's own, so asking more often gives no more tries.
            'retry-failed-jobs' => 'everyMinute',
            'app-translate' => 'translation',
            'calendar-exposure-scan' => 'exposures',
            'app-notify-pending-changes' => 'noon',
            'app-auto-update' => 'last',
            // The click runs the update itself where no scheduler does.
            'app-run-requested-update' => false,
        ], array_map(fn ($task) => $task['http'], array_filter(ScheduledTask::all(), fn ($task) => isset($task['http']))));
    }

    /**
     * An app update's own `migrate` loads the new version of these two files in a process that holds
     * the old version's classes, so outside a closure they may name none of ours.
     */
    public function test_no_class_of_ours_is_named_outside_a_closure(): void
    {
        foreach (['routes/console.php', 'routes/tasks.php'] as $file) {
            $outside = '';
            $closures = [];
            $depth = 0;

            foreach (\PhpToken::tokenize(file_get_contents(base_path($file))) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT, T_WHITESPACE])) {
                    continue;
                }

                // A short closure ends with the list it stands in, or at the comma after it.
                if ($closures && end($closures) === $depth && $token->is([',', ']', ')', ';'])) {
                    array_pop($closures);
                }
                if ($token->is([T_FN, T_FUNCTION])) {
                    $closures[] = $depth;
                }
                $depth += $token->is(['(', '[', '{', T_CURLY_OPEN]) ? 1 : ($token->is([')', ']', '}']) ? -1 : 0);

                $outside .= $closures ? '' : $token->text.' ';
            }

            preg_match_all('/(?:new\s+([\w\\\\]+))|(?:([\w\\\\]+)\s+::)/', $outside, $named);
            $this->assertSame([], array_values(array_diff(array_filter([...$named[1], ...$named[2]]), ['Schedule'])), $file);
        }
    }

    /** The list as Laravel's scheduler has it: nothing beside it, and nothing lost on the way. */
    public function test_the_scheduler_runs_the_list_and_nothing_else(): void
    {
        $events = $this->app->make(Schedule::class)->events();

        $this->assertSame(array_keys(ScheduledTask::all()), array_map(fn (Event $event) => $event->description, $events));
    }
}
