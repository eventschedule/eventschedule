<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\Ratchet;

/**
 * No Blade view of the app passes LIMIT lines (docs/REFACTOR_PLAN.md, P-C's exit criterion: "No
 * Blade page over ~1,500 lines"). A view that long holds a form's every section, its styles and
 * its script at once, and is where two lanes collide; its sections become partials or Vue
 * components (the event form's stage B), its script a Vite module (F1-F4), its styles a kit.
 *
 * Every `.blade.php` under resources/views counts but resources/views/marketing: those are the
 * marketing site's and the user guide's prose pages (a page of long copy and one-off layout,
 * written once and rarely changed, with no form state or script to untangle), where length is
 * words, not code. The two stylesheet kits (partials/form-kit-styles, partials/admin-page-styles)
 * DO count: they are plain CSS on purpose (CLAUDE.md: "no CSS build"), but a stylesheet of 1,800
 * lines is divided by what it styles like any other file, and nothing would hold them otherwise.
 *
 * Measured as the file's lines. The views longer on 2026-12-20 are listed in
 * tests/page-size-baseline.php with their length that day: a listed view may shrink and keep its
 * number (lowering it is welcome), never grow past it, and is taken off once it fits.
 * SIZE_BASELINE_WRITE=1 lowers every number it can and drops the entries that fit.
 */
class PageSizeBudgetTest extends TestCase
{
    public const LIMIT = 1500;

    /** Prose pages, not app code (see above). */
    public const EXCLUDED = ['resources/views/marketing/'];

    private const BASELINE = __DIR__.'/../page-size-baseline.php';

    /** @return array<string, int> every app view under $root and its lines */
    public static function sizes(string $root): array
    {
        $sizes = [];
        $directory = $root.'/resources/views';
        if (! is_dir($directory)) {
            return [];
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (! str_ends_with($path, '.blade.php')) {
                continue;
            }
            foreach (self::EXCLUDED as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    continue 2;
                }
            }
            $sizes[$path] = count(file($file->getPathname()));
        }
        ksort($sizes);

        return $sizes;
    }

    public function test_no_page_grows_past_its_budget(): void
    {
        $sizes = self::sizes(dirname(__DIR__, 2));
        $this->assertGreaterThan(500, count($sizes), 'the views were found');
        $long = array_filter($sizes, fn ($lines) => $lines > self::LIMIT);

        if (getenv('SIZE_BASELINE_WRITE') === '1') {
            Ratchet::tighten(self::BASELINE, $long, self::LIMIT);
        }

        $problems = Ratchet::problems($long, Ratchet::read(self::BASELINE), 'tests/page-size-baseline.php', self::LIMIT, false, 'lines', 'SIZE_BASELINE_WRITE');

        $this->assertSame([], $problems, "Page size budget (docs/REFACTOR_PLAN.md, P-C):\n  ".implode("\n  ", $problems)
            ."\n\nMove a section into a partial or a Vue component, the page's script into a Vite module under resources/js/pages/, its styles into a kit of their own, rather than raising a number. If a number truly must rise, change it by hand with a comment saying why.");
    }

    public function test_the_baseline_names_each_view_once(): void
    {
        $this->assertSame([], Ratchet::duplicateKeys(self::BASELINE), 'listed more than once in tests/page-size-baseline.php');
    }
}
