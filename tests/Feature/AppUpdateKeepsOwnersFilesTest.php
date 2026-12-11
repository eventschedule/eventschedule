<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AppUpdateService;
use App\Services\Updates\FetchedRelease;
use App\Services\Updates\OwnersFiles;
use App\Services\Updates\PublishedRelease;
use App\Services\Updates\UpdateProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\UpdatesAScratchInstall;
use Tests\TestCase;

/**
 * An update keeps a .htaccess or public/.user.ini its owner edited (a RewriteBase for an install in
 * a folder, an https redirect, a larger upload size), and says so: which file was kept, where the
 * new version's copy is, and, when this release changed that file, that the owner's copy lacks the
 * change, which may be a security fix. A file nobody edited is replaced as every other.
 *
 * "Edited" is "not a content any release shipped", from resources/data/shipped-files.json, which
 * the release brings (OwnersFiles). The update to the first version with this rule is made by the
 * updater before it, which replaced the file anyway: the next process puts the owner's copy back.
 */
class AppUpdateKeepsOwnersFilesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use UpdatesAScratchInstall;

    private const SHIPPED_OLD = "RewriteEngine On\nRewriteRule ^ index.php [L]\n";

    private const SHIPPED_NEW = "RewriteEngine On\nRewriteRule (^|/)\\.git - [R=404,L]\nRewriteRule ^ index.php [L]\n";

    private const EDITED = "RewriteEngine On\nRewriteBase /events/\nRewriteRule ^ index.php [L]\n";

    private const INI = "upload_max_filesize=5M\n";

    private const MANIFEST = 'resources/data/shipped-files.json';

    /** v1.0.100 shipped SHIPPED_OLD and INI; a release that changes .htaccess ships SHIPPED_NEW after it. */
    private function manifest(bool $changed): string
    {
        $htaccess = [['sha256' => hash('sha256', self::SHIPPED_OLD), 'after' => null]];

        if ($changed) {
            $htaccess[] = ['sha256' => hash('sha256', self::SHIPPED_NEW), 'after' => 'v1.0.100'];
        }

        return json_encode(['public/.htaccess' => $htaccess, 'public/.user.ini' => [['sha256' => hash('sha256', self::INI), 'after' => null]]]);
    }

    /** An install on v1.0.100 whose public/.htaccess is $htaccess, and a release v1.0.101 that ships $changed's. */
    private function installAndRelease(string $htaccess, bool $changed, array $install = [], array $release = []): string
    {
        $base = $this->scratchInstall($install + [
            'public/.htaccess' => $htaccess,
            'public/.user.ini' => self::INI,
            self::MANIFEST => $this->manifest(false),
        ]);
        $this->publishRelease('v1.0.101', $release + [
            'public/.htaccess' => $changed ? self::SHIPPED_NEW : self::SHIPPED_OLD,
            'public/.user.ini' => self::INI,
            self::MANIFEST => $this->manifest($changed),
        ]);

        return $base;
    }

    private function newCopy(string $path): string
    {
        return storage_path('app/update-backup/new-files/'.$path);
    }

    public function test_a_file_nobody_edited_is_replaced(): void
    {
        $base = $this->installAndRelease(self::SHIPPED_OLD, changed: true);

        $result = $this->runUpdate();

        $this->assertSame('updated', $result['status'], $result['detail'] ?? '');
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame([], $result['kept']);
        $this->assertFileDoesNotExist($this->newCopy('public/.htaccess'));
    }

    public function test_an_edited_file_is_kept_and_the_new_one_left_beside_the_backup(): void
    {
        $base = $this->installAndRelease(self::EDITED, changed: false);

        $result = $this->runUpdate();

        $this->assertSame('updated', $result['status'], $result['detail'] ?? '');
        $this->assertSame(self::EDITED, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame(self::SHIPPED_OLD, file_get_contents($this->newCopy('public/.htaccess')));
        $this->assertSame([['path' => 'public/.htaccess', 'changed' => false, 'copy' => 'storage/app/update-backup/new-files/public/.htaccess']], $result['kept']);

        // Not kept as a file the update replaced, so going back never touches it either.
        $record = json_decode((string) file_get_contents($base.'/storage/app/update-backup/v1.0.100.json'), true);
        $this->assertNotContains('public/.htaccess', [...$record['replaced'], ...$record['added']]);
        $this->assertSame(self::INI, file_get_contents($base.'/public/.user.ini'), 'the file nobody edited');
    }

    /** The release changed the file the owner edited: their copy lacks it, and they are told so, loudly. */
    public function test_an_edited_file_a_release_changed_is_kept_with_a_warning(): void
    {
        $base = $this->installAndRelease(self::EDITED, changed: true);

        $this->artisan('app:update')
            ->expectsOutputToContain(__('messages.app_update_kept_changed', ['file' => 'public/.htaccess', 'version' => 'v1.0.101', 'copy' => 'storage/app/update-backup/new-files/public/.htaccess']))
            ->assertSuccessful();

        $this->assertSame(self::EDITED, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($this->newCopy('public/.htaccess')));

        // And the App Update page says the same until the next update.
        config(['self-update.version_installed' => 'v1.0.101']);
        Cache::forget(UpdateProgress::KEY);
        $this->appUpdatePage()
            ->assertSee(__('messages.app_update_kept_changed', ['file' => $this->ltr('public/.htaccess'), 'version' => $this->ltr('v1.0.101'), 'copy' => $this->ltr('storage/app/update-backup/new-files/public/.htaccess')]), false);
    }

    public function test_an_edited_file_this_release_did_not_change_is_said_quietly(): void
    {
        $this->installAndRelease(self::EDITED, changed: false);

        $this->artisan('app:update')
            ->expectsOutputToContain(__('messages.app_update_kept', ['file' => 'public/.htaccess', 'copy' => 'storage/app/update-backup/new-files/public/.htaccess']))
            ->assertSuccessful();

        config(['self-update.version_installed' => 'v1.0.101']);
        Cache::forget(UpdateProgress::KEY);
        $this->appUpdatePage()->assertSee(__('messages.app_update_kept', ['file' => $this->ltr('public/.htaccess'), 'copy' => $this->ltr('storage/app/update-backup/new-files/public/.htaccess')]), false);
    }

    /** A release with no list (one from before it) takes nothing for the owner's. */
    public function test_a_release_without_the_list_replaces_the_file_as_before(): void
    {
        $base = $this->installAndRelease(self::EDITED, changed: true, release: [self::MANIFEST => null]);

        $this->assertSame([], $this->runUpdate()['kept']);
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($base.'/public/.htaccess'));
    }

    /** A file the update does not write does not have to be writable. */
    public function test_an_edited_file_nobody_may_write_does_not_stop_the_update(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $base = $this->installAndRelease(self::EDITED, changed: true);
        chmod($base.'/public/.htaccess', 0444);

        $this->assertNull(app(AppUpdateService::class)->filesBlocked());
        $this->assertSame('updated', $this->runUpdate()['status']);
        $this->assertSame(self::EDITED, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame(0444, fileperms($base.'/public/.htaccess') & 0777, 'its mode is the owner\'s too');
    }

    /** Run again (a server that still reads the old version), it keeps the file again and says so again. */
    public function test_an_update_run_twice_keeps_it_both_times(): void
    {
        $base = $this->installAndRelease(self::EDITED, changed: true);

        $this->assertCount(1, $this->runUpdate()['kept']);
        $this->scratchService();
        $this->assertCount(1, $this->runUpdate()['kept']);

        $this->assertSame(self::EDITED, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($this->newCopy('public/.htaccess')));
    }

    /** An update that is put back says nothing was kept: no new version is there to have kept it from. */
    public function test_a_copy_that_fails_keeps_no_notice(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may read anything');
        }

        $base = $this->installAndRelease(self::EDITED, changed: true);
        $service = new class extends AppUpdateService
        {
            protected function clearStaleCaches(): void {}

            protected function fetchRelease(PublishedRelease $published): FetchedRelease
            {
                $fetched = parent::fetchRelease($published);
                chmod($fetched->folder.'/routes/web.php', 0000);

                return $fetched;
            }
        };
        $this->scratchService($service);

        $this->assertSame('error', $this->runUpdate()['status']);
        $this->assertSame(self::EDITED, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame([], OwnersFiles::lastKept(storage_path('app/update-backup'), 'v1.0.101'));
        $this->assertFileDoesNotExist($this->newCopy('public/.htaccess'));
    }

    /**
     * The update to this version is made by the updater before it, which replaced the file and kept
     * the owner's copy with the rest: the next process (the scheduler's tick, the App Update page)
     * puts it back, once.
     */
    public function test_the_owners_file_an_older_updater_replaced_is_put_back(): void
    {
        // It is said in PHP's own log as well, which a test leaves alone.
        $errorLog = ini_set('error_log', '/dev/null');
        $this->beforeApplicationDestroyed(fn () => ini_set('error_log', (string) $errorLog));

        $base = $this->scratchInstall([
            'config/self-update.php' => $this->versionFile('v1.0.101'),
            'public/.htaccess' => self::SHIPPED_NEW,
            'public/.user.ini' => self::INI,
            self::MANIFEST => $this->manifest(true),
            'storage/app/update-backup/v1.0.100/public/.htaccess' => self::EDITED,
            'storage/app/update-backup/v1.0.100/public/.user.ini' => "upload_max_filesize=1M\n",
            'storage/app/update-backup/v1.0.100.json' => json_encode(['from' => 'v1.0.100', 'to' => 'v1.0.101', 'at' => date('c'), 'done' => true, 'replaced' => ['public/.htaccess', 'app/Changed.php'], 'added' => []]),
        ]);
        config(['self-update.version_installed' => 'v1.0.101']);

        AppUpdateService::finishUpdate();

        $this->assertSame(self::EDITED, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($this->newCopy('public/.htaccess')));
        $this->assertSame(self::INI, file_get_contents($base.'/public/.user.ini'), 'only what that update replaced');
        $this->assertSame([['path' => 'public/.htaccess', 'changed' => true, 'copy' => 'storage/app/update-backup/new-files/public/.htaccess', 'put_back' => true]], OwnersFiles::lastKept(storage_path('app/update-backup'), 'v1.0.101'));

        // Said as what happened: replaced, then put back. "Kept as it was" read as though the update
        // had left it alone, for a file that had been gone until this tick.
        Cache::forget(UpdateProgress::KEY);
        $this->appUpdatePage()
            ->assertSee(__('messages.app_update_put_back_changed', ['file' => $this->ltr('public/.htaccess'), 'version' => $this->ltr('v1.0.101'), 'copy' => $this->ltr('storage/app/update-backup/new-files/public/.htaccess')]), false)
            ->assertDontSee(__('messages.app_update_kept_changed', ['file' => $this->ltr('public/.htaccess'), 'version' => $this->ltr('v1.0.101'), 'copy' => $this->ltr('storage/app/update-backup/new-files/public/.htaccess')]), false);

        // And one this release did not change is a note, said the same way.
        $note = view('partials.app-update-kept', ['version_installed' => 'v1.0.101', 'kept_files' => [['path' => '.htaccess', 'changed' => false, 'copy' => 'storage/app/update-backup/new-files/.htaccess', 'put_back' => true]]])->render();
        $this->assertStringContainsString(__('messages.app_update_put_back', ['file' => $this->ltr('.htaccess'), 'copy' => $this->ltr('storage/app/update-backup/new-files/.htaccess')]), $note);

        // Once: a later edit of the owner's is theirs, and a later tick leaves it.
        file_put_contents($base.'/public/.htaccess', self::SHIPPED_NEW);
        AppUpdateService::finishUpdate();
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($base.'/public/.htaccess'));
    }

    /**
     * The owner's copy could not be put back (the file is not this process's to write): it used to
     * be marked done all the same, before it was tried, so it was never tried again and nothing said
     * so. It is said where a kept file is, and tried again an hour later.
     */
    public function test_an_owners_file_that_could_not_be_put_back_is_said_and_tried_again(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write anything');
        }

        $errorLog = ini_set('error_log', '/dev/null');
        $this->beforeApplicationDestroyed(fn () => ini_set('error_log', (string) $errorLog));

        $base = $this->scratchInstall([
            'config/self-update.php' => $this->versionFile('v1.0.101'),
            'public/.htaccess' => self::SHIPPED_NEW,
            self::MANIFEST => $this->manifest(true),
            'storage/app/update-backup/v1.0.100/public/.htaccess' => self::EDITED,
            'storage/app/update-backup/v1.0.100.json' => json_encode(['from' => 'v1.0.100', 'to' => 'v1.0.101', 'at' => date('c'), 'done' => true, 'replaced' => ['public/.htaccess'], 'added' => []]),
        ]);
        config(['self-update.version_installed' => 'v1.0.101']);
        chmod($base.'/public/.htaccess', 0444);
        $this->beforeApplicationDestroyed(fn () => @chmod($base.'/public/.htaccess', 0644));

        AppUpdateService::finishUpdate();

        $this->assertSame(self::SHIPPED_NEW, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame([['path' => 'public/.htaccess', 'changed' => true, 'copy' => 'storage/app/update-backup/v1.0.100/public/.htaccess', 'failed' => true]], OwnersFiles::lastKept(storage_path('app/update-backup'), 'v1.0.101'));
        Cache::forget(UpdateProgress::KEY);
        $this->appUpdatePage()
            ->assertSee(__('messages.app_update_put_back_failed', ['file' => $this->ltr('public/.htaccess'), 'copy' => $this->ltr('storage/app/update-backup/v1.0.100/public/.htaccess')]), false);

        // Within the hour it is not tried again (every tick would otherwise write PHP's log); after it, it is.
        chmod($base.'/public/.htaccess', 0644);
        AppUpdateService::finishUpdate();
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($base.'/public/.htaccess'));

        $this->travel(61)->minutes();
        AppUpdateService::finishUpdate();

        $this->assertSame(self::EDITED, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame([['path' => 'public/.htaccess', 'changed' => true, 'copy' => 'storage/app/update-backup/new-files/public/.htaccess', 'put_back' => true]], OwnersFiles::lastKept(storage_path('app/update-backup'), 'v1.0.101'));

        // And then once only, as before.
        file_put_contents($base.'/public/.htaccess', self::SHIPPED_NEW);
        $this->travel(2)->hours();
        AppUpdateService::finishUpdate();
        $this->assertSame(self::SHIPPED_NEW, file_get_contents($base.'/public/.htaccess'));
    }

    public function test_a_file_an_older_updater_replaced_that_nobody_edited_stays_replaced(): void
    {
        $base = $this->scratchInstall([
            'config/self-update.php' => $this->versionFile('v1.0.101'),
            'public/.htaccess' => self::SHIPPED_NEW,
            self::MANIFEST => $this->manifest(true),
            'storage/app/update-backup/v1.0.100/public/.htaccess' => self::SHIPPED_OLD,
            'storage/app/update-backup/v1.0.100.json' => json_encode(['from' => 'v1.0.100', 'to' => 'v1.0.101', 'at' => date('c'), 'done' => true, 'replaced' => ['public/.htaccess'], 'added' => []]),
        ]);
        config(['self-update.version_installed' => 'v1.0.101']);

        AppUpdateService::finishUpdate();

        $this->assertSame(self::SHIPPED_NEW, file_get_contents($base.'/public/.htaccess'));
        $this->assertSame([], OwnersFiles::lastKept(storage_path('app/update-backup'), 'v1.0.101'));
    }

    /** The list in the app is up to date: every watched file's content as it is now is its last entry. */
    public function test_the_apps_own_list_knows_the_files_as_they_are(): void
    {
        $real = dirname(__DIR__, 2);
        $list = json_decode((string) file_get_contents($real.'/'.self::MANIFEST), true);

        foreach (OwnersFiles::PATHS as $path) {
            $this->assertSame(hash_file('sha256', $real.'/'.$path), end($list[$path])['sha256'] ?? null,
                "{$path} changed: run php artisan app:shipped-files and commit resources/data/shipped-files.json");
        }
    }

    private function ltr(string $text): string
    {
        return '<bdi dir="ltr">'.e($text).'</bdi>';
    }

    private function appUpdatePage()
    {
        $admin = $this->createOwner(true);

        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin)->get(route('admin.app_update'))->assertOk();
    }
}
