<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\Ratchet;

/**
 * No model file passes LIMIT lines (docs/REFACTOR_PLAN.md, P-B's exit criterion: "Each model under
 * ~1,500 lines"; T8: a model is relations, casts, scopes and small accessors). A model's workflows
 * go to Services and Actions and its rules to classes of their own; what is left is the model's
 * everyday vocabulary (0.1b's delegates for Event, Role and User).
 *
 * Measured as the file's lines, its imports and comments among them, as CodeSizeBudgetTest
 * measures a controller. The models longer on 2026-12-20 are listed in tests/model-size-baseline.php
 * with their length that day: a listed model may shrink and keep its number (lowering it is welcome),
 * never grow past it, and is taken off once it fits. SIZE_BASELINE_WRITE=1 lowers every number it
 * can and drops the entries that fit.
 */
class ModelSizeBudgetTest extends TestCase
{
    public const LIMIT = 1500;

    private const BASELINE = __DIR__.'/../model-size-baseline.php';

    /** @return array<string, int> every model file under $root and its lines */
    public static function sizes(string $root): array
    {
        $sizes = [];
        $directory = $root.'/app/Models';
        if (! is_dir($directory)) {
            return [];
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $sizes[substr($file->getPathname(), strlen($root) + 1)] = count(file($file->getPathname()));
            }
        }
        ksort($sizes);

        return $sizes;
    }

    public function test_no_model_grows_past_its_budget(): void
    {
        $sizes = self::sizes(dirname(__DIR__, 2));
        $this->assertGreaterThan(50, count($sizes), 'the models were found');
        $long = array_filter($sizes, fn ($lines) => $lines > self::LIMIT);

        if (getenv('SIZE_BASELINE_WRITE') === '1') {
            Ratchet::tighten(self::BASELINE, $long, self::LIMIT);
        }

        $problems = Ratchet::problems($long, Ratchet::read(self::BASELINE), 'tests/model-size-baseline.php', self::LIMIT, false, 'lines', 'SIZE_BASELINE_WRITE');

        $this->assertSame([], $problems, "Model size budget (docs/REFACTOR_PLAN.md, P-B and T8):\n  ".implode("\n  ", $problems)
            ."\n\nMove a workflow to a Service or an Action, a rule to a class of its own, a read to a query class (Event's and Role's groups in 0.1b show the way), rather than raising a number. If a number truly must rise, change it by hand with a comment saying why.");
    }

    public function test_the_baseline_names_each_model_once(): void
    {
        $this->assertSame([], Ratchet::duplicateKeys(self::BASELINE), 'listed more than once in tests/model-size-baseline.php');
    }
}
