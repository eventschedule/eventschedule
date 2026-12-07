<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Admin\AdminAlertService;
use App\Services\AppUpdateService;
use App\Services\Updates\UpdateProgress;
use Codedge\Updater\Contracts\SourceRepositoryTypeContract;
use Codedge\Updater\Models\Release;
use Codedge\Updater\UpdaterManager;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\SkipsCheckoutWalk;
use Tests\TestCase;

/**
 * System > App Update in the admin panel, the nav badge that advertises it, and the
 * app:make-admin escape hatch that gets a locked-out operator to it.
 *
 * All three exist because of issue #106: the self-updater lived only in Settings, the docs and
 * marketing site said it was "in your admin panel", and a selfhost user who lost the Settings
 * section had no second way in and no way to grant themselves admin.
 *
 * app.is_nexus, app.is_testing, app.hosted and app.url are pinned in every test. phpunit.xml
 * pins IS_NEXUS/APP_TESTING true and CI writes IS_HOSTED=true into .env, so nothing here may
 * rely on an ambient default - and CI leaves APP_URL blank, which is the fourth key's reason
 * for being (see selfhost()).
 */
class AdminAppUpdateTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function selfhost(array $overrides = []): void
    {
        config(array_merge([
            'app.is_nexus' => false,
            'app.is_testing' => false,
            'app.hosted' => false,
            // Turning off BOTH hosted and is_testing re-arms selfhost_needs_setup(), which
            // reads a blank APP_URL as a fresh install and has EnsureSelfhostSetup redirect
            // every request to the setup wizard - so the controller under test never runs.
            // CI copies .env.example, where APP_URL is blank, so it cannot be left ambient.
            'app.url' => config('app.url') ?: 'http://localhost',
            'self-update.version_installed' => 'v1.0.100',
            // On for a release-zip install, which is what these tests stand for; the checkout
            // they run in has a .git, which turns it off.
            'self-update.finish_updates' => true,
        ], $overrides));

        // The update's cache clears are never run for real here: they would empty this checkout's
        // compiled views and package manifest under every other test run that shares it.
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        });

        AdminAlertService::flush();
    }

    private function adminActing(User $admin)
    {
        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin);
    }

    public function test_an_admin_can_open_the_app_update_page(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);

        $response = $this->adminActing($this->createOwner(true))->get(route('admin.app_update'));

        $response->assertOk();
        $response->assertSee('v1.0.100', false);
        $response->assertSee('v1.0.101', false);
        $response->assertSee(route('admin.app_update.run'), false);
    }

    public function test_the_page_says_up_to_date_and_offers_no_update_button(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.100', 600);

        $response = $this->adminActing($this->createOwner(true))->get(route('admin.app_update'));

        $response->assertOk();
        $response->assertSee(__('messages.up_to_date'));
        $response->assertDontSee(route('admin.app_update.run'), false);
    }

    public function test_the_page_404s_on_nexus(): void
    {
        $this->selfhost(['app.is_nexus' => true]);

        $this->adminActing($this->createOwner(true))->get(route('admin.app_update'))->assertNotFound();
    }

    public function test_a_non_admin_cannot_reach_the_page(): void
    {
        $this->selfhost();

        $this->actingAs($this->createOwner())->get(route('admin.app_update'))->assertRedirect();
    }

    public function test_the_nav_badge_appears_only_when_a_newer_version_is_cached(): void
    {
        $this->selfhost();

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        AdminAlertService::flush();
        $this->assertSame(1, AdminAlertService::badges()['tab']['app-update']['count'] ?? 0);

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.100', 600);
        AdminAlertService::flush();
        $this->assertArrayNotHasKey('app-update', AdminAlertService::badges()['tab']);
    }

    public function test_the_nav_badge_never_calls_github(): void
    {
        // The badge composer runs on EVERY admin page render, and unauthenticated GitHub allows
        // 60 calls an hour for the whole install. A cold cache must read "no update", not block
        // the nav on a network round trip.
        $this->selfhost();
        Cache::forget(AppUpdateService::CACHE_KEY);
        Http::fake();

        AdminAlertService::flush();
        $badges = AdminAlertService::badges();

        Http::assertNothingSent();
        $this->assertArrayNotHasKey('app-update', $badges['tab']);
    }

    public function test_the_badge_is_silent_on_nexus(): void
    {
        $this->selfhost(['app.is_nexus' => true]);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        AdminAlertService::flush();

        $this->assertArrayNotHasKey('app-update', AdminAlertService::badges()['tab']);
    }

    public function test_a_failed_version_check_is_not_an_available_update(): void
    {
        // The old code wrote the literal string 'Error: failed to check version' into the value
        // the view compared with !=, so every GitHub outage rendered an Update button.
        $this->selfhost();
        $service = app(AppUpdateService::class);

        Cache::put(AppUpdateService::CACHE_KEY, false, 600);
        $this->assertNull($service->cachedVersionAvailable());
        $this->assertFalse($service->isUpdateAvailable());

        Cache::put(AppUpdateService::CACHE_KEY, 'Error: failed to check version', 600);
        $this->assertNull($service->cachedVersionAvailable());
        $this->assertFalse($service->isUpdateAvailable());

        Cache::forget(AppUpdateService::CACHE_KEY);
        $this->assertFalse($service->isUpdateAvailable());
    }

    public function test_an_install_ahead_of_the_latest_release_is_not_offered_a_downgrade(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.124']);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.123', 600);

        $this->assertFalse(app(AppUpdateService::class)->isUpdateAvailable());
    }

    public function test_the_version_prefix_is_normalized_before_comparing(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.100']);
        Cache::put(AppUpdateService::CACHE_KEY, '1.0.100', 600);

        $this->assertFalse(app(AppUpdateService::class)->isUpdateAvailable());
    }

    public function test_the_post_update_clear_never_wipes_the_application_cache(): void
    {
        // cache:clear (and optimize:clear, which contains it) would release the Cache::lock
        // mutex that serialises Stripe installment charges, drop 30-day sms_signup tokens and
        // in-flight verification codes, and hand a throttled attacker a fresh budget.
        $source = file_get_contents(app_path('Services/AppUpdateService.php'));

        $this->assertStringNotContainsString("'cache:clear'", $source);
        $this->assertStringNotContainsString("'optimize:clear'", $source);
        $this->assertStringContainsString("'config:clear'", $source);
        $this->assertStringContainsString("'clear-compiled'", $source);
    }

    public function test_the_updater_package_post_update_hook_is_left_empty(): void
    {
        // UpdaterServiceProvider registers config('self-update.artisan_commands.post_update')
        // entries by ['class'], so an entry shaped like a command signature resolves null and
        // fatals the first Artisan::call() of any request. Nothing in the package calls
        // postUpdateArtisanCommands() anyway.
        $this->assertSame([], config('self-update.artisan_commands.post_update'));
    }

    public function test_an_update_that_could_not_replace_the_files_is_not_reported_as_installed(): void
    {
        // The updater package copied nothing unless every file under base_path() was writable, and
        // said so only by returning false. An install that gave the web user storage, bootstrap
        // and public, as the docs say, was told "App updated successfully!", had its migrations
        // run against the old code, and was offered the same update again.
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v9.9.9', 600);

        // fetch() has already extracted the release beside its archive. The next fetch() reuses
        // a folder it finds there without downloading, so a refused update must take it away.
        $downloads = $this->downloadFolder();
        $this->releaseIn($downloads.'/eventschedule');
        file_put_contents($downloads.'/eventschedule.zip', 'zip');

        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($this->fetched($downloads, 'eventschedule.zip')), forConsole: true);

        $this->assertSame('error', $result['status']);
        $this->assertSame(base_path('artisan'), $result['blocked']['path']);
        $this->assertStringContainsString(base_path(), $result['detail']);
        $this->assertStringContainsString('as root', $result['detail']);
        $this->assertSame('v9.9.9', Cache::get(AppUpdateService::CACHE_KEY), 'the update is still waiting');
        $this->assertFileDoesNotExist($downloads.'/eventschedule.zip');
        $this->assertDirectoryDoesNotExist($downloads.'/eventschedule');
        $this->assertDirectoryExists($downloads);
    }

    /**
     * createFolderFromFile('/tmp/') is '/tmp/': a release whose path is not its own archive must
     * leave the download folder alone. Each case gets past every guard but the one it names.
     */
    public static function releasesThatAreNotTheirOwnArchive(): array
    {
        return [
            'no release name' => [fn (string $downloads) => (new Release)->setStoragePath($downloads)],
            'a name, and the path never given it' => [fn (string $downloads) => (new Release)->setStoragePath($downloads.'/')->setRelease('eventschedule.zip')],
            'a name with no extension' => [fn (string $downloads) => (new Release)->setStoragePath($downloads.'/')->setRelease('keep')->updateStoragePath()],
            'a name that is all extension' => [fn (string $downloads) => (new Release)->setStoragePath($downloads.'/')->setRelease('.zip')->updateStoragePath()],
        ];
    }

    #[DataProvider('releasesThatAreNotTheirOwnArchive')]
    public function test_a_refused_update_never_deletes_the_download_folder_itself(\Closure $release): void
    {
        $this->selfhost();
        $downloads = $this->downloadFolder();
        mkdir($downloads.'/keep');
        file_put_contents($downloads.'/keep/file', 'x');

        app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($release($downloads), copies: 0));

        $this->assertFileExists($downloads.'/keep/file');
    }

    /**
     * SELF_UPDATER_DOWNLOAD_PATH=/var/www beside an install at /var/www/eventschedule names the
     * install as the release's folder, and fetch() reuses it because it exists. Storage stands in
     * for the install here: a test must never be one guard away from deleting the repository.
     */
    public function test_a_refused_update_never_deletes_the_app_it_runs_in(): void
    {
        $this->selfhost();
        $downloads = $this->downloadFolder();

        foreach (['', '/storage'] as $below) {
            $this->app->useStoragePath($downloads.'/eventschedule'.$below);
            File::ensureDirectoryExists(storage_path());
            file_put_contents(storage_path('upload'), 'x');

            app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($this->fetched($downloads, 'eventschedule.zip'), copies: 0));

            $this->assertFileExists(storage_path('upload'), $below === '' ? 'the folder is the storage folder' : 'the folder holds the storage folder');
        }
    }

    public function test_a_refused_update_never_follows_a_link_where_its_folder_would_be(): void
    {
        // /tmp is shared, so anybody on the machine can put a link where the release would go.
        $this->selfhost();
        $downloads = $this->downloadFolder();
        mkdir($downloads.'/elsewhere');
        file_put_contents($downloads.'/elsewhere/upload', 'x');
        symlink($downloads.'/elsewhere', $downloads.'/eventschedule');

        app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($this->fetched($downloads, 'eventschedule.zip'), copies: 0));

        $this->assertFileExists($downloads.'/elsewhere/upload');
    }

    /**
     * The package's GitHub source remembers the newest version it found in a file of its own
     * (storage, `self-updater-new-version`) the first time it says an update is available, reads
     * that file instead of GitHub from then on, and deletes it only after a copy that went
     * through. So an update that was refused (or failed) froze "the latest version": the daily
     * check and Check for updates kept reporting it after GitHub had moved on, and the next
     * update installed it. Driven through the real source, with GitHub faked.
     */
    public function test_an_update_that_did_not_go_through_does_not_freeze_the_latest_version(): void
    {
        $this->selfhost();
        $this->seen('web');
        Storage::fake(config('filesystems.default'));
        $latest = 'v1.0.101';
        // A release with no zip attached: fetch() throws, which is one way an update ends early.
        Http::fake(['api.github.com/*' => function () use (&$latest) {
            return Http::response([['tag_name' => $latest, 'assets' => [], 'zipball_url' => '']]);
        }]);
        Artisan::shouldReceive('call')->never();
        $this->app->make(ExceptionHandler::class)->reportable(fn (\Throwable $e) => false);

        $result = app(AppUpdateService::class)->performUpdate(app(UpdaterManager::class));
        $this->assertSame('error', $result['status']);

        $latest = 'v1.0.102';
        $this->assertSame('v1.0.102', app(AppUpdateService::class)->versionAvailable(app(UpdaterManager::class), true));
        $this->assertFalse(Storage::exists(AppUpdateService::PACKAGE_VERSION_FILE), 'nothing is left to answer for GitHub');
    }

    /** A file left by an older updater is not taken for GitHub's answer either. */
    public function test_a_version_file_left_behind_is_not_read_as_the_latest_version(): void
    {
        $this->selfhost();
        Storage::fake(config('filesystems.default'));
        Storage::put(AppUpdateService::PACKAGE_VERSION_FILE, 'v1.0.101');
        Http::fake(['api.github.com/*' => Http::response([['tag_name' => 'v1.0.102', 'assets' => []]])]);

        $this->assertSame('v1.0.102', app(AppUpdateService::class)->versionAvailable(app(UpdaterManager::class), true));

        // And an update asks GitHub too: installed at the remembered version, it is not "up to date".
        Storage::put(AppUpdateService::PACKAGE_VERSION_FILE, 'v1.0.100');
        $this->app->make(ExceptionHandler::class)->reportable(fn (\Throwable $e) => false);
        $result = app(AppUpdateService::class)->performUpdate(app(UpdaterManager::class));
        $this->assertNotSame('up_to_date', $result['status']);
    }

    /** A release the way the GitHub source builds it: the download folder, then the archive's name. */
    private function fetched(string $downloads, string $name): Release
    {
        return (new Release)->setStoragePath($downloads.'/')->setRelease($name)->updateStoragePath();
    }

    private function downloadFolder(): string
    {
        $dir = sys_get_temp_dir().'/app-update-test-'.bin2hex(random_bytes(6));
        mkdir($dir);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dir));

        return $dir;
    }

    /**
     * The updater, downloading and copying through $source. Set up as an install that does not use
     * GitHub's releases, whose download is the package's own (AppUpdateService::fetchRelease());
     * AppUpdateEndToEndTest runs the one GitHub's go through. UpdaterManager is final, so the fake
     * source goes where source() looks first.
     */
    private function updaterFrom(SourceRepositoryTypeContract $source): UpdaterManager
    {
        config(['self-update.default' => 'http']);
        $updater = app(UpdaterManager::class);
        (new \ReflectionProperty(UpdaterManager::class, 'sources'))->setValue($updater, ['http' => $source]);

        return $updater;
    }

    /** The files that make a folder a release of the app (ReleaseDownload::assertHolds()). */
    private function releaseIn(string $folder, string $version = 'v9.9.9'): void
    {
        foreach (['artisan' => '', 'vendor/autoload.php' => '<?php', 'config/self-update.php' => "<?php return ['version_installed' => '".$version."'];"] as $path => $contents) {
            File::ensureDirectoryExists(dirname($folder.'/'.$path));
            file_put_contents($folder.'/'.$path, $contents);
        }
    }

    /** How often the whole test expects a release to be copied in (updaterThatCannotCopy()). */
    private ?int $copiesExpected = null;

    /** An updater whose release cannot be copied in; $copies: how often the test expects it to be tried. */
    private function updaterThatCannotCopy(Release $release, int $copies = 1): UpdaterManager
    {
        $source = Mockery::mock(SourceRepositoryTypeContract::class);
        $source->shouldReceive('isNewVersionAvailable')->andReturn(true);
        $source->shouldReceive('getVersionAvailable')->andReturn('v9.9.9');
        $source->shouldReceive('fetch')->andReturn($release);
        $updater = $this->updaterFrom($source);

        // The copy itself is the double's (SkipsCheckoutWalk), which refuses it.
        $service = app(AppUpdateService::class);
        $service->copyRefused = true;
        if ($this->copiesExpected === null) {
            $this->beforeApplicationDestroyed(fn () => $this->assertCount((int) $this->copiesExpected, $service->copiedIn));
        }
        $this->copiesExpected += $copies;

        Artisan::shouldReceive('call')->never();

        return $updater;
    }

    /** The release fetch() extracted, needing PHP $major.$minor as Composer's platform check says it. */
    private function releaseNeedingPhp(string $downloads, int $major, int $minor): Release
    {
        $this->releaseIn($downloads.'/eventschedule');
        File::ensureDirectoryExists($downloads.'/eventschedule/vendor/composer');
        file_put_contents($downloads.'/eventschedule/vendor/composer/platform_check.php', "<?php\n\$issues = array();\n\nif (!(PHP_VERSION_ID >= ".($major * 10000 + $minor * 100).")) {\n    \$issues[] = 'x';\n}\n");
        file_put_contents($downloads.'/eventschedule.zip', 'zip');

        return $this->fetched($downloads, 'eventschedule.zip');
    }

    /**
     * A release that needs a newer PHP than the server runs used to be copied over the install,
     * and Composer's platform check then stopped the app on its next boot: the install was down
     * until somebody upgraded PHP by hand. It is refused before a file is replaced.
     */
    public function test_a_release_that_needs_a_newer_php_is_refused_before_anything_is_replaced(): void
    {
        $this->selfhost();
        $this->seen('web');
        Cache::put(AppUpdateService::CACHE_KEY, 'v9.9.9', 600);
        $downloads = $this->downloadFolder();
        $release = $this->releaseNeedingPhp($downloads, PHP_MAJOR_VERSION, PHP_MINOR_VERSION + 1);

        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($release, copies: 0), forConsole: true);

        $needed = PHP_MAJOR_VERSION.'.'.(PHP_MINOR_VERSION + 1).'.0';
        $this->assertSame('error', $result['status']);
        $this->assertSame(__('messages.app_update_needs_newer_php', [
            'version' => 'v9.9.9', 'required' => $needed, 'current' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION,
        ]), $result['message']);
        $this->assertStringContainsString('needs PHP '.$needed, $result['detail']);
        $this->assertSame('v9.9.9', Cache::get(AppUpdateService::CACHE_KEY), 'the update is still waiting');
        // The next fetch() would reuse the folder without downloading: it must not be left.
        $this->assertDirectoryDoesNotExist($downloads.'/eventschedule');
    }

    /**
     * The web server's PHP and the command line's are often not the same version. Updated from
     * the page on the newer one, the site came up and every scheduled task (the queue, mail,
     * imports) died on the older one, with nothing on screen.
     */
    public function test_the_php_the_scheduler_runs_on_counts_as_much_as_the_one_updating(): void
    {
        $this->selfhost();
        $downloads = $this->downloadFolder();
        $release = $this->releaseNeedingPhp($downloads, PHP_MAJOR_VERSION, PHP_MINOR_VERSION);
        $this->seen('web');
        Cache::put(AppUpdateService::PHP_SEEN_KEY.'scheduler', '7.4.0', 600);

        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($release, copies: 0), forConsole: true);

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('scheduler 7.4.0', $result['detail']);
    }

    public function test_a_release_every_php_of_the_install_can_run_goes_on_to_be_copied(): void
    {
        $this->selfhost();
        $downloads = $this->downloadFolder();
        $release = $this->releaseNeedingPhp($downloads, PHP_MAJOR_VERSION, PHP_MINOR_VERSION);
        $this->seen('scheduler');
        $this->seen('web');
        Cache::put(AppUpdateService::PHP_SEEN_KEY.'http_cron', 'not a version', 600);

        // The copy is tried once; it refuses for its own reason, which is the next message.
        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($release, copies: 1));

        $this->assertSame(base_path('artisan'), $result['blocked']['path']);
    }

    /**
     * `sudo php artisan app:update` is what the refusal for unwritable files tells an admin to run,
     * and the command line's PHP is often newer than the web server's. Not having seen the website
     * lately, the command line takes it to run the oldest PHP the installed version allows (it is
     * up, so it runs at least that) rather than vouch for it: a release that raises the floor waits
     * until the website has been seen on a PHP that can run it.
     */
    public function test_from_the_command_line_a_website_not_seen_lately_is_not_vouched_for(): void
    {
        $this->selfhost();
        $installed = app(AppUpdateService::class)->phpRequiredBy(base_path());
        $this->assertNotNull($installed, 'this install ships its platform check');
        [$major, $minor] = array_map('intval', explode('.', $installed));
        $this->seen('scheduler');

        $downloads = $this->downloadFolder();
        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($this->releaseNeedingPhp($downloads, $major, $minor + 1), copies: 0), forConsole: true);

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('web assumed '.$installed, $result['detail']);
        $this->assertStringContainsString('has not been seen', $result['detail']);

        // Seen on a PHP that can run it, the same release goes on (and the copy refuses for its
        // own reason, which is the next message). Only where this PHP can run it too, as on CI.
        if (version_compare(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, $major.'.'.($minor + 1), '<')) {
            return;
        }

        Cache::put(AppUpdateService::PHP_SEEN_KEY.'web', $major.'.'.($minor + 1).'.0', 600);
        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($this->releaseNeedingPhp($this->downloadFolder(), $major, $minor + 1), copies: 1));

        $this->assertSame(base_path('artisan'), $result['blocked']['path']);
    }

    public function test_the_php_a_release_needs_is_read_from_what_it_ships(): void
    {
        $service = app(AppUpdateService::class);
        $downloads = $this->downloadFolder();

        $this->assertNull($service->phpRequiredBy(''), 'no folder is never the root of the disk');
        $this->assertNull($service->phpRequiredBy($downloads), 'a release that says nothing is not held back');

        file_put_contents($downloads.'/composer.json', json_encode(['require' => ['php' => '^8.2 || ^8.3']]));
        $this->assertSame('8.2.0', $service->phpRequiredBy($downloads));

        // The platform check wins: it is what runs on boot, and it counts every package too.
        $this->releaseNeedingPhp($downloads.'/x', 8, 4);
        $this->assertSame('8.4.0', $service->phpRequiredBy($downloads.'/x/eventschedule'));

        // Several conditions: the highest is the floor.
        file_put_contents($downloads.'/x/eventschedule/vendor/composer/platform_check.php', "<?php\nif (!(PHP_VERSION_ID >= 80200)) {}\nif (!(PHP_VERSION_ID >= 80300)) {}\n");
        $this->assertSame('8.3.0', $service->phpRequiredBy($downloads.'/x/eventschedule'));

        foreach (['^8.3' => '8.3.0', '>=8.2.1' => '8.2.1', '~8.3.4' => '8.3.4', '8.3.*' => '8.3.0', '^8.4|^8.3' => '8.3.0', '>=8.2 <9.0' => '8.2.0', '>8.2' => null, '*' => null] as $constraint => $lowest) {
            $this->assertSame($lowest, AppUpdateService::lowestPhpIn($constraint), $constraint);
        }
    }

    /**
     * A release whose PHP floor rose ships as eventschedule-php8.3.zip. An updater from before the
     * check above looks for a name containing eventschedule.zip and finds nothing to download;
     * this one finds either, the way the package matches it (Str::match on 'regex:...').
     */
    public function test_the_updater_finds_a_release_named_for_its_php_and_an_older_one_does_not(): void
    {
        $pattern = Str::after(config('self-update.repository_types.github.package_file_name'), 'regex:');

        foreach (['eventschedule.zip' => true, 'eventschedule-php8.3.zip' => true, 'eventschedule-php8.10.zip' => true, 'eventschedule.zip.sha256' => false, 'other-eventschedule.zip' => false] as $name => $found) {
            $this->assertSame($found, (bool) Str::match('/'.$pattern.'/', $name), $name);
        }

        $this->assertFalse(Str::contains('eventschedule-php8.3.zip', 'eventschedule.zip'), 'what the older updater asks');
    }

    public function test_each_rail_records_the_php_it_runs_on(): void
    {
        $this->selfhost();
        $php = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION;
        Cache::forget(AppUpdateService::PHP_SEEN_KEY.'scheduler');
        Cache::forget(AppUpdateService::PHP_SEEN_KEY.'web');

        event(new CommandFinished('schedule:run', new ArrayInput([]), new NullOutput, 0));
        $this->assertSame($php, Cache::get(AppUpdateService::PHP_SEEN_KEY.'scheduler'));

        // The website: the update page an admin opens before updating. (The HTTP cron's is held
        // by CronEndpointSecurityTest.)
        Http::fake();
        $admin = $this->createOwner(true);
        $this->adminActing($admin)->get(route('admin.app_update'))->assertOk();
        $this->assertSame($php, Cache::get(AppUpdateService::PHP_SEEN_KEY.'web'));

        // And Settings, whose App Update section is the other place it is offered.
        Cache::forget(AppUpdateService::PHP_SEEN_KEY.'web');
        $this->adminActing($admin)->get(route('profile.edit'))->assertOk();
        $this->assertSame($php, Cache::get(AppUpdateService::PHP_SEEN_KEY.'web'));

        // A selfhosted SaaS (hosted, not the nexus) updates itself; the nexus never does.
        Cache::forget(AppUpdateService::PHP_SEEN_KEY.'web');
        config(['app.hosted' => true]);
        AppUpdateService::recordPhp('web');
        $this->assertSame($php, Cache::get(AppUpdateService::PHP_SEEN_KEY.'web'));

        Cache::forget(AppUpdateService::PHP_SEEN_KEY.'web');
        config(['app.is_nexus' => true]);
        AppUpdateService::recordPhp('web');
        $this->assertNull(Cache::get(AppUpdateService::PHP_SEEN_KEY.'web'));
    }

    /**
     * A folder holding one pending migration that only writes a row, so the test's transaction
     * still rolls it back (a table would be created outside it: MySQL commits DDL at once).
     */
    private function pendingMigration(bool $fails = false): string
    {
        $dir = $this->downloadFolder();
        file_put_contents($dir.'/2026_11_01_999999_finish_update_probe.php', "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\DB;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        "
            .($fails ? "throw new \\RuntimeException('probe failed');" : "DB::table('settings')->insert(['key' => 'finish_update_probe', 'value' => '1']);")
            ."\n    }\n};\n");
        app('migrator')->path($dir);

        return $dir;
    }

    /**
     * An update from v1.0.139 replaced every file, then failed its first migration in the process
     * that copied them (Laravel 12's Blueprint beside Laravel 11's MySqlBuilder) and showed a 500.
     * The next process finishes it, once per installed version.
     */
    public function test_the_next_process_runs_the_migrations_an_update_left_behind(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();
        // The cache clears are asked for, not run: they would empty this checkout's compiled
        // views and package manifest under every other test run that shares it.
        $service = new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            public int $cleared = 0;

            protected function clearStaleCaches(): void
            {
                $this->cleared++;
            }
        };
        $this->app->instance(AppUpdateService::class, $service);

        AppUpdateService::finishUpdate();

        $this->assertSame(1, $service->cleared);
        $this->assertDatabaseHas('settings', ['key' => 'finish_update_probe']);
        $this->assertDatabaseHas('migrations', ['migration' => '2026_11_01_999999_finish_update_probe']);
        $this->assertSame(AppUpdateService::marker('v1.0.140'), Cache::get(AppUpdateService::FINISHED_KEY));

        // Once per version: a tick after that reads one cache key and nothing else.
        DB::table('migrations')->where('migration', '2026_11_01_999999_finish_update_probe')->delete();
        DB::table('settings')->where('key', 'finish_update_probe')->delete();
        AppUpdateService::finishUpdate();
        $this->assertDatabaseMissing('migrations', ['migration' => '2026_11_01_999999_finish_update_probe']);
    }

    /**
     * A tick that starts while an update is still copying folders sees the new version beside
     * half its migrations. Marked done by version alone, the rest would never run: the files
     * that land after it change the marker, and the next tick finishes them.
     */
    public function test_migrations_that_land_after_a_finish_are_finished_by_the_next_tick(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $dir = $this->pendingMigration();
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        });
        AppUpdateService::finishUpdate();

        file_put_contents($dir.'/2026_11_01_999998_finish_update_late.php', "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\DB;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        DB::table('settings')->insert(['key' => 'finish_update_late', 'value' => '1']);\n    }\n};\n");
        AppUpdateService::finishUpdate();

        $this->assertDatabaseHas('settings', ['key' => 'finish_update_late']);
    }

    /** An install whose cron does not run is finished when an admin opens App Update. */
    public function test_the_app_update_page_finishes_what_an_update_left_behind(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        });
        Http::fake();

        $this->adminActing($this->createOwner(true))->get(route('admin.app_update'))->assertOk();

        $this->assertDatabaseHas('migrations', ['migration' => '2026_11_01_999999_finish_update_probe']);
    }

    /** Settings is the other page App Update is on, and finishes an update the same way. */
    public function test_the_settings_page_finishes_what_an_update_left_behind(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();
        $this->countingClears();
        Http::fake();

        $this->adminActing($this->createOwner(true))->get(route('profile.edit'))->assertOk();

        $this->assertDatabaseHas('migrations', ['migration' => '2026_11_01_999999_finish_update_probe']);
    }

    public function test_a_migration_that_fails_is_reported_and_tried_again_later_not_every_tick(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration(fails: true);
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$reported) {
            $reported[] = $e->getMessage();

            return false;
        });

        AppUpdateService::finishUpdate();
        $this->assertCount(1, $reported);
        $this->assertNull(Cache::get(AppUpdateService::FINISHED_KEY), 'not marked done');

        // Not again on the next tick...
        AppUpdateService::finishUpdate();
        $this->assertCount(1, $reported);

        // ...but an admin opening App Update tries again at once, and then not on every view.
        AppUpdateService::finishUpdate(fromPage: true);
        $this->assertCount(2, $reported);
        AppUpdateService::finishUpdate(fromPage: true);
        $this->assertCount(2, $reported);
    }

    public function test_the_nexus_never_migrates_itself(): void
    {
        $this->selfhost(['app.is_nexus' => true, 'self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();

        AppUpdateService::finishUpdate();

        $this->assertDatabaseMissing('settings', ['key' => 'finish_update_probe']);
    }

    /**
     * The same failure in this version's own updater no longer turns a finished copy into a 500:
     * the files are in, and finishUpdate() completes the rest from the next process.
     */
    public function test_an_update_whose_migrations_fail_in_the_copying_process_still_reports_it_was_installed(): void
    {
        $this->selfhost();
        $this->seen('web');
        $downloads = $this->downloadFolder();
        $release = $this->releaseNeedingPhp($downloads, 7, 4);

        $source = Mockery::mock(SourceRepositoryTypeContract::class);
        $source->shouldReceive('isNewVersionAvailable')->andReturn(true);
        $source->shouldReceive('getVersionAvailable')->andReturn('v9.9.9');
        $source->shouldReceive('fetch')->andReturn($release);
        $updater = $this->updaterFrom($source);
        Artisan::shouldReceive('call')->once()->with('migrate', ['--force' => true])
            ->andThrow(new \Error('Access to undeclared static property Illuminate\\Database\\Schema\\MySqlBuilder::$defaultTimePrecision'));

        Cache::forever(AppUpdateService::FINISHED_KEY, AppUpdateService::marker('v1.0.100'));
        $errorLog = ini_set('error_log', '/dev/null');
        try {
            $result = app(AppUpdateService::class)->performUpdate($updater, forConsole: true);
        } finally {
            ini_set('error_log', (string) $errorLog);
        }

        // The old version's marker would let the next process skip it under a stale cached config.
        $this->assertNull(Cache::get(AppUpdateService::FINISHED_KEY));
        $this->assertSame(1, Cache::get(AppUpdateService::CLEAR_KEY));

        // Installed, with what failed for whoever runs the command. The message says only which
        // version is in: the page it lands on finishes the rest and says how it stands, and it
        // used to be flashed in green with words saying it had not finished.
        $this->assertSame('updated', $result['status']);
        $this->assertSame(__('messages.app_updated_to', ['version' => 'v9.9.9']), $result['message']);
        $this->assertTrue($result['unfinished']);
        $this->assertStringContainsString('MySqlBuilder::$defaultTimePrecision', $result['detail']);
        $this->assertStringContainsString('php artisan migrate --force', $result['detail']);
    }

    /** The zip carries no package's .git, which the app never reads (AppUpdateEndToEndTest: an install that has one). */
    public function test_the_release_zip_leaves_out_the_git_folders_composer_cloned_into_vendor(): void
    {
        $workflow = (string) file_get_contents(base_path('.github/workflows/build.yml'));
        $strip = strpos($workflow, 'find vendor -type d -name .git -prune -exec rm -rf {} +');

        $this->assertNotFalse($strip, 'build.yml removes vendor/*/.git before zipping');
        $this->assertGreaterThan(strpos($workflow, 'composer install'), $strip);
        $this->assertLessThan(strpos($workflow, 'zip -r eventschedule.zip'), $strip);
    }

    /**
     * A git checkout is deployed and migrated by hand: finishing on the next tick would race the
     * deploy's own `composer install` and `migrate`, and the version moves at every release commit.
     */
    public function test_a_git_checkout_is_never_migrated_by_the_scheduler(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140', 'self-update.finish_updates' => false]);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();

        AppUpdateService::finishUpdate();

        $this->assertDatabaseMissing('settings', ['key' => 'finish_update_probe']);
    }

    /**
     * Unset, a release-zip install (no .git) finishes and a checkout does not. Unset includes a
     * config cached under v1.0.139, which has no such key: that install is the one this exists for,
     * and reading the missing key as "off" left it unmigrated for good.
     */
    public function test_whether_an_install_finishes_its_updates(): void
    {
        $zipInstall = ! file_exists(base_path('.git'));

        config(['self-update.finish_updates' => null]);
        $this->assertSame($zipInstall, AppUpdateService::finishes());

        config(['self-update' => array_diff_key(config('self-update'), ['finish_updates' => true])]);
        $this->assertSame($zipInstall, AppUpdateService::finishes(), 'a config cached before the key existed');

        // A release-zip install has no .git: unset, or missing from a cached config, it finishes.
        $real = base_path();
        $this->app->setBasePath($this->downloadFolder());
        try {
            $this->assertTrue(AppUpdateService::finishes());
        } finally {
            $this->app->setBasePath($real);
        }

        config(['self-update.finish_updates' => true]);
        $this->assertTrue(AppUpdateService::finishes());
        config(['self-update.finish_updates' => false]);
        $this->assertFalse(AppUpdateService::finishes());

        // From the environment as words: a yes or a no is taken, anything else (a blank) is unset.
        config(['self-update.finish_updates' => 'no']);
        $this->assertFalse(AppUpdateService::finishes());
        config(['self-update.finish_updates' => 'on']);
        $this->assertTrue(AppUpdateService::finishes());
        config(['self-update.finish_updates' => '']);
        $this->assertSame($zipInstall, AppUpdateService::finishes());
    }

    /** A stub whose cache clears are counted, not run (they would empty this shared checkout's). */
    private function countingClears(): AppUpdateService
    {
        $service = new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            public int $cleared = 0;

            protected function clearStaleCaches(): void
            {
                $this->cleared++;
            }
        };
        $this->app->instance(AppUpdateService::class, $service);

        return $service;
    }

    /**
     * With nothing pending and nothing stale, a missing marker is not a reason to clear: `cache:clear`
     * empties it, and clearing then threw away the `optimize` the guide says to run after it.
     */
    public function test_a_missing_marker_alone_clears_nothing(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $service = $this->countingClears();

        AppUpdateService::finishUpdate();

        $this->assertSame(0, $service->cleared);
        $this->assertSame(AppUpdateService::marker('v1.0.140'), Cache::get(AppUpdateService::FINISHED_KEY));
    }

    /** An in-place update that could not clear its caches leaves CLEAR_KEY, and the next finish clears them. */
    public function test_caches_an_update_left_dirty_are_cleared_by_the_next_finish(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        Cache::forever(AppUpdateService::CLEAR_KEY, 1);
        $service = $this->countingClears();

        AppUpdateService::finishUpdate();

        $this->assertSame(1, $service->cleared);
        $this->assertNull(Cache::get(AppUpdateService::CLEAR_KEY));
    }

    /** A finish in progress (or an update copying) holds the lock: nothing else migrates beside it. */
    public function test_a_finish_waits_its_turn_behind_the_lock(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();
        $this->countingClears();
        $this->assertTrue(Cache::lock(AppUpdateService::LOCK_KEY, 600)->get());

        AppUpdateService::finishUpdate();

        $this->assertDatabaseMissing('settings', ['key' => 'finish_update_probe']);
        $this->assertNull(Cache::get(AppUpdateService::FINISHED_KEY));
    }

    /** Finished as a scheduler tick STARTS, so the tick's own jobs meet the new schema. */
    public function test_a_scheduler_tick_finishes_the_update_before_its_tasks_run(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        });

        event(new CommandStarting('schedule:run', new ArrayInput([]), new NullOutput));

        $this->assertDatabaseHas('migrations', ['migration' => '2026_11_01_999999_finish_update_probe']);
    }

    /** A scheduler tick finishing an earlier update holds the lock: nothing is copied over it. */
    public function test_an_update_waits_for_a_finish_in_progress_and_copies_nothing_over_it(): void
    {
        $this->selfhost();
        $this->seen('web');
        $this->assertTrue(Cache::lock(AppUpdateService::LOCK_KEY, 600)->get(), 'the finish in progress');
        $service = new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected int $lockWaitSeconds = 0;
        };

        $result = $service->performUpdate($this->updaterThatCannotCopy($this->releaseNeedingPhp($this->downloadFolder(), 7, 4), copies: 0), forConsole: true);

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('still being finished', $result['detail']);
    }

    /** An update that finished in place is marked so: the next tick does not clear the caches again. */
    public function test_an_update_that_finished_in_place_is_not_finished_again(): void
    {
        $this->selfhost();
        $this->seen('web');
        $source = Mockery::mock(SourceRepositoryTypeContract::class);
        $source->shouldReceive('isNewVersionAvailable')->andReturn(true);
        $source->shouldReceive('getVersionAvailable')->andReturn('v9.9.9');
        $source->shouldReceive('fetch')->andReturn($this->releaseNeedingPhp($this->downloadFolder(), 7, 4));
        $updater = $this->updaterFrom($source);
        Artisan::shouldReceive('call')->with('migrate', ['--force' => true])->once()->andReturn(0);
        $service = new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        };

        $this->assertSame('updated', $service->performUpdate($updater)['status']);
        $this->assertSame(['v9.9.9'], $service->copiedIn);
        $this->assertSame(AppUpdateService::marker('v9.9.9'), Cache::get(AppUpdateService::FINISHED_KEY));
        $this->assertTrue(Cache::lock(AppUpdateService::LOCK_KEY, 1)->get(), 'the update let go of the lock');
        Cache::lock(AppUpdateService::LOCK_KEY)->forceRelease();

        // The next process, on the new version, has nothing to do.
        config(['self-update.version_installed' => 'v9.9.9']);
        $next = $this->countingClears();
        AppUpdateService::finishUpdate();
        $this->assertSame(0, $next->cleared);
    }

    /** An updater whose release copies in, recording when fetch() (the download) is asked. */
    private function updaterThatCopies(?array &$calls = null): UpdaterManager
    {
        $calls = [];
        $release = $this->releaseNeedingPhp($this->downloadFolder(), 7, 4);
        $source = Mockery::mock(SourceRepositoryTypeContract::class);
        $source->shouldReceive('isNewVersionAvailable')->andReturn(true);
        $source->shouldReceive('getVersionAvailable')->andReturn('v9.9.9');
        $source->shouldReceive('fetch')->andReturnUsing(function () use ($release, &$calls) {
            $calls[] = 'fetch';

            return $release;
        });
        $updater = $this->updaterFrom($source);

        return $updater;
    }

    /**
     * A second click (or app:update beside the page) while an update runs used to start a second
     * download and wait two minutes on the lock, then copy the same release over the first.
     * It answers at once, and nothing is asked of GitHub.
     */
    public function test_a_second_update_while_one_runs_answers_that_one_is_running(): void
    {
        $this->selfhost();
        $this->seen('web');
        $this->assertTrue(Cache::lock(AppUpdateService::RUNNING_KEY, 600)->get(), 'the update already running');
        $source = Mockery::mock(SourceRepositoryTypeContract::class);
        $source->shouldNotReceive('isNewVersionAvailable', 'getVersionAvailable', 'fetch', 'update');
        $updater = $this->updaterFrom($source);

        $result = app(AppUpdateService::class)->performUpdate($updater);

        $this->assertSame('error', $result['status']);
        $this->assertSame(__('messages.app_update_already_running'), $result['message']);
    }

    /** The lock a finish holds is taken before the download, so nothing is downloaded to be thrown away. */
    public function test_an_update_behind_a_finish_in_progress_downloads_nothing(): void
    {
        $this->selfhost();
        $this->seen('web');
        $this->assertTrue(Cache::lock(AppUpdateService::LOCK_KEY, 600)->get(), 'the finish in progress');
        $service = new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected int $lockWaitSeconds = 0;
        };

        $result = $service->performUpdate($this->updaterThatCopies($calls));

        $this->assertSame([], $calls, 'nothing was downloaded');
        $this->assertSame(__('messages.app_update_already_running'), $result['message']);
    }

    /**
     * From a browser, the download, the copy and the migrations outlast max_execution_time, and a
     * browser that gives up (or a proxy's 504) must not stop PHP half way through the copy. So the
     * request is told to run to the end before anything is downloaded; the command line needs none.
     */
    public function test_an_update_from_the_browser_runs_to_the_end_whatever_the_browser_does(): void
    {
        $this->selfhost();
        $this->seen('web');
        Artisan::shouldReceive('call')->andReturn(0);
        $service = new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            public array $calls = [];

            protected function clearStaleCaches(): void {}

            protected function outliveTheRequest(): void
            {
                $this->calls[] = 'outlive';
            }
        };

        $updater = $this->updaterThatCopies($calls);
        $this->assertSame('updated', $service->performUpdate($updater)['status']);
        $this->assertSame(['outlive'], $service->calls);
        $this->assertSame(['fetch'], $calls);

        $service->calls = [];
        $service->performUpdate($this->updaterThatCopies(), forConsole: true);
        $this->assertSame([], $service->calls, 'the command line has no time limit to lift');
    }

    /** Whatever way an update ends, the next one may start. */
    public function test_an_update_lets_the_next_one_start_when_it_ends(): void
    {
        $this->selfhost();
        $this->seen('web');

        app(AppUpdateService::class)->performUpdate($this->updaterThatCannotCopy($this->releaseNeedingPhp($this->downloadFolder(), 7, 4)));

        $this->assertNull(app(AppUpdateService::class)->updateRunningSince());
        $this->assertTrue(Cache::lock(AppUpdateService::RUNNING_KEY, 1)->get(), 'the running lock was let go');
        $this->assertTrue(Cache::lock(AppUpdateService::LOCK_KEY, 1)->get(), 'the finish lock was let go');
    }

    /**
     * Right after the copy this server can still read the old version for a while (a cached config
     * the clear could not remove, PHP's opcache), and the page offered the same update again. The
     * version just copied in counts as installed for an hour.
     */
    public function test_the_version_just_installed_is_not_offered_again_while_caches_catch_up(): void
    {
        $this->selfhost();
        $this->seen('web');
        Artisan::shouldReceive('call')->andReturn(0);

        $this->assertSame('updated', app(AppUpdateService::class)->performUpdate($this->updaterThatCopies())['status']);

        // The page asks GitHub again, and this process still holds the old config.
        Cache::put(AppUpdateService::CACHE_KEY, 'v9.9.9', 600);
        $this->assertSame('v1.0.100', config('self-update.version_installed'));
        $this->assertFalse(app(AppUpdateService::class)->isUpdateAvailable());
        AdminAlertService::flush();
        $this->assertArrayNotHasKey('app-update', AdminAlertService::badges()['tab']);

        // A newer release than the one just copied in is still an update.
        Cache::put(AppUpdateService::CACHE_KEY, 'v9.9.10', 600);
        $this->assertTrue(app(AppUpdateService::class)->isUpdateAvailable());
    }

    /**
     * The page that is watching asks how the update is going. Only for whoever may update, outside
     * the admin group (whose password re-check would answer with a redirect), and never on the nexus.
     */
    public function test_the_page_that_is_watching_is_told_how_far_the_update_has_got(): void
    {
        $this->selfhost();
        $admin = $this->createOwner(true);
        $url = route('home.app_update_status');

        $this->actingAs($admin)->getJson($url)->assertOk()->assertExactJson(['status' => null]);

        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, now()->timestamp, 600);
        app(UpdateProgress::class)->start('copying', ['from' => 'v1.0.100', 'to' => 'v1.0.101']);
        $this->actingAs($admin)->getJson($url)->assertExactJson(['status' => ['active' => true, 'label' => __('messages.app_update_step_copying'), 'detail' => '', 'percent' => null]]);

        $this->actingAs($this->createOwner())->getJson($url)->assertNotFound();
        config(['app.is_nexus' => true]);
        $this->actingAs($admin)->getJson($url)->assertNotFound();
    }

    /**
     * An update the version before this one began is watched too, though it left no word of its
     * steps; and a page drawn while the cached routes are still that version's is drawn all the same.
     */
    public function test_an_update_the_version_before_began_is_watched(): void
    {
        $this->selfhost();
        $admin = $this->createOwner(true);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, now()->subMinutes(3)->timestamp, 600);

        $this->actingAs($admin)->getJson(route('home.app_update_status'))->assertJsonPath('status.active', true);

        $routes = app('router')->getRoutes();
        $names = new \ReflectionProperty($routes, 'nameList');
        $names->setValue($routes, array_diff_key($names->getValue($routes), ['home.app_update_status' => 1]));
        foreach ([route('admin.app_update'), route('profile.edit')] as $page) {
            $this->adminActing($admin)->get($page)->assertOk()
                ->assertSee(__('messages.app_update_running', ['time' => now()->subMinutes(3)->diffForHumans()]))
                ->assertDontSee('id="app-update-progress"', false);
        }
    }

    /** An install whose scheduler does not run is finished by the page that is watching. */
    public function test_watching_an_update_finishes_it_where_no_scheduler_does(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();
        app(UpdateProgress::class)->start('finishing', ['from' => 'v1.0.139', 'to' => 'v1.0.140']);

        $this->actingAs($this->createOwner(true))->getJson(route('home.app_update_status'))->assertJsonPath('status.active', false);

        $this->assertDatabaseHas('migrations', ['migration' => '2026_11_01_999999_finish_update_probe']);
    }

    /** Pressed on a page with script, the answer is for the page to read, not a page to go to. */
    public function test_the_button_answers_the_page_that_sent_it(): void
    {
        $this->selfhost();
        $this->seen('web');
        Artisan::shouldReceive('call')->andReturn(0);
        $admin = $this->createOwner(true);

        foreach ([route('admin.app_update.run'), route('app.update')] as $url) {
            $this->updaterThatCopies();
            $this->adminActing($admin)->postJson($url)->assertOk()->assertExactJson(['status' => 'updated']);
        }
    }

    /** How it ended is on the page that loads again: the version it is on now, or why it stopped. */
    public function test_the_pages_say_how_the_last_update_ended(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $pages = [route('admin.app_update'), route('profile.edit')];

        Cache::put(UpdateProgress::KEY, ['step' => 'failed', 'at' => time(), 'from' => 'v1.0.100', 'to' => 'v1.0.101', 'key' => 'messages.app_update_rolled_back', 'with' => []], 600);
        foreach ($pages as $page) {
            $response = $this->adminActing($admin)->get($page)->assertOk();
            $response->assertSee(__('messages.app_update_rolled_back'));
            $response->assertSee('data-app-update', false);
        }

        config(['self-update.version_installed' => 'v1.0.101']);
        Cache::put(UpdateProgress::KEY, ['step' => 'done', 'at' => time(), 'from' => 'v1.0.100', 'to' => 'v1.0.101'], 600);
        foreach ($pages as $page) {
            $response = $this->adminActing($admin)->get($page)->assertOk();
            $response->assertSee(__('messages.app_update_done', ['version' => '<bdi dir="ltr">v1.0.101</bdi>', 'from' => '<bdi dir="ltr">v1.0.100</bdi>']), false);
            $response->assertSee('releases/tag/v1.0.101', false);
            $response->assertDontSee(__('messages.app_update_rolled_back'));
        }
    }

    /** What the click found it cannot write is what the page that loads again says, with the commands. */
    public function test_a_click_that_cannot_write_is_said_by_the_page_that_sent_it(): void
    {
        $this->selfhost();
        $this->seen('web');
        Cache::put(AppUpdateService::CACHE_KEY, 'v9.9.9', 600);
        $base = $this->installWithReadOnly('artisan');
        $this->updaterThatMustNotDownload();
        $admin = $this->createOwner(true);

        $this->adminActing($admin)->postJson(route('admin.app_update.run'))->assertExactJson(['status' => 'error']);

        $page = $this->adminActing($admin)->get(route('admin.app_update'))->assertOk();
        $page->assertSee($base.'/artisan', false);
        $page->assertSee('sudo chown -R', false);
    }

    /** Both pages say an update is running and offer no second one; a second post says so too. */
    public function test_the_pages_say_an_update_is_running_and_offer_no_second_one(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $this->assertTrue(Cache::lock(AppUpdateService::RUNNING_KEY, 600)->get());
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, now()->subMinutes(3)->timestamp, 600);
        $admin = $this->createOwner(true);
        $running = __('messages.app_update_running', ['time' => now()->subMinutes(3)->diffForHumans()]);

        $page = $this->adminActing($admin)->get(route('admin.app_update'))->assertOk();
        $page->assertSee($running);
        $page->assertDontSee(route('admin.app_update.run'), false);

        $settings = $this->adminActing($admin)->get(route('profile.edit'))->assertOk();
        $settings->assertSee($running);
        $settings->assertDontSee('action="'.route('app.update').'"', false);

        $this->adminActing($admin)->post(route('admin.app_update.run'))
            ->assertRedirect(route('admin.app_update'))
            ->assertSessionHas('app_update_refused', __('messages.app_update_already_running'));
    }

    /**
     * The two pages had a copy each of the panel and of what its buttons do, and had drifted: one
     * could check again and said so in a notice, the other could not and said it in a toast that was
     * gone in three seconds. They draw one panel, and an answer is said in it, on the page it was
     * pressed on.
     */
    public function test_both_pages_are_one_panel(): void
    {
        $this->selfhost();
        Http::fake(['api.github.com/*' => Http::response([['tag_name' => 'v1.0.101', 'assets' => []]])]);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $panel = function (string $url) use ($admin) {
            $html = $this->adminActing($admin)->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-app-update-panel'), $url);
            $start = strpos($html, 'data-app-update-panel');

            // To the end of its last form: past the panel, each page goes its own way.
            return preg_replace('/(action|value)="[^"]*"/', '$1', substr($html, $start, strpos($html, 'data-busy-note', $start) - $start));
        };

        $one = $panel(route('admin.app_update'));
        $this->assertStringContainsString(e(__('messages.app_update_backup_warning')), $one);
        $this->assertSame($one, $panel(route('profile.edit')));

        foreach ([[route('admin.app_update.check'), route('admin.app_update')], [route('app.update.check'), route('profile.edit').'#section-app']] as [$button, $page]) {
            $this->adminActing($admin)->post($button)->assertRedirect($page);
            $this->adminActing($admin)->get($page)->assertSee('<span v-pre>'.e(__('messages.version_checked')).'</span>', false);
        }
    }

    /** Nobody else checks, and it answers no GET: asking GitHub spends what the install is allowed. */
    public function test_checking_from_settings_is_for_whoever_may_update(): void
    {
        $this->selfhost();
        Http::fake();
        $this->createOwner(true);

        $refused = $this->actingAs($this->createOwner())->post(route('app.update.check'));
        $this->assertTrue($refused->isNotFound() || $refused->isRedirect(route('home')));
        $route = app('router')->getRoutes()->getByName('app.update.check');
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('throttle:5,1', $route->gatherMiddleware());
        Http::assertNothingSent();
    }

    /** The button says it is working once pressed, and the form cannot be sent twice. */
    public function test_the_update_button_says_it_is_working_once_pressed(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);

        foreach ([route('admin.app_update'), route('profile.edit')] as $page) {
            $html = $this->adminActing($admin)->get($page)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<form[^>]+data-busy[^>]*>/', $html, $page);
            $this->assertStringContainsString(e(__('messages.app_update_in_progress')), $html, $page);
        }

        $layout = (string) file_get_contents(resource_path('views/layouts/app.blade.php'));
        $this->assertStringContainsString('form[data-busy]', $layout, 'the layout\'s one submit handler marks the form busy');
    }

    /**
     * An install laid out as the app, with one thing this process may not write ($readOnly, a
     * path under it: a file is made 0444, a folder 0555). The test runs with it as base_path().
     */
    private function installWithReadOnly(string $readOnly): string
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $base = sys_get_temp_dir().'/app-update-install-'.bin2hex(random_bytes(6));
        foreach (['app/Models', 'config', 'public', 'routes', 'vendor', 'storage/app'] as $dir) {
            File::ensureDirectoryExists($base.'/'.$dir);
        }
        foreach (['artisan', 'composer.json', 'config/self-update.php', 'public/index.php', 'routes/web.php', 'vendor/autoload.php', 'app/Models/Role.php'] as $file) {
            file_put_contents($base.'/'.$file, '<?php');
        }
        // The pages read a few files of their own from resources/ (consent_state_script()).
        symlink(resource_path(), $base.'/resources');
        chmod($base.'/'.$readOnly, is_dir($base.'/'.$readOnly) ? 0555 : 0444);

        $real = base_path();
        $this->app->setBasePath($base);
        // In this order: the read-only path back to writable, or deleting under it fails. The link
        // to resources/ is removed as a link (deleteDirectory() does not follow one).
        $this->beforeApplicationDestroyed(function () use ($base, $readOnly, $real) {
            $this->app->setBasePath($real);
            @chmod($base.'/'.$readOnly, 0755);
            File::deleteDirectory($base);
        });

        return $base;
    }

    /** An updater that must not be asked to download or copy anything. */
    private function updaterThatMustNotDownload(): UpdaterManager
    {
        $source = Mockery::mock(SourceRepositoryTypeContract::class);
        $source->shouldReceive('isNewVersionAvailable')->andReturn(true);
        $source->shouldReceive('getVersionAvailable')->andReturn('v9.9.9');
        $source->shouldNotReceive('fetch', 'update');
        $updater = $this->updaterFrom($source);
        Artisan::shouldReceive('call')->never();

        return $updater;
    }

    /**
     * The guide's permissions step makes only storage, bootstrap and public writable, so every
     * install that followed it was refused, and only after half a gigabyte had been downloaded and
     * extracted; the message named a command, not the files or the user. Asked before the download
     * now, and answered with what to run, for this server's user and folder.
     */
    public function test_an_install_the_website_cannot_write_downloads_nothing_and_says_what_to_run(): void
    {
        $this->selfhost();
        $this->seen('web');
        $base = $this->installWithReadOnly('artisan');
        Cache::put(AppUpdateService::CACHE_KEY, 'v9.9.9', 600);

        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatMustNotDownload());

        [$user, $group] = app(AppUpdateService::class)->processOwner();
        $this->assertSame('error', $result['status']);
        $this->assertSame(__('messages.app_update_cannot_write', ['user' => $user, 'path' => $base.'/artisan']), $result['message']);
        $this->assertSame($base.'/artisan', $result['blocked']['path']);
        $this->assertSame('sudo chown -R '.$user.':'.$group.' '.$base.' && sudo chmod -R u+w '.$base, $result['blocked']['own']);
        // The folders are handed back whether or not the update went through, and only in this install.
        $this->assertSame('cd '.$base.' && sudo php artisan app:update; sudo chown -R '.$user.':'.$group.' '.$base.'/storage '.$base.'/bootstrap '.$base.'/public', $result['blocked']['root']);
        $this->assertSame('v9.9.9', Cache::get(AppUpdateService::CACHE_KEY), 'the update is still waiting');
    }

    /** A folder the copy could not add a file to fails the copy half way: it is asked about too. */
    public function test_a_folder_the_update_could_not_add_to_is_found_before_the_download(): void
    {
        $this->selfhost();
        $this->seen('web');
        $base = $this->installWithReadOnly('app/Models');

        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatMustNotDownload(), forConsole: true);

        $this->assertSame($base.'/app/Models', $result['blocked']['path']);
        $this->assertStringContainsString('sudo php artisan app:update', $result['detail']);
        $this->assertStringContainsString('Nothing was changed', $result['detail']);
    }

    /**
     * A folder no release ships (a certificate tool's public/.well-known left owned by root, a
     * mount's lost+found) is never written by the copy, so it stops nothing: refused, it hid the
     * Update button from an install that had always updated. The same walk still finds a folder
     * the release does write into.
     */
    public function test_a_folder_no_release_ships_does_not_stop_the_update(): void
    {
        $this->selfhost();
        $base = $this->installWithReadOnly('app/Models');
        chmod($base.'/app/Models', 0755);
        foreach (['public/.well-known/acme-challenge', 'lost+found'] as $dir) {
            File::ensureDirectoryExists($base.'/'.$dir);
        }
        chmod($base.'/public/.well-known/acme-challenge', 0555);
        chmod($base.'/public/.well-known', 0555);
        chmod($base.'/lost+found', 0555);
        $this->beforeApplicationDestroyed(function () use ($base) {
            @chmod($base.'/public/.well-known', 0755);
            @chmod($base.'/public/.well-known/acme-challenge', 0755);
            @chmod($base.'/lost+found', 0755);
        });

        $this->assertNull(app(AppUpdateService::class)->filesBlocked(), 'folders the release never writes into are not asked about');

        chmod($base.'/app/Models', 0555);
        $this->assertSame($base.'/app/Models', app(AppUpdateService::class)->filesBlocked()['path'] ?? null, 'a folder the release writes into still is');
    }

    /** Both pages say it before the click, with the commands to copy, and offer no Update button. */
    public function test_the_pages_say_before_the_click_that_the_files_cannot_be_written(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $base = $this->installWithReadOnly('artisan');
        [$user, $group] = app(AppUpdateService::class)->processOwner();

        $page = $this->adminActing($admin)->get(route('admin.app_update'))->assertOk();
        // The user and the path are left-to-right tokens in any language (bdi).
        $page->assertSee(__('messages.app_update_cannot_write', ['user' => '<bdi dir="ltr">'.$user.'</bdi>', 'path' => '<bdi dir="ltr">'.$base.'/artisan</bdi>']), false);
        $page->assertSee('sudo chown -R '.$user.':'.$group.' '.$base, false);
        $page->assertDontSee(route('admin.app_update.run'), false);

        $settings = $this->adminActing($admin)->get(route('profile.edit'))->assertOk();
        $settings->assertSee('sudo chown -R '.$user.':'.$group.' '.$base, false);
        $settings->assertDontSee('action="'.route('app.update').'"', false);
    }

    /**
     * On an old install with no admin account, Settings > App Update is open to every signed-in
     * account, which is not told the server's folder or user (as the refusal never was).
     */
    public function test_an_account_that_is_not_an_admin_is_not_told_the_folder(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $member = $this->createOwner();
        User::query()->update(['is_admin' => false]);
        $base = $this->installWithReadOnly('artisan');

        $settings = $this->actingAs($member)->get(route('profile.edit'))->assertOk();
        $settings->assertSee(__('messages.app_update_files_not_writable'));
        $settings->assertDontSee($base, false);
    }

    /**
     * The pages looked only at the files and folders every update replaces, so a file deeper in
     * the install that the website cannot write was found only once Update was pressed. They walk
     * every file now, as the click does, and offer Check again beside what they found.
     */
    public function test_the_pages_find_a_file_deep_in_the_install_before_the_click(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $base = $this->installWithReadOnly('app/Models/Role.php');

        foreach ([route('admin.app_update'), route('profile.edit')] as $page) {
            $html = $this->adminActing($admin)->get($page)->assertOk()->getContent();
            $this->assertStringContainsString('<bdi dir="ltr">'.$base.'/app/Models/Role.php</bdi>', $html, $page);
            $this->assertStringContainsString('action="'.route('app.update.check_files').'"', $html, $page);
            $this->assertStringNotContainsString('action="'.route('admin.app_update.run').'"', $html, $page);
        }
    }

    /**
     * The walk takes seconds on a real install, so its answer is kept for a few minutes. The path
     * it names is looked at again on every view, so fixing that shows at the next reload, as the
     * page says; anything else shows when the kept answer runs out, or at once with Check again.
     */
    public function test_the_walk_is_kept_a_few_minutes_and_check_again_looks_now(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 3600);
        $admin = $this->createOwner(true);
        $base = $this->installWithReadOnly('app/Models/Role.php');
        $file = $base.'/app/Models/Role.php';

        $this->adminActing($admin)->get(route('admin.app_update'))->assertSee($file, false);

        // The path shown, fixed: the next view walks again and offers the update.
        chmod($file, 0644);
        $this->adminActing($admin)->get(route('admin.app_update'))
            ->assertDontSee($file, false)
            ->assertSee(route('admin.app_update.run'), false);

        // Anything else is kept: a file that stops being writable is not seen until the kept
        // answer runs out, or until Check again.
        chmod($file, 0444);
        $this->adminActing($admin)->get(route('admin.app_update'))->assertDontSee($file, false);

        $this->adminActing($admin)->post(route('app.update.check_files'), ['from' => 'admin'])
            ->assertRedirect(route('admin.app_update'));
        $this->adminActing($admin)->get(route('admin.app_update'))->assertSee($file, false);

        chmod($file, 0644);
        $this->adminActing($admin)->get(route('admin.app_update'))->assertDontSee($file, false);
        chmod($file, 0444);
        $this->adminActing($admin)->get(route('admin.app_update'))->assertDontSee($file, false);
        $this->travel(AppUpdateService::FILES_CHECK_SECONDS + 1)->seconds();
        $this->adminActing($admin)->get(route('admin.app_update'))->assertSee($file, false);
    }

    /** Check again changes what the pages show: a POST, for whoever may update, and nobody else. */
    public function test_check_again_is_a_post_for_whoever_may_update(): void
    {
        $this->selfhost();
        $admin = $this->createOwner(true);
        $member = $this->createOwner();
        $key = AppUpdateService::FILES_CHECK_KEY.'v1.0.100';
        $kept = ['blocked' => null, 'complete' => true, 'checked_at' => now()->timestamp];

        Cache::put($key, $kept, 300);
        $this->assertContains($this->adminActing($admin)->get('/update/check-files')->getStatusCode(), [404, 405]);
        // Refused: a 404 from can_self_update(), or, where the route carries the admin middleware
        // (registered under IS_HOSTED=true, as a developer's .env may say), sent to the dashboard.
        $refused = $this->actingAs($member)->post(route('app.update.check_files'));
        $this->assertTrue($refused->isNotFound() || $refused->isRedirect(route('home')), 'a member who may not update is refused');
        $this->assertSame($kept, Cache::get($key));

        $this->adminActing($admin)->post(route('app.update.check_files'))
            ->assertRedirect(route('profile.edit').'#section-app');
        $this->assertNull(Cache::get($key));
    }

    /**
     * A walk is bounded in time, so a huge install or a slow disk never holds the page up; what it
     * did not reach is left to the click, which walks every file before downloading, and the page
     * says so.
     */
    public function test_a_walk_that_runs_out_of_time_says_so_and_leaves_the_rest_to_the_click(): void
    {
        $this->selfhost();
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected float $filesCheckBudget = 0.0;

            protected function clearStaleCaches(): void {}
        });
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $base = $this->installWithReadOnly('app/Models/Role.php');

        foreach ([route('admin.app_update') => route('admin.app_update.run'), route('profile.edit') => route('app.update')] as $page => $run) {
            $html = $this->adminActing($admin)->get($page)->assertOk()->getContent();
            $this->assertStringContainsString(e(__('messages.app_update_files_check_cut_short')), $html, $page);
            $this->assertStringContainsString('action="'.$run.'"', $html, $page);
            $this->assertStringNotContainsString($base.'/app/Models/Role.php', $html, $page);
        }
    }

    /** The nexus deploys from git and has no App Update page: it never walks its files. */
    public function test_the_nexus_never_walks_the_files(): void
    {
        $this->selfhost(['app.is_nexus' => true]);
        $service = new class extends AppUpdateService
        {
            public int $walks = 0;

            protected function firstUnwritablePath(string $directory, ?float $until = null): ?string
            {
                $this->walks++;

                return null;
            }

            protected function firstUnwritableKnownPath(): ?string
            {
                $this->walks++;

                return null;
            }
        };

        $this->assertNull($service->pageFilesCheck()['blocked']);
        $this->assertSame(0, $service->walks);
    }

    /**
     * What stands in the way is said before the click, with what to do about it, and the button is
     * not offered: a PHP too old for the release that is waiting, and (below) a git checkout.
     */
    public function test_the_pages_say_before_the_click_that_the_release_needs_a_newer_php(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        Cache::put(AppUpdateService::RELEASE_KEY, ['version' => 'v1.0.101', 'name' => 'eventschedule-php99.1.zip', 'url' => '', 'size' => 0, 'sha256' => ''], 600);
        $admin = $this->createOwner(true);

        foreach ([[route('admin.app_update'), route('admin.app_update.run')], [route('profile.edit'), route('app.update').'"']] as [$page, $action]) {
            $response = $this->adminActing($admin)->get($page)->assertOk();
            $response->assertSee('<bdi dir="ltr">99.1.0</bdi>', false);
            $response->assertSee(__('messages.app_update_available_needs_php', ['required' => '99.1.0']));
            $response->assertSee('releases/tag/v1.0.101', false);
            $response->assertDontSee($action, false);
        }
    }

    public function test_the_pages_tell_a_git_checkout_to_update_with_git(): void
    {
        // The checkout these tests run in, which is one.
        $this->selfhost(['self-update.finish_updates' => null]);
        $this->assertFileExists(base_path('.git'));
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);

        foreach ([[route('admin.app_update'), route('admin.app_update.run')], [route('profile.edit'), route('app.update').'"']] as [$page, $action]) {
            $response = $this->adminActing($admin)->get($page)->assertOk();
            $response->assertSee(__('messages.app_update_git'));
            $response->assertSee('git pull &amp;&amp; composer install', false);
            $response->assertDontSee($action, false);
            // One that took a release zip before is refused by git: what brings the button back.
            $response->assertSee('<code class="whitespace-nowrap" dir="ltr">SELF_UPDATER_FINISH_UPDATES=true</code>', false);
        }
    }

    /** "One click" only where it is one: a git checkout, or a release for a newer PHP, is not. */
    public function test_the_dashboard_promises_one_click_only_where_it_is_one(): void
    {
        $this->selfhost(['self-update.finish_updates' => null]);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $this->createRole($admin, 'talent');
        $installed = ['installed' => '<bdi dir="ltr">v1.0.100</bdi>'];
        $card = fn () => $this->actingAs($admin)->get(route('home'))->assertOk();

        $card()->assertSee(__('messages.app_update_card_body_how', $installed), false)->assertDontSee(__('messages.app_update_card_body', $installed), false);

        config(['self-update.finish_updates' => true]);
        $card()->assertSee(__('messages.app_update_card_body', $installed), false)->assertDontSee(__('messages.app_update_card_body_how', $installed), false);

        Cache::put(AppUpdateService::RELEASE_KEY, ['version' => 'v1.0.101', 'name' => 'eventschedule-php99.1.zip'], 600);
        $card()->assertSee(__('messages.app_update_card_body_how', $installed), false);
    }

    /**
     * What a waiting release changes was nowhere on either page, which linked the raw zip instead
     * (eventschedule.zip, a 404 for a release named eventschedule-php8.3.zip) under advice about
     * max_execution_time and /tmp/eventschedule/ that no longer applies. Both pages link the
     * release's notes and the guide, and say what to back up.
     */
    public function test_both_pages_link_the_release_notes_and_the_guide(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $notes = 'https://github.com/eventschedule/eventschedule/releases/tag/v1.0.101';

        foreach ([route('admin.app_update'), route('profile.edit')] as $url) {
            $page = $this->adminActing($admin)->get($url)->assertOk();
            $page->assertSee('href="'.$notes.'"', false);
            $page->assertSee(__('messages.app_update_whats_new', ['version' => '<bdi dir="ltr">v1.0.101</bdi>']), false);
            $page->assertSee(__('messages.app_update_is_available', ['version' => '<bdi dir="ltr">v1.0.101</bdi>']), false);
            $page->assertSee(e(__('messages.app_update_backup_warning')), false);
            $page->assertSee(e(__('messages.app_update_how_it_works')), false);
            $page->assertDontSee('releases/download/', false);
            $page->assertDontSee('max_execution_time', false);
        }

        $settings = $this->adminActing($admin)->get(route('profile.edit'));
        $settings->assertSee('/docs/selfhost/installation#updating', false);
        // Settings asks what the admin page asks, and a version reads left to right in any language.
        $settings->assertSee('data-confirm="'.e(__('messages.confirm_app_update')).'"', false);
        $settings->assertSee('<bdi dir="ltr">v1.0.101</bdi>', false);
    }

    /** Up to date, the page links what the installed version brought and every release. */
    public function test_an_install_that_is_up_to_date_links_its_own_release_notes(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.100', 600);

        $page = $this->adminActing($this->createOwner(true))->get(route('admin.app_update'))->assertOk();

        $page->assertSee('href="https://github.com/eventschedule/eventschedule/releases/tag/v1.0.100"', false);
        $page->assertSee('href="https://github.com/eventschedule/eventschedule/releases"', false);
    }

    /** "App updated successfully! v1.0.152" was two sentences glued together. */
    public function test_an_update_says_which_version_it_installed_in_one_sentence(): void
    {
        $this->selfhost();
        $this->seen('web');
        Artisan::shouldReceive('call')->andReturn(0);

        $result = app(AppUpdateService::class)->performUpdate($this->updaterThatCopies());

        $this->assertSame(__('messages.app_updated_to', ['version' => 'v9.9.9']), $result['message']);
    }

    /** Both App Update pages for the admin, as they render now. */
    private function bothUpdatePages(): array
    {
        $admin = User::where('is_admin', true)->first() ?? $this->createOwner(true);

        return [
            'admin' => $this->adminActing($admin)->get(route('admin.app_update'))->assertOk(),
            'settings' => $this->adminActing($admin)->get(route('profile.edit'))->assertOk(),
        ];
    }

    /**
     * A finish that failed (a migration that throws) was shown nowhere: both pages said "You're up
     * to date!" over a schedule of half-run migrations. They say what happened and what to run.
     */
    public function test_a_finish_that_failed_is_said_on_both_pages_never_up_to_date(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.140', 600);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration(fails: true);
        $this->app->make(ExceptionHandler::class)->reportable(fn (\Throwable $e) => false);

        foreach ($this->bothUpdatePages() as $name => $page) {
            $page->assertSee(__('messages.app_update_unfinished_failed', ['version' => '<bdi dir="ltr">v1.0.140</bdi>']), false);
            $page->assertDontSee(e(__('messages.up_to_date')), false);
            $page->assertSee(e(__('messages.app_update_not_finished')), false);
        }
        $this->bothUpdatePages()['admin']->assertSee(route('admin.logs'), false);
    }

    /** Waiting for its turn (a tick holds the lock), it says what will finish it. */
    public function test_a_finish_still_to_come_says_what_will_finish_it(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.140', 600);
        Cache::forget(AppUpdateService::FINISHED_KEY);
        $this->pendingMigration();
        $this->assertTrue(Cache::lock(AppUpdateService::LOCK_KEY, 600)->get(), 'a scheduler tick is finishing it');

        foreach ($this->bothUpdatePages() as $page) {
            $page->assertSee(__('messages.app_updated_unfinished', ['version' => '<bdi dir="ltr">v1.0.140</bdi>']), false);
            $page->assertDontSee(e(__('messages.up_to_date')), false);
        }
    }

    /** A git checkout runs its migrations by hand, so the page says to. */
    public function test_a_git_checkout_with_migrations_to_run_is_told_to_run_them(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140', 'self-update.finish_updates' => false]);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.140', 600);
        $this->pendingMigration();

        foreach ($this->bothUpdatePages() as $page) {
            $page->assertSee(__('messages.app_update_unfinished_manual', ['version' => '<bdi dir="ltr">v1.0.140</bdi>']), false);
            $page->assertDontSee(e(__('messages.up_to_date')), false);
        }
    }

    /** Files copied in and this server still reading the old version: said, with what helps. */
    public function test_a_server_still_reading_the_old_version_says_so(): void
    {
        $this->selfhost(['self-update.version_installed' => 'v1.0.140']);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.141', 600);
        Cache::put(AppUpdateService::JUST_INSTALLED_KEY, 'v1.0.141', 600);

        foreach ($this->bothUpdatePages() as $page) {
            $page->assertSee(__('messages.app_update_unfinished_stale', ['version' => '<bdi dir="ltr">v1.0.141</bdi>', 'installed' => '<bdi dir="ltr">v1.0.140</bdi>']), false);
            $page->assertDontSee(route('admin.app_update.run'), false);
        }
    }

    /**
     * An admin signs in to the dashboard, and an update was told only inside /admin (behind the
     * password re-check) and on a Settings tab: nothing on the page they land on said a release
     * was waiting. The dashboard says it, with the version, its notes and the way to the button.
     */
    public function test_the_dashboard_tells_a_selfhost_admin_an_update_is_waiting(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $this->createRole($admin, 'talent');

        $page = $this->actingAs($admin)->get(route('home'))->assertOk();

        $page->assertSee(__('messages.app_update_is_available', ['version' => '<bdi dir="ltr">v1.0.101</bdi>']), false);
        $page->assertSee(__('messages.app_update_card_body', ['installed' => '<bdi dir="ltr">v1.0.100</bdi>']), false);
        $page->assertSee('href="'.route('admin.app_update').'"', false);
        $page->assertSee('href="https://github.com/eventschedule/eventschedule/releases/tag/v1.0.101"', false);
    }

    /** Up to date, or someone who may not update, or the nexus: no card, and no GitHub call. */
    public function test_the_dashboard_card_is_only_there_for_someone_who_may_update(): void
    {
        $this->selfhost();
        Http::fake();
        $admin = $this->createOwner(true);
        $this->createRole($admin, 'talent');
        $member = $this->createOwner();
        $this->createRole($member, 'talent');
        $card = e(__('messages.app_update_card_action'));

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.100', 600);
        $this->actingAs($admin)->get(route('home'))->assertOk()->assertDontSee($card, false);

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $this->actingAs($member)->get(route('home'))->assertOk()->assertDontSee($card, false);

        config(['app.is_nexus' => true]);
        $this->actingAs($admin)->get(route('home'))->assertOk()->assertDontSee($card, false);
        Http::assertNothingSent();
    }

    /**
     * An admin can hide the card for the version it names: it stays hidden for that version and
     * comes back for the next one. The App Update page and the System tab's badge are untouched,
     * and so is another admin's dashboard.
     */
    public function test_an_admin_can_hide_the_card_until_the_next_version(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $admin = $this->createOwner(true);
        $this->createRole($admin, 'talent');
        $other = $this->createOwner(true);
        $this->createRole($other, 'talent');
        $card = e(__('messages.app_update_card_action'));

        $page = $this->actingAs($admin)->get(route('home'))->assertOk();
        $page->assertSee($card, false);
        $page->assertSee('action="'.route('home.app_update_hide').'"', false);
        $page->assertSee('name="version" value="v1.0.101"', false);

        $this->actingAs($admin)->post(route('home.app_update_hide'), ['version' => 'v1.0.101'])
            ->assertRedirect(route('home'));

        $this->actingAs($admin)->get(route('home'))->assertOk()->assertDontSee($card, false);
        $this->actingAs($other)->get(route('home'))->assertOk()->assertSee($card, false);

        // The update itself is still offered, and still badged.
        $this->adminActing($admin)->get(route('admin.app_update'))->assertOk()
            ->assertSee(route('admin.app_update.run'), false);
        AdminAlertService::flush();
        $this->assertSame(1, AdminAlertService::badges()['tab']['app-update']['count'] ?? 0);

        // The next release brings it back.
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.102', 600);
        $page = $this->actingAs($admin)->get(route('home'))->assertOk();
        $page->assertSee($card, false);
        $page->assertSee('name="version" value="v1.0.102"', false);
    }

    /**
     * Hiding is a POST, for whoever may update, and hides only the version that is waiting: a
     * page drawn before a newer release came out cannot hide that one.
     */
    public function test_hiding_the_card_is_a_post_for_the_waiting_version_only(): void
    {
        $this->selfhost();
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.102', 600);
        $admin = $this->createOwner(true);
        $this->createRole($admin, 'talent');
        $member = $this->createOwner();
        $card = e(__('messages.app_update_card_action'));

        $this->assertContains($this->actingAs($admin)->get('/dashboard/app-update/hide')->getStatusCode(), [404, 405]);

        $this->actingAs($admin)->post(route('home.app_update_hide'), ['version' => 'v1.0.101']);
        $this->actingAs($admin)->get(route('home'))->assertOk()->assertSee($card, false);

        $refused = $this->actingAs($member)->post(route('home.app_update_hide'), ['version' => 'v1.0.102']);
        $this->assertTrue($refused->isNotFound() || $refused->isRedirect(route('home')), 'a member who may not update is refused');
        $this->assertNull(Setting::get(AppUpdateService::CARD_HIDDEN_SETTING));
    }

    /** This PHP, as the given runner last saw it. */
    private function seen(string $runner): void
    {
        Cache::put(AppUpdateService::PHP_SEEN_KEY.$runner, PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION, 600);
    }

    public function test_make_admin_promotes_a_user_who_is_not_id_1(): void
    {
        $first = $this->createOwner(true);
        $second = $this->createOwner();
        $this->assertFalse($second->isAdmin());

        $this->artisan('app:make-admin', ['email' => $second->email])->assertExitCode(0);

        $this->assertTrue($second->fresh()->isAdmin());
        $this->assertTrue($first->fresh()->isAdmin(), 'the existing admin is untouched');
    }

    public function test_make_admin_works_when_nobody_is_an_admin(): void
    {
        $user = $this->createOwner();
        User::query()->update(['is_admin' => false]);

        $this->artisan('app:make-admin', ['email' => $user->email])->assertExitCode(0);

        $this->assertTrue($user->fresh()->isAdmin());
    }

    public function test_make_admin_bypasses_mass_assignment_without_weakening_it(): void
    {
        $user = $this->createOwner();

        $this->artisan('app:make-admin', ['email' => $user->email])->assertExitCode(0);

        $this->assertTrue($user->fresh()->is_admin);
        $this->assertContains('is_admin', (new User)->getGuarded(), 'is_admin must stay guarded');
    }

    public function test_make_admin_reports_an_unknown_email_without_promoting_anyone(): void
    {
        $this->createOwner();

        $this->artisan('app:make-admin', ['email' => 'nobody@example.test'])->assertExitCode(1);

        $this->assertSame(0, User::where('is_admin', true)->count());
    }

    public function test_make_admin_is_idempotent(): void
    {
        $user = $this->createOwner(true);

        $this->artisan('app:make-admin', ['email' => $user->email])->assertExitCode(0);

        $this->assertTrue($user->fresh()->isAdmin());
    }

    public function test_make_admin_lists_the_current_admins(): void
    {
        $admin = $this->createOwner(true);

        $this->artisan('app:make-admin')->expectsOutputToContain($admin->email)->assertExitCode(0);
    }

    public function test_make_admin_runs_on_nexus(): void
    {
        // Deliberately not gated: shell access already outranks the flag, and gating would lock
        // out the operator of an install where nobody is an admin - the case it exists for.
        config(['app.is_nexus' => true]);
        $user = $this->createOwner();

        $this->artisan('app:make-admin', ['email' => $user->email])->assertExitCode(0);

        $this->assertTrue($user->fresh()->isAdmin());
    }

    public function test_a_promoted_user_can_reach_the_admin_portal(): void
    {
        $this->selfhost();
        $user = $this->createOwner();
        $this->artisan('app:make-admin', ['email' => $user->email]);

        $this->adminActing($user->fresh())->get(route('admin.app_update'))->assertOk();
    }

    public function test_the_update_command_is_gated_on_nexus_not_hosted(): void
    {
        // It used to bail on config('app.hosted'), which left the self-hosted SaaS operator -
        // the one install type whose web route is admin-gated - with no command line either.
        $source = file_get_contents(app_path('Console/Commands/UpdateApp.php'));

        $this->assertStringContainsString("config('app.is_nexus')", $source);
        $this->assertStringNotContainsString("config('app.hosted')", $source);
        $this->assertStringNotContainsString('exit;', $source, 'exit; reports success to cron and kills phpunit');
    }

    public function test_the_update_command_refuses_on_nexus_with_a_failure_code(): void
    {
        config(['app.is_nexus' => true]);

        $this->artisan('app:update')->expectsOutputToContain('Not authorized')->assertExitCode(1);
    }

    public function test_check_version_no_ops_on_nexus(): void
    {
        config(['app.is_nexus' => true]);
        Http::fake();

        $this->artisan('app:check-version')->assertExitCode(0);

        Http::assertNothingSent();
    }
}
