<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\MethodSizes;
use Tests\Support\QualityScore;

/**
 * The measured score (docs/REFACTOR_PLAN.md, 0.1c, "The score, measured"; `php artisan
 * app:quality-score`) never falls below the floor in tests/quality-score-floor.php. Each part of it
 * has a ratchet of its own that fails first, so this holds what falls between them: the share of
 * long public controller methods (which rises when short actions go), a size a listed file is
 * allowed to grow back into, and the weights and scales themselves, which a change to
 * QualityScore cannot loosen without lowering this floor by hand in the same change.
 *
 * QUALITY_FLOOR_WRITE=1 raises the floor to today's score, cut to one decimal, and never lowers
 * it: raise it when a change lifts the score, so the next one cannot give the points back.
 */
class QualityScoreFloorTest extends TestCase
{
    private const FLOOR = __DIR__.'/../quality-score-floor.php';

    public function test_the_score_does_not_fall_below_its_floor(): void
    {
        $result = QualityScore::score(QualityScore::measure(dirname(__DIR__, 2)));
        $score = $result['score'];
        $floor = self::floor();

        if (getenv('QUALITY_FLOOR_WRITE') === '1') {
            $raised = floor($score * 10) / 10;
            if ($raised > $floor) {
                file_put_contents(self::FLOOR, preg_replace('/^return [\d.]+;/m', 'return '.number_format($raised, 1, '.', '').';', file_get_contents(self::FLOOR)));
                $floor = self::floor();
            }
        }

        $parts = [];
        foreach ($result['components'] as $part) {
            $parts[] = sprintf('%-60s %8s  %5.2f / %d', $part['label'], is_float($part['value']) ? round($part['value'], 4) : $part['value'], $part['points'], $part['weight']);
        }

        $this->assertGreaterThanOrEqual($floor, $score, "The quality score is {$score}, below its floor of {$floor} (docs/REFACTOR_PLAN.md, 0.1c):\n  ".implode("\n  ", $parts)
            ."\n\nFind the part that fell (compare with `php artisan app:quality-score` on main) and take the change back or pay for it elsewhere. The floor is lowered only by hand, with a comment saying why.");
    }

    public function test_the_floor_is_a_number_the_writer_can_raise(): void
    {
        $this->assertMatchesRegularExpression('/^return \d+\.\d;$/m', file_get_contents(self::FLOOR));
        $this->assertGreaterThanOrEqual(85.0, self::floor(), 'the floor was 88.4 when it began; it is lowered only by hand, with a reason');
    }

    /** The weights are the plan's: 60 for the architecture, 40 for the sizes, 100 in all. */
    public function test_the_weights_are_the_plans(): void
    {
        $architecture = $sizes = 0;
        foreach (QualityScore::COMPONENTS as $key => [$label, $weight, $zero, $reason]) {
            $this->assertGreaterThan(0, $zero, $key);
            $this->assertNotSame('', $reason, $key);
            str_starts_with($key, 'a9_') ? $sizes += $weight : $architecture += $weight;
        }

        $this->assertSame(60, $architecture);
        $this->assertSame(40, $sizes);
        $this->assertSame(['score', 'components'], array_keys(QualityScore::score(array_fill_keys(array_keys(QualityScore::COMPONENTS), 0))));
        $this->assertSame(100.0, QualityScore::score(array_fill_keys(array_keys(QualityScore::COMPONENTS), 0))['score']);
    }

    /**
     * The score reads which controller methods are public from the source, so it can measure any
     * tree; CodeSizeBudgetTest asks reflection. The two must agree on today's.
     */
    public function test_the_source_reading_of_public_methods_matches_reflection(): void
    {
        $root = dirname(__DIR__, 2);
        $byReflection = [];
        foreach (MethodSizes::under($root, ['app/Http/Controllers']) as $method => $lines) {
            if (str_contains($method, '@anonymous')) {
                continue;
            }
            [$class, $name] = explode('::', $method, 2);
            if ((new \ReflectionMethod($class, $name))->isPublic()) {
                $byReflection[$method] = $lines;
            }
        }
        ksort($byReflection);

        $this->assertSame($byReflection, QualityScore::publicControllerMethodSizes($root));
    }

    private static function floor(): float
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate(self::FLOOR, true);
        }

        return (float) require self::FLOOR;
    }
}
