<?php

namespace Tests\Feature;

use App\Services\AppUpdateService;
use App\Services\Updates\ReleaseInstaller;
use App\Services\Updates\UpdateProgress;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\UpdatesAScratchInstall;
use Tests\TestCase;

/**
 * An update killed in the middle of its copy (a server restarted, a `kill -9`) leaves its lock in
 * the cache for an hour, half the new files in, and, when what is in does not fit together, every
 * page a 500, App Update too. Nothing mends that by itself, and app:update used to answer "Another
 * update is already running" for that hour. It takes such an update over now: its own record says it
 * never ended, and nothing has been heard of it for long enough that it is not copying any more.
 * Running it again completes it from what it kept (ReleaseInstaller::backUp()).
 */
class AppUpdateTakeOverTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use UpdatesAScratchInstall;

    /** As far as a killed one gets: its lock held by a process that is gone, everything kept, half copied in. */
    private function killedMidCopy(int $quietFor): string
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');

        $release = dirname($this->install).'/release';
        $this->writeFiles($release, $this->releaseFiles('v1.0.101'));
        (new ReleaseInstaller($this->install, $release, config('self-update.exclude_folders'), $this->install.'/storage/app/update-backup'))->backUp('v1.0.100', 'v1.0.101');
        File::ensureDirectoryExists($base.'/app/Added');
        copy($release.'/app/Added/New.php', $base.'/app/Added/New.php');
        copy($release.'/app/Changed.php', $base.'/app/Changed.php');
        File::deleteDirectory($release);

        $this->assertTrue(Cache::lock(AppUpdateService::RUNNING_KEY, AppUpdateService::UPDATE_LOCK_SECONDS)->get());
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, time() - $quietFor - 30, AppUpdateService::UPDATE_LOCK_SECONDS);
        Cache::put(UpdateProgress::KEY, ['step' => 'copying', 'at' => time() - $quietFor, 'started_at' => time() - $quietFor - 30, 'from' => 'v1.0.100', 'to' => 'v1.0.101'], UpdateProgress::KEEP_SECONDS);

        return $base;
    }

    public function test_the_command_takes_over_an_update_killed_mid_copy_and_completes_it(): void
    {
        $base = $this->killedMidCopy(AppUpdateService::TAKE_OVER_AFTER_SECONDS + 60);

        $this->artisan('app:update')
            ->expectsOutputToContain(__('messages.app_update_taken_over', ['version' => 'v1.0.101']))
            ->expectsOutputToContain(__('messages.app_updated_to', ['version' => 'v1.0.101']))
            ->assertSuccessful();

        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/routes/web.php'));
        $this->assertSame($this->versionFile('v1.0.101'), file_get_contents($base.'/config/self-update.php'));
        // What it kept is still the version before it, never the half it had copied in.
        $this->assertSame('<?php // v1.0.100', file_get_contents($base.'/storage/app/update-backup/v1.0.100/app/Changed.php'));
        $this->assertTrue(Cache::lock(AppUpdateService::RUNNING_KEY, 1)->get(), 'and the next update may start');
    }

    /** Heard from a moment ago, it may still be copying: it is left alone, and nothing changes. */
    public function test_an_update_heard_from_lately_is_not_taken_over(): void
    {
        $this->killedMidCopy(60);
        $before = $this->installedFiles();

        // It says when running it again would take the update over: "wait for it to finish" alone
        // left somebody looking at a site that was down with nothing to do for an hour.
        // (One expectation: two that match the same line are met by it only once.)
        $this->artisan('app:update')
            ->expectsOutputToContain('Another update is already running. Nothing was changed; wait for it to finish. If it has stopped part way through installing its files (every page an error, and its process gone), run php artisan app:update again in 9 minutes')
            ->assertFailed();

        $this->assertSame($before, $this->installedFiles());
        $this->assertNotContains('download', $this->asked);
    }

    /**
     * Keeping a copy of every file the update will replace said nothing until it was done, so a
     * backup on a slow disk that went on for ten minutes was taken for killed, and the command that
     * took it over deleted the folder it was still writing. It is heard from as it goes, still
     * naming the versions takeOverKilled() compares.
     */
    public function test_a_backup_is_heard_from_as_it_goes(): void
    {
        $many = [];
        for ($i = 0; $i < 250; $i++) {
            $many['app/Many/File'.$i.'.php'] = '<?php // v1.0.100';
        }
        $this->scratchInstall($many);
        $this->publishRelease('v1.0.101', array_map(fn () => '<?php // v1.0.101', $many));

        $heard = [];
        Event::listen(KeyWritten::class, function (KeyWritten $written) use (&$heard) {
            if ($written->key === UpdateProgress::KEY && ($written->value['step'] ?? null) === 'backing_up') {
                $heard[] = $written->value;
            }
        });

        $this->assertSame('updated', $this->runUpdate()['status']);

        $this->assertGreaterThanOrEqual(3, count($heard), 'told it began, and twice more on the way');
        foreach ($heard as $progress) {
            $this->assertSame(['v1.0.100', 'v1.0.101'], [$progress['from'] ?? null, $progress['to'] ?? null]);
        }
    }

    /** An update still downloading has copied nothing: it is not one to take over, however quiet. */
    public function test_an_update_that_never_reached_the_copy_is_not_taken_over(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        Cache::lock(AppUpdateService::RUNNING_KEY, AppUpdateService::UPDATE_LOCK_SECONDS)->get();
        Cache::put(UpdateProgress::KEY, ['step' => 'downloading', 'at' => time() - 3000, 'from' => 'v1.0.100', 'to' => 'v1.0.101'], UpdateProgress::KEEP_SECONDS);

        // Nothing to take over, so nothing is promised.
        $this->artisan('app:update')
            ->expectsOutputToContain('Another update is already running')
            ->doesntExpectOutputToContain('again in')
            ->assertFailed();
        $this->assertSame('<?php // v1.0.100', file_get_contents($base.'/routes/web.php'));
    }
}
