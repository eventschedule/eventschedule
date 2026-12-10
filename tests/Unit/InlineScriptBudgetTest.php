<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\InlineScripts;

/**
 * No inline script in resources/views passes LIMIT lines (docs/REFACTOR_PLAN.md, P-C and the
 * v1.0.155-157 row of 0.1c), and none of the long ones listed in tests/inline-script-baseline.php
 * grows. An inline script is code no build reads: no strict mode, no linting, no shared module, a
 * copy in every page's HTML, and every server value Blade prints into it a place where escaping
 * can go wrong. A page's script is a Vite module under resources/js/pages/, its server values one
 * data island printed where the script was and read as `window.<Page>Config` (the stage-A recipe
 * of F1, F3 and F4), named on the request (`page_vite_entries`) when it must run ahead of app.js.
 *
 * Measured by InlineScripts: the lines of code between `<script>` and `</script>` for every script
 * with no `src` that a browser runs (a JSON or JSON-LD block is data), Blade comments left out. A
 * view keyed in the baseline may hold one script over the limit, no longer than its number; moving
 * part of it out may lower the number (SIZE_BASELINE_WRITE=1 lowers every one it can and drops the
 * entries that fit), and nothing ever raises one or adds one without a comment on its line.
 */
class InlineScriptBudgetTest extends TestCase
{
    public const LIMIT = 200;

    private const BASELINE = __DIR__.'/../inline-script-baseline.php';

    public function test_no_inline_script_grows_past_its_budget(): void
    {
        $long = self::longScripts();

        if (getenv('SIZE_BASELINE_WRITE') === '1') {
            $this->tighten($long);
        }

        $baseline = self::baseline();
        $problems = [];

        foreach ($long as $path => $scripts) {
            $allowed = $baseline[$path] ?? null;
            if ($allowed === null) {
                foreach ($scripts as $script) {
                    $problems[] = "{$path}:{$script['line']} has an inline script of {$script['lines']} lines; a view not in tests/inline-script-baseline.php may have none over ".self::LIMIT.'.';
                }

                continue;
            }
            if (count($scripts) > 1) {
                $problems[] = "{$path} has ".count($scripts).' inline scripts over '.self::LIMIT.' lines (at lines '.implode(', ', array_column($scripts, 'line')).'); its entry covers one.';
            }
            $longest = max(array_column($scripts, 'lines'));
            if ($longest > $allowed) {
                $problems[] = "{$path} has an inline script of {$longest} lines; it was {$allowed} and may only shrink.";
            }
        }

        $this->assertSame([], $problems, "Inline script budget (docs/REFACTOR_PLAN.md, P-C):\n  ".implode("\n  ", $problems)
            ."\n\nMove the script into a Vite module under resources/js/pages/ and its server values into one data island (window.<Page>Config), as the event form, the calendar and the import page did, rather than raising a number.");
    }

    /** An entry for a view whose scripts now fit would let one grow back to its old length. */
    public function test_the_baseline_lists_only_scripts_over_the_limit(): void
    {
        $long = self::longScripts();
        $fits = [];

        foreach (array_keys(self::baseline()) as $path) {
            if (! isset($long[$path])) {
                $fits[] = file_exists(dirname(__DIR__, 2).'/'.$path)
                    ? "{$path} holds no inline script over ".self::LIMIT.' lines now: remove its entry (SIZE_BASELINE_WRITE=1 does).'
                    : "{$path} is listed but does not exist: if the view moved, move its key with it; if it is gone, remove the entry.";
            }
        }

        $this->assertSame([], $fits);
    }

    /** PHP keeps the last of two equal keys without a word, so an entry added twice would hide one. */
    public function test_the_baseline_names_each_view_once(): void
    {
        preg_match_all("/^\s*'([^']+)' => /m", file_get_contents(self::BASELINE), $keys);

        $this->assertSame([], array_keys(array_filter(array_count_values($keys[1]), fn ($n) => $n > 1)),
            'listed more than once in tests/inline-script-baseline.php');
        $this->assertCount(count($keys[1]), self::baseline());
    }

    /** The measure finds what it is meant to, so a change to it cannot empty the check in silence. */
    public function test_the_measure_reads_scripts_as_a_browser_runs_them(): void
    {
        $source = implode("\n", [
            '<script {!! nonce_attr() !!}>',  // 1: two lines of code
            '  var a = @json($x->y);',
            '  run(a);',
            '</script>',
            '<script src="{{ asset(\'js/x.js\') }}"></script>', // 5: loaded, not inline
            '<script type="application/ld+json">{"@context": 1}</script>', // 6: data
            '{{-- <script>',                    // 7: inside a Blade comment
            '  not(); a(); script();',
            '</script> --}}',
            '<script type="module">one()</script>', // 10: one line
            '<script nonce="{{ $n }}" @if ($x->y) data-x @endif>', // 11: Blade in the tag
            '  b();',
            '',
            '  c();',
            '</script>',
        ]);

        $this->assertSame([
            ['line' => 1, 'lines' => 2],
            ['line' => 10, 'lines' => 1],
            ['line' => 11, 'lines' => 3],
        ], InlineScripts::inSource($source));

        $all = InlineScripts::under(dirname(__DIR__, 2));
        $this->assertGreaterThan(200, count($all), 'the views\' inline scripts were found');
    }

    /**
     * The scripts over the limit, by view.
     *
     * @return array<string, list<array{path: string, line: int, lines: int}>>
     */
    private static function longScripts(): array
    {
        $long = [];
        foreach (InlineScripts::under(dirname(__DIR__, 2)) as $script) {
            if ($script['lines'] > self::LIMIT) {
                $long[$script['path']][] = $script;
            }
        }

        return $long;
    }

    /** Read fresh: opcache serves a file rewritten within the last two seconds from its old copy. */
    private static function baseline(): array
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate(self::BASELINE, true);
        }

        return require self::BASELINE;
    }

    /** Lower every listed number to the view's longest script now, and drop what fits under the limit. */
    private function tighten(array $long): void
    {
        $source = file_get_contents(self::BASELINE);

        foreach (self::baseline() as $path => $allowed) {
            $quoted = preg_quote(var_export($path, true), '/');
            $now = isset($long[$path]) ? max(array_column($long[$path], 'lines')) : null;

            if ($now === null) {
                if (file_exists(dirname(__DIR__, 2).'/'.$path)) {
                    $source = preg_replace("/^[ \t]*{$quoted} => \d+,.*\n/m", '', $source);
                }
            } elseif ($now < $allowed) {
                $source = preg_replace("/^([ \t]*{$quoted} => )\d+,/m", '${1}'.$now.',', $source);
            }
        }

        file_put_contents(self::BASELINE, $source);
    }
}
