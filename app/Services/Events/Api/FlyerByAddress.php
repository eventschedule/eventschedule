<?php

namespace App\Services\Events\Api;

use App\Models\Event;
use App\Services\Media\RemoteImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

/**
 * A flyer given to the API as an address (`flyer_image_url`): whether there is anything to fetch,
 * the fetch, and which address an event's flyer came from.
 */
final class FlyerByAddress
{
    /**
     * The largest picture taken from an address. Under the 10 MB at which the guarded fetch cuts
     * a body off, so that a picture which is merely too big is told so: one past the fetch's own
     * cap is an aborted transfer, and reads as "could not be fetched".
     */
    private const FLYER_MAX_BYTES = 8 * 1024 * 1024;

    private const FLYER_FETCH_SECONDS = 10;

    /**
     * The address to fetch a new flyer from; null when it is no change.
     *
     * The event object reports the flyer under this name, so a client that reads an event and
     * writes it back sends the address of the flyer the event already has. That is no change,
     * and must not be a download of our own file through the front door.
     *
     * Only judged here. The fetch waits until nothing else can refuse the request.
     */
    public static function read(mixed $value, ?Event $event): string|FlyerRefused|null
    {
        if (! is_string($value) || strlen($value) > 2048 || ! preg_match('#^https?://#i', $value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return new FlyerRefused('The flyer_image_url must be an http or https address of at most 2048 characters.');
        }

        if ($event && $value === $event->flyer_image_url) {
            return null;
        }

        // The address the flyer was last taken from, sent again: a sync that sends its own
        // picture address with every write. Nothing to fetch while the event still has the file
        // that fetch stored. Without this each call downloaded the picture again and replaced
        // the stored file, and a source picture that had since gone refused the whole write.
        $memory = $event ? Cache::get(self::flyerMemoryKey($event->id)) : null;
        if (is_array($memory)
            && hash_equals((string) ($memory['source'] ?? ''), sha1($value))
            && ($memory['file'] ?? null) !== null
            && $memory['file'] === ($event->getAttributes()['flyer_image_url'] ?? null)) {
            return null;
        }

        return $value;
    }

    private static function flyerMemoryKey(int $eventId): string
    {
        return 'api-event-flyer-source:'.$eventId;
    }

    /**
     * Remember which address the event's flyer came from, and which file that made. Kept in the
     * cache, not on the event: losing it costs one more download, never a wrong picture, because
     * it only counts while the event still has that very file.
     */
    public static function rememberFlyerSource(Event $event, ?string $url): void
    {
        $file = $event->getAttributes()['flyer_image_url'] ?? null;

        if ($url !== null && $file !== null) {
            Cache::put(self::flyerMemoryKey($event->id), ['source' => sha1($url), 'file' => $file], now()->addDays(90));
        }
    }

    /**
     * Fetch a flyer from an address and hand it back as a file saveEvent() can store. Through
     * the guard every outbound fetch uses, and judged by its bytes, not by what its address or
     * its server call it.
     */
    public static function fetch(string $url): UploadedFile|FlyerRefused
    {
        $image = RemoteImage::read($url, self::FLYER_FETCH_SECONDS, self::FLYER_MAX_BYTES);

        if (isset($image['reason'])) {
            return new FlyerRefused(match ($image['reason']) {
                RemoteImage::TOO_LARGE => 'The image is larger than 8 MB.',
                RemoteImage::NOT_AN_IMAGE => 'The address did not return a JPEG, PNG, GIF or WebP image.',
                default => 'The image could not be fetched. The address has to be public, answer within '.self::FLYER_FETCH_SECONDS.' seconds and send at most 8 MB.',
            });
        }

        $path = tempnam(sys_get_temp_dir(), 'flyer');

        if ($path === false || file_put_contents($path, $image['contents']) === false) {
            return new FlyerRefused('The image could not be stored. Try again.', ours: true);
        }

        // "test" mode, as the import does for a picture it fetched: the file was never an HTTP
        // upload, and without it isValid() would say so.
        return new UploadedFile($path, 'flyer.'.$image['extension'], null, null, true);
    }

    /** The fetched copy, once the save has had it. */
    public static function forgetFlyer(?UploadedFile $flyer): void
    {
        if ($flyer && is_file($flyer->getPathname())) {
            @unlink($flyer->getPathname());
        }
    }
}
