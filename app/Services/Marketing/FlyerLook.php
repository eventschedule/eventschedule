<?php

namespace App\Services\Marketing;

use App\Models\Event;
use App\Services\Media\ImageUtils;
use App\Services\Storage\StoredFiles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Whether an event's picture is a poster or a photograph, or only a logo.
 *
 * Read from the pixels of the 480px copy, once for each file, and remembered under the file's name:
 * an upload never changes under its name. A picture that cannot be read is given the benefit of the
 * doubt for a while: a storage service that does not answer must not empty the homepage.
 */
final class FlyerLook
{
    /** Most pictures read in one go. Past it, a picture nobody has looked at waits for the next. */
    public const READS = 30;

    /** ... and most seconds spent reading them: the page waits for this, and storage may be slow. */
    public const SECONDS = 2.0;

    /** One flat colour over more than this of a square or wide picture is a logo on its ground. */
    private const FLAT = 0.55;

    private const DAYS = 90;

    private const RETRY_MINUTES = 30;

    /** @var array<string, bool> */
    private array $known = [];

    private int $reads = 0;

    private float $spent = 0;

    /** @param Collection<int, Event> $events whose answers are looked up together */
    public function __construct(Collection $events)
    {
        $keys = $events->map(self::key(...))->filter()->unique()->values()->all();

        foreach ($keys ? Cache::many($keys) : [] as $key => $logo) {
            if ($logo !== null) {
                $this->known[$key] = (bool) $logo;
            }
        }
    }

    public function isPoster(Event $event): bool
    {
        if (! $key = self::key($event)) {
            return true;
        }

        if (! array_key_exists($key, $this->known)) {
            if ($this->reads >= self::READS || $this->spent >= self::SECONDS) {
                return false;
            }

            $this->reads++;
            $from = microtime(true);
            $logo = self::isLogo(self::file($event));
            $this->spent += microtime(true) - $from;
            Cache::put($key, (int) $logo, $logo === null ? now()->addMinutes(self::RETRY_MINUTES) : now()->addDays(self::DAYS));
            $this->known[$key] = (bool) $logo;
        }

        return ! $this->known[$key];
    }

    private static function file(Event $event): ?string
    {
        $file = $event->imageVariantFilename(ImageUtils::VARIANT_WIDTH) ?? $event->imageVariantSource();

        return StoredFiles::isOurs($file) ? $file : null;
    }

    private static function key(Event $event): ?string
    {
        $file = self::file($event);

        return $file === null ? null : 'marketing.flyer_look.v1.'.md5($file);
    }

    /** Null when the picture could not be read. */
    private static function isLogo(string $file): ?bool
    {
        try {
            $data = Storage::get(StoredFiles::path($file));
        } catch (\Throwable) {
            return null;
        }

        $size = $data ? @getimagesizefromstring($data) : false;
        // The 480px copy is always small. An original with no copy may be anything.
        $image = $size && $size[0] * $size[1] <= 4_000_000 ? @imagecreatefromstring($data) : false;

        if (! $image) {
            return null;
        }

        $logo = self::isCutOut($image) || ($size[0] / $size[1] > 0.9 && self::flat($image) > self::FLAT);
        imagedestroy($image);

        return $logo;
    }

    /** All four corners are see-through: a round logo, or a portrait cut to a circle. */
    private static function isCutOut(\GdImage $image): bool
    {
        [$right, $foot] = [imagesx($image) - 3, imagesy($image) - 3];

        if ($right < 2 || $foot < 2) {
            return true;
        }

        foreach ([[2, 2], [$right, 2], [2, $foot], [$right, $foot]] as [$x, $y]) {
            // 0 is solid, 127 is clear.
            if (imagecolorsforindex($image, imagecolorat($image, $x, $y))['alpha'] < 112) {
                return false;
            }
        }

        return true;
    }

    /** How much of the picture its commonest colour covers. */
    private static function flat(\GdImage $image): float
    {
        $small = imagecreatetruecolor(64, 64);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, 0, 0, 64, 64, imagesx($image), imagesy($image));
        $colours = [];

        for ($i = 0; $i < 4096; $i++) {
            $rgb = imagecolorat($small, $i % 64, intdiv($i, 64));
            $colour = intdiv(($rgb >> 16) & 0xFF, 24).'.'.intdiv(($rgb >> 8) & 0xFF, 24).'.'.intdiv($rgb & 0xFF, 24);
            $colours[$colour] = ($colours[$colour] ?? 0) + 1;
        }

        imagedestroy($small);

        return max($colours) / 4096;
    }
}
