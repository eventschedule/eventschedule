<?php

namespace App\Services\Updates;

/**
 * The files an install's owner may have edited by hand and an update must not take from them: the
 * two .htaccess files and public/.user.ini (a RewriteBase for an install in a folder, an https
 * redirect, a larger upload size).
 *
 * Which content is the app's own is known from resources/data/shipped-files.json: every content
 * each of them has had, oldest first, each with `after`, the last release before the one that first
 * shipped it (null: before the first). `php artisan app:shipped-files` adds the content a file has
 * now, and AppUpdateKeepsOwnersFilesTest fails the build when it was not run. A file whose content
 * is in that list is untouched and is replaced like any other; one whose content is not is the
 * owner's, and stays. The release's own copy is then left in storage/app/update-backup/new-files,
 * and the owner is told which file was kept, where the new one is, and, when this release changed
 * that file, that their copy lacks the change, which may be a security fix.
 *
 * The list is read from the RELEASE being installed, which knows every version before it; a release
 * without one (from before it) takes nothing for the owner's. The update to the first version that
 * has this class is made by the updater before it, which replaced the file anyway:
 * restoreAfterOldUpdater() puts the owner's copy back from what that update kept, from the next
 * process (AppUpdateService::finishUpdate()).
 *
 * Plain PHP, and nothing else loaded: ReleaseInstaller asks it while the app's files change.
 */
final class OwnersFiles
{
    /** The files an owner edits, relative to the install. */
    public const PATHS = ['.htaccess', 'public/.htaccess', 'public/.user.ini'];

    /** Where the list lives, relative to the install (or to an unpacked release). */
    public const MANIFEST = 'resources/data/shipped-files.json';

    /** The release's copies of the files that were kept, under the backups folder. */
    public const NEW_FILES = 'new-files';

    /** What the last update kept, under the backups folder. Its keys are not an update record's (ReleaseInstaller::updateTo()). */
    public const RECORD = 'kept-files.json';

    /**
     * @param  array<string, list<array{sha256?: string, after?: ?string}>>  $shipped
     */
    private function __construct(private readonly array $shipped) {}

    /** The list in $folder (an install or an unpacked release); an empty one when there is none. */
    public static function in(string $folder): self
    {
        $list = json_decode((string) @file_get_contents(rtrim($folder, '/').'/'.self::MANIFEST), true);

        return new self(is_array($list) ? array_filter($list, 'is_array') : []);
    }

    /** Whether $path is one of the owner's files and its content $file is none a release shipped. */
    public function isEdited(string $path, string $file): bool
    {
        return in_array($path, self::PATHS, true) && ($this->shipped[$path] ?? []) !== [] && is_file($file) && ! $this->isShipped($path, $file);
    }

    /** Whether $file, which is $path in an install or a release, is as some release shipped it. */
    public function isShipped(string $path, string $file): bool
    {
        $hash = is_file($file) ? @hash_file('sha256', $file) : false;

        return $hash !== false && in_array($hash, array_column($this->shipped[$path] ?? [], 'sha256'), true);
    }

    /**
     * Whether the release's $file (its $path) is not what version $installed shipped: then an owner's
     * copy kept in its place lacks a change this update makes. True when that cannot be told.
     */
    public function changedSince(string $path, string $file, string $installed): bool
    {
        $then = null;

        foreach ($this->shipped[$path] ?? [] as $entry) {
            $after = $entry['after'] ?? null;

            if ($after === null || version_compare(ltrim((string) $after, 'v'), ltrim($installed, 'v'), '<')) {
                $then = $entry['sha256'] ?? null;
            }
        }

        return $then === null || $then !== @hash_file('sha256', $file);
    }

    /**
     * Leaves the release's copies of the files the update kept in the backups folder and says so for
     * the App Update page (lastKept()). Run once the copy went through.
     *
     * @param  list<string>  $kept  the owner's files the update did not write
     * @return list<array{path: string, changed: bool, copy: string}> what to tell the owner
     */
    public function record(array $kept, string $release, string $backups, string $installed, string $version): array
    {
        $said = [];

        foreach ($kept as $path) {
            $copy = $backups.'/'.self::NEW_FILES.'/'.$path;

            if (! is_dir(dirname($copy))) {
                @mkdir(dirname($copy), 0755, true);
            }

            @copy($release.'/'.$path, $copy);
            $said[] = ['path' => $path, 'changed' => $this->changedSince($path, $release.'/'.$path, $installed), 'copy' => self::relative($copy)];
        }

        if ($said !== []) {
            self::writeRecord($backups, $version, $said);
        }

        return $said;
    }

    /**
     * What the update that put $version in kept of the owner's files, for the App Update page; empty
     * when it kept nothing, or the version here is another.
     *
     * @return list<array{path: string, changed: bool, copy: string, failed?: true, put_back?: true}>
     */
    public static function lastKept(string $backups, string $version): array
    {
        $record = json_decode((string) @file_get_contents($backups.'/'.self::RECORD), true);

        return is_array($record) && ($record['version'] ?? null) === $version && is_array($record['files'] ?? null)
            ? array_values(array_filter($record['files'], fn ($file) => is_array($file) && isset($file['path'], $file['copy'])))
            : [];
    }

    /**
     * The first update to a version with this class was made by the updater before it, which
     * replaced the owner's files with the rest and kept their copies in the backups folder. Puts each
     * back that the owner had edited and that is still as the update left it, the release's copy
     * beside the backup, and says so. The caller asks it once a version (AppUpdateService); a
     * record of what it put back for this version also stops it.
     *
     * One put back is marked `put_back`, so the page says it was replaced and then put back rather
     * than kept as it was. One that could not be put back (a file this process may not write) is said too, `failed`, with
     * `copy` the owner's own copy in the backup, and is tried again on the next call: the record
     * stops it only once nothing in it failed.
     *
     * @return list<array{path: string, changed: bool, copy: string, failed?: true, put_back?: true}> what was put back, or could not be
     */
    public static function restoreAfterOldUpdater(string $base, string $backups, string $version): array
    {
        $done = json_decode((string) @file_get_contents($backups.'/'.self::RECORD), true);
        $earlier = is_array($done) && ($done['version'] ?? null) === $version && is_array($done['files'] ?? null) ? $done['files'] : null;

        if ($version === '' || ($earlier !== null && array_filter($earlier, fn ($file) => is_array($file) && ! empty($file['failed'])) === [])) {
            return [];
        }

        // What an earlier call put back stays said; what failed is asked again below.
        $putBack = array_values(array_filter($earlier ?? [], fn ($file) => is_array($file) && empty($file['failed'])));

        foreach (glob($backups.'/*.json') ?: [] as $file) {
            $update = json_decode((string) @file_get_contents($file), true);

            if (! is_array($update) || ($update['to'] ?? null) !== $version || ($update['done'] ?? false) !== true || ! is_array($update['replaced'] ?? null)) {
                continue;
            }

            $owners = self::in($base);
            $kept = substr($file, 0, -strlen('.json'));
            $said = [];

            foreach (array_intersect(self::PATHS, $update['replaced']) as $path) {
                $installed = $base.'/'.$path;

                if (! $owners->isEdited($path, $kept.'/'.$path) || ! $owners->isShipped($path, $installed)) {
                    continue;
                }

                $copy = $backups.'/'.self::NEW_FILES.'/'.$path;
                @mkdir(dirname($copy), 0755, true);

                // copy() over a file keeps its mode, so what the update left is read as before.
                if (@copy($installed, $copy) && @copy($kept.'/'.$path, $installed)) {
                    $said[] = ['path' => $path, 'changed' => $owners->changedSince($path, $copy, (string) $update['from']), 'copy' => self::relative($copy), 'put_back' => true];
                } else {
                    $said[] = ['path' => $path, 'changed' => $owners->changedSince($path, $installed, (string) $update['from']), 'copy' => self::relative($kept.'/'.$path), 'failed' => true];
                }
            }

            // Written even when nothing is left to say: a failure said before, and mended since by
            // hand, is no longer said.
            if ($said !== [] || $earlier !== null) {
                self::writeRecord($backups, $version, [...$putBack, ...$said]);
            }

            return $said;
        }

        return [];
    }

    /** @param  list<array{path: string, changed: bool, copy: string, failed?: true, put_back?: true}>  $files */
    private static function writeRecord(string $backups, string $version, array $files): void
    {
        if (! is_dir($backups)) {
            @mkdir($backups, 0755, true);
        }

        @file_put_contents($backups.'/'.self::RECORD, (string) json_encode(['version' => $version, 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /** A path under storage/ as the owner reads it, from the install's folder. */
    private static function relative(string $path): string
    {
        $at = strrpos($path, '/storage/app/');

        return $at === false ? $path : substr($path, $at + 1);
    }
}
