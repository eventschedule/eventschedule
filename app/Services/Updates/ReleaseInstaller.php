<?php

namespace App\Services\Updates;

/**
 * Puts an unpacked release in the place of the version that is installed: works out which files
 * differ, keeps a copy of every one it will replace, copies the release's over them, and if that
 * fails part way puts the copies back and removes what it had added.
 *
 * Plain PHP from the first file replaced to the last, and nothing is loaded in between: this code
 * runs while the app's own files, the framework's among them, change under it.
 *
 * Only a file that differs is written, so most of a release (the packages in vendor/) is left
 * alone and the app is half one version and half the other for seconds, not a minute. The file
 * that says which version is installed goes last: until it is in, the install still says the old
 * version and still offers the update. Nothing an install has that a release does not is deleted,
 * and a .htaccess or public/.user.ini its owner edited is not written (OwnersFiles): kept().
 */
final class ReleaseInstaller
{
    /** Where the version is said; the last file to be replaced. */
    private const VERSION_FILE = 'config/self-update.php';

    /** backUp() says it is still at work after this many files kept. */
    public const HEARD_EVERY = 100;

    /** Told every HEARD_EVERY files backUp() keeps. */
    private ?\Closure $heard = null;

    /** @var list<array{path: string, replaces: bool}>|null the files to write, in order */
    private ?array $plan = null;

    /** @var list<string> the owner's edited files the plan leaves alone (OwnersFiles) */
    private array $kept = [];

    /** @var list<string> the folders that were made for new files */
    private array $madeFolders = [];

    /** The folder the replaced files are kept in, and the list beside it. */
    private ?string $backup = null;

    /** @var array{from?: string, to?: string, at?: string, done?: bool, replaced: list<string>, added: list<string>} */
    private array $record = ['replaced' => [], 'added' => []];

    private bool $copying = false;

    /**
     * @param  string  $base  the install
     * @param  string  $release  the unpacked release
     * @param  list<string>  $excluded  folders of the install a release never writes into
     * @param  string  $backups  the folder the copies of replaced files are kept in
     */
    public function __construct(
        private readonly string $base,
        private readonly string $release,
        private readonly array $excluded,
        private readonly string $backups,
    ) {}

    /**
     * The release's files that are not in the install as they are, in the order they are copied:
     * the packages, their autoloader, the app, and last the version.
     *
     * @return list<array{path: string, replaces: bool}>
     */
    public function plan(): array
    {
        if ($this->plan !== null) {
            return $this->plan;
        }

        $excluded = array_map(fn ($folder) => trim((string) $folder, '/').'/', $this->excluded);
        $length = strlen(rtrim($this->release, '/')) + 1;
        $plan = [];
        $owners = OwnersFiles::in($this->release);

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->release, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), $length));

            if ($file->isLink() || ! $file->isFile() || ! self::belongsToTheApp($path, $excluded)) {
                continue;
            }

            $installed = $this->base.'/'.$path;

            if ($this->same($file->getPathname(), $installed)) {
                continue;
            }

            if ($owners->isEdited($path, $installed)) {
                $this->kept[] = $path;
            } else {
                $plan[] = ['path' => $path, 'replaces' => is_file($installed)];
            }
        }

        usort($plan, fn ($a, $b) => [self::turn($a['path']), $a['path']] <=> [self::turn($b['path']), $b['path']]);

        return $this->plan = $plan;
    }

    /**
     * The owner's edited files that differ from the release's and are not written.
     *
     * @return list<string>
     */
    public function kept(): array
    {
        $this->plan();

        return $this->kept;
    }

    /** The first file that could not be written, so it can be said before anything is replaced. */
    public function firstBlocked(): ?string
    {
        foreach ($this->plan() as ['path' => $path, 'replaces' => $replaces]) {
            $target = $this->base.'/'.$path;

            if ($replaces ? ! is_writable($target) : ! $this->canBeAdded($target)) {
                return $target;
            }
        }

        return null;
    }

    /** Free disk space the copies of replaced files and the new files take, in bytes. */
    public function bytesNeeded(): int
    {
        $bytes = 0;

        foreach ($this->plan() as ['path' => $path, 'replaces' => $replaces]) {
            $bytes += $replaces ? (int) filesize($this->base.'/'.$path) : 0;
            $bytes += (int) filesize($this->release.'/'.$path);
        }

        return $bytes;
    }

    /**
     * Keeps a copy of every file that will be replaced, laid out as the install is, in a folder
     * named for the version they are, and beside it a list of what was replaced and what is new.
     * Only the last update's is kept. Throws when it cannot be made.
     *
     * An update that was killed half way left its own: those are the files that were there before
     * it, so they are kept, and what it had already copied in is never taken for the old version's.
     *
     * A large release on a slow disk takes minutes to keep, and an update that says nothing for long
     * is taken for killed (AppUpdateService::takeOverKilled()): $heard is told every HEARD_EVERY files.
     *
     * @param  \Closure(): void|null  $heard
     */
    public function backUp(string $from, string $to, ?\Closure $heard = null): void
    {
        $this->heard = $heard;
        $name = preg_replace('/[^A-Za-z0-9._-]/', '', $from) ?: 'previous';
        $this->backup = $this->backups.'/'.$name;
        $this->record = ['from' => $from, 'to' => $to, 'at' => date('c'), 'done' => false, 'replaced' => [], 'added' => []];

        if (($unfinished = $this->unfinished($from)) !== null) {
            $this->record['replaced'] = $unfinished['replaced'];
            $this->record['added'] = $unfinished['added'];
        } else {
            self::deleteFolder($this->backup);

            // One that an update run as another user made may not go: a new one is made beside it.
            if (file_exists($this->backup)) {
                $this->backup .= '-'.date('YmdHis');
            }
        }

        try {
            $this->keepReplaced();
        } catch (\Throwable $e) {
            // Half a copy is of no use, and may be what fills the disk; a killed update's is the
            // only copy of what was there.
            if ($unfinished === null) {
                self::deleteFolder($this->backup);
            }

            throw $e;
        }

        foreach (glob($this->backups.'/*') ?: [] as $other) {
            if ($other !== $this->backup && $other !== $this->backup.'.json') {
                is_dir($other) && ! is_link($other) ? self::deleteFolder($other) : @unlink($other);
            }
        }
    }

    /**
     * The update that put this version in, from what it kept (backUp()), or null: of the first line
     * or two of its record alone, which goes on to list every file.
     *
     * @return array{from: string, at: string}|null
     */
    public static function updateTo(string $version, string $backups): ?array
    {
        foreach (glob($backups.'/*.json') ?: [] as $record) {
            $head = (string) @file_get_contents($record, length: 1000);
            $said = fn (string $key) => preg_match('/"'.$key.'": "([^"]+)"/', $head, $m) === 1 ? $m[1] : '';

            if ($version !== '' && $said('to') === $version && $said('from') !== '') {
                return ['from' => $said('from'), 'at' => $said('at')];
            }
        }

        return null;
    }

    private function keepReplaced(): void
    {
        $this->makeFolder($this->backup);
        $replaced = array_flip($this->record['replaced']);
        $added = array_flip($this->record['added']);
        $kept = 0;

        foreach ($this->plan() as ['path' => $path, 'replaces' => $replaces]) {
            if (isset($replaced[$path]) || isset($added[$path])) {
                continue;
            }

            if ($this->heard !== null && ++$kept % self::HEARD_EVERY === 0) {
                ($this->heard)();
            }

            if ($replaces) {
                $this->makeFolder(dirname($this->backup.'/'.$path));
                $this->copyFile($this->base.'/'.$path, $this->backup.'/'.$path);
            }

            $this->record[$replaces ? 'replaced' : 'added'][] = $path;
        }

        if (! $this->writeRecord()) {
            throw new \RuntimeException('Could not write '.$this->backup.'.json');
        }
    }

    /**
     * What an update from this version that never ended replaced and added, or null.
     *
     * @return array{replaced: list<string>, added: list<string>}|null
     */
    private function unfinished(string $from): ?array
    {
        $record = json_decode((string) @file_get_contents($this->backup.'.json'), true);

        return is_array($record) && ($record['done'] ?? true) === false && ($record['from'] ?? null) === $from
            && is_array($record['replaced'] ?? null) && is_array($record['added'] ?? null) && is_dir((string) $this->backup)
            ? ['replaced' => $record['replaced'], 'added' => $record['added']]
            : null;
    }

    private function writeRecord(): bool
    {
        $written = @file_put_contents($this->backup.'.json', (string) json_encode($this->record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
        $this->likeItsFolder($this->backup.'.json');

        return $written;
    }

    /**
     * Copies the release in. Whatever stops it (a file it may not write, a full disk, PHP itself),
     * the files that were there are put back first; then it throws, saying whether they all were.
     *
     * @param  \Closure(): void|null  $makeRoom  asked once when putting them back fails too: a full
     *                                           disk that stopped the copy stops that as well
     */
    public function copyIn(?\Closure $makeRoom = null): void
    {
        if ($this->backup === null) {
            throw new \LogicException('Nothing is replaced before it is backed up.');
        }

        // Loaded now: what it would be loaded from is about to change.
        class_exists(UpdateStopped::class);

        // A fatal error skips every catch. A kill skips this too; then the version file is still
        // the old one, so the update is offered again, and running it again completes it.
        register_shutdown_function(function () {
            if ($this->copying) {
                $this->rollBack();
            }
        });

        $this->copying = true;

        try {
            foreach ($this->plan() as ['path' => $path, 'replaces' => $replaces]) {
                $target = $this->base.'/'.$path;
                $this->makeFolder(dirname($target), remember: true);
                $this->copyFile($this->release.'/'.$path, $target);

                if (! $replaces) {
                    $this->readAsItsFolder($target, 0444);
                }
            }
        } catch (\Throwable $e) {
            $left = $this->rollBack();

            if ($left !== [] && $makeRoom !== null) {
                $makeRoom();
                $left = $this->rollBack();
            }

            throw $left === []
                ? new UpdateStopped('messages.app_update_rolled_back', 'Copying the new version in failed ('.$e->getMessage().'), so the files that were there were put back.')
                : new UpdateStopped('messages.app_update_roll_back_failed', 'Copying the new version in failed ('.$e->getMessage().'), and '.count($left).' of the files that were there could not be put back, the first '.$left[0].'. They are in '.$this->backup.': copy what is in it over '.$this->base.'.', ['folder' => 'storage/app/update-backup/'.basename($this->backup)]);
        }

        $this->copying = false;
        $this->record['done'] = true;
        $this->writeRecord();
        $this->forgetCompiled();
    }

    /**
     * Puts back every file an update replaces and removes every one it adds, whether or not it got
     * as far as that one.
     *
     * @return list<string> the files that could not be
     */
    private function rollBack(): array
    {
        $this->copying = false;
        $left = [];

        // First, because it frees what the copies may need.
        foreach ($this->record['added'] as $path) {
            if (is_file($this->base.'/'.$path) && ! @unlink($this->base.'/'.$path)) {
                $left[] = $path;
            }
        }

        foreach ($this->record['replaced'] as $path) {
            try {
                if (! $this->same($this->backup.'/'.$path, $this->base.'/'.$path)) {
                    $this->copyFile($this->backup.'/'.$path, $this->base.'/'.$path);
                }
            } catch (\Throwable $e) {
                $left[] = $path;
            }
        }

        foreach (array_reverse($this->madeFolders) as $folder) {
            @rmdir($folder);
        }

        // Not all back: the copies are kept as they are for whoever puts the rest back by hand.
        if ($left === []) {
            $this->record['done'] = true;
            $this->writeRecord();
        }

        return $left;
    }

    /**
     * A server set never to look at its files again (opcache.validate_timestamps=0) would go on
     * running the old ones; when it is the one updating, it is told.
     */
    private function forgetCompiled(): void
    {
        if (! function_exists('opcache_invalidate')) {
            return;
        }

        foreach ($this->plan() as ['path' => $path]) {
            if (str_ends_with($path, '.php')) {
                @opcache_invalidate($this->base.'/'.$path, true);
            }
        }
    }

    /** @param  list<string>  $excluded */
    private static function belongsToTheApp(string $path, array $excluded): bool
    {
        // The install's own settings, and a folder at the top that starts with a dot (.git, an
        // editor's), are nobody's to replace.
        if ($path === '.env' || preg_match('#^\.[^/]+/#', $path) === 1) {
            return false;
        }

        foreach ($excluded as $folder) {
            if (str_starts_with($path, $folder)) {
                return false;
            }
        }

        return true;
    }

    private static function turn(string $path): int
    {
        return match (true) {
            $path === self::VERSION_FILE => 3,
            ! str_starts_with($path, 'vendor/') => 2,
            $path === 'vendor/autoload.php', str_starts_with($path, 'vendor/composer/') => 1,
            default => 0,
        };
    }

    private function same(string $one, string $two): bool
    {
        return is_file($two) && filesize($one) === filesize($two) && @hash_file('xxh128', $one) === @hash_file('xxh128', $two);
    }

    /** A file that is not there can be made: nothing else is in its place, and its folder can be written. */
    private function canBeAdded(string $target): bool
    {
        if (file_exists($target) || is_link($target)) {
            return false;
        }

        for ($folder = dirname($target); strlen($folder) >= strlen($this->base); $folder = dirname($folder)) {
            if (file_exists($folder)) {
                return is_dir($folder) && is_writable($folder);
            }
        }

        return false;
    }

    private function makeFolder(string $folder, bool $remember = false): void
    {
        if (is_dir($folder)) {
            return;
        }

        $this->makeFolder(dirname($folder), $remember);

        if (! @mkdir($folder) && ! is_dir($folder)) {
            throw new \RuntimeException('Could not make the folder '.$folder);
        }

        $this->likeItsFolder($folder);

        if ($remember) {
            $this->madeFolders[] = $folder;
            $this->readAsItsFolder($folder, 0555);
        }
    }

    private function copyFile(string $from, string $to): void
    {
        $new = ! file_exists($to);

        if (! @copy($from, $to)) {
            throw new \RuntimeException('Could not write '.$to.': '.(error_get_last()['message'] ?? 'unknown error'));
        }

        clearstatcache(true, $to);

        if (filesize($to) !== filesize($from)) {
            throw new \RuntimeException('Could not write all of '.$to);
        }

        if ($new) {
            $this->likeItsFolder($to);
        }
    }

    /** Run as root, what is new belongs to whoever its folder belongs to, not to root. */
    private function likeItsFolder(string $path): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            @chown($path, (int) fileowner(dirname($path)));
            @chgrp($path, (int) filegroup(dirname($path)));
        }
    }

    /**
     * A cron job's user may keep what it makes to itself (a umask of 077), and the website, which
     * is another user, then cannot read the file the new version loads: what is new is as readable
     * as the folder it is in, and no more. Never under storage, which holds what is the install's own.
     */
    private function readAsItsFolder(string $path, int $bits): void
    {
        if (str_starts_with($path, $this->base.'/storage/') || ! function_exists('chmod')) {
            return;
        }

        $mode = (int) @fileperms($path) & 0777;
        $read = $mode | ((int) @fileperms(dirname($path)) & $bits);

        if ($mode !== 0 && $read !== $mode) {
            @chmod($path, $read);
        }
    }

    /** Never through a link. */
    private static function deleteFolder(string $folder): void
    {
        if (is_link($folder) || ! is_dir($folder)) {
            return;
        }

        foreach (@scandir($folder) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $path = $folder.'/'.$name;
                is_dir($path) && ! is_link($path) ? self::deleteFolder($path) : @unlink($path);
            }
        }

        @rmdir($folder);
    }
}
