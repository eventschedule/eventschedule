<?php

namespace Tests\Support;

use PhpToken;
use Tests\Unit\CodeSizeBudgetTest;
use Tests\Unit\DomainFoldersTest;
use Tests\Unit\InlineScriptBudgetTest;
use Tests\Unit\LayerBoundaryTest;
use Tests\Unit\ModelSideEffectsTest;
use Tests\Unit\ModelSizeBudgetTest;
use Tests\Unit\PageSizeBudgetTest;

/**
 * The refactor campaign's score, measured (docs/REFACTOR_PLAN.md, 0.1c, "The score, measured"):
 * 0 to 100 from what the source holds, read the same way by anyone who runs
 * `php artisan app:quality-score`, by CI on every push, and by QualityScoreFloorTest, which keeps
 * it from falling.
 *
 * Every component is measured from the files, never from a baseline's own numbers (a baseline only
 * says what may not grow), and scores linearly: all of its weight at 0 (the end state) and none at
 * its `zero`. Each `zero` is ONE rule: four times the worst this codebase has measured (the
 * campaign's start on 2026-11-28 at 77e7016c3, or today where today is worse), rounded. Four is the
 * one constant that puts main of 2026-12-20 at the coordinator's last reading (88, v1.0.156), so
 * the 100 points are spent on the debt that is left and a halving of any debt is worth the same
 * share of its weight. The architecture (A1-A8) carries 60 of the 100 points and the sizes (A9)
 * 40, as 0.1a says ("short code in the wrong layer is still wrong"). Set ONCE, on 2026-12-20
 * (lane Q's Campaign Log row has the calibration); never retuned to make a number come out: a
 * change to a weight or a scale is a decision written into 0.1c with its reason, and the floor is
 * re-read by hand in the same change.
 */
class QualityScore
{
    public const PHPSTAN_TARGET_LEVEL = 5;

    public const PHPSTAN_LEVEL_WEIGHT = 25;

    /**
     * key => [label, weight, zero, what it measures and why it weighs what it does].
     *
     * @var array<string, array{0: string, 1: int, 2: float|int, 3: string}>
     */
    public const COMPONENTS = [
        // Architecture (A1-A8): 60 points.
        'a1_layer' => ['A1 request, session or response used below the controllers', 17, 850,
            'LayerBoundaryTest\'s count. The heaviest: a use case that reads the request itself can be called by one door only (zero: 4 x 213, today).'],
        'a2_controller_writes' => ['A2/A6 rows written from controllers', 14, 2300,
            'ControllerWritesTest\'s count. A write in a controller is a use case the API, imports and the scheduler copy and drift from; a proxy, so a little under A1 (zero: 4 x 580, 2026-11-28).'],
        'a5_flat' => ['A5 classes lying flat in app/Services and app/Utils', 6, 750,
            'Not filed by domain nor named by DomainFoldersTest. Done and held; it weighs what finding a class costs (zero: 4 x 191).'],
        'a7_model_effects' => ['A7 mail, HTTP, notifications and jobs started in models', 8, 70,
            'ModelSideEffectsTest\'s count. Few sites, each a side effect no door shows (zero: 4 x 18).'],
        'a8_phpstan' => ['A8 PHPStan: forgiven errors, plus 25 for each level short of 5', 10, 600,
            'phpstan-baseline.neon\'s count plus PHPSTAN_LEVEL_WEIGHT a missing level (no phpstan.neon: six levels). The analysis vouches for every type in app/ (zero: 4 x 150, none on 2026-11-28).'],
        'a8_query' => ['A8 N+1 findings forgiven by tests/query-baseline.php', 5, 20,
            'Each entry is a request that asks the database once per row; the least of A8, because QueryGuard already fails every new one and most entries say why they stay (zero: 4 x 5).'],
        // Sizes (A9): 40 points.
        'a9_long_methods' => ['A9 methods over 150 lines', 7, 400,
            'Under CodeSizeBudgetTest::DIRECTORIES; held at zero (zero: 4 x 97).'],
        'a9_public_methods' => ['A9 share of public controller methods over 60 lines', 7, 0.75,
            'A share, so a new short action does not hide a long one less than a new long action shows (T2: an action reads, calls, answers; zero: 4 x 18.6%).'],
        'a9_inline_scripts' => ['A9 views with an inline script over 200 lines', 7, 220,
            'InlineScriptBudgetTest\'s views: code no build reads (zero: 4 x 54).'],
        'a9_controller_lines' => ['A9 controller lines over 800', 5, 120000,
            'Summed past CodeSizeBudgetTest::CONTROLLER_LIMIT; held at zero by that test, so it weighs least (zero: 4 x 30,371).'],
        'a9_model_lines' => ['A9 model lines over 1,500', 7, 43000,
            'Summed past ModelSizeBudgetTest::LIMIT (P-B exit criterion; zero: 4 x 10,792).'],
        'a9_page_lines' => ['A9 app page lines over 1,500', 7, 133000,
            'Summed past PageSizeBudgetTest::LIMIT over the views outside marketing/ (P-C exit criterion; zero: 4 x 33,274).'],
    ];

    /**
     * What each component measures in the tree at $root.
     *
     * @return array<string, float|int>
     */
    public static function measure(string $root): array
    {
        $publicMethods = self::publicControllerMethodSizes($root);
        $over = count(array_filter($publicMethods, fn ($lines) => $lines > CodeSizeBudgetTest::PUBLIC_CONTROLLER_LIMIT));

        return [
            'a1_layer' => array_sum(LayerBoundaryTest::counted($root)),
            'a2_controller_writes' => array_sum(CodeScan::counts(CodeScan::controllerWrites($root, ['app/Http/Controllers']))),
            'a5_flat' => self::flatClasses($root),
            'a7_model_effects' => array_sum(ModelSideEffectsTest::counted($root)),
            'a8_phpstan' => self::phpstanDebt($root),
            'a8_query' => is_file($root.'/tests/query-baseline.php') ? count(require $root.'/tests/query-baseline.php') : 0,
            'a9_long_methods' => count(array_filter(MethodSizes::under($root, CodeSizeBudgetTest::DIRECTORIES), fn ($lines) => $lines > CodeSizeBudgetTest::LIMIT)),
            'a9_public_methods' => $publicMethods === [] ? 0.0 : round($over / count($publicMethods), 4),
            'a9_inline_scripts' => count(array_unique(array_column(array_filter(InlineScripts::under($root), fn ($s) => $s['lines'] > InlineScriptBudgetTest::LIMIT), 'path'))),
            'a9_controller_lines' => self::linesOver(self::controllerSizes($root), CodeSizeBudgetTest::CONTROLLER_LIMIT),
            'a9_model_lines' => self::linesOver(ModelSizeBudgetTest::sizes($root), ModelSizeBudgetTest::LIMIT),
            'a9_page_lines' => self::linesOver(PageSizeBudgetTest::sizes($root), PageSizeBudgetTest::LIMIT),
        ];
    }

    /**
     * The score and each component's share of it.
     *
     * @param  array<string, float|int>  $values
     * @return array{score: float, components: array<string, array{label: string, value: float|int, weight: int, points: float, zero: float|int, reason: string}>}
     */
    public static function score(array $values): array
    {
        $components = [];
        $total = 0.0;

        foreach (self::COMPONENTS as $key => [$label, $weight, $zero, $reason]) {
            $value = $values[$key];
            $share = max(0.0, min(1.0, ($zero - $value) / $zero));
            $points = round($weight * $share, 2);
            $total += $weight * $share;
            $components[$key] = compact('label', 'value', 'weight', 'points', 'zero', 'reason');
        }

        return ['score' => round($total, 2), 'components' => $components];
    }

    /**
     * What static analysis does not vouch for: the errors phpstan-baseline.neon forgives, plus
     * PHPSTAN_LEVEL_WEIGHT for every level the analysis runs short of PHPSTAN_TARGET_LEVEL (0.1a,
     * A8: level 5 with Larastan), and the whole of PHPSTAN_TARGET_LEVEL + 1 levels when there is no
     * phpstan.neon at all. A level above the target earns nothing more.
     */
    public static function phpstanDebt(string $root): int
    {
        $config = $root.'/phpstan.neon';
        $level = is_file($config) && preg_match('/^\s*level:\s*(\d+)/m', file_get_contents($config), $m) ? (int) $m[1] : -1;

        return self::phpstanBaselineErrors($root) + self::PHPSTAN_LEVEL_WEIGHT * (self::PHPSTAN_TARGET_LEVEL - min($level, self::PHPSTAN_TARGET_LEVEL));
    }

    /** The errors phpstan-baseline.neon forgives: the sum of its `count:` lines. */
    public static function phpstanBaselineErrors(string $root): int
    {
        $path = $root.'/phpstan-baseline.neon';
        if (! is_file($path)) {
            return 0;
        }
        preg_match_all('/^\s*count:\s*(\d+)/m', file_get_contents($path), $counts);

        return array_sum(array_map('intval', $counts[1]));
    }

    /** Classes lying flat in app/Services or app/Utils that DomainFoldersTest does not name (A5). */
    public static function flatClasses(string $root): int
    {
        $count = 0;
        foreach (['app/Services' => DomainFoldersTest::SERVICES, 'app/Utils' => DomainFoldersTest::UTILS] as $directory => $named) {
            $names = array_map(fn (string $file) => basename($file, '.php'), glob($root.'/'.$directory.'/*.php') ?: []);
            $count += count(array_diff($names, $named));
        }

        return $count;
    }

    /** @return array<string, int> every controller file and its lines */
    public static function controllerSizes(string $root): array
    {
        $sizes = [];
        $directory = $root.'/app/Http/Controllers';
        if (! is_dir($directory)) {
            return [];
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $sizes[substr($file->getPathname(), strlen($root) + 1)] = count(file($file->getPathname()));
            }
        }

        return $sizes;
    }

    /** @param  array<string, int>  $sizes */
    private static function linesOver(array $sizes, int $limit): int
    {
        return array_sum(array_map(fn ($lines) => max(0, $lines - $limit), $sizes));
    }

    /**
     * Every public method of a class or trait under app/Http/Controllers and its length, keyed as
     * MethodSizes keys it. Public as the source says (no modifier is public), so it reads any
     * tree, not only the one loaded; CodeSizeBudgetTest asks reflection, and QualityScoreFloorTest
     * holds the two to one count.
     *
     * @return array<string, int>
     */
    public static function publicControllerMethodSizes(string $root): array
    {
        $public = [];
        $directory = $root.'/app/Http/Controllers';
        if (! is_dir($directory)) {
            return [];
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $hidden = self::nonPublicMethodNames(file_get_contents($file->getPathname()));
            foreach (MethodSizes::inFile($file->getPathname()) as $method => $lines) {
                if (str_contains($method, '@anonymous')) {
                    continue;
                }
                $name = substr($method, strrpos($method, '::') + 2);
                if (! in_array(strtolower($name), $hidden, true)) {
                    $public[$method] = $lines;
                }
            }
        }

        ksort($public);

        return $public;
    }

    /** @return list<string> the lower-cased names of the methods declared protected or private */
    private static function nonPublicMethodNames(string $source): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            fn (PhpToken $t) => ! $t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
        $names = [];

        foreach ($tokens as $i => $t) {
            if (! $t->is(T_FUNCTION)) {
                continue;
            }
            $next = $tokens[$i + 1] ?? null;
            if ($next && $next->text === '&') {
                $next = $tokens[$i + 2] ?? null;
            }
            if (! $next || ! $next->is(T_STRING)) {
                continue;
            }
            for ($j = $i - 1; $j >= 0 && $tokens[$j]->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_ABSTRACT, T_FINAL, T_READONLY]); $j--) {
                if ($tokens[$j]->is([T_PROTECTED, T_PRIVATE])) {
                    $names[] = strtolower($next->text);
                }
            }
        }

        return $names;
    }
}
