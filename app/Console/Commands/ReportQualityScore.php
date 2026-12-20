<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Prints the refactor campaign's score, measured (docs/REFACTOR_PLAN.md, 0.1c, "The score,
 * measured"), and each part of it: what was counted, how many points it gives of its weight, and
 * the count at which it would give none. CI prints it on every push (the feature-tests job's
 * summary) and tests/Unit/QualityScoreFloorTest keeps it from falling below
 * tests/quality-score-floor.php.
 *
 * A developer's tool: the measuring is done by Tests\Support\QualityScore, beside the ratchets it
 * reads, so it runs in a checkout with the dev dependencies and not in a release (which ships
 * without tests/), where it says so and stops.
 */
class ReportQualityScore extends Command
{
    protected $signature = 'app:quality-score
        {--markdown : Print a Markdown table (for a CI job summary)}
        {--json : Print the components as JSON}';

    protected $description = 'Measure the refactor campaign\'s 0-100 quality score from the source';

    public function handle(): int
    {
        $class = 'Tests\\Support\\QualityScore';
        if (! class_exists($class)) {
            $this->error('The quality score reads the tests and their baselines, which a release does not ship: run it in a development checkout.');

            return self::FAILURE;
        }

        $result = $class::score($class::measure(base_path()));
        $floor = is_file(base_path('tests/quality-score-floor.php')) ? require base_path('tests/quality-score-floor.php') : null;

        if ($this->option('json')) {
            $this->line(json_encode($result + ['floor' => $floor], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($result['components'] as $key => $part) {
            $rows[] = [$part['label'], self::number($part['value']), self::number($part['zero']), number_format($part['points'], 2).' / '.$part['weight']];
        }

        if ($this->option('markdown')) {
            $this->line('### Quality score: '.number_format($result['score'], 1).' / 100'.($floor !== null ? ' (floor '.number_format($floor, 1).')' : ''));
            $this->line('');
            $this->line('Measured by `php artisan app:quality-score` (docs/REFACTOR_PLAN.md, 0.1c). Each part scores linearly, all of its weight at 0 and none at "zero".');
            $this->line('');
            $this->line('| Part | Now | Zero at | Points |');
            $this->line('|---|---:|---:|---:|');
            foreach ($rows as $row) {
                $this->line('| '.implode(' | ', $row).' |');
            }

            return self::SUCCESS;
        }

        $this->table(['Part', 'Now', 'Zero at', 'Points'], $rows);
        $this->info('Quality score: '.number_format($result['score'], 1).' / 100'.($floor !== null ? ' (floor '.number_format($floor, 1).')' : ''));

        return self::SUCCESS;
    }

    private static function number(float|int $value): string
    {
        return is_float($value) && $value < 1 ? number_format($value * 100, 1).'%' : number_format($value);
    }
}
