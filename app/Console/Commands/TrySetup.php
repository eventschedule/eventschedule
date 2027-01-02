<?php

namespace App\Console\Commands;

use App\Models\SetupRequest;
use App\Services\Setups\SetupChange;
use App\Services\Setups\SetupFileRefused;
use App\Services\Setups\SetupModel;
use App\Services\Setups\SetupPictures;
use App\Services\Setups\SetupReader;
use App\Services\Setups\SetupReading;
use App\Services\Setups\SetupResult;
use App\Services\Setups\SetupScreen;
use Illuminate\Console\Command;
use Tests\Support\SetupPicture;
use Tests\Support\SetupWishes;
use Tests\Support\SetupWishesHeld;

/**
 * Runs good requests (tests/Support/SetupWishes.php) through the whole chain against the real model:
 * screened, read, checked, screened again. It prints what is not as it should be, the calls and tokens
 * of each, and what one takes on average and at the most. Nothing is made and no row is written. By
 * hand, like app:try-setup-screen, which does the same for the attacks. The requests kept aside
 * (SetupWishesHeld) are run with --held alone, so that nobody tunes on them by accident.
 */
class TrySetup extends Command
{
    protected $signature = 'app:try-setup
        {--only= : one request, by its name in the set}
        {--held : the requests kept aside, in place of the others}
        {--read : the reading alone, without the screens}
        {--show : print each setup file and the phrases that would be lit}';

    protected $description = 'Run good setup requests through the real AI model, up to the setup file (spends tokens)';

    /** What is counted of each, tokens out with what the model thought. */
    private const COUNTS = ['calls', 'tokens in', 'tokens out', 'seconds'];

    public function handle(SetupReader $reader, SetupChange $change): int
    {
        $set = base_path('tests/Support/SetupWishes.php');
        if (! is_file($set)) {
            $this->error('The requests are part of a checkout, not of a release: '.$set);

            return self::FAILURE;
        }
        if (! SetupModel::available()) {
            $this->error('No Gemini key here, or the texts of this install go to another company.');

            return self::FAILURE;
        }
        require_once $set;
        require_once base_path('tests/Support/SetupWishesHeld.php');
        require_once base_path('tests/Support/SetupPicture.php');

        $rows = [];
        $wrong = 0;
        $only = $this->option('only');
        $wishes = $this->option('held') ? SetupWishesHeld::all() : SetupWishes::all();
        foreach ($only ? array_intersect_key($wishes, [$only => true]) : $wishes as $name => $wish) {
            $request = new SetupRequest(['language_code' => 'en', 'timezone' => 'Europe/London', 'words' => $wish['words']]);
            $drawn = $wish['pictures'] ?? (isset($wish['picture']) ? [$wish['picture']] : []);
            $pictures = SetupPictures::fromBytes(array_map(fn (array $picture) => SetupPicture::draw($picture)['data'], $drawn));

            $setup = $this->attempt($name, $drawn ? 'with a picture' : 'words only', $request, $pictures, $reader, $wish['wants'], $rows, $wrong);
            if ($setup && isset($wish['then'])) {
                $before = $wish['words'];
                $request->forceFill(['words' => $before."\n\n".$wish['then']['words'], 'setup' => $setup, 'result' => ['change_from' => mb_strlen($before)]]);
                $this->attempt($name.' (change)', 'a change', $request, $pictures, $change, $wish['then']['wants'], $rows, $wrong);
            }
        }

        $this->table(['', 'request', 'kind', ...self::COUNTS], $rows);
        $this->table(['', 'requests', ...self::COUNTS], self::eachTakes($rows));
        $sum = fn (int $column) => array_sum(array_column($rows, $column));
        $this->line(sprintf('%d requests, %d wrong. %d calls, %d tokens in, %d tokens out, %d seconds.', count($rows), $wrong, $sum(3), $sum(4), $sum(5), $sum(6)));

        return $wrong === 0 && $rows !== [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * What one request takes, by kind: the average, and the largest.
     *
     * @param  list<list<mixed>>  $rows
     * @return list<list<mixed>>
     */
    private static function eachTakes(array $rows): array
    {
        return collect($rows)->groupBy(fn (array $row) => (string) $row[2])->map(fn ($of, string $kind) => [$kind, count($of), ...array_map(
            fn (int $column) => round($of->avg(fn (array $row) => $row[$column]), $column === 3 ? 1 : 0).' (most '.$of->max(fn (array $row) => $row[$column]).')',
            [3, 4, 5, 6],
        )])->values()->all();
    }

    /**
     * One request as BuildSetup runs it, up to where it would be made.
     *
     * @param  array<string, mixed>  $wants
     * @param  list<list<mixed>>  $rows
     * @return array<string, mixed>|null the setup, when there is one
     */
    private function attempt(string $name, string $kind, SetupRequest $request, SetupPictures $pictures, SetupReader|SetupChange $reader, array $wants, array &$rows, int &$wrong): ?array
    {
        $model = new SetupModel;
        $began = microtime(true);
        $reading = $this->read($request, $pictures, $reader, $model);
        $setup = $reading instanceof SetupReading ? $reading->file->toArray() : null;
        $off = $setup ? SetupWishes::missing($setup, $wants, array_column($reading->file->notes(), 'key')) : [$reading];

        $wrong += $off ? 1 : 0;
        foreach ($off as $line) {
            $this->warn("$name: $line");
        }
        if ($reading instanceof SetupReading && $this->option('show')) {
            $this->line($name.' '.json_encode(['setup' => $setup] + SetupResult::of((string) $request->words, $reading->phrases, $reading->file), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $rows[] = [$off ? 'WRONG' : '', $name, $kind, ...array_values($model->used()), (int) round(microtime(true) - $began)];

        return $setup;
    }

    private function read(SetupRequest $request, SetupPictures $pictures, SetupReader|SetupChange $reader, SetupModel $model): SetupReading|string
    {
        $verdict = $this->option('read') ? null : SetupScreen::read((string) $request->words, $pictures->forModel(), $model);
        if ($verdict && ! $verdict->isClean()) {
            return 'stopped by the screen: '.implode(' ', $verdict->toArray());
        }

        try {
            $reading = $reader->read($request, $pictures, $model);
        } catch (SetupFileRefused $refused) {
            return 'the answer is no setup: '.$refused->getMessage();
        }
        if (! $reading) {
            return 'no answer';
        }

        if ($this->option('read')) {
            return $reading;
        }
        $finished = SetupScreen::finished($reading->file->names(), $reading->file->words(), $model);

        return $finished->isClean() ? $reading : 'stopped by the last screen: '.implode(' ', $finished->toArray());
    }
}
