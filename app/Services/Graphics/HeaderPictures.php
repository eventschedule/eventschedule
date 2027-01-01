<?php

namespace App\Services\Graphics;

use App\Models\Role;
use App\Services\Media\ImageUtils;
use App\Services\Storage\StoredFiles;
use GdImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The pictures of a built header (HeaderDesign), and the shelf they stand on: the stored files
 * this schedule put there, in graphic_settings.header_pictures, each with when it came. A design
 * may name a file only if it is on the shelf, so a name the browser sends can never reach another
 * schedule's file. The shelf is the server's own: no request writes it, and a restored backup
 * starts with an empty one (BackupImages fills it with the files it brings).
 *
 * Every picture is drawn again and stored at a size the header can use, an uploaded one and a
 * copied profile picture alike: nothing a phone wrote into the file comes along, and twenty logos
 * of 30 megapixels do not have to be decoded for each drawing.
 */
final class HeaderPictures
{
    /** The longest side of a picture on the header, and of one that fills it. */
    private const LONGEST = 640;

    private const LONGEST_BACKGROUND = 3200;

    /** The most files at once: a full header, and a good many that were tried and not kept. */
    public const MOST = 80;

    /** How long a picture that no saved design uses is kept for the page it was added on. */
    private const UNUSED_HOURS = 24;

    private const NAME = '/^graphic_header_[a-z0-9]{32}\.(png|jpg)$/D';

    /** Whether the bytes of a picture that did not come through add() are of a size it could have left. */
    public static function fits(string $bytes): bool
    {
        $size = @getimagesizefromstring($bytes);

        return $size && max($size[0], $size[1]) <= self::LONGEST_BACKGROUND;
    }

    /** @return array<string, int> file name => when it was added (a timestamp) */
    public static function shelf(Role $role): array
    {
        $shelf = ($role->graphic_settings ?? [])['header_pictures'] ?? [];

        return is_array($shelf)
            ? array_filter($shelf, fn ($at, $file) => is_int($at) && preg_match(self::NAME, (string) $file) === 1, ARRAY_FILTER_USE_BOTH)
            : [];
    }

    /**
     * Store the picture at $path for this schedule's header. Null when it is no picture, is too
     * large to open here, or the shelf is full.
     */
    public static function add(Role $role, string $path, bool $background = false): ?string
    {
        $drawn = self::redraw($path, $background ? self::LONGEST_BACKGROUND : self::LONGEST);
        if (! $drawn) {
            return null;
        }

        [$bytes, $extension] = $drawn;
        $file = self::newName($extension);

        $gone = [];
        $added = DB::transaction(function () use ($role, $file, &$gone) {
            // Read again under a lock: several pictures are added one after another, and the
            // page's own save writes the same column.
            $fresh = Role::whereKey($role->id)->lockForUpdate()->firstOrFail();
            [$shelf, $gone] = self::sweep($fresh, HeaderDesign::clean($fresh, $fresh->graphic_settings['header_design'] ?? null));
            if (count($shelf) >= self::MOST) {
                return false;
            }
            self::write($role, ['header_pictures' => $shelf + [$file => now()->getTimestamp()]] + $fresh->graphic_settings);

            return true;
        });

        array_map(StoredFiles::delete(...), $gone);
        if (! $added) {
            return null;
        }
        StoredFiles::put($file, $bytes);

        return $file;
    }

    /** A name of its own for a picture of a header, which is all shelf() accepts. */
    public static function newName(string $extension): string
    {
        return 'graphic_header_'.Str::lower(Str::random(32)).'.'.$extension;
    }

    /**
     * The shelf once $design is the saved one, and the files that leave it: those the last saved
     * design used and this one does not, and those nobody saved within a day.
     *
     * @return array{0: array<string, int>, 1: array<int, string>}
     */
    public static function sweep(Role $role, ?array $design): array
    {
        $shelf = self::shelf($role);
        $used = array_flip(HeaderDesign::files($design));
        $was = array_flip(HeaderDesign::files(HeaderDesign::clean($role, ($role->graphic_settings ?? [])['header_design'] ?? null)));
        $old = now()->subHours(self::UNUSED_HOURS)->getTimestamp();

        $keep = array_filter($shelf, fn (int $at, string $file) => isset($used[$file]) || (! isset($was[$file]) && $at > $old), ARRAY_FILTER_USE_BOTH);

        return [$keep, array_keys(array_diff_key($shelf, $keep))];
    }

    /** The schedule is going, and its files with it. */
    public static function deleteAll(Role $role): void
    {
        array_map(StoredFiles::delete(...), array_keys(self::shelf($role)));
    }

    /**
     * A copy of a schedule's profile picture, its own or a venue's: the stored file is read from
     * the disk, never an address. Null when it has none that can be read.
     */
    public static function addProfilePicture(Role $role, Role $from): ?string
    {
        foreach (self::profileFiles($from) as $read) {
            $path = (string) tempnam(sys_get_temp_dir(), 'graphic_header_');
            try {
                file_put_contents($path, $read());
                if ($file = self::add($role, $path)) {
                    return $file;
                }
            } finally {
                @unlink($path);
            }
        }

        return null;
    }

    /** Whether a schedule has a profile picture that can be copied: a file of ours, not an address. */
    public static function hasProfilePicture(Role $from): bool
    {
        return self::profileFiles($from) !== [];
    }

    /**
     * The profile picture, and its small copy for when the picture itself is too large to open.
     *
     * @return array<int, \Closure(): string>
     */
    private static function profileFiles(Role $from): array
    {
        $stored = $from->getAttributes()['profile_image_url'] ?? null;
        if (is_string($stored) && str_starts_with($stored, 'demo_')) {
            $path = public_path('images/demo/'.basename($stored));

            return is_file($path) ? [fn () => (string) file_get_contents($path)] : [];
        }
        if (! StoredFiles::isOurs($stored)) {
            return [];
        }

        return array_map(
            fn (string $name) => fn () => (string) Storage::get(StoredFiles::path($name)),
            [$stored, ImageUtils::variantFilename($stored)]
        );
    }

    /** Only the settings column, and with no save: nothing of the schedule itself has changed. */
    private static function write(Role $role, array $settings): void
    {
        $role->writeOperationalColumns(['graphic_settings' => (string) json_encode($settings)]);
    }

    /** @return array{0: string, 1: string}|null the picture drawn again at most $longest long, and its extension */
    private static function redraw(string $path, int $longest): ?array
    {
        $info = @getimagesize($path);
        if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            return null;
        }

        $limit = ini_get('memory_limit');
        try {
            if (! ImageUtils::canDecodePixels($info[0] * $info[1], bytesPerPixel: ImageUtils::decodeBytesPerPixel($info['mime']))) {
                return null;
            }
            $picture = @imagecreatefromstring((string) file_get_contents($path));
            if (! $picture) {
                return null;
            }

            return self::encode(self::within(ImageUtils::applyExifOrientation($picture, $path), $longest));
        } finally {
            ImageUtils::restoreMemoryLimit($limit);
        }
    }

    private static function within(GdImage $picture, int $longest): GdImage
    {
        $scale = min(1, $longest / max(imagesx($picture), imagesy($picture)));
        $width = max(1, (int) round(imagesx($picture) * $scale));
        $height = max(1, (int) round(imagesy($picture) * $scale));

        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagefilledrectangle($small, 0, 0, $width, $height, 127 << 24);
        imagecopyresampled($small, $picture, 0, 0, 0, 0, $width, $height, imagesx($picture), imagesy($picture));

        return $small;
    }

    /** @return array{0: string, 1: string} */
    private static function encode(GdImage $picture): array
    {
        $clear = self::hasClearPixels($picture);
        ob_start();
        $clear ? imagepng($picture, null, 6) : imagejpeg($picture, null, 90);

        return [(string) ob_get_clean(), $clear ? 'png' : 'jpg'];
    }

    private static function hasClearPixels(GdImage $picture): bool
    {
        for ($y = imagesy($picture) - 1; $y >= 0; $y--) {
            for ($x = imagesx($picture) - 1; $x >= 0; $x--) {
                if ((imagecolorat($picture, $x, $y) >> 24) & 0x7F) {
                    return true;
                }
            }
        }

        return false;
    }
}
