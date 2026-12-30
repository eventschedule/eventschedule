<?php

namespace App\Services\Storage;

use App\Support\AfterCommit;
use Closure;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * The files of one save, which the database cannot take back: the new ones are stored before the
 * rows that name them are written, and the ones they replace go only once those rows are committed.
 * A save that fails between the two leaves the disk as it was.
 *
 * What it does not cover is a process killed in between: the new files are then left on the disk
 * with nothing naming them, and no picture anybody sees is missing.
 */
final class PendingFiles
{
    /** @var list<string> */
    private array $added = [];

    /** @var list<string> */
    private array $replaced = [];

    /** Store an upload under this name. False when the disk would not take it, which is reported. */
    public function add(UploadedFile $file, string $filename): bool
    {
        return $this->take($filename, fn () => StoredFiles::store($file, $filename));
    }

    /** The same for a file's contents. */
    public function put(string $contents, string $filename): bool
    {
        return $this->take($filename, fn () => StoredFiles::put($filename, $contents));
    }

    /** @param  Closure(): (string|bool)  $store */
    private function take(string $filename, Closure $store): bool
    {
        // Noted first: a disk that fills up half way leaves a part of the file.
        $this->added[] = $filename;

        try {
            if ($store() !== false) {
                return true;
            }

            report(new \RuntimeException("The disk did not take {$filename}."));
        } catch (Throwable $e) {
            report($e);
        }

        array_pop($this->added);
        $this->delete([$filename]);

        return false;
    }

    /** The file this stored value names is not used once the save is committed. */
    public function replace(?string $stored): void
    {
        if (StoredFiles::isOurs($stored)) {
            $this->replaced[] = $stored;
        }
    }

    /**
     * A row that names these new files, and no longer those old ones, is written. Once it is
     * committed (at once with no transaction open) the new ones stay whatever becomes of the rest of
     * the save, and the old ones go. For a save that writes more than one row that names files.
     *
     * @param  list<string>  $added
     * @param  list<?string>  $replaced  stored names, in any form a column holds them
     */
    public function named(array $added, array $replaced): void
    {
        AfterCommit::run(function () use ($added, $replaced) {
            $this->added = array_values(array_diff($this->added, $added));
            $this->delete($replaced);
        });
    }

    /** The save is committed: what it replaced goes. */
    public function settle(): void
    {
        $this->delete($this->replaced);
    }

    /** The save failed or was refused: what it stored goes. */
    public function discard(): void
    {
        $this->delete($this->added);
    }

    /** @param  list<?string>  $files */
    private function delete(array $files): void
    {
        foreach ($files as $file) {
            try {
                StoredFiles::delete($file);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
