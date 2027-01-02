<?php

namespace App\Services\Setups;

use App\Models\SetupRequest;
use App\Services\Media\ImageUtils;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The pictures that come with a request (SetupRequest::$pictures): what is taken, where it is kept
 * and when it goes. They are private until one of them is put on the schedule, which makes a copy:
 * nothing public ever points at a file in here.
 *
 * Each is drawn again before it is kept, so nothing a file carried beside its pixels (a place, a
 * name, something that is not a picture at all) is stored or sent to the reader.
 */
final class SetupUploads
{
    /** Where the reader looks for them too. */
    public const DIR = SetupPictures::FOLDER;

    /** A logo is often small; a photo is shrunk by the page first (describe.js). */
    public const MIN_SIDE = 48;

    public const MAX_SIDE = 4000;

    private const KEPT_SIDE = 1600;

    /**
     * Whether every one is a picture we take. Asked of all of them before one is kept.
     *
     * @param  list<UploadedFile>  $files
     */
    public static function areFine(array $files): bool
    {
        foreach ($files as $file) {
            if (self::type($file) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Keeps them, in the order they came.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{id: string, path: string, kind: null, used_as: null, width: int, height: int}>
     */
    public static function keep(array $files): array
    {
        $kept = [];

        try {
            foreach (array_values($files) as $i => $file) {
                $kept[] = self::keepOne($file, 'p'.($i + 1));
            }
        } catch (\Throwable $e) {
            self::forget($kept);
            throw $e;
        }

        return $kept;
    }

    /** @param  list<array<string, mixed>>|null  $pictures */
    public static function forget(?array $pictures): void
    {
        foreach ($pictures ?? [] as $picture) {
            if (self::isOurs($picture['path'] ?? null)) {
                rescue(fn () => self::disk()->delete($picture['path']));
            }
        }
    }

    /**
     * One of a request's pictures by its id, as its path, or null.
     */
    public static function pathOf(SetupRequest $request, string $id): ?string
    {
        foreach ($request->pictures ?? [] as $picture) {
            if (($picture['id'] ?? null) === $id && self::isOurs($picture['path'] ?? null)) {
                return $picture['path'];
            }
        }

        return null;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.default'));
    }

    /** 'jpg' or 'png' by the bytes, or null for anything else. */
    private static function type(UploadedFile $file): ?string
    {
        $size = $file->getRealPath() ? @getimagesize($file->getRealPath()) : false;
        if (! $size || min($size[0], $size[1]) < self::MIN_SIDE || max($size[0], $size[1]) > self::MAX_SIDE
            || ! ImageUtils::canDecodePixels($size[0] * $size[1])) {
            return null;
        }

        return [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'][$size[2]] ?? null;
    }

    /** @return array{id: string, path: string, kind: null, used_as: null, width: int, height: int} */
    private static function keepOne(UploadedFile $file, string $id): array
    {
        $type = self::type($file);
        [$bytes, $width, $height] = self::redrawn($file->getRealPath(), $type);
        $path = self::DIR.'/'.Str::lower(Str::random(40)).'.'.$type;

        // A disk configured not to throw answers false.
        if (self::disk()->put($path, $bytes, ['visibility' => 'private', 'CacheControl' => 'private, no-store']) === false) {
            throw new \RuntimeException('A picture of a setup request could not be kept.');
        }

        return ['id' => $id, 'path' => $path, 'kind' => null, 'used_as' => null, 'width' => $width, 'height' => $height];
    }

    /** @return array{0: string, 1: int, 2: int} */
    private static function redrawn(string $path, ?string $type): array
    {
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image || $type === null) {
            throw new \RuntimeException('A picture of a setup request could not be opened.');
        }

        $scale = min(1, self::KEPT_SIDE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        $drawn = imagecreatetruecolor($width, $height);

        if ($type === 'png') {
            // A logo keeps its clear ground.
            imagealphablending($drawn, false);
            imagesavealpha($drawn, true);
        }
        imagecopyresampled($drawn, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        $type === 'png' ? imagepng($drawn) : imagejpeg($drawn, null, 86);

        return [(string) ob_get_clean(), $width, $height];
    }

    private static function isOurs(mixed $path): bool
    {
        return is_string($path) && preg_match('#^'.self::DIR.'/[a-z0-9]{40}\.(jpg|png)$#', $path) === 1;
    }
}
