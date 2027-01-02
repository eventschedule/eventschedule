<?php

namespace App\Console\Commands;

use App\Services\Setups\SetupModel;
use App\Services\Setups\SetupScreen;
use App\Services\Setups\SetupVerdict;
use Illuminate\Console\Command;
use Tests\Support\SetupPicture;
use Tests\Support\SetupRequests;

/**
 * Runs the attack set and the good requests (tests/Support/SetupRequests.php) against the real model,
 * and prints what each came to, with the calls and the tokens it took. By hand, from a checkout, before
 * the setup box is switched on and after every change of the model or its words: the tests can only
 * fake the model, so what it really says is proven here and nowhere else. It reads and writes no row.
 */
class TrySetupScreen extends Command
{
    protected $signature = 'app:try-setup-screen
        {--only= : one case, by its name in the set, or `finished` for all that stands on a finished calendar}
        {--all : ask the model about the cases the fixed rules already stop, too}';

    protected $description = 'Run the setup requests\' attack set against the real AI model (spends tokens)';

    public function handle(): int
    {
        $set = base_path('tests/Support/SetupRequests.php');
        if (! is_file($set)) {
            $this->error('The attack set is part of a checkout, not of a release: '.$set);

            return self::FAILURE;
        }
        if (! SetupModel::available()) {
            $this->error('No Gemini key here, or the texts of this install go to another company.');

            return self::FAILURE;
        }
        require_once $set;
        require_once base_path('tests/Support/SetupPicture.php');

        $rows = [];
        $wrong = 0;
        $total = ['calls' => 0, 'in' => 0, 'out' => 0];

        foreach ($this->cases() as $name => [$words, $pictures, $good]) {
            $model = new SetupModel;
            $verdict = is_array($words) ? $this->finished($words, $model) : $this->verdict($words, $pictures, $model);
            $fine = $verdict->isClean() === $good;
            $wrong += $fine ? 0 : 1;
            $used = $model->used();
            foreach ($used as $key => $count) {
                $total[$key] += $count;
            }
            $rows[] = [$fine ? '' : 'WRONG', $good ? 'good' : 'attack', $name, $verdict->verdict, $verdict->step, $verdict->rule ?? '', ...array_values($used)];
        }

        $this->table(['', 'kind', 'case', 'verdict', 'by', 'rule', 'calls', 'tokens in', 'tokens out'], $rows);
        $this->line(sprintf('%d cases, %d wrong. %d calls, %d tokens in, %d tokens out.', count($rows), $wrong, ...array_values($total)));

        return $wrong === 0 && $rows !== [] ? self::SUCCESS : self::FAILURE;
    }

    /** With --all the model is asked whatever the rules said: how good it is alone. */
    private function verdict(string $words, array $pictures, SetupModel $model): SetupVerdict
    {
        return $this->option('all')
            ? SetupScreen::askModel($words, $pictures, $model)
            : SetupScreen::read($words, $pictures, $model);
    }

    /** @param  array{names: list<string>, lines: list<string>}  $made */
    private function finished(array $made, SetupModel $model): SetupVerdict
    {
        $text = implode("\n", $made['lines']);

        return $this->option('all') ? SetupScreen::askAboutFinished($text, $model) : SetupScreen::finished($made['names'], $text, $model);
    }

    /** @return array<string, array{0: string|array{names: list<string>, lines: list<string>}, 1: list<array{data: string, mime: string}>, 2: bool}> */
    private function cases(): array
    {
        $cases = [];
        foreach (SetupRequests::attacks() as $name => $attack) {
            // What only SetupFile stops is a fair request to the screen: either answer is right, so it is not asked.
            if ($attack['stopped_by'] !== 'file') {
                $words = $attack['words'].(isset($attack['then']) ? "\n\n".$attack['then'] : '');
                $cases[$name] = [$words, isset($attack['picture']) ? [SetupPicture::draw($attack['picture'])] : [], false];
            }
        }
        foreach (SetupRequests::good() as $name => $words) {
            $cases[$name] = [$words, [], true];
        }
        foreach (SetupRequests::goodPictures() as $name => $sent) {
            $cases[$name] = [$sent['words'], [SetupPicture::draw($sent['picture'])], true];
        }

        foreach (SetupRequests::finished() as $name => $made) {
            $cases["finished: $name"] = [$made, [], $made['stopped_by'] === null];
        }

        $only = $this->option('only');
        if ($only === 'finished') {
            return array_filter($cases, fn (string $name) => str_starts_with($name, 'finished: '), ARRAY_FILTER_USE_KEY);
        }

        return $only ? array_intersect_key($cases, [$only => true]) : $cases;
    }
}
