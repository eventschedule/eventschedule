<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * YouTube videos' thumbnails, fetched by this server and kept on its disk
 * (ImageProxyController::youtubeThumbnail()). app:prune-personal-data deletes the old ones.
 */
final class YouTubeThumbnails
{
    /** Under storage/app; app:prune-personal-data deletes files older than the TTL. */
    public const CACHE_DIR = 'youtube_thumb_cache';

    public const TTL_DAYS = 30;

    /**
     * The picture, as a file already cached or as its bytes, or null when there is none to show.
     *
     * @param  string  $quality  'mq' (320x180) or 'hq' (480x360)
     * @param  bool  $play  with a play mark drawn into it
     * @param  bool  $anyVideo  whoever asks may see a video nothing here links to yet
     */
    public static function find(string $id, string $quality, bool $play, bool $anyVideo): \SplFileInfo|string|null
    {
        $cacheDir = storage_path('app/'.self::CACHE_DIR);
        $cachePath = $cacheDir.'/'.$id.'_'.$quality.'.jpg';
        $playPath = $cacheDir.'/'.$id.'_'.$quality.'_play.jpg';
        $fresh = fn (string $path) => is_file($path) && time() - filemtime($path) < self::TTL_DAYS * 24 * 60 * 60;

        if ($fresh($play ? $playPath : $cachePath)) {
            return new \SplFileInfo($play ? $playPath : $cachePath);
        }

        // The marked variant is drawn from the plain one, which may already be here.
        $body = $fresh($cachePath) ? (string) file_get_contents($cachePath) : null;

        if ($body === null) {
            $missingKey = 'yt-thumb-missing:'.$id.':'.$quality;

            if (Cache::has($missingKey) || (! $anyVideo && ! self::isReferenced($id))) {
                return null;
            }

            try {
                $response = Http::timeout(10)->get('https://i.ytimg.com/vi/'.$id.'/'.$quality.'default.jpg');
            } catch (\Exception $e) {
                report($e);

                return null;
            }

            if (! $response->successful() || ! str_starts_with((string) $response->header('Content-Type'), 'image/')) {
                // Only ids that passed the check above get here, so this key set is bounded by content.
                Cache::put($missingKey, true, now()->addDay());

                return null;
            }

            $body = $response->body();
            self::cache($cacheDir, $cachePath, $body);
        }

        if (! $play) {
            return $body;
        }

        // A thumbnail that cannot be drawn on is still a thumbnail: the plain one is sent, and not
        // cached under the marked name, so the next request tries again.
        $marked = self::withPlayMark($body);

        if ($marked === null) {
            return $body;
        }

        self::cache($cacheDir, $playPath, $marked);

        return $marked;
    }

    /**
     * Written beside the target and renamed into place, so a concurrent request for the same
     * video is served the old file or the new one, never half of one.
     */
    private static function cache(string $cacheDir, string $path, string $body): void
    {
        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $tmpPath = $path.'.'.Str::random(8).'.tmp';

        if (@file_put_contents($tmpPath, $body) !== false && ! @rename($tmpPath, $path)) {
            @unlink($tmpPath);
        }
    }

    /**
     * $jpeg with a play mark in its centre: a dark disc, a white ring, a white triangle. Null when
     * the picture cannot be read or GD is not there.
     *
     * The mark is drawn four times its size and resampled down, because GD's own ellipse has no
     * anti-aliasing and a jagged disc is the first thing a reader would see.
     */
    private static function withPlayMark(string $jpeg): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! ($image = @imagecreatefromstring($jpeg))) {
            return null;
        }

        $size = (int) round(min(imagesx($image), imagesy($image)) * 0.3);
        $big = $size * 4;
        $mark = imagecreatetruecolor($big, $big);
        imagealphablending($mark, false);
        imagesavealpha($mark, true);
        imagefilledrectangle($mark, 0, 0, $big, $big, imagecolorallocatealpha($mark, 0, 0, 0, 127));
        imagealphablending($mark, true);

        $centre = intdiv($big, 2);
        imagefilledellipse($mark, $centre, $centre, $big - 4, $big - 4, imagecolorallocatealpha($mark, 255, 255, 255, 8));
        imagefilledellipse($mark, $centre, $centre, (int) round($big * 0.9), (int) round($big * 0.9), imagecolorallocatealpha($mark, 15, 23, 42, 30));
        imagefilledpolygon($mark, [
            (int) round($big * 0.41), (int) round($big * 0.30),
            (int) round($big * 0.41), (int) round($big * 0.70),
            (int) round($big * 0.72), $centre,
        ], imagecolorallocate($mark, 255, 255, 255));

        imagealphablending($image, true);
        imagecopyresampled($image, $mark, intdiv(imagesx($image) - $size, 2), intdiv(imagesy($image) - $size, 2), 0, 0, $size, $size, $big, $big);

        ob_start();
        imagejpeg($image, null, 88);

        return ob_get_clean() ?: null;
    }

    /**
     * Whether any stored content links to this video: a schedule's videos, a fan or performer
     * video on an event, or a newsletter's video block. Only reached on a cache miss.
     */
    private static function isReferenced(string $id): bool
    {
        // The id may contain "_", a LIKE wildcard.
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $id).'%';

        return DB::table('event_videos')->where('youtube_url', 'like', $like)->exists()
            || DB::table('roles')->where('youtube_links', 'like', $like)->exists()
            || DB::table('newsletters')->where('blocks', 'like', $like)->exists();
    }
}
