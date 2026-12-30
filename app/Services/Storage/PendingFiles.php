<?php

namespace App\Services\Storage;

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
        // Noted first: a disk that fills up half way leaves a part of the file.
        $this->added[] = $filename;

        try {
            if (StoredFiles::store($file, $filename) !== false) {
                return true;
            }

            report(new \RuntimeException("The disk did not take {$filename}."));
        } catch (Throwable $e) {
            report($e);
        }

        return false;
    }

    /** The file this stored value names is not used once the save is committed. */
    public function replace(?string $stored): void
    {
        if (StoredFiles::isOurs($stored)) {
            $this->replaced[] = $stored;
        }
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

    /** @param  list<string>  $files */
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
