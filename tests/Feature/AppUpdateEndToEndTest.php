<?php

namespace Tests\Feature;

use App\Console\Commands\UpdateApp;
use App\Models\User;
use App\Services\AppUpdateService;
use App\Services\Updates\BackgroundUpdate;
use App\Services\Updates\FetchedRelease;
use App\Services\Updates\PublishedRelease;
use App\Services\Updates\ReleaseDownload;
use App\Services\Updates\ReleaseInstaller;
use App\Services\Updates\UpdatePreflight;
use App\Services\Updates\UpdateProgress;
use App\Services\Updates\UpdateStopped;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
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
    use CreatesScheduleData;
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
            'another length than GitHub says, and no checksum' => [[], ['size' => 123, 'digest' => null], null],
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

    /** Rolling back on a full disk: what was added goes first, then the unpacked release, to make room. */
    public function test_a_full_disk_is_given_room_to_put_the_old_version_back(): void
    {
        $base = $this->scratchInstall();
        $before = $this->installedFiles();
        $release = $this->unpackedRelease('v1.0.101');
        $installer = $this->installer($release);
        $installer->backUp('v1.0.100', 'v1.0.101');
        $kept = $base.'/storage/app/update-backup/v1.0.100/app/Changed.php';
        rename($kept, $kept.'.away');
        unlink($release.'/routes/web.php');

        try {
            $installer->copyIn(function () use ($base, $kept) {
                $this->assertFileDoesNotExist($base.'/app/Added/New.php');
                rename($kept.'.away', $kept);
            });
            $this->fail('the copy went through');
        } catch (UpdateStopped $stopped) {
            $this->assertSame('messages.app_update_rolled_back', $stopped->key);
        }

        $this->assertSame($before, $this->installedFiles());
    }

    /** Half a copy of the old version is of no use, and may be what fills the disk. */
    public function test_a_copy_that_cannot_be_kept_whole_is_not_kept(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may read anything');
        }

        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        chmod($base.'/routes/web.php', 0200);

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_backup_failed'), $result['message']);
        $this->assertDirectoryDoesNotExist($base.'/storage/app/update-backup/v1.0.100');
        $this->assertSame('artisan of v1.0.100', file_get_contents($base.'/artisan'));
    }

    /** Run again by a server that still reads the old version, it changes nothing and keeps what it kept. */
    public function test_an_update_that_is_already_in_keeps_the_version_before_it(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->runUpdate();
        $this->assertSame('v1.0.100', config('self-update.version_installed'));

        $this->assertSame('updated', $this->runUpdate()['status']);

        $this->assertSame('artisan of v1.0.100', file_get_contents($base.'/storage/app/update-backup/v1.0.100/artisan'));
    }

    /** What no update writes over (a session, a log, a compiled page) may be another user's. */
    public function test_files_no_update_writes_do_not_have_to_be_writable(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $base = $this->scratchInstall(['storage/framework/views/page.php' => '<?php', 'storage/logs/laravel.log' => '', 'storage/app/public/mine.txt' => '']);
        foreach (['storage/framework/views/page.php', 'storage/logs/laravel.log', 'storage/app/public/mine.txt'] as $file) {
            chmod($base.'/'.$file, 0444);
        }
        $this->publishRelease('v1.0.101');

        $this->assertSame('updated', $this->runUpdate()['status']);
    }

    /** A fatal error skips every finally: the locks are let go all the same, or nothing could finish it. */
    public function test_an_update_php_itself_stopped_lets_go_of_its_locks(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $service = new class extends AppUpdateService
        {
            public array $free = [];

            protected function clearStaleCaches(): void
            {
                $lock = fn (string $key) => Cache::lock($key, 1)->get();
                $this->free['before'] = [$lock(self::RUNNING_KEY), $lock(self::LOCK_KEY), $this->updateRunningSince() === null];
                $this->diedUnderWay();
                $this->free['after'] = [$lock(self::RUNNING_KEY), $lock(self::LOCK_KEY), $this->updateRunningSince() === null];
            }
        };
        $this->scratchService($service);

        $this->runUpdate();

        $this->assertSame(['before' => [false, false, false], 'after' => [true, true, true]], $service->free);
    }

    /**
     * From the first file replaced until the migrations, the process runs on what it has already
     * loaded: a class loaded in between would be the new version's, met by the old version's code.
     * Best run alone: classes another test loaded hide themselves.
     */
    public function test_no_class_is_loaded_while_the_files_are_replaced(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $copying = false;
        $loaded = [];
        $spy = function (string $class) use (&$copying, &$loaded) {
            // Loaded by copyIn() itself, before the first file.
            if ($copying && $class !== UpdateStopped::class) {
                $loaded[] = $class;
            }
        };
        spl_autoload_register($spy, prepend: true);

        try {
            $this->runUpdate(onStep: function (string $step) use (&$copying) {
                $copying = $step === 'copying';
            });
        } finally {
            spl_autoload_unregister($spy);
        }

        $this->assertSame([], $loaded);
        $this->assertSame('<?php // v1.0.101', file_get_contents($this->install.'/app/Changed.php'));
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
    public function test_what_an_update_adds_can_be_read_by_whoever_reads_the_folder_it_is_in(): void
    {
        $base = $this->scratchInstall(['app/Closed/Old.php' => '<?php']);
        chmod($base.'/app', 0755);
        chmod($base.'/app/Closed', 0710);
        chmod($base.'/app/Changed.php', 0664);
        chmod($base.'/storage', 0777);
        $installer = $this->installer($this->unpackedRelease('v1.0.101', ['app/Closed/New.php' => '<?php', 'storage/new/more.json' => '{}']));

        // A cron job whose user keeps what it makes to itself.
        $umask = umask(0077);
        try {
            $installer->backUp('v1.0.100', 'v1.0.101');
            $installer->copyIn();
        } finally {
            umask($umask);
        }

        clearstatcache();
        $mode = fn (string $path) => substr(sprintf('%o', fileperms($base.'/'.$path)), -3);
        $this->assertSame([
            'app/Added' => '755',
            'app/Added/New.php' => '644',
            'app/Closed/New.php' => '600',
            'app/Changed.php' => '664',
            'storage/new' => '700',
            'storage/new/more.json' => '600',
        ], collect(['app/Added', 'app/Added/New.php', 'app/Closed/New.php', 'app/Changed.php', 'storage/new', 'storage/new/more.json'])->mapWithKeys(fn ($path) => [$path => $mode($path)])->all());
    }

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

    /**
     * A release whose PHP floor rose is named for it (eventschedule-php8.3.zip), so a server too old
     * for it is told before it downloads 300 MB it cannot use.
     */
    public function test_a_release_named_for_a_newer_php_is_not_downloaded(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', asset: ['name' => 'eventschedule-php99.1.zip']);

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_needs_newer_php', ['version' => 'v1.0.101', 'required' => '99.1.0', 'current' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION]), $result['message']);
        $this->assertNotContains('download', $this->asked);
    }

    /** One named for a PHP the server has goes through. */
    public function test_a_release_named_for_the_php_the_server_has_is_installed(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', asset: ['name' => 'eventschedule-php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.zip']);

        $this->assertSame('updated', $this->runUpdate()['status']);
    }

    public function test_a_disk_without_room_is_found_before_the_download(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', asset: ['size' => 300000000]);
        $this->preflight(fn () => 250000000);
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_no_room', ['needed' => '900 MB', 'free' => '250 MB']), $result['message']);
        $this->assertNotContains('download', $this->asked);
        $this->assertSame($before, $this->installedFiles());
    }

    /** A small /tmp is not in the way when the disk the app is on has room. */
    public function test_a_release_is_downloaded_where_there_is_room_for_it(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->preflight(fn (string $folder) => $folder === $this->downloads ? 10 : PHP_INT_MAX);

        $this->assertSame('updated', $this->runUpdate()['status']);
        $this->assertDirectoryExists($base.'/storage/app/update-download');
        $this->assertSame([], glob($base.'/storage/app/update-download/*'));
    }

    /** And once it is unpacked, what the copy needs is known to the byte. */
    public function test_a_disk_that_fills_up_meanwhile_stops_it_before_the_copy(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->preflight(fn (string $folder) => $folder === $base && in_array('download', $this->asked, true) ? 10 : PHP_INT_MAX);
        $before = $this->installedFiles();

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_no_room', ['needed' => '1 MB', 'free' => '1 MB']), $result['message']);
        $this->assertSame($before, $this->installedFiles());
        $this->assertSame([], glob($this->downloads.'/*'));
    }

    /**
     * A git checkout is deployed and built by hand: a release zip copied over it leaves git with a
     * thousand changed files and the next `git pull` refused. It is told how it is updated; an
     * install whose .git is its owner's own says so, and updates as any other.
     */
    public function test_a_git_checkout_is_told_to_update_with_git(): void
    {
        $base = $this->scratchInstall(['.git/HEAD' => 'ref: refs/heads/main']);
        $this->publishRelease('v1.0.101');
        config(['self-update.finish_updates' => null]);

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_git'), $result['message']);
        $this->assertStringContainsString('git pull && composer install', $result['detail']);
        $this->assertStringContainsString('SELF_UPDATER_FINISH_UPDATES=true', $result['detail']);
        $this->assertNotContains('download', $this->asked);

        config(['self-update.finish_updates' => 'true']);
        $this->assertSame('updated', $this->runUpdate()['status']);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
    }

    /**
     * In Docker the app's files are the image's: updated inside the container they are gone with it,
     * and the scheduler runs in a container of its own with a copy of its own. An app whose folder
     * is mounted into its container has files that stay, and updates as any other.
     */
    public function test_a_docker_image_is_told_to_be_built_again(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        config(['self-update.finish_updates' => null]);
        $this->preflight(null, container: true, mounts: "overlay / overlay rw 0 0\n/dev/sda1 ".$this->install."/storage ext4 rw 0 0\n");

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_docker'), $result['message']);
        $this->assertStringContainsString('docker compose build --no-cache', $result['detail']);
        // A new image makes a new key: the one the install runs on is kept before anything is built.
        $this->assertMatchesRegularExpression('/APP_KEY=.* >> \\.env\\) && git pull && docker compose build/', $result['detail']);
        $this->assertNotContains('download', $this->asked);

        $this->preflight(null, container: true, mounts: "overlay / overlay rw 0 0\n/dev/sda1 ".dirname($this->install)." ext4 rw 0 0\n");
        $this->assertSame('updated', $this->runUpdate()['status']);
    }

    /** Nothing is built on the machine of somebody who runs the published image, so there is nothing to build again. */
    public function test_the_published_docker_image_is_told_to_pull_the_newer_one(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        config(['self-update.finish_updates' => null, 'self-update.published_image' => 'true']);
        $this->preflight(null, container: true, mounts: "overlay / overlay rw 0 0\n");

        $result = $this->runUpdate();

        $this->assertSame(__('messages.app_update_docker_image'), $result['message']);
        $this->assertStringContainsString('docker compose pull && docker compose up -d', $result['detail']);
        $this->assertStringNotContainsString('build', $result['detail']);
        $this->assertNotContains('download', $this->asked);
    }

    public function test_a_server_without_zip_is_told_before_the_download(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->preflight(null, zip: false);

        $this->assertSame(__('messages.app_update_needs_zip'), $this->runUpdate()['message']);
        $this->assertNotContains('download', $this->asked);
    }

    /** The daily check keeps what GitHub says of the zip, so the pages can say all of this first. */
    public function test_the_daily_check_keeps_what_github_says_of_the_release(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', asset: ['name' => 'eventschedule-php99.1.zip', 'size' => 123]);

        $this->assertSame('v1.0.101', app(AppUpdateService::class)->versionAvailable(true));

        $this->assertSame(['releases'], $this->asked, 'one call, as before');
        $release = app(AppUpdateService::class)->cachedRelease();
        $this->assertSame(['v1.0.101', '99.1.0', 123], [$release->version, $release->phpRequired(), $release->size]);
        $this->assertSame('php', app(AppUpdateService::class)->obstacleForPage()?->kind);

        // A cache another version of the app wrote, with something this one does not know.
        Cache::put(AppUpdateService::RELEASE_KEY, ['version' => 'v1.0.101', 'notes' => 'x', 'size' => 5], 600);
        $this->assertSame([5, ''], [app(AppUpdateService::class)->cachedRelease()->size, app(AppUpdateService::class)->cachedRelease()->name]);

        // A version from a cache of before this, or from another source, has none of it.
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.102', 600);
        $this->assertSame(0, app(AppUpdateService::class)->cachedRelease()->size);
        $this->assertNull(app(AppUpdateService::class)->obstacleForPage());
    }

    /** Each step is told as it starts, and how it ended is there for the page that was watching. */
    public function test_an_update_says_how_far_it_has_got_and_how_it_ended(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $steps = [];

        $this->runUpdate(onStep: function (string $step) use (&$steps) {
            $status = app(AppUpdateService::class)->progressForPage();
            $steps[] = $step.($status !== null && $status['active'] ? '' : ' (over)');
        });

        config(['self-update.version_installed' => 'v1.0.101']);
        $this->assertSame(['checking', 'checking', 'downloading', 'verifying', 'backing_up', 'copying', 'migrating', 'done (over)'], $steps);
        $status = app(AppUpdateService::class)->progressForPage();
        $this->assertSame(['done', 'v1.0.100', 'v1.0.101', false], [$status['step'], $status['from'], $status['to'], $status['active']]);

        // Once there is another version here, it is no longer news.
        config(['self-update.version_installed' => 'v1.0.102']);
        $this->assertNull(app(AppUpdateService::class)->progressForPage());
    }

    public function test_an_update_that_stopped_says_why(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101', status: 503);

        $this->runUpdate();

        $status = app(AppUpdateService::class)->progressForPage();
        $this->assertSame(['failed', __('messages.app_update_download_failed'), false], [$status['step'], $status['message'], $status['active']]);

        // Up to date after all (installed by hand meanwhile): nothing to say.
        $this->publishRelease('v1.0.100');
        config(['self-update.version_installed' => 'v1.0.101']);
        $this->assertNull(app(AppUpdateService::class)->progressForPage());
    }

    /** The files are in and the migrations are the next process's: watched until that has run them. */
    public function test_an_update_the_next_process_finishes_is_watched_until_it_has(): void
    {
        $this->scratchInstall();
        app(UpdateProgress::class)->start('finishing', ['from' => 'v1.0.100', 'to' => 'v1.0.101']);
        config(['self-update.version_installed' => 'v1.0.101']);
        file_put_contents($this->install.'/'.self::MIGRATION, $this->migration('app_update_scratch'));

        $status = app(AppUpdateService::class)->progressForPage();
        $this->assertSame(['finishing', true], [$status['step'], $status['active']]);

        AppUpdateService::finishUpdate();

        $this->assertSame('done', app(AppUpdateService::class)->progressForPage()['step']);
    }

    /** One that was killed says nothing more: the page stops waiting for it, and says so. */
    public function test_an_update_that_was_killed_is_not_watched_for_ever(): void
    {
        $this->scratchInstall();
        Cache::put(UpdateProgress::KEY, ['step' => 'downloading', 'at' => time() - 120, 'from' => 'v1.0.100', 'to' => 'v1.0.101'], 600);
        $service = app(AppUpdateService::class);

        // Its lock stands for an hour (UPDATE_LOCK_SECONDS): until then it may be alive.
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, time() - 700, 600);
        $this->assertTrue($service->progressForPage()['active']);
        Cache::put(UpdateProgress::KEY, ['step' => 'downloading', 'at' => time() - 700, 'from' => 'v1.0.100', 'to' => 'v1.0.101'], 600);
        $this->assertSame(__('messages.app_update_quiet', ['time' => now()->subSeconds(700)->diffForHumans()]), $service->progressForPage()['detail']);

        Cache::forget(AppUpdateService::RUNNING_SINCE_KEY);
        $status = $service->progressForPage();
        $this->assertSame(['failed', __('messages.app_update_interrupted')], [$status['step'], $status['message']]);
    }

    /** How much of the release has arrived, as a figure and a bar. */
    public function test_a_download_says_how_much_has_arrived(): void
    {
        $this->scratchInstall();
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, time(), 600);
        $progress = app(UpdateProgress::class);
        $progress->start('downloading', ['from' => 'v1.0.100', 'to' => 'v1.0.101']);
        $progress->downloaded(75000000, 300000000);

        $status = app(AppUpdateService::class)->progressForPage();
        $this->assertSame([25, __('messages.app_update_downloaded_of', ['done' => "\u{2066}75 MB\u{2069}", 'total' => "\u{2066}300 MB\u{2069}"])], [$status['percent'], $status['detail']]);

        // Told at most once a second, whatever the network does.
        $progress->downloaded(76000000, 300000000);
        $this->assertSame(75000000, $progress->current()['done']);

        $progress->step('verifying');
        $this->assertNull(app(AppUpdateService::class)->progressForPage()['percent']);
    }

    public function test_the_command_prints_the_steps(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');

        $this->artisan('app:update')
            ->expectsOutputToContain('Downloading v1.0.101')
            ->expectsOutputToContain('Keeping a copy of the files it replaces')
            ->expectsOutputToContain('Running migrations')
            ->assertSuccessful();
    }

    /**
     * Update, pressed where the scheduler runs: the page is answered at once, the scheduler's next
     * run does the work, once, and the page that was watching says how it ended.
     */
    public function test_root_is_told_to_hand_the_folders_back_however_the_command_ends(): void
    {
        $command = new class extends UpdateApp
        {
            protected function runsAsRoot(): bool
            {
                return true;
            }
        };
        $this->app->make(Kernel::class)->registerCommand($command);
        $hint = 'cd '.$this->scratchInstall().' && chown -R '.app(AppUpdateService::class)->ownerOf(storage_path()).' storage bootstrap public';

        $this->publishRelease('v1.0.101', download: 'not a zip');
        $this->artisan('app:update')->expectsOutputToContain('Update failed')->expectsOutputToContain($hint)->assertExitCode(1);

        config(['self-update.version_installed' => 'v1.0.101']);
        $this->artisan('app:update')->expectsOutputToContain('No updates available')->expectsOutputToContain($hint)->assertExitCode(0);
    }

    public function test_an_update_is_handed_to_the_scheduler_where_it_runs(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $before = $this->installedFiles();
        $this->schedulerRuns();

        foreach ([route('admin.app_update.run'), route('app.update')] as $button) {
            $this->press($button)->assertExactJson(['status' => 'queued']);
        }

        $this->assertSame($before, $this->installedFiles());
        $this->assertNotContains('download', $this->asked);
        $this->actingAs($this->admin)->getJson(route('home.app_update_status'))->assertJsonPath('status.active', true)
            ->assertJsonPath('status.label', __('messages.app_update_step_queued'));

        $this->schedulerRuns();

        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
        $this->assertDatabaseHas('settings', ['key' => 'app_update_scratch']);
        config(['self-update.version_installed' => 'v1.0.101']);
        $this->assertSame('done', app(AppUpdateService::class)->progressForPage()['step']);

        $this->schedulerRuns();
        $this->assertSame(1, array_count_values($this->asked)['download'], 'asked for once, run once');
    }

    /** Long after the page that watched it, App Update says which version this one was updated from. */
    public function test_the_pages_say_which_version_this_one_was_updated_from(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $backups = storage_path('app/update-backup');
        $this->assertNull(ReleaseInstaller::updateTo('v1.0.101', $backups));

        $this->runUpdate();

        $update = ReleaseInstaller::updateTo('v1.0.101', $backups);
        $this->assertSame('v1.0.100', $update['from']);
        $this->assertEqualsWithDelta(time(), strtotime($update['at']), 60);
        // Another version than the one it put in: updated since by hand, or put back.
        $this->assertNull(ReleaseInstaller::updateTo('v1.0.100', $backups));
        $this->assertNull(ReleaseInstaller::updateTo('v1.0.102', $backups));

        config(['self-update.version_installed' => 'v1.0.101']);
        $this->travel(2)->days();
        Cache::forget(UpdateProgress::KEY);
        $this->admin = $this->createOwner(true);
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->admin)->get(route('admin.app_update'))->assertOk()
            ->assertSee(__('messages.app_update_last', ['from' => '<bdi dir="ltr">v1.0.100</bdi>', 'time' => now()->subDays(2)->diffForHumans()]), false);
    }

    /** Right after the update from v1.0.153 a page may be drawn by its provider and this version's views. */
    public function test_the_sidebar_is_drawn_with_what_the_version_before_gave_it(): void
    {
        $this->actingAs($this->createOwner(true));
        Event::forget('composing: layouts.navigation');
        // Its composer, as far as it went.
        View::composer('layouts.navigation', fn ($view) => $view->with(['schedules' => collect(), 'venues' => collect(), 'curators' => collect(), 'hasTickets' => false, 'hasCarpoolActivity' => false]));

        $this->get(route('following'))->assertOk()->assertSee(route('newsletter.index'));
    }

    /** Sent without script, the page it goes to says when it starts. */
    public function test_a_page_without_script_is_told_the_update_will_start(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->schedulerRuns();
        $this->press(route('admin.app_update.run'), json: false)->assertRedirect(route('admin.app_update'))->assertSessionHas('app_update_said', __('messages.app_update_queued'));
    }

    /** An error the click itself met is said by the page it loads again, after the watcher has asked. */
    public function test_why_a_click_did_nothing_is_still_there_when_the_page_loads_again(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        // Held by an update that has only just begun.
        Cache::lock(AppUpdateService::RUNNING_KEY, 600)->get();

        $this->press(route('admin.app_update.run'))->assertExactJson(['status' => 'error']);
        $this->getJson(route('home.app_update_status'))->assertExactJson(['status' => null]);
        $this->getJson(route('home.app_update_status'));

        $this->get(route('admin.app_update'))->assertOk()->assertSee(__('messages.app_update_already_running'));
        $this->get(route('admin.app_update'))->assertOk()->assertDontSee(__('messages.app_update_already_running'));
    }

    /** Anywhere else the button runs the update itself, as it always has. */
    #[DataProvider('schedulersThatWouldNotRunIt')]
    public function test_an_update_runs_from_the_page_where_the_scheduler_would_not(\Closure $setUp): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $setUp($this);

        $this->press(route('admin.app_update.run'))->assertExactJson(['status' => 'updated']);

        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
    }

    public static function schedulersThatWouldNotRunIt(): array
    {
        $seen = fn (array $with) => function (self $test) use ($with) {
            $test->schedulerRuns();
            Cache::put(BackgroundUpdate::SCHEDULER_KEY, $with + Cache::get(BackgroundUpdate::SCHEDULER_KEY), 600);
        };

        return [
            'there is none' => [fn () => Cache::forget(BackgroundUpdate::SCHEDULER_KEY)],
            'only the HTTP cron runs' => [fn () => Cache::put('scheduler.last_run_at.http', now()->timestamp, 600)],
            'it stopped some time ago' => [$seen(['at' => time() - BackgroundUpdate::SECONDS - 60])],
            'it runs in a container or on a server of its own' => [$seen(['place' => 'scheduler|/var/www/html|1'])],
            'it cannot write the app' => [$seen(['writes' => false])],
        ];
    }

    /** A request nobody began is not waited for, and the next press does not leave another. */
    public function test_a_request_the_scheduler_never_begins_is_run_from_the_page(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->schedulerRuns();
        $this->press(route('admin.app_update.run'))->assertExactJson(['status' => 'queued']);

        $this->travel(BackgroundUpdate::SECONDS + 1)->seconds();
        Cache::forget(BackgroundUpdate::REQUEST_KEY);

        $status = app(AppUpdateService::class)->progressForPage();
        $this->assertSame(['failed', __('messages.app_update_not_picked_up')], [$status['step'], $status['message']]);
        $this->assertFalse(app(BackgroundUpdate::class)->available());

        $this->press(route('admin.app_update.run'))->assertExactJson(['status' => 'updated']);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
    }

    /** One that updates from the command line meanwhile has seen to the request: it is not run twice. */
    public function test_an_update_run_by_hand_sees_to_the_request(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->schedulerRuns();
        $this->press(route('admin.app_update.run'))->assertExactJson(['status' => 'queued']);

        $this->assertSame('updated', $this->runUpdate()['status']);

        $this->assertFalse(app(BackgroundUpdate::class)->pending());
    }

    /** It may write what every update replaces and not a file deeper in: said, and the next is the page's. */
    public function test_a_scheduler_that_finds_a_file_it_cannot_write_hands_the_next_one_back(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        chmod($base.'/app/Changed.php', 0444);
        $this->schedulerRuns();
        $this->press(route('admin.app_update.run'))->assertExactJson(['status' => 'queued']);
        $before = $this->installedFiles();

        $this->schedulerRuns();

        $this->assertSame($before, $this->installedFiles());
        $this->assertSame(__('messages.app_update_files_not_writable'), app(AppUpdateService::class)->progressForPage()['message']);
        $this->schedulerRuns();
        $this->assertFalse(app(BackgroundUpdate::class)->available());
        $this->assertSame($base.'/app/Changed.php', app(AppUpdateService::class)->blockedForPage()['path']);
    }

    /** Whatever else stops the scheduler's, the next is the page's: its PHP and its server may well do. */
    public function test_an_update_the_scheduler_could_not_see_through_is_run_from_the_page(): void
    {
        $base = $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->preflight(null, zip: false);
        $this->schedulerRuns();
        Cache::put(BackgroundUpdate::REQUEST_KEY, 'another server', 600);
        $this->schedulerRuns();
        $this->assertSame([], $this->asked, 'asked of another copy of the app');
        Cache::forget(BackgroundUpdate::REQUEST_KEY);

        app(AppUpdateService::class)->versionAvailable();
        app(BackgroundUpdate::class)->ask('v1.0.100', 'v1.0.101');
        $this->schedulerRuns();
        $this->assertSame(__('messages.app_update_needs_zip'), app(AppUpdateService::class)->progressForPage()['message']);

        $this->preflight(null);
        $this->schedulerRuns();
        $this->press(route('admin.app_update.run'))->assertExactJson(['status' => 'updated']);
        $this->assertSame('<?php // v1.0.101', file_get_contents($base.'/app/Changed.php'));
    }

    /** Killed, it says nothing at all: the mark it left when it began says it. */
    public function test_an_update_the_scheduler_was_killed_in_is_run_from_the_page(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $this->scratchService(new class extends AppUpdateService
        {
            public function performUpdate(bool $forConsole = false, ?\Closure $onStep = null): array
            {
                throw new \RuntimeException('killed');
            }
        });
        $this->schedulerRuns();
        $this->assertTrue(app(BackgroundUpdate::class)->available());
        app(BackgroundUpdate::class)->ask('v1.0.100', 'v1.0.101');

        try {
            $this->schedulerRuns();
        } catch (\RuntimeException $e) {
        }

        $this->scratchService();
        $this->schedulerRuns();
        $this->assertFalse(app(BackgroundUpdate::class)->available());
        $this->assertFalse(app(BackgroundUpdate::class)->pending());
    }

    /** A website that never looks at its files again is told once the scheduler has replaced them. */
    public function test_a_page_has_the_website_read_the_new_files(): void
    {
        $this->scratchInstall();
        $service = new class extends AppUpdateService
        {
            public int $resets = 0;

            protected function resetCompiled(): void
            {
                $this->resets++;
            }
        };
        $this->scratchService($service);

        $service->readNewFiles();
        $this->assertSame(0, $service->resets);

        Cache::put(AppUpdateService::JUST_INSTALLED_KEY, 'v1.0.101', 600);
        AppUpdateService::finishUpdate(fromPage: true);
        $service->readNewFiles();
        $this->assertSame(1, $service->resets, 'once a minute');

        config(['self-update.version_installed' => 'v1.0.101']);
        Cache::forget(AppUpdateService::JUST_INSTALLED_KEY.'.read');
        $service->readNewFiles();
        $this->assertSame(1, $service->resets, 'read already');
    }

    /** What the website cannot write is no reason to refuse an update the scheduler can install. */
    public function test_files_only_the_scheduler_can_write_do_not_stop_the_button(): void
    {
        $this->scratchInstall();
        $this->publishRelease('v1.0.101');
        $service = new class extends AppUpdateService
        {
            public bool $scheduler = true;

            protected function firstUnwritableKnownPath(): ?string
            {
                return $this->scheduler ? null : base_path('artisan');
            }
        };
        $this->scratchService($service);
        $this->schedulerRuns();
        $service->versionAvailable(true);
        $service->scheduler = false;

        $this->assertNull($service->blockedForPage());

        Cache::forget(BackgroundUpdate::SCHEDULER_KEY);
        $this->assertSame($this->install.'/artisan', $service->blockedForPage()['path']);
    }

    /**
     * The scheduler's entry: on the nexus it does nothing, and it is not on the HTTP cron, which is
     * a request like the page's own. An update's process reads the NEW version of routes/console.php
     * over the OLD version's classes (the migrate command loads it), so nothing outside its closures
     * may name one of their constants.
     */
    public function test_the_schedulers_entry(): void
    {
        $console = (string) file_get_contents(base_path('routes/console.php'));
        $this->assertStringContainsString("->name('app-run-requested-update')", $console);
        $this->assertStringNotContainsString('app(BackgroundUpdate', (string) file_get_contents(app_path('Http/Controllers/AppController.php')));
        preg_match_all('/->withoutOverlapping\(([^)]*)\)/', $console, $expiries);
        $this->assertSame([], array_filter($expiries[1], fn ($minutes) => ! ctype_digit($minutes)), 'written out');

        $entry = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'app-run-requested-update');
        $this->assertFalse(app(BackgroundUpdate::class)->pending(), 'nothing to run: this is the checkout');

        $entry->run($this->app);
        $this->assertNull(Cache::get(BackgroundUpdate::SCHEDULER_KEY), 'phpunit.xml runs as the nexus');

        config(['app.is_nexus' => false]);
        $entry->run($this->app);
        $this->assertIsArray(Cache::get(BackgroundUpdate::SCHEDULER_KEY));
    }

    /**
     * A host that disables a function of PHP leaves it undefined: what the scheduler asks every
     * minute, and what the pages say of the files, do without.
     */
    public function test_a_host_that_disables_functions_still_runs_the_scheduler(): void
    {
        $asks = 'require "vendor/autoload.php"; require "bootstrap/app.php";'
            .' $scheduler = new App\\Services\\Updates\\BackgroundUpdate(new App\\Services\\Updates\\UpdateProgress);'
            .' $owner = new App\\Services\\AppUpdateService;'
            .' echo (new ReflectionMethod($scheduler, "place"))->invoke($scheduler), PHP_EOL, implode(":", $owner->processOwner()), PHP_EOL, $owner->ownerOf("storage");';

        // And the HTTP cron's first line.
        $asks .= ' set_time_limit(900);';

        $run = Process::path(dirname(__DIR__, 2))->run([PHP_BINARY, '-d', 'disable_functions=set_time_limit,gethostname,posix_getpwuid,posix_getgrgid', '-r', $asks]);

        $this->assertTrue($run->successful(), $run->output().$run->errorOutput());
        [$place, $process, $owner] = explode(PHP_EOL, $run->output());
        $this->assertStringStartsWith('|'.dirname(__DIR__, 2).'|', $place);
        $this->assertMatchesRegularExpression('/^\\d+:\\d+$/', $process);
        $this->assertMatchesRegularExpression('/^\\d+:\\d+$/', $owner);
    }

    public ?User $admin = null;

    /** One run of the scheduler, as far as updates go. */
    public function schedulerRuns(): void
    {
        $this->assertSame($this->install, base_path());
        // Each run is a process of its own.
        $this->app->forgetInstance(BackgroundUpdate::class);
        $this->app->call([app(BackgroundUpdate::class), 'run']);
    }

    /** The Update button, pressed by an admin on a page that knows a release is waiting. */
    private function press(string $button, bool $json = true): TestResponse
    {
        $this->admin ??= $this->createOwner(true);
        app(AppUpdateService::class)->versionAvailable();
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->admin);

        return $json ? $this->postJson($button)->assertOk() : $this->post($button);
    }

    /** The checks before a download, with the server's answers made up. */
    private function preflight(?\Closure $freeSpace, bool $container = false, string $mounts = '', bool $zip = true): void
    {
        $this->app->instance(UpdatePreflight::class, new class($freeSpace, $container, $mounts, $zip) extends UpdatePreflight
        {
            public function __construct(private ?\Closure $space, private bool $container, private string $mounted, private bool $zip) {}

            public function freeSpace(string $folder): ?int
            {
                return $this->space === null ? null : ($this->space)($folder);
            }

            protected function inContainer(): bool
            {
                return $this->container;
            }

            protected function mounts(): string
            {
                return $this->mounted;
            }

            protected function hasZip(): bool
            {
                return $this->zip;
            }
        });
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

            protected function fetchRelease(PublishedRelease $published): FetchedRelease
            {
                $fetched = parent::fetchRelease($published);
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
