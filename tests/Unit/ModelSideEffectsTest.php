<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\CodeScan;
use Tests\Support\Ratchet;

/**
 * A model starts no side effect (docs/REFACTOR_PLAN.md, A7: "Mail, webhooks, calendar sync and
 * translation are dispatched from the Action that caused them, never from a controller or a model
 * hook nobody sees"; P-B's exit criterion: "no model method calls a mailer, an HTTP client or
 * another model's save"). A mail sent from a model method goes out from every door that calls it,
 * a seeder and a test fixture among them, and nobody reading the door can see it.
 *
 * Counted by CodeScan::modelSideEffects() under app/Models: the Mail, Http and Notification
 * facades, `->notify()` and `->notifyNow()`, `dispatch()` and `dispatch_sync()`, and a class's
 * `::dispatch()` and its kin (a job, or WebhookService's outbound call). "Another model's save" is
 * not counted: which model a variable holds is not in the source, and every write found in
 * app/Models on 2026-12-20 (31) was the model's own row, under a lock (`lockForUpdate()->find($this->id)`)
 * or through `static::where()`. The files listed in tests/model-side-effects-baseline.php had their
 * count that day, which only falls (ARCH_BASELINE_WRITE=1 lowers the entries and drops those at zero).
 */
class ModelSideEffectsTest extends TestCase
{
    public const DIRECTORIES = ['app/Models'];

    private const BASELINE = __DIR__.'/../model-side-effects-baseline.php';

    public function test_no_model_starts_a_side_effect_it_did_not_start_before(): void
    {
        $found = CodeScan::modelSideEffects(dirname(__DIR__, 2), self::DIRECTORIES);
        $now = CodeScan::counts($found);

        if (getenv('ARCH_BASELINE_WRITE') === '1') {
            Ratchet::tighten(self::BASELINE, $now, 0);
        }

        $problems = Ratchet::problems($now, Ratchet::read(self::BASELINE), 'tests/model-side-effects-baseline.php', 0, true, 'side effects', 'ARCH_BASELINE_WRITE');
        $where = [];
        foreach ($problems as $problem) {
            $path = strtok($problem, ' ');
            foreach ($found[$path] ?? [] as $hit) {
                $where[] = "{$path}:{$hit['line']} {$hit['what']}";
            }
        }

        $this->assertSame([], $problems, "Side effects in models (docs/REFACTOR_PLAN.md, A7):\n  ".implode("\n  ", $problems)
            .($where ? "\n\nThe side effects in those files now:\n  ".implode("\n  ", $where) : '')
            ."\n\nSend the mail, the notification or the job from the Action (or the observer's named method) that caused it, never from the model. Never raise an entry or add one without a comment on its line saying why.");
    }

    public function test_the_baseline_names_each_file_once(): void
    {
        $this->assertSame([], Ratchet::duplicateKeys(self::BASELINE), 'listed more than once in tests/model-side-effects-baseline.php');
    }

    /** The measure finds what it is meant to, so a change to it cannot empty the check in silence. */
    public function test_the_measure_finds_each_kind_of_side_effect(): void
    {
        $source = <<<'PHP'
        <?php
        namespace App\Models;

        use App\Jobs\SendQueuedEmail;
        use Illuminate\Support\Facades\Http;
        use Illuminate\Support\Facades\Mail as Mailer;

        class Y
        {
            // Mail::to() in a comment does not count, nor 'dispatch()' in a string
            public function a() { Mailer::to('x')->send(new \stdClass); }
            public function b() { $this->notify(new \stdClass); Http::get('/'); }
            public function c() { SendQueuedEmail::dispatch(1); dispatch(new \stdClass); }
            public function d($bus) { $bus->dispatch(1); return self::dispatchesEvents(); }
        }
        PHP;

        $this->assertSame([
            ['line' => 11, 'what' => 'Mail::'],
            ['line' => 12, 'what' => '->notify()'],
            ['line' => 12, 'what' => 'Http::'],
            ['line' => 13, 'what' => 'SendQueuedEmail::dispatch()'],
            ['line' => 13, 'what' => 'dispatch()'],
        ], CodeScan::inSource($source, CodeScan::sideEffectFinder()));
    }
}
