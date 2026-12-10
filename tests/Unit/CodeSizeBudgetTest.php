<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\MethodSizes;

/**
 * No method under app/Http, app/Actions, app/Services, app/View (the page view-models), app/Queries
 * or app/Observers (the models' hooks, P16) grows past LIMIT lines, and
 * none of the long ones listed in tests/size-baseline.php grows at all (docs/REFACTOR_PLAN.md,
 * S0.3 and target T2). The long methods are where a change is hardest to review and where the
 * load-bearing orders live (RoleController::update() saves before it refuses), so new code goes
 * into a method or a class of its own, and the list only gets shorter.
 *
 * A method is measured from its `function` keyword to its closing brace (MethodSizes), keyed
 * by class and name. Moving a listed method (an Action, a rename) moves its key in the same
 * commit; shrinking one may lower its number, and SIZE_BASELINE_WRITE=1 lowers every number
 * that can be lowered and drops the entries that no longer need one. Nothing ever raises one
 * on its own: an entry raised or added by hand says why in a comment, as in query-baseline.php.
 */
class CodeSizeBudgetTest extends TestCase
{
    public const LIMIT = 150;

    public const DIRECTORIES = ['app/Http', 'app/Actions', 'app/Services', 'app/View', 'app/Queries', 'app/Observers'];

    /**
     * A controller's lines, its imports and comments among them (target A9). Twelve were longer on
     * 2026-12-07, one of them 3,024 lines: there is no list of exceptions, so the next one is
     * divided before it lands. What made a controller long was almost always work that belongs
     * below it: an Action, a query class, a page's view-model, a rule's own service.
     */
    public const CONTROLLER_LIMIT = 800;

    private const BASELINE = __DIR__.'/../size-baseline.php';

    /**
     * A public controller method's lines (T2, target A9): an action reads its request, calls what
     * does the work and answers. The ones longer on 2026-12-10 are listed in
     * tests/public-method-baseline.php with the length each may not exceed, and the list only
     * shrinks, like the method baseline above.
     */
    public const PUBLIC_CONTROLLER_LIMIT = 60;

    private const PUBLIC_BASELINE = __DIR__.'/../public-method-baseline.php';

    public function test_no_method_grows_past_its_budget(): void
    {
        $root = dirname(__DIR__, 2);
        $sizes = MethodSizes::under($root, self::DIRECTORIES);
        $baseline = self::baseline();

        if (getenv('SIZE_BASELINE_WRITE') === '1') {
            $this->tighten($sizes, $baseline);
            $baseline = self::baseline();
        }

        $problems = [];

        foreach ($sizes as $method => $lines) {
            $allowed = $baseline[$method] ?? self::LIMIT;
            if ($lines > $allowed) {
                $problems[] = isset($baseline[$method])
                    ? "{$method} is {$lines} lines; it was {$allowed} and may only shrink."
                    : "{$method} is {$lines} lines; a method not in tests/size-baseline.php may have at most ".self::LIMIT.'.';
            }
        }

        foreach (array_keys($baseline) as $method) {
            if (! isset($sizes[$method])) {
                $problems[] = "{$method} is listed in tests/size-baseline.php but no longer exists: if it moved or was renamed, move its key with it; if it is gone, remove the entry.";
            }
        }

        $this->assertSame([], $problems, "Method size budget (docs/REFACTOR_PLAN.md, S0.3):\n  ".implode("\n  ", $problems)
            ."\n\nPut the new code in a method or a class of its own rather than raising a number. If a number truly must rise, change it by hand with a comment saying why.");
    }

    public function test_no_controller_grows_past_its_budget(): void
    {
        $root = dirname(__DIR__, 2).'/app/Http/Controllers';
        $long = [];
        $seen = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $seen++;
            $lines = count(file($file->getPathname()));
            if ($lines > self::CONTROLLER_LIMIT) {
                $long[] = substr($file->getPathname(), strlen($root) + 1).' is '.$lines.' lines';
            }
        }

        $this->assertGreaterThan(100, $seen, 'the controllers were found');
        sort($long);
        $this->assertSame([], $long, 'A controller may have at most '.self::CONTROLLER_LIMIT." lines (docs/REFACTOR_PLAN.md, A9):\n  ".implode("\n  ", $long)
            ."\n\nMove what is not HTTP down (an Action, a query class, a view-model, a service), or divide the controller where it serves two areas.");
    }

    public function test_no_public_controller_method_grows_past_its_budget(): void
    {
        $sizes = self::publicControllerSizes();
        $baseline = self::baseline(self::PUBLIC_BASELINE);

        if (getenv('SIZE_BASELINE_WRITE') === '1') {
            $this->tighten($sizes, $baseline, self::PUBLIC_BASELINE, self::PUBLIC_CONTROLLER_LIMIT);
            $baseline = self::baseline(self::PUBLIC_BASELINE);
        }

        $this->assertGreaterThan(300, count($sizes), 'the public controller methods were found');

        $problems = [];
        foreach ($sizes as $method => $lines) {
            $allowed = $baseline[$method] ?? self::PUBLIC_CONTROLLER_LIMIT;
            if ($lines > $allowed) {
                $problems[] = isset($baseline[$method])
                    ? "{$method} is {$lines} lines; it was {$allowed} and may only shrink."
                    : "{$method} is {$lines} lines; a public controller method not in tests/public-method-baseline.php may have at most ".self::PUBLIC_CONTROLLER_LIMIT.'.';
            }
        }
        foreach ($baseline as $method => $allowed) {
            $now = $sizes[$method] ?? null;
            if ($now === null) {
                $problems[] = "{$method} is listed in tests/public-method-baseline.php but is no public controller method any more: move its key with it, or remove the entry.";
            } elseif ($now <= self::PUBLIC_CONTROLLER_LIMIT) {
                $problems[] = "{$method} is {$now} lines now, within the limit of ".self::PUBLIC_CONTROLLER_LIMIT.': remove its entry (SIZE_BASELINE_WRITE=1 does).';
            }
        }

        $this->assertSame([], $problems, "Public controller method budget (docs/REFACTOR_PLAN.md, A9 and T2):\n  ".implode("\n  ", $problems)
            ."\n\nThe action keeps the request and the answer; what does the work goes below it (an Action, a query class, a view-model, a service) or into a private step of its own.");
    }

    /**
     * Every public method of a controller (or a trait controllers use) under app/Http/Controllers,
     * by its MethodSizes key and length. Public by reflection, so a method with no modifier counts.
     *
     * @return array<string, int>
     */
    private static function publicControllerSizes(): array
    {
        $public = [];
        foreach (MethodSizes::under(dirname(__DIR__, 2), ['app/Http/Controllers']) as $method => $lines) {
            if (str_contains($method, '@anonymous')) {
                continue;
            }
            [$class, $name] = explode('::', $method, 2);
            if ((new \ReflectionMethod($class, $name))->isPublic()) {
                $public[$method] = $lines;
            }
        }

        return $public;
    }

    /**
     * An entry for a method that now fits the limit would let it grow back to its old length.
     * A method shrunk while still over the limit may keep its number (lowering it is welcome),
     * so a change that trims a long method in passing does not fail here.
     */
    public function test_the_baseline_lists_only_methods_over_the_limit(): void
    {
        $sizes = MethodSizes::under(dirname(__DIR__, 2), self::DIRECTORIES);

        // The list is empty since 2026-12-10, so this asserts on what it found rather than per entry.
        $fits = [];
        foreach (self::baseline() as $method => $allowed) {
            $now = $sizes[$method] ?? null;
            if ($now !== null && $now <= self::LIMIT) {
                $fits[] = "{$method} is {$now} lines now, within the limit of ".self::LIMIT.': remove its entry (SIZE_BASELINE_WRITE=1 does).';
            }
        }

        $this->assertSame([], $fits);
    }

    /** PHP keeps the last of two equal keys without a word, so an entry added twice would hide one. */
    public function test_the_baseline_names_each_method_once(): void
    {
        preg_match_all("/^\s*'([^']+)' => /m", file_get_contents(self::BASELINE), $keys);

        $this->assertSame([], array_keys(array_filter(array_count_values($keys[1]), fn ($n) => $n > 1)),
            'listed more than once in tests/size-baseline.php');
        $this->assertCount(count($keys[1]), self::baseline());

        preg_match_all("/^\s*'([^']+)' => /m", file_get_contents(self::PUBLIC_BASELINE), $keys);
        $this->assertSame([], array_keys(array_filter(array_count_values($keys[1]), fn ($n) => $n > 1)),
            'listed more than once in tests/public-method-baseline.php');
        $this->assertCount(count($keys[1]), self::baseline(self::PUBLIC_BASELINE));
    }

    /** Read fresh: opcache serves a file rewritten within the last two seconds from its old copy. */
    private static function baseline(string $path = self::BASELINE): array
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }

        return require $path;
    }

    /** Lower every listed number to the method's size now, and drop what fits under the limit. */
    private function tighten(array $sizes, array $baseline, string $path = self::BASELINE, int $limit = self::LIMIT): void
    {
        $source = file_get_contents($path);

        foreach ($baseline as $method => $allowed) {
            $now = $sizes[$method] ?? null;
            $quoted = preg_quote(var_export($method, true), '/');

            if ($now !== null && $now <= $limit) {
                $source = preg_replace("/^[ \t]*{$quoted} => \d+,.*\n/m", '', $source);
            } elseif ($now !== null && $now < $allowed) {
                $source = preg_replace("/^([ \t]*{$quoted} => )\d+,/m", '${1}'.$now.',', $source);
            }
        }

        file_put_contents($path, $source);
    }
}
