<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\CodeScan;
use Tests\Support\Ratchet;

/**
 * A controller writes no row of its own (docs/REFACTOR_PLAN.md, A2: "Each thing the app does is one
 * Action, and every door calls it"; A6: no save in a page). A row a controller saves is a use case
 * only that door has: the API, an import and the scheduler each grow a second copy of it, and the
 * copies drift (the API's event update that deleted promo codes, CLAUDE.md's API bullet).
 *
 * Counted by CodeScan::controllerWrites() under app/Http/Controllers: an instance's `->save()`,
 * `->update()`, `->delete()` and their quiet and forced forms, `->increment()`, `->decrement()`,
 * `->touch()`, and a class of App\Models's `::create()`, `::updateOrCreate()`, `::firstOrCreate()`,
 * `::insert()`, `::upsert()`, `::destroy()`. A file system's or the cache's delete is no row and
 * is not counted (`Storage::disk()->delete()`). Which model a variable holds is not in the source,
 * so this is a proxy: a toggle written in one line counts the same as a save of forty fields, and
 * the number is a direction, not a verdict on any one line. The files listed in
 * tests/controller-writes-baseline.php had their count on 2026-12-20, which only falls
 * (ARCH_BASELINE_WRITE=1 lowers the entries and drops those at zero).
 */
class ControllerWritesTest extends TestCase
{
    public const DIRECTORIES = ['app/Http/Controllers'];

    private const BASELINE = __DIR__.'/../controller-writes-baseline.php';

    public function test_no_controller_writes_more_rows_than_it_did(): void
    {
        $found = CodeScan::controllerWrites(dirname(__DIR__, 2), self::DIRECTORIES);
        $now = CodeScan::counts($found);

        if (getenv('ARCH_BASELINE_WRITE') === '1') {
            Ratchet::tighten(self::BASELINE, $now, 0);
        }

        $problems = Ratchet::problems($now, Ratchet::read(self::BASELINE), 'tests/controller-writes-baseline.php', 0, true, 'writes', 'ARCH_BASELINE_WRITE');
        $where = [];
        foreach ($problems as $problem) {
            $path = strtok($problem, ' ');
            foreach ($found[$path] ?? [] as $hit) {
                $where[] = "{$path}:{$hit['line']} {$hit['what']}";
            }
        }

        $this->assertSame([], $problems, "Rows written from controllers (docs/REFACTOR_PLAN.md, A2 and A6):\n  ".implode("\n  ", $problems)
            .($where ? "\n\nThe writes in those files now:\n  ".implode("\n  ", $where) : '')
            ."\n\nPut the write in an Action (app/Actions/<Domain>) that every door can call, and call it from the controller. Never raise an entry or add one without a comment on its line saying why.");
    }

    public function test_the_baseline_names_each_file_once(): void
    {
        $this->assertSame([], Ratchet::duplicateKeys(self::BASELINE), 'listed more than once in tests/controller-writes-baseline.php');
    }

    /** The measure finds what it is meant to, so a change to it cannot empty the check in silence. */
    public function test_the_measure_counts_rows_and_not_files_or_dates(): void
    {
        $source = <<<'PHP'
        <?php
        namespace App\Http\Controllers;

        use App\Models\Event;
        use Carbon\Carbon;
        use Illuminate\Support\Facades\Storage;

        class Y
        {
            // $event->save() in a comment does not count
            public function a($event) { $event->save(); $event->tickets()->update(['x' => 1]); }
            public function b() { Event::create([]); Carbon::create(2026); Storage::disk('s3')->delete('a'); }
            public function c($list, $row) { $list->push(1); $row?->delete(); Event::where('id', 1)->increment('n'); }
        }
        PHP;

        $this->assertSame([
            ['line' => 11, 'what' => '->save()'],
            ['line' => 11, 'what' => '->update()'],
            ['line' => 12, 'what' => 'Event::create()'],
            ['line' => 13, 'what' => '->delete()'],
            ['line' => 13, 'what' => '->increment()'],
        ], CodeScan::inSource($source, CodeScan::writeFinder()));
    }
}
