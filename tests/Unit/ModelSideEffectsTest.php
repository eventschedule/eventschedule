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

    /**
     * Methods of a model that may send mail, by file and name, each with its reason: the
     * framework's own contracts. Laravel sends an account's verification and password reset
     * mail by calling these methods on the model (MustVerifyEmail, CanResetPassword), from
     * every door that asks for one (the sign-up, the resend button, the forgot-password form,
     * Fortify-style flows in the framework itself); overriding one IS how the app words those
     * mails, and the mail has nowhere else to be sent from. Decided 2026-12-20 (coordinator,
     * lane Q2; docs/REFACTOR_PLAN.md 0.1c).
     */
    public const ALLOWED = [
        // MustVerifyEmail::sendEmailVerificationNotification(): the account's own wording and the
        // unsubscribed check. CanResetPassword::sendPasswordResetNotification(): the set-password
        // wording for an account that has never had a password.
        'app/Models/User.php' => ['sendEmailVerificationNotification', 'sendPasswordResetNotification'],
        // MustVerifyEmail on a schedule: the schedule's verification mail, in its words.
        'app/Models/Role.php' => ['sendEmailVerificationNotification'],
    ];

    /**
     * Every model's side effects that count, the methods in ALLOWED left out.
     *
     * @return array<string, list<array{line: int, what: string}>>
     */
    public static function found(string $root): array
    {
        $found = CodeScan::modelSideEffects($root, self::DIRECTORIES);

        foreach (self::ALLOWED as $path => $methods) {
            if (! isset($found[$path])) {
                continue;
            }
            $source = file_get_contents($root.'/'.$path);
            foreach ($methods as $method) {
                [$from, $to] = CodeScan::methodLines($source, $method) ?? [0, -1];
                $found[$path] = array_values(array_filter($found[$path], fn ($hit) => $hit['line'] < $from || $hit['line'] > $to));
            }
            if ($found[$path] === []) {
                unset($found[$path]);
            }
        }

        return $found;
    }

    /** @return array<string, int> */
    public static function counted(string $root): array
    {
        return CodeScan::counts(self::found($root));
    }

    public function test_no_model_starts_a_side_effect_it_did_not_start_before(): void
    {
        $found = self::found(dirname(__DIR__, 2));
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

    /** An allowance that no longer covers a side effect is a hole a new one could slip through. */
    public function test_every_allowance_still_names_a_method_that_sends(): void
    {
        $root = dirname(__DIR__, 2);
        $raw = CodeScan::modelSideEffects($root, self::DIRECTORIES);

        foreach (self::ALLOWED as $path => $methods) {
            foreach ($methods as $method) {
                $lines = CodeScan::methodLines((string) @file_get_contents($root.'/'.$path), $method);
                $this->assertNotNull($lines, "{$path} has no method {$method}: take it off ModelSideEffectsTest::ALLOWED.");
                $inside = array_filter($raw[$path] ?? [], fn ($hit) => $hit['line'] >= $lines[0] && $hit['line'] <= $lines[1]);
                $this->assertNotSame([], $inside, "{$path}::{$method}() no longer sends anything: take it off ModelSideEffectsTest::ALLOWED.");
            }
        }
    }

    /** The allowance is by method: a side effect beside it in the same model still counts. */
    public function test_an_allowance_covers_its_own_method_and_nothing_else(): void
    {
        $source = <<<'PHP'
        <?php
        namespace App\Models;

        class Y
        {
            public function sendEmailVerificationNotification()
            {
                $this->notify(new \stdClass);
            }

            public function other() { $this->notify(new \stdClass); }
        }
        PHP;

        $this->assertSame([6, 9], CodeScan::methodLines($source, 'sendEmailVerificationNotification'));
        $this->assertSame([11, 11], CodeScan::methodLines($source, 'other'));
        $this->assertNull(CodeScan::methodLines($source, 'missing'));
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
