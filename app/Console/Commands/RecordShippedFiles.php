<?php

namespace App\Console\Commands;

use App\Services\Updates\OwnersFiles;
use Illuminate\Console\Command;

/**
 * Adds the content the owner's files (.htaccess, public/.htaccess, public/.user.ini) have now to
 * resources/data/shipped-files.json, the list an update tells an untouched file from an edited one
 * by (OwnersFiles). Run in the commit that changes one of them, as sitemap:lastmod is for a
 * marketing page: AppUpdateKeepsOwnersFilesTest fails the build otherwise, and an install of the
 * release would take the new content for its owner's and keep it.
 *
 * The new content is marked `after` the version this checkout says is installed, which is the last
 * release before the one that will ship it. Never run by the scheduler.
 */
class RecordShippedFiles extends Command
{
    protected $signature = 'app:shipped-files';

    protected $description = 'Record the content of .htaccess and public/.user.ini in resources/data/shipped-files.json';

    public function handle(): int
    {
        $file = base_path(OwnersFiles::MANIFEST);
        $list = json_decode((string) @file_get_contents($file), true) ?: [];
        $after = (string) config('self-update.version_installed');

        foreach (OwnersFiles::PATHS as $path) {
            $hash = hash_file('sha256', base_path($path));
            $entries = $list[$path] ?? [];

            if ((end($entries)['sha256'] ?? null) !== $hash) {
                $entries[] = ['sha256' => $hash, 'after' => $after];
                $this->line($path.' recorded, after '.$after);
            }

            $list[$path] = $entries;
        }

        file_put_contents($file, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        return self::SUCCESS;
    }
}
