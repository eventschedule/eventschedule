<?php

namespace App\Services\Participants;

use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingItem;
use App\Services\Media\GalleryUtils;
use App\Services\Media\ImageUtils;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Where booking details keep their files and photos: PRIVATE, on the default disk, under
 * participant-files/, never on the public store. A rider, a contract or a press photo is for the
 * schedule's team, and is served to them by ParticipantBookingController::item().
 *
 * Two things every write says, because the hosted bucket assumes the opposite of both: the
 * visibility (the bucket is public-read by default) and the cache header (the do_spaces disk
 * stamps `public, max-age=31536000, immutable` on everything it writes, config/filesystems.php).
 *
 * Photos are never shrunk: a press photo goes on to printers and the press. The upload limit is
 * PHP's own (GalleryUtils::maxUploadBytes(), 5 MB on hosted), which cannot be raised for one
 * route, so anything larger is added as a link instead.
 */
class ParticipantFiles
{
    private const DIR = 'participant-files';

    /** On hosted, what one schedule's files and photos may add up to. Selfhost has no ceiling. */
    public const HOSTED_SCHEDULE_BYTES = 250 * 1024 * 1024;

    /** What an upload may be, by the bytes it starts with (never the name or the client's mime). */
    public const FILE_TYPES = ['pdf', 'docx', 'xlsx', 'jpg', 'png'];

    public const PHOTO_TYPES = ['jpg', 'png', 'webp'];

    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.default'));
    }

    public static function maxUploadBytes(): int
    {
        return GalleryUtils::maxUploadBytes();
    }

    /** The ceiling for one schedule, or null for none (selfhost). */
    public static function scheduleCeiling(): ?int
    {
        return config('app.hosted') ? self::HOSTED_SCHEDULE_BYTES : null;
    }

    /** What a schedule's booking details hold, in bytes. */
    public static function usedBytes(int $roleId): int
    {
        return (int) DB::table('participant_booking_items')
            ->join('participant_bookings', 'participant_bookings.id', '=', 'participant_booking_items.participant_booking_id')
            ->where('participant_bookings.role_id', $roleId)
            ->sum('participant_booking_items.size');
    }

    /**
     * The extension these bytes are, if they are one of $allowed. DOCX and XLSX are zips, and a
     * zip is anything: one counts only when it holds [Content_Types].xml naming its main part,
     * and never when it carries macros (vbaProject.bin or a macro-enabled content type). The old
     * DOC and XLS are not taken at all: they carry macros and the app has no virus scanner.
     *
     * @param  string[]  $allowed
     */
    public static function sniff(string $path, array $allowed): ?string
    {
        $handle = @fopen($path, 'rb');
        if (! $handle) {
            return null;
        }
        $head = (string) fread($handle, 16);
        fclose($handle);

        $type = match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'webp',
            str_starts_with($head, '%PDF-') => 'pdf',
            str_starts_with($head, "PK\x03\x04") => self::officeType($path),
            default => null,
        };

        return $type !== null && in_array($type, $allowed, true) ? $type : null;
    }

    /** 'docx', 'xlsx', or null for any other zip (or one with macros). */
    private static function officeType(string $path): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return null;
        }

        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            // Read only a small manifest: getFromName() inflates the whole entry, and a crafted
            // one could inflate past memory_limit.
            $stat = $zip->statName('[Content_Types].xml');
            if (! $stat || (int) ($stat['size'] ?? 0) > 1024 * 1024) {
                return null;
            }
            $types = $zip->getFromName('[Content_Types].xml');
            if (! is_string($types) || $types === '') {
                return null;
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = strtolower((string) $zip->getNameIndex($i));
                if (str_ends_with($name, 'vbaproject.bin') || str_ends_with($name, 'vbadata.xml')) {
                    return null;
                }
            }

            if (stripos($types, 'macroEnabled') !== false) {
                return null;
            }

            if (str_contains($types, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml')
                && $zip->locateName('word/document.xml') !== false) {
                return 'docx';
            }

            if (str_contains($types, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml')
                && $zip->locateName('xl/workbook.xml') !== false) {
                return 'xlsx';
            }

            return null;
        } finally {
            $zip->close();
        }
    }

    public static function mimeFor(string $extension): string
    {
        return match ($extension) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    /** Whether a browser should show this inline (a PDF or a picture) rather than download it. */
    public static function showsInline(string $mime): bool
    {
        return in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
    }

    /** Store a file from its uploaded path, privately. Returns the stored path. */
    public static function store(string $sourcePath, string $extension): string
    {
        $path = self::DIR.'/'.Str::lower(Str::random(40)).'.'.$extension;
        $stream = fopen($sourcePath, 'rb');

        try {
            // The disks are configured not to throw, so a failed write answers false: never
            // keep a row for bytes that are not there.
            if (self::disk()->writeStream($path, $stream, self::privateOptions()) === false) {
                throw new \RuntimeException('The file could not be stored.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $path;
    }

    /**
     * A private thumbnail of a photo (at most 480px, a JPEG), or null when it cannot be made. The
     * ImageUtils variant helpers are not used: they write to the public store.
     */
    public static function thumbnail(string $sourcePath): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $size = @getimagesize($sourcePath);
        if (! $size || ! ImageUtils::canDecodePixels($size[0] * $size[1])) {
            return null;
        }

        $bytes = @file_get_contents($sourcePath);
        $image = is_string($bytes) ? @imagecreatefromstring($bytes) : false;
        if (! $image) {
            return null;
        }

        // A phone's photo is stored as the sensor saw it, with the way up in its EXIF; the
        // original is kept as uploaded, only the thumbnail is turned.
        if (($size[2] ?? null) === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($sourcePath)['Orientation'] ?? 1);
            $turned = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => null,
            };
            if ($turned) {
                imagedestroy($image);
                $image = $turned;
            }
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, 480 / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        $thumb = imagecreatetruecolor($tw, $th);
        // A JPEG has no transparency: a transparent PNG or WEBP is laid on white, not black.
        imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start();
        imagejpeg($thumb, null, 82);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($thumb);

        $path = self::DIR.'/'.Str::lower(Str::random(40)).'.jpg';
        if (self::disk()->put($path, $jpeg, self::privateOptions()) === false) {
            return null;
        }

        return $path;
    }

    /** @return array{0: int, 1: int}|null width and height of a picture at this path */
    public static function dimensions(string $sourcePath): ?array
    {
        $size = @getimagesize($sourcePath);

        return $size ? [(int) $size[0], (int) $size[1]] : null;
    }

    /** @return resource|null */
    public static function readStream(?string $path)
    {
        if (! self::isPrivatePath($path)) {
            return null;
        }

        try {
            return self::disk()->readStream($path) ?: null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public static function delete(?string $path): void
    {
        if (self::isPrivatePath($path)) {
            try {
                self::disk()->delete($path);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** Delete the bytes of these items (after their rows are gone, or about to be). */
    public static function deleteItems(iterable $items): void
    {
        foreach ($items as $item) {
            self::delete($item->path);
            self::delete($item->thumb_path);
        }
    }

    public static function isPrivatePath(?string $path): bool
    {
        return is_string($path)
            && preg_match('#^participant-files/[a-z0-9]{40}\.(pdf|docx|xlsx|jpg|png|webp)$#', $path) === 1;
    }

    /**
     * Every file the booking details of these schedules keep, deleted before their rows go by a
     * database cascade (which runs no model event). Called by Role's `deleting` hook (any hard
     * delete, the hourly demo reset included) and by AccountDeletionService.
     *
     * @param  array<int, int|string>  $roleIds
     */
    public static function forgetSchedules(array $roleIds): void
    {
        $roleIds = array_values(array_filter(array_map('intval', $roleIds)));
        if ($roleIds === []) {
            return;
        }

        ParticipantBookingItem::query()
            ->whereIn('participant_booking_id', ParticipantBooking::whereIn('role_id', $roleIds)->select('id'))
            ->where(fn ($q) => $q->whereNotNull('path')->orWhereNotNull('thumb_path'))
            ->select(['id', 'path', 'thumb_path'])
            ->chunkById(200, fn ($items) => self::deleteItems($items));
    }

    /** @return array<string, string> */
    private static function privateOptions(): array
    {
        return ['visibility' => 'private', 'CacheControl' => 'private, no-store'];
    }
}
