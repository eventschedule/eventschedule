<?php

namespace Tests\Feature;

use App\Services\AppUpdateService;
use App\Services\Updates\FetchedRelease;
use App\Services\Updates\PublishedRelease;
use App\Services\Updates\ReleaseDownload;
use App\Services\Updates\ReleaseInstaller;
use App\Services\Updates\UpdateStopped;
use Codedge\Updater\UpdaterManager;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\UpdatesAScratchInstall;
use Tests\TestCase;

/**
 * A whole selfhost update, run for real on a small install in a folder of its own: GitHub is asked
 * (faked), the release is downloaded and unpacked, its files replace the install's, its migrations
 * run. AdminAppUpdateTest holds the parts one at a time with a stand-in for the download and the
 * copy; this is the one that updates.
 */
class AppUpdateEndToEndTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesAScratchInstall;

    private const MIGRATION = 'database/migrations/2026_12_06_999999_app_update_scratch.php';

    public function test_an_update_replaces_the_files_runs_the_migrations_and_says_so(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');

        $result = $this->runUpdate();

        $this->assertSame('updated', $result['status'], $result['detail'] ?? '');
        $this->assertSame(__('messages.app_updated_to', ['version' => 'v1.0.101']), $result['message']);

        // The release's files are in: changed, added, at the top, in a folder under storage.
        $this->assertSame('artisan of v1.0.101', file_get_contents($base.'/artisan'));
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
        $this->assertSame('<?php // new in v1.0.101', file_get_contents($base.'/app/Added/New.php'));
        $this->assertSame('{"of":"v1.0.101"}', file_get_contents($base.'/storage/fonts.json'));
        $this->assertSame($this->versionFile('v1.0.101'), file_get_contents($base.'/config/self-update.php'));

        // What is the install's own stays: its settings, its uploads, a file the release dropped.
        $this->assertSame("APP_KEY=base64:secret\n", file_get_contents($base.'/.env'));
        $this->assertSame('an upload', file_get_contents($base.'/storage/app/public/flyer.txt'));
        $this->assertFileExists($base.'/app/Gone.php');

        // The migration the release brought ran, and the update is marked finished.
        $this->assertDatabaseHas('settings', ['key' => 'app_update_scratch']);
        $this->assertSame(AppUpdateService::marker('v1.0.101'), Cache::get(AppUpdateService::FINISHED_KEY));
        $this->assertSame(1, app(AppUpdateService::class)->cleared);
        $this->assertSame('v1.0.101', app(AppUpdateService::class)->justInstalled());

        // Nothing is left behind, and the next update may start.
        $this->assertSame([], glob($this->downloads.'/*'));
        $this->assertNull(app(AppUpdateService::class)->updateRunningSince());
        $this->assertTrue(Cache::lock(AppUpdateService::RUNNING_KEY, 1)->get());
    }

    public function test_an_install_on_the_latest_version_downloads_nothing(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.100');
        $before = $this->installedFiles();

        $this->assertSame('up_to_date', $this->runUpdate()['status']);
        $this->assertNotContains('download', $this->asked);
        $this->assertSame($before, $this->installedFiles());
    }

    public function test_a_release_that_needs_a_newer_php_changes_nothing(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', ['vendor/composer/platform_check.php' => "<?php\nif (!(PHP_VERSION_ID >= 990000)) {}\n"]);
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('needs PHP 99.0.0', $result['detail']);
        $this->assertSame($before, $this->installedFiles());
        $this->assertSame([], glob($this->downloads.'/*'), 'the release is not left to be reused');
    }

    public function test_an_install_that_cannot_be_written_downloads_nothing(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        chmod($base.'/app/Changed.php', 0444);
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame($base.'/app/Changed.php', $result['blocked']['path']);
        $this->assertNotContains('download', $this->asked);
        $this->assertSame($before, $this->installedFiles());
    }

    /** Migrations that fail in the copying process are finished by the next one (finishUpdate()). */
    public function test_an_update_whose_migrations_fail_is_finished_by_the_next_process(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101', [self::MIGRATION => "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        throw new RuntimeException('first time');\n    }\n};\n"]);
        $this->app->make(ExceptionHandler::class)->reportable(fn (\Throwable $e) => false);

        $errorLog = ini_set('error_log', '/dev/null');
        try {
            $result = $this->runUpdate();
        } finally {
            ini_set('error_log', (string) $errorLog);
        }

        $this->assertSame('updated', $result['status']);
        $this->assertTrue($result['unfinished']);
        $this->assertNull(Cache::get(AppUpdateService::FINISHED_KEY));

        // The next process reads the new version, and what stopped the migration is gone.
        config(['self-update.version_installed' => 'v1.0.101']);
        unlink($base.'/'.self::MIGRATION);
        file_put_contents($base.'/database/migrations/2026_12_06_999999_app_update_scratch_two.php', $this->migration('app_update_second'));
        AppUpdateService::finishUpdate();

        $this->assertDatabaseHas('settings', ['key' => 'app_update_second']);
        $this->assertSame(AppUpdateService::marker('v1.0.101'), Cache::get(AppUpdateService::FINISHED_KEY));
    }

    /**
     * What was downloaded is checked before a file of the install is touched: a download cut short,
     * another file than the one GitHub describes, a page a proxy answered with, a zip that is not
     * the app or is another version of it. Each used to be unpacked and copied in as it came.
     */
    #[DataProvider('downloadsThatAreNotTheRelease')]
    public function test_a_download_that_is_not_the_release_changes_nothing(array $files, array $asset, ?\Closure $download): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', $files, $asset, $download ? $download($this) : null);
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame('error', $result['status']);
        $this->assertSame(__('messages.app_update_download_damaged'), $result['message']);
        $this->assertSame($before, $this->installedFiles());
        $this->assertDatabaseMissing('settings', ['key' => 'app_update_scratch']);
        $this->assertSame([], glob($this->downloads.'/*'), 'the download is thrown away');
        $this->assertNull(app(AppUpdateService::class)->updateRunningSince());
    }

    public static function downloadsThatAreNotTheRelease(): array
    {
        $untold = ['size' => 0, 'digest' => null];

        return [
            'cut short' => [[], [], fn (self $test) => substr($test->zip($test->releaseFiles('v1.0.101')), 0, 400)],
            'another zip of the app' => [[], [], fn (self $test) => $test->zip($test->releaseFiles('v1.0.101', ['app/Planted.php' => '<?php']))],
            'the right size and other bytes' => [[], ['digest' => 'sha256:'.str_repeat('0', 64)], null],
            'a web page' => [[], $untold, fn () => '<!DOCTYPE html><title>Sign in to the network</title>'],
            'a zip that is not the app' => [['vendor/autoload.php' => null], $untold, null],
            'another version' => [['config/self-update.php' => "<?php return ['version_installed' => env('SELF_UPDATER_VERSION_INSTALLED', 'v1.0.99')];"], $untold, null],
        ];
    }

    public function test_a_download_that_fails_changes_nothing_and_says_so(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', status: 503);
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_download_failed'), $result['message']);
        $this->assertStringContainsString('503', $result['detail']);
        $this->assertSame($before, $this->installedFiles());
        $this->assertSame([], glob($this->downloads.'/*'));
    }

    /** GitHub gives no SHA-256 for an older release's zip, and a fork's server may give no size. */
    public function test_a_release_github_says_nothing_more_about_is_still_installed(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101', asset: ['size' => 0, 'digest' => null]);

        $this->assertSame('updated', $this->runUpdate()['status']);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
    }

    /**
     * An update that was killed left its folder in the download folder, half unpacked, and the next
     * one took it for the release without downloading anything.
     */
    public function test_what_an_earlier_update_left_behind_is_never_taken_for_the_release(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        File::ensureDirectoryExists($this->downloads.'/eventschedule/app');
        file_put_contents($this->downloads.'/eventschedule/app/Changed.php', '<?php // half of an older one');

        $this->assertSame('updated', $this->runUpdate()['status']);

        $this->assertContains('download', $this->asked);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
    }

    /** And its own folder, left by one that was killed, goes with the next; one still going is left. */
    public function test_a_folder_a_killed_update_left_is_removed_by_the_next(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        foreach (['old' => time() - 10000, 'now' => time() - 60] as $name => $at) {
            mkdir($this->downloads.'/eventschedule-update-'.$name);
            touch($this->downloads.'/eventschedule-update-'.$name, $at);
        }

        $this->runUpdate();

        $this->assertSame([$this->downloads.'/eventschedule-update-now'], glob($this->downloads.'/*'));
    }

    /** The zip GitHub makes of a tag holds one folder with everything in it; a release may too. */
    public function test_a_zip_that_wraps_the_app_in_a_folder_is_installed_from_that_folder(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101', asset: ['size' => 0, 'digest' => null], download: $this->zip(
            collect($this->releaseFiles('v1.0.101'))->mapWithKeys(fn ($contents, $path) => ['eventschedule-1.0.101/'.$path => $contents])->all()
        ));

        $this->assertSame('updated', $this->runUpdate()['status']);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
    }

    /** An install reads the next release with the code it has: this app's own file must stay readable. */
    public function test_the_version_this_app_ships_as_can_be_read_by_an_updater(): void
    {
        $this->assertSame(config('self-update.version_installed'), ReleaseDownload::versionIn((string) file_get_contents(base_path('config/self-update.php'))));
    }

    /**
     * Every file an update replaces is kept, laid out as the install is, so putting it back is one
     * copy; only the last update's, so an install does not fill its disk a version at a time.
     */
    public function test_the_version_that_was_replaced_is_kept(): void
    {
        $base = $this->scratchInstall(['storage/app/update-backup/v1.0.99/artisan' => 'the one before', 'storage/app/update-backup/v1.0.99.json' => '{}']);
        $this->publishRelease('v1.0.101');
        touch($base.'/app/Kept.php', $kept = time() - 5000);

        $this->assertSame('updated', $this->runUpdate()['status']);

        $backup = $base.'/storage/app/update-backup';
        $this->assertSame([$backup.'/v1.0.100', $backup.'/v1.0.100.json'], glob($backup.'/*'));
        $this->assertSame('artisan of v1.0.100', file_get_contents($backup.'/v1.0.100/artisan'));
        $this->assertSame('<?php // v1.0.100', file_get_contents($backup.'/v1.0.100/app/Changed.php'));
        $this->assertSame($this->versionFile('v1.0.100'), file_get_contents($backup.'/v1.0.100/config/self-update.php'));
        $this->assertFileDoesNotExist($backup.'/v1.0.100/.env', 'the install\'s own files are not the update\'s to keep');

        $record = json_decode((string) file_get_contents($backup.'/v1.0.100.json'), true);
        $this->assertSame(['v1.0.100', 'v1.0.101', true], [$record['from'], $record['to'], $record['done']]);
        $this->assertContains('app/Added/New.php', $record['added']);
        $this->assertContains('app/Changed.php', $record['replaced']);

        // A file that is the same in both versions is neither written nor kept.
        clearstatcache();
        $this->assertSame($kept, filemtime($base.'/app/Kept.php'));
        $this->assertNotContains('app/Kept.php', [...$record['replaced'], ...$record['added']]);
    }

    /** A copy that fails part way leaves the version that was there, whole: changed files are put back, new ones removed. */
    public function test_a_copy_that_fails_part_way_puts_the_old_version_back(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $before = $this->installedFiles();
        $this->breakTheCopyAt('routes/web.php');

        $result = $this->runUpdate();

        $this->assertSame('error', $result['status']);
        $this->assertSame(__('messages.app_update_rolled_back'), $result['message']);
        $this->assertStringContainsString('routes/web.php', $result['detail']);
        $this->assertSame($before, $this->installedFiles());
        $this->assertDirectoryDoesNotExist($base.'/app/Added');

        // No migration of a version that is not there, nothing said to be installed, and the next
        // update may start.
        $this->assertDatabaseMissing('settings', ['key' => 'app_update_scratch']);
        $this->assertNull(app(AppUpdateService::class)->justInstalled());
        $this->assertNull(app(AppUpdateService::class)->updateRunningSince());

        $this->scratchService();
        $this->assertSame('updated', $this->runUpdate()['status']);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/routes/web.php'));
    }

    /** When even that fails, it says so, and where the files are. */
    public function test_an_old_version_that_cannot_be_put_back_says_where_its_files_are(): void
    {
        $base = $this->scratchInstall();
        $release = $this->unpackedRelease('v1.0.101');
        $installer = $this->installer($release);
        $installer->backUp('v1.0.100', 'v1.0.101');
        unlink($base.'/storage/app/update-backup/v1.0.100/app/Changed.php');
        unlink($release.'/routes/web.php');

        try {
            $installer->copyIn();
            $this->fail('the copy went through');
        } catch (UpdateStopped $stopped) {
            $this->assertSame('messages.app_update_roll_back_failed', $stopped->key);
            $this->assertSame(['folder' => 'storage/app/update-backup/v1.0.100'], $stopped->with);
            $this->assertStringContainsString('app/Changed.php', $stopped->getMessage());
        }

        $this->assertSame('artisan of v1.0.100', file_get_contents($base.'/artisan'), 'everything else is back');
        $this->assertSame($this->versionFile('v1.0.100'), file_get_contents($base.'/config/self-update.php'));
    }

    /** A copy of the old version that cannot be made stops the update before it replaces anything. */
    public function test_nothing_is_replaced_that_could_not_be_kept_first(): void
    {
        $this->scratchInstall(['storage/app/update-backup' => 'a file where the folder would be']);
        $this->publishRelease('v1.0.101');
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_backup_failed'), $result['message']);
        $this->assertSame($before, $this->installedFiles());
    }

    /**
     * An update killed half way (a server restarted) leaves some files of each version. The files
     * it had kept are the only copy of what was there: running it again completes it without
     * taking the half it had copied in for the old version, and if that fails too, what was there
     * before the first one is put back.
     */
    #[DataProvider('secondTries')]
    public function test_an_update_that_was_killed_half_way_is_completed_by_the_next(bool $failsToo): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $before = $this->installedFiles();

        // As far as a killed one gets: everything kept, and a changed file and a new one in.
        $release = $this->unpackedRelease('v1.0.101');
        $this->installer($release)->backUp('v1.0.100', 'v1.0.101');
        File::ensureDirectoryExists($base.'/app/Added');
        copy($release.'/app/Added/New.php', $base.'/app/Added/New.php');
        copy($release.'/app/Changed.php', $base.'/app/Changed.php');

        if ($failsToo) {
            $this->breakTheCopyAt('routes/web.php');
            $this->assertSame(__('messages.app_update_rolled_back'), $this->runUpdate()['message']);
            $this->assertSame($before, $this->installedFiles());

            return;
        }

        $this->assertSame('updated', $this->runUpdate()['status']);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/routes/web.php'));
        $this->assertSame('<?php // v1.0.100', file_get_contents($base.'/storage/app/update-backup/v1.0.100/app/Changed.php'));
        $record = json_decode((string) file_get_contents($base.'/storage/app/update-backup/v1.0.100.json'), true);
        $this->assertContains('app/Added/New.php', $record['added']);
        $this->assertTrue($record['done']);
    }

    public static function secondTries(): array
    {
        return ['and goes through' => [false], 'and fails too' => [true]];
    }

    /**
     * What the copy writes and in which order: the packages, their autoloader, the app, and the
     * version last, so an update stopped anywhere still says the old one. Never the install's own
     * settings, uploads or caches, nor a tool's folder a release happens to carry.
     */
    public function test_the_copy_writes_the_apps_files_in_order_and_nothing_else(): void
    {
        $this->scratchInstall();
        $release = $this->unpackedRelease('v1.0.101', [
            '.env' => 'APP_KEY=of-the-release',
            '.claude/settings.json' => '{}',
            'bootstrap/cache/packages.php' => '<?php',
            'storage/app/public/flyer.txt' => 'of the release',
            'storage/framework/views/x.php' => '<?php',
            'node_modules/x/index.js' => '',
            'vendor/composer/autoload_classmap.php' => '<?php // v1.0.101',
            'vendor/zz/package/.github/x.yml' => 'a package\'s own',
        ]);

        $this->assertSame([
            'vendor/zz/package/.github/x.yml',
            'vendor/autoload.php',
            'vendor/composer/autoload_classmap.php',
            'app/Added/New.php',
            'app/Changed.php',
            'artisan',
            self::MIGRATION,
            'public/index.php',
            'routes/web.php',
            'storage/fonts.json',
            'config/self-update.php',
        ], array_column($this->installer($release)->plan(), 'path'));
    }

    /** A file it has to write and may not, found after the download, still replaces nothing. */
    public function test_a_file_that_cannot_be_written_is_found_before_the_first_is_replaced(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->scratchService(new class extends AppUpdateService
        {
            public function filesBlocked(bool $thorough = true): ?array
            {
                return null;
            }
        });
        chmod($base.'/routes/web.php', 0444);
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame($base.'/routes/web.php', $result['blocked']['path']);
        $this->assertSame($before, $this->installedFiles());
        $this->assertDirectoryDoesNotExist($base.'/storage/app/update-backup');
    }

    /**
     * Composer installs codedge/laravel-selfupdater from its git source (codeberg.org offers no
     * archive), and git writes its pack files read-only. Release zips up to v1.0.151 shipped three
     * of them, so an install whose files all belong to the PHP user was told it could not write
     * the app. Found by the v1.0.152 rehearsal, a real v1.0.151 install updated from its own page.
     */
    public function test_a_read_only_file_in_a_vendor_package_git_folder_does_not_stop_the_update(): void
    {
        $base = $this->scratchInstall(['vendor/codedge/laravel-selfupdater/.git/objects/pack/pack-test.pack' => 'PACK']);
        chmod($base.'/vendor/codedge/laravel-selfupdater/.git/objects/pack/pack-test.pack', 0444);
        $this->publishRelease('v1.0.101');

        $this->assertSame('updated', $this->runUpdate()['status']);
    }

    /** The install's cached config and package list are the old version's: gone with the copy itself. */
    public function test_the_caches_of_the_old_version_go_with_its_files(): void
    {
        $base = $this->scratchInstall(['bootstrap/cache/packages.php' => '<?php return [];', 'bootstrap/cache/.gitignore' => '*']);
        $this->publishRelease('v1.0.101');

        $this->runUpdate();

        $this->assertSame([], glob($base.'/bootstrap/cache/*'));
        $this->assertFileExists($base.'/bootstrap/cache/.gitignore');
    }

    /** What an update keeps in storage may be another user's (the scheduler's): it stops no later one. */
    public function test_what_an_update_kept_does_not_stand_in_the_way_of_the_next(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $base = $this->scratchInstall(['storage/app/update-backup/v1.0.99/app/Old.php' => '<?php']);
        chmod($base.'/storage/app/update-backup/v1.0.99/app/Old.php', 0444);

        $this->assertNull(app(AppUpdateService::class)->filesBlocked());
    }

    /** The service, with the copy stopped by one file of the release it cannot read. */
    private function breakTheCopyAt(string $path): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may read anything');
        }

        $service = new class extends AppUpdateService
        {
            public string $break = '';

            protected function clearStaleCaches(): void {}

            protected function fetchRelease(UpdaterManager $updater, PublishedRelease $published): FetchedRelease
            {
                $fetched = parent::fetchRelease($updater, $published);
                chmod($fetched->folder.'/'.$this->break, 0000);

                return $fetched;
            }
        };
        $service->break = $path;
        $this->scratchService($service);
    }

    /** A release already unpacked beside the install, for the installer on its own. */
    private function unpackedRelease(string $version, array $files = []): string
    {
        $folder = dirname($this->install).'/release';
        File::deleteDirectory($folder);
        $this->writeFiles($folder, $this->releaseFiles($version, $files));

        return $folder;
    }

    private function installer(string $release): ReleaseInstaller
    {
        return new ReleaseInstaller($this->install, $release, config('self-update.exclude_folders'), $this->install.'/storage/app/update-backup');
    }
}
