<?php

namespace Tests\Feature;

use App\Services\AppUpdateService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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
}
