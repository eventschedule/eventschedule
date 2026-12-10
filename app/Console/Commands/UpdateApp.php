<?php

namespace App\Console\Commands;

use App\Services\AppUpdateService;
use App\Services\Updates\UpdatePreflight;
use Codedge\Updater\UpdaterManager;
use Illuminate\Console\Command;

class UpdateApp extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update';

    /**
     * The command description.
     *
     * @var string
     */
    protected $description = 'Download and install the latest Event Schedule release, then run migrations';

    /** What each step (App\Services\Updates\UpdateProgress) is called here. */
    private const STEPS = [
        'downloading' => 'Downloading :version',
        'verifying' => 'Checking the download',
        'backing_up' => 'Keeping a copy of the files it replaces (storage/app/update-backup)',
        'copying' => 'Installing the new files',
        'migrating' => 'Running migrations',
    ];

    /**
     * Execute the console command.
     *
     * Gated on is_nexus, not hosted, to match AppUpdateController::run(). A self-hosted SaaS runs
     * with IS_HOSTED=true and still updates itself; refusing there left the one install type
     * whose web UI is admin-only with no command line fallback either.
     */
    public function handle(UpdaterManager $updater, AppUpdateService $appUpdate): int
    {
        if (config('app.is_nexus')) {
            $this->error('Not authorized');

            return self::FAILURE;
        }

        $this->info('Updating app, this can take a few minutes...');

        // One killed part way through its copy holds its lock for an hour, and may have left every
        // page a 500: this command is what is run to mend it.
        if (($killed = $appUpdate->takeOverKilled()) !== null) {
            $this->warn(__('messages.app_update_taken_over', ['version' => $killed]));
        }

        $told = 0;
        $result = $appUpdate->performUpdate($updater, forConsole: true, onStep: function (string $step, array $with) use (&$told) {
            // Every tenth of it: a silent terminal is one somebody stops.
            if ($step === 'downloaded' && $with['total'] > 0 && ($tenth = intdiv($with['done'] * 10, $with['total'])) > $told) {
                $told = $tenth;
                $this->line('  '.($tenth * 10).'% of '.UpdatePreflight::megabytes($with['total']));
            }

            if (isset(self::STEPS[$step])) {
                $this->line(str_replace(':version', (string) ($with['to'] ?? ''), self::STEPS[$step]));
            }
        });

        if ($result['status'] === 'up_to_date') {
            $this->info('No updates available');
            $this->sayHowToHandBack($appUpdate);

            return self::SUCCESS;
        }

        if ($result['status'] === 'error') {
            $this->error('Update failed: '.($result['detail'] ?? $result['message']));
            $this->sayHowToHandBack($appUpdate);

            return self::FAILURE;
        }

        $this->info($result['message']);
        $this->sayKept($result['kept'] ?? [], $result['to'] ?? '');
        $this->sayHowToHandBack($appUpdate);

        // An update installed but not finished says what failed and what to run.
        if (! empty($result['detail'])) {
            $this->warn($result['detail']);
        }

        return self::SUCCESS;
    }

    /**
     * The owner's edited files the update did not replace (App\Services\Updates\OwnersFiles): a
     * warning where this version changed one, since their copy lacks that change.
     *
     * @param  list<array{path: string, changed: bool, copy: string}>  $kept
     */
    private function sayKept(array $kept, string $version): void
    {
        foreach ($kept as $file) {
            $file['changed']
                ? $this->warn(__('messages.app_update_kept_changed', ['file' => $file['path'], 'version' => $version, 'copy' => $file['copy']]))
                : $this->line(__('messages.app_update_kept', ['file' => $file['path'], 'copy' => $file['copy']]));
        }
    }

    /** Run as root, what it made under storage (caches, logs, compiled pages) is root's until this. */
    private function sayHowToHandBack(AppUpdateService $appUpdate): void
    {
        if ($this->runsAsRoot()) {
            $this->warn('Run as root: give the web server its folders back with');
            $this->line('  cd '.base_path().' && chown -R '.$appUpdate->ownerOf(storage_path()).' storage bootstrap public');
        }
    }

    protected function runsAsRoot(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }
}
