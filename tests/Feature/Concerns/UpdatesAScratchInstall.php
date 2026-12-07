<?php

namespace Tests\Feature\Concerns;

use App\Services\AppUpdateService;
use Codedge\Updater\UpdaterManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * A whole update, from asking GitHub to the migrations, with nothing real in it: a small install in
 * a folder of its own stands in as base_path(), GitHub is faked, and the release it offers is a
 * small zip built here. Nothing outside the folder is written and nothing leaves the machine
 * (Http::preventStrayRequests()). A test double of the service must come from scratchService():
 * the real cache clears empty the checkout's compiled views.
 */
trait UpdatesAScratchInstall
{
    /** The scratch install's folder, and the folder its downloads go to. */
    protected string $install;

    protected string $downloads;

    /** What GitHub is asked for, in order: 'releases' or 'download'. */
    protected array $asked = [];

    /**
     * An install on v1.0.100 laid out as the app, as base_path() for the rest of the test.
     *
     * @param  array<string, string>  $files  more files, or other contents, by relative path
     */
    protected function scratchInstall(array $files = []): string
    {
        // realpath: macOS's temp folder is reached through a link, and the paths are compared.
        $root = realpath(sys_get_temp_dir()).'/app-update-scratch-'.bin2hex(random_bytes(6));
        $this->install = $root.'/install';
        $this->downloads = $root.'/downloads';
        File::ensureDirectoryExists($this->downloads);

        $this->writeFiles($this->install, $files + [
            '.env' => "APP_KEY=base64:secret\n",
            'artisan' => 'artisan of v1.0.100',
            'composer.json' => '{"require":{"php":"^8.2"}}',
            'app/Kept.php' => '<?php // the same in both',
            'app/Changed.php' => '<?php // v1.0.100',
            'app/Gone.php' => '<?php // only in v1.0.100',
            'config/self-update.php' => $this->versionFile('v1.0.100'),
            'public/index.php' => '<?php // v1.0.100',
            'routes/web.php' => '<?php // v1.0.100',
            'vendor/autoload.php' => '<?php // v1.0.100',
            'bootstrap/cache/config.php' => '<?php return []; // cached by the install',
            'storage/app/public/flyer.txt' => 'an upload',
            'storage/fonts.json' => '{"of":"v1.0.100"}',
        ]);
        File::ensureDirectoryExists($this->install.'/database/migrations');

        // A file of the app that every page inlines, read once a process: read now, or a test that
        // opens a page passes only where another test has opened one before it.
        consent_state_script();

        $real = base_path();
        $this->app->setBasePath($this->install);
        $this->beforeApplicationDestroyed(function () use ($root, $real) {
            $this->app->setBasePath($real);
            foreach (File::allDirectories($root) as $folder) {
                @chmod($folder, 0755);
            }
            File::deleteDirectory($root);
        });

        config([
            'app.is_nexus' => false,
            'app.is_testing' => false,
            'app.hosted' => false,
            'app.url' => config('app.url') ?: 'http://localhost',
            'self-update.version_installed' => 'v1.0.100',
            'self-update.finish_updates' => true,
            'self-update.repository_types.github.download_path' => $this->downloads,
        ]);

        Storage::fake(config('filesystems.default'));
        Http::preventStrayRequests();
        // The website's PHP has been seen, so the command line does not have to guess it.
        Cache::put(AppUpdateService::PHP_SEEN_KEY.'web', PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION, 600);
        $this->scratchService();

        return $this->install;
    }

    /** The service with its cache clears counted, not run (they reach the checkout's own). */
    protected function scratchService(?AppUpdateService $service = null): AppUpdateService
    {
        $service ??= new class extends AppUpdateService
        {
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
     * A release, as the files its zip holds.
     *
     * @param  array<string, string|null>  $files  more files, other contents, or null to leave one out
     * @return array<string, string>
     */
    protected function releaseFiles(string $version, array $files = []): array
    {
        return array_filter($files + [
            'artisan' => 'artisan of '.$version,
            'composer.json' => '{"require":{"php":"^8.2"}}',
            'app/Kept.php' => '<?php // the same in both',
            'app/Changed.php' => '<?php // '.$version,
            'app/Added/New.php' => '<?php // new in '.$version,
            'config/self-update.php' => $this->versionFile($version),
            'database/migrations/2026_12_06_999999_app_update_scratch.php' => $this->migration('app_update_scratch'),
            'public/index.php' => '<?php // '.$version,
            'routes/web.php' => '<?php // '.$version,
            'vendor/autoload.php' => '<?php // '.$version,
            'storage/fonts.json' => json_encode(['of' => $version]),
        ], fn ($contents) => $contents !== null);
    }

    /**
     * Publishes the release on the faked GitHub, newest first as GitHub lists them.
     *
     * @param  array<string, string|null>  $files  see releaseFiles()
     * @param  array<string, mixed>  $asset  what GitHub says of the zip instead of the truth
     * @param  string|null  $download  what the download answers instead of the zip
     * @param  int  $status  the status the download answers with
     */
    protected function publishRelease(string $version = 'v1.0.101', array $files = [], array $asset = [], ?string $download = null, int $status = 200): void
    {
        $zip = $this->zip($this->releaseFiles($version, $files));
        $name = $asset['name'] ?? 'eventschedule.zip';
        $releases = [[
            'tag_name' => $version,
            'zipball_url' => 'https://api.github.com/zipball',
            'assets' => [$asset + [
                'name' => $name,
                'size' => strlen($zip),
                'digest' => 'sha256:'.hash('sha256', $zip),
                'browser_download_url' => 'https://github.com/eventschedule/eventschedule/releases/download/'.$version.'/'.$name,
            ]],
        ], ['tag_name' => 'v1.0.100', 'zipball_url' => '', 'assets' => []]];

        Http::fake([
            'api.github.com/repos/*/releases*' => function () use ($releases) {
                $this->asked[] = 'releases';

                return Http::response($releases);
            },
            'github.com/*/releases/download/*' => function () use ($zip, $download, $status) {
                $this->asked[] = 'download';

                return Http::response($download ?? $zip, $status);
            },
        ]);
    }

    protected function runUpdate(bool $forConsole = true, ?\Closure $onStep = null): array
    {
        // Never the checkout the tests run in.
        $this->assertSame($this->install, base_path());

        return app(AppUpdateService::class)->performUpdate(app(UpdaterManager::class), $forConsole, $onStep);
    }

    /** Every file of the install and its contents, for "nothing changed"; $but: folders left out. */
    protected function installedFiles(array $but = ['storage/app/update-backup']): array
    {
        $files = [];

        foreach (File::allFiles($this->install, true) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (! collect($but)->contains(fn ($folder) => str_starts_with($path, $folder.'/'))) {
                $files[$path] = $file->getContents();
            }
        }
        ksort($files);

        return $files;
    }

    protected function versionFile(string $version): string
    {
        return "<?php\n\nreturn [\n    'version_installed' => env('SELF_UPDATER_VERSION_INSTALLED', '".$version."'),\n];\n";
    }

    /** A migration that only writes a row, so the test's transaction still rolls it back. */
    protected function migration(string $key): string
    {
        return "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\DB;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        DB::table('settings')->insert(['key' => '".$key."', 'value' => '1']);\n    }\n};\n";
    }

    /** @param  array<string, string>  $files */
    protected function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'app-update-release');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /** @param  array<string, string>  $files */
    protected function writeFiles(string $folder, array $files): void
    {
        foreach ($files as $path => $contents) {
            File::ensureDirectoryExists(dirname($folder.'/'.$path));
            file_put_contents($folder.'/'.$path, $contents);
        }
    }
}
