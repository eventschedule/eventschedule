<?php

namespace App\Services\Events;

use App\Services\Accounts\Blocklist;
use App\Services\Ai\FlyerReader;
use App\Services\Media\ImageUtils;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * What stands between anybody on the internet and the paid reading of a flyer dropped on the
 * homepage: so many an hour and a day for one visitor, so many a day for everybody together, and
 * the same picture read once. Past a limit the page goes on without the reading: the colours come
 * out of the picture in the browser, and the visitor types what the flyer says.
 */
final class FlyerReads
{
    public const PER_HOUR = 6;

    public const PER_DAY = 15;

    /** The picture as the page sends it (resources/js/pages/homepage/flyer.js shrinks it first). */
    public const MAX_KB = 2048;

    public const MAX_SIDE = 2000;

    /** The longest side the reader is given: small type is still legible, and a request stays small. */
    private const READ_SIDE = 1400;

    /** How long a picture's words are remembered, so that a second try is not paid for. */
    private const KEPT_MINUTES = 60;

    /** Counts one try, or answers false where this visitor or the day has had its share. */
    public static function allows(?string $address): bool
    {
        $visitor = Blocklist::visitorRange($address) ?? $address ?? 'unknown';
        $limits = [
            ["home-flyer:hour:{$visitor}", self::PER_HOUR, 3600],
            ["home-flyer:day:{$visitor}", self::PER_DAY, 86400],
            ['home-flyer:everybody', (int) config('marketing.flyer_reads_per_day'), 86400],
        ];

        foreach ($limits as [$key, $most]) {
            if ($most < 1 || RateLimiter::tooManyAttempts($key, $most)) {
                return false;
            }
        }
        foreach ($limits as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        return true;
    }

    /** Whether a picture is no larger than the page sends them. */
    public static function fits(string $path): bool
    {
        [$width, $height] = @getimagesize($path) ?: [0, 0];

        return min($width, $height) > 0 && max($width, $height) <= self::MAX_SIDE;
    }

    /**
     * The flyer's words. The picture itself is stored nowhere: only what was read is kept, an hour,
     * under the picture's hash.
     *
     * @return array<string, string>|null
     */
    public static function read(string $path): ?array
    {
        $key = 'home_flyer:'.hash_file('sha256', $path);
        $kept = Cache::get($key);
        if (is_array($kept)) {
            return $kept;
        }

        $jpeg = self::redrawn($path);
        $fields = $jpeg === null ? null : FlyerReader::read($jpeg);
        if ($fields !== null) {
            Cache::put($key, $fields, now()->addMinutes(self::KEPT_MINUTES));
        }

        return $fields;
    }

    /** The picture drawn again as a JPEG: nothing a file carried beside its pixels goes any further. */
    private static function redrawn(string $path): ?string
    {
        $size = @getimagesize($path);
        if (! $size || ! ImageUtils::canDecodePixels($size[0] * $size[1])) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            return null;
        }

        $scale = min(1, self::READ_SIDE / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $drawn = imagecreatetruecolor($width, $height);
        imagefill($drawn, 0, 0, (int) imagecolorallocate($drawn, 255, 255, 255));
        imagecopyresampled($drawn, $image, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);

        ob_start();
        imagejpeg($drawn, null, 82);

        return ob_get_clean() ?: null;
    }
}
