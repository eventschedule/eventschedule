<?php

namespace App\Services\Updates;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Downloads a release and unpacks it, and lets it go no further unless it is whole and is the
 * release it should be: the size and the SHA-256 GitHub gives, a zip that opens, and in it the app
 * at the version that was asked for. Nothing of the install is touched.
 *
 * Each download has a folder of its own that only this user can open, gone when the update ends.
 * The updater package uses one fixed name in the download folder (/tmp) and takes whatever is
 * already there for the release, without downloading: what a stopped update left half unpacked was
 * installed by the next one.
 */
final class ReleaseDownload
{
    private const PREFIX = 'eventschedule-update-';

    /** What every release holds, now and later: an install reads the NEXT one with the code it has. */
    private const HOLDS = ['artisan', 'vendor/autoload.php', 'config/self-update.php'];

    /** A folder a killed update left behind is removed by the next one after this long. */
    private const LEFT_BEHIND_SECONDS = 7200;

    private function __construct(private readonly string $folder) {}

    /**
     * A new folder for one download, in the first of these folders that can be written.
     *
     * @param  list<string>  $parents
     */
    public static function in(array $parents): self
    {
        foreach ($parents as $parent) {
            $parent = rtrim($parent, '/');

            if ($parent === '' || (! @is_dir($parent) && ! @mkdir($parent, 0755, true)) || ! @is_writable($parent)) {
                continue;
            }

            self::removeLeftBehind($parent);
            $folder = $parent.'/'.self::PREFIX.bin2hex(random_bytes(8));

            if (@mkdir($folder, 0700)) {
                return new self($folder);
            }
        }

        throw new UpdateStopped('messages.app_update_download_failed', 'There is no folder to download to: none of '.implode(', ', $parents).' can be written. Set SELF_UPDATER_DOWNLOAD_PATH in .env to one that can.');
    }

    /**
     * The release, downloaded, checked and unpacked; or UpdateStopped, with nothing left behind.
     *
     * @param  array<string, string>  $headers
     */
    public function fetch(PublishedRelease $release, array $headers, UpdateProgress $progress): FetchedRelease
    {
        try {
            $archive = $this->folder.'/release.zip';
            $progress->step('downloading');
            $this->download($release, $archive, $headers, $progress);
            $progress->step('verifying');
            $this->checkArchive($release, $archive);

            return new FetchedRelease($this->unpack($release, $archive), $this->discard(...));
        } catch (\Throwable $e) {
            $this->discard();

            throw $e;
        }
    }

    public function discard(): void
    {
        self::deleteFolder($this->folder);
    }

    /** @param  array<string, string>  $headers */
    private function download(PublishedRelease $release, string $archive, array $headers, UpdateProgress $progress): void
    {
        if ($release->url === '') {
            throw new UpdateStopped('messages.app_update_download_failed', $release->version.' has no zip to download yet. Try again in a few minutes.');
        }

        try {
            $response = Http::withHeaders($headers)
                ->connectTimeout(30)
                ->timeout(max(1, (int) config('self-update.download_timeout', 1800)))
                // A connection that goes quiet is given up on long before the time is out.
                ->withOptions(['sink' => $archive, 'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 60]])
                ->withOptions(['progress' => fn ($total, $done) => $done > 0 && $progress->downloaded((int) $done, (int) $total ?: $release->size)])
                ->get($release->url);
        } catch (ConnectionException $e) {
            throw new UpdateStopped('messages.app_update_download_failed', 'Downloading '.$release->url.' failed: '.$e->getMessage());
        }

        if (! $response->successful()) {
            throw new UpdateStopped('messages.app_update_download_failed', 'Downloading '.$release->url.' failed: the server answered '.$response->status().'.');
        }
    }

    private function checkArchive(PublishedRelease $release, string $archive): void
    {
        clearstatcache(true, $archive);
        $size = (int) @filesize($archive);

        if ($release->size > 0 && $size !== $release->size) {
            throw $this->damaged('It is '.$size.' bytes long and should be '.$release->size.'.');
        }

        if ($release->sha256 !== '' && ! hash_equals($release->sha256, (string) @hash_file('sha256', $archive))) {
            throw $this->damaged('Its SHA-256 is not the one GitHub gives for '.$release->name.'.');
        }
    }

    /** The folder the app is in: the zip's own top, or the one folder a source archive wraps it in. */
    private function unpack(PublishedRelease $release, string $archive): string
    {
        $zip = new \ZipArchive;

        // Not CHECKCONS: what the zip should be is its SHA-256's to say, and a library stricter than
        // the tool that made it would leave every install unable to take any release.
        if (($opened = @$zip->open($archive)) !== true) {
            throw $this->damaged('It does not open as a zip (error '.$opened.').');
        }

        $folder = $this->folder.'/release';
        $unpacked = @mkdir($folder, 0700) && @$zip->extractTo($folder);
        $zip->close();

        if (! $unpacked) {
            throw new UpdateStopped('messages.app_update_download_failed', 'The release could not be unpacked in '.$folder.': the disk may be full.');
        }

        @unlink($archive);

        if (! is_file($folder.'/artisan') && count($inside = glob($folder.'/*') ?: []) === 1 && is_dir($inside[0])) {
            $folder = $inside[0];
        }

        self::assertHolds($folder, $release->version);

        return $folder;
    }

    /** Throws unless the folder holds the app at $version: that is what replaces an install. */
    public static function assertHolds(string $folder, string $version): void
    {
        foreach (self::HOLDS as $file) {
            if ($folder === '' || ! is_file($folder.'/'.$file)) {
                throw new UpdateStopped('messages.app_update_download_damaged', 'What was downloaded is not a release of the app: it holds no '.$file.'.');
            }
        }

        $found = self::versionIn((string) file_get_contents($folder.'/config/self-update.php'));

        if ($found === null || ltrim($found, 'vV') !== ltrim(trim($version), 'vV')) {
            throw new UpdateStopped('messages.app_update_download_damaged', 'What was downloaded says it is version '.($found ?? 'unknown').', not '.$version.'.');
        }
    }

    /**
     * The version a release's config/self-update.php says it is, read without running the file. A
     * release whose file this cannot read is one no install will take: AppUpdateEndToEndTest reads
     * this app's own.
     */
    public static function versionIn(string $source): ?string
    {
        return preg_match("/'version_installed'\s*=>\s*(?:env\(\s*'[^']*'\s*,\s*)?'([^']+)'/", $source, $match) === 1 ? $match[1] : null;
    }

    private function damaged(string $how): UpdateStopped
    {
        return new UpdateStopped('messages.app_update_download_damaged', 'The download is damaged. '.$how);
    }

    private static function removeLeftBehind(string $parent): void
    {
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;

        foreach (glob($parent.'/'.self::PREFIX.'*', GLOB_ONLYDIR) ?: [] as $folder) {
            if (! is_link($folder) && ($uid === null || @fileowner($folder) === $uid) && time() - (int) @filemtime($folder) > self::LEFT_BEHIND_SECONDS) {
                self::deleteFolder($folder);
            }
        }
    }

    /** Plain PHP, and never through a link: it also runs after the app's own files were replaced. */
    private static function deleteFolder(string $folder): void
    {
        if (is_link($folder) || ! is_dir($folder)) {
            return;
        }

        foreach (@scandir($folder) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $folder.'/'.$name;
            is_dir($path) && ! is_link($path) ? self::deleteFolder($path) : @unlink($path);
        }

        @rmdir($folder);
    }
}
