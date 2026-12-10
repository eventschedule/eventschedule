<?php

namespace App\Services\Media;

use App\Services\Storage\StoredFiles;
use Aws\Exception\AwsException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;

class ImageUtils
{
    /**
     * Detect image format from image data or URL
     */
    public static function detectImageFormat(string $imageData, string $imageUrl): string
    {
        // First try to detect from image data using magic bytes
        $magicBytes = substr($imageData, 0, 4);

        if (substr($magicBytes, 0, 2) === "\xFF\xD8") {
            return 'jpeg';
        }

        if (substr($magicBytes, 0, 4) === "\x89PNG") {
            return 'png';
        }

        if (substr($magicBytes, 0, 4) === 'GIF8') {
            return 'gif';
        }

        if (substr($magicBytes, 0, 4) === 'RIFF' && substr($imageData, 8, 4) === 'WEBP') {
            return 'webp';
        }

        if (substr($magicBytes, 0, 2) === 'BM') {
            return 'bmp';
        }

        // If magic bytes don't work, try to detect from URL extension
        $urlParts = parse_url($imageUrl);
        if (isset($urlParts['path'])) {
            $extension = strtolower(pathinfo($urlParts['path'], PATHINFO_EXTENSION));
            if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'])) {
                return $extension === 'jpg' ? 'jpeg' : $extension;
            }
        }

        // Default to JPEG if we can't determine
        return 'jpeg';
    }

    /**
     * Get file extension for image format
     */
    public static function getImageExtension(string $format): string
    {
        $extensions = [
            'jpeg' => 'jpg',
            'jpg' => 'jpg',
            'png' => 'png',
            'gif' => 'gif',
            'webp' => 'webp',
            'bmp' => 'bmp',
        ];

        return $extensions[$format] ?? 'jpg';
    }

    /**
     * Get MIME type for image format
     */
    public static function getImageMimeType(string $format): string
    {
        $mimeTypes = [
            'jpeg' => 'image/jpeg',
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'bmp' => 'image/bmp',
        ];

        return $mimeTypes[$format] ?? 'image/jpeg';
    }

    /**
     * Create UploadedFile from image data
     *
     * Note: The caller is responsible for cleaning up the temporary file after use.
     * Use cleanupUploadedFile() method after the file has been processed.
     */
    public static function createUploadedFileFromImageData(string $imageData, string $imageUrl, string $tempPrefix = 'event_image_'): UploadedFile
    {
        // Create a temporary file with the image data
        $tempFile = tempnam(sys_get_temp_dir(), $tempPrefix);
        file_put_contents($tempFile, $imageData);

        // Detect format and determine file properties
        $format = self::detectImageFormat($imageData, $imageUrl);
        $extension = self::getImageExtension($format);
        $mimeType = self::getImageMimeType($format);
        $filename = 'event_image.'.$extension;

        // Create UploadedFile object
        return new UploadedFile(
            $tempFile,
            $filename,
            $mimeType,
            null,
            false // Not in test mode so getRealPath() works
        );
    }

    /**
     * Public URL for a filename produced by saveImageData(). A delegate: the rule is
     * StoredFiles::url().
     */
    public static function storedUrl(?string $value): string
    {
        return StoredFiles::url($value);
    }

    /**
     * The default derivative width: the homepage poster wall, the mobile strip, and the `src`
     * attribute of every card that also offers a srcset.
     *
     * The wall declares 96x128 (mobile strip) and 208x277 (desktop wall) slots, so 480px covers
     * both at up to 2x DPR while staying one file.
     */
    public const VARIANT_WIDTH = 480;

    /**
     * Every width the pipeline generates, smallest first.
     *
     * 480 covers the wall (above). 960 exists for the CARD surfaces, which are far larger than
     * a wall slot: the homepage rail's poster card is 320 CSS px (72vw on a phone), /browse's
     * grid cards run 287 to 669 CSS px and the for-talent rail's run 292 to ~480. At 2x DPR
     * those want 580 to 1340 device pixels, so 480 would be an upscale of 1.2x to 2.8x -
     * visibly softer than the original it replaced. Those three sites render a `srcset` of both
     * widths and let the browser choose; everything else keeps asking for 480.
     *
     * Widths are part of the derivative FILENAME, so this list is additive: adding one leaves
     * every file already generated valid, and `images:backfill-variants` fills in the new key.
     */
    public const VARIANT_WIDTHS = [480, 960];

    /**
     * The widths of the two WIDE images a schedule can upload: its header and its background
     * (Role::imageVariantSlots()).
     *
     * They are page-width surfaces, not cards. The banner header spans the content column (up to
     * 1496 CSS px) and the background covers the viewport, so 480 would be useless to either.
     * 960 is the phone: the mobile banner a custom background paints, which was the schedule
     * page's LCP element at 11.2 s on a 1.1MB original. 1920 is the desktop background and the
     * header on a large screen.
     *
     * Additive for the same reason as VARIANT_WIDTHS: the width is part of the derivative's name.
     */
    public const BANNER_VARIANT_WIDTHS = [960, 1920];

    /**
     * The background's widths: the banner's two and 3840, which a retina desktop asks for
     * (Role::imageVariantSlots()). The background covers the whole window, so on a 1440px laptop
     * at 2x the 1920 derivative was enlarged 1.5x, and the original was never an option: it can
     * be a 2.5MB PNG.
     *
     * The width past 1920 is only ever a WIDER picture. An original that cannot fill it, or one
     * this process has no memory to resample at that size, records the largest picture it did
     * make under that width instead (generateStoredVariants()), so the page compares the two
     * filenames and prints the 2x only when they differ.
     */
    public const PAGE_VARIANT_WIDTHS = [960, 1920, 3840];

    /** The widest derivative every slot can afford unmeasured: past it, generateStoredVariants() asks first. */
    public const UNMEASURED_VARIANT_WIDTH = 1920;

    public const VARIANT_QUALITY = 80;

    /**
     * How much of an original storedImageDimensions() reads to size it: enough to reach the frame
     * header of every JPEG a camera or phone writes (EXIF, XMP and ICC segments are 64KB apiece at
     * most) and trivially enough for PNG, GIF and WebP, whose size is in the first few bytes.
     */
    public const DIMENSIONS_READ_BYTES = 256 * 1024;

    /**
     * Every width any slot generates, smallest first: what deleteStoredVariants() removes when it
     * is not told otherwise. Computed from both lists so a width added to either is covered.
     *
     * @return int[]
     */
    public static function allVariantWidths(): array
    {
        $widths = array_values(array_unique(array_merge(self::VARIANT_WIDTHS, self::BANNER_VARIANT_WIDTHS, self::PAGE_VARIANT_WIDTHS)));
        sort($widths);

        return $widths;
    }

    /**
     * The complete `reason` vocabulary of generateStoredVariants(), split by whether trying
     * again could ever produce a different answer.
     *
     * That split is the contract between the helper, the job and the backfill command:
     *
     *  - DETERMINISTIC: the same bytes (or the same absence of them) will decode the same way on
     *    the tenth attempt. The outcome is RECORDED as a skip, and nothing revisits the row until
     *    `--retry-skipped` asks it to.
     *  - TRANSIENT: the disk answered badly. Flysystem swallows the exception on any disk that
     *    does not set `throw` - do_spaces does not - so an S3 blip arrives here as a null stream
     *    or a false write, indistinguishable from a real answer except for the return value.
     *    Recording those as skips is how an afternoon of uploads ends up permanently
     *    thumbnail-less, so the job throws instead (the queue retries, the column stays null) and
     *    the backfill re-attempts them without being asked.
     */
    public const VARIANT_DETERMINISTIC_REASONS = ['demo', 'external', 'missing', 'unreadable', 'too_large', 'unsupported', 'failed'];

    public const VARIANT_TRANSIENT_REASONS = ['read_failed', 'write_failed'];

    public static function isTransientVariantReason(?string $reason): bool
    {
        return $reason !== null && in_array($reason, self::VARIANT_TRANSIENT_REASONS, true);
    }

    /**
     * One line saying why the disk refused, for the `detail` of a transient reason.
     *
     * The do_spaces disk sets no `throw`, so FilesystemAdapter swallows Flysystem's exception and
     * returns false or null - which is how a Sentry alert came to say only "write_failed", with
     * nothing to tell DO Spaces throttling from a timeout from a refused key. The S3 error lives in
     * the previous-exception chain, and only there on a read: AwsS3V3Adapter::readObject() throws
     * UnableToReadFile with an EMPTY reason and the S3Exception as its previous.
     *
     * An AwsException with a code gives "503 SlowDown: Please reduce your request rate."; one
     * without (a connection that never got a response) falls through to the innermost message,
     * which is Guzzle's "cURL error 28: ..." line. Capped, because the SDK's own message quotes
     * the whole request.
     */
    public static function describeStorageFailure(\Throwable $e): string
    {
        $innermost = $e;

        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException && $cause->getAwsErrorCode()) {
                $message = trim($cause->getStatusCode().' '.$cause->getAwsErrorCode());
                $awsMessage = $cause->getAwsErrorMessage();

                return Str::limit($awsMessage ? $message.': '.$awsMessage : $message, 200);
            }

            if ($cause->getMessage() !== '') {
                $innermost = $cause;
            }
        }

        return Str::limit($innermost->getMessage() ?: class_basename($e), 200);
    }

    /**
     * The decode size that is ALWAYS allowed, with no memory bump and no ini_get() call.
     *
     * GD allocates 4 bytes per pixel for a truecolor canvas, so 12MP is ~48MB for the source
     * alone before the destination canvas, and the hosted PHP workers are capped at 128MB.
     * Only the web upload path resizes originals (SaveEvent caps them at 2000px); the API,
     * guest submit, WhatsApp and import paths all store whatever arrived, so something has to
     * stand between a 10MB camera JPEG and an OOM in the queue worker.
     *
     * This used to be that something, as a flat refusal. It is now the FLOOR of
     * canDecodePixels(): at or below it the decode proceeds exactly as it always has, so a
     * worker whose memory_limit is pinned at 128MB behaves identically to before. Above it the
     * budget is measured rather than assumed.
     *
     * getimagesize() reads the header only, so the check still costs nothing.
     */
    public const VARIANT_MAX_PIXELS = 12_000_000;

    /**
     * The most one image decode may cost, raise or no raise.
     *
     * This caps the DECODE, not merely how far memory_limit is willing to move: a host with a
     * generous or absent memory_limit gets the same answer as a constrained one, because a host
     * with no limit is the dangerous case, not the safe one - there is nothing left to turn an
     * overrun into a catchable fatal instead of a container OOM kill.
     *
     * A headroom decision: the hosted containers are 512MB (see docs/NEXUS_RELEASE.md), and
     * 384MB leaves 128MB for everything else in the box.
     *
     * What that buys, measured rather than guessed: canDecodePixels() budgets
     * `usage + pixels*8 + 16MB`, so against a ~80MB worker baseline this admits roughly 36MP -
     * every camera and phone flyer that exists. 256MB looked like the safer number until the
     * same arithmetic was run against a real baseline, where it admits barely 20MP and would
     * have left most of the images this exists for still skipping.
     *
     * The x2 in that budget means the true GD cost of an image at this ceiling is around half
     * of it, so the headroom is larger in practice than the number suggests. Callers that can
     * genuinely afford more - a console command rather than a queue worker - pass their own.
     */
    public const IMAGE_MEMORY_CEILING_BYTES = 384 * 1024 * 1024;

    /**
     * Absolute refusal, whatever the memory budget says.
     *
     * Checked before any arithmetic INSIDE canDecodePixels(), and while the argument may still
     * be a float: the dimensions come from the file, and getimagesize() reports whatever an IHDR
     * claims. Note this cannot protect the multiplication in the CALLERS, which happens first -
     * that is why canDecodePixels() accepts int|float rather than int.
     */
    public const IMAGE_MAX_PIXELS_CEILING = 64_000_000;

    /**
     * Whether a truecolor GD decode of $pixels can be afforded, raising memory_limit if that is
     * all it takes and the platform allows it.
     *
     * The arithmetic is lifted from AbstractEventDesign::safeImageCreateFromString(), which had
     * the only correct version of it in the repo; that method and resizeImageToMax() now both
     * call here, so one measured answer replaces three constants that disagreed (12MP, 16MP and
     * a real budget).
     *
     * The re-read at the end is the point of the whole helper. Some hosts - DigitalOcean App
     * Platform among them - pin memory_limit with php_admin_value (PHP_INI_SYSTEM), where
     * ini_set() returns without complaint and changes nothing. Trusting it would turn a refusal
     * the caller can record and recover from into a fatal allocation it cannot.
     *
     * $floorPixels is waved through unmeasured, and exists so this does not quietly tighten the
     * callers it replaced. The thumbnail pipeline refused above 12MP but never looked at memory
     * BELOW it, so measuring there for the first time could turn working thumbnails into
     * too_large skips on a small box. safeImageCreateFromString() measured every size, so it
     * passes 0 and keeps doing that. It does make the answer non-monotonic across that boundary
     * on a process that is already bloated - 16MP waved through, 17MP possibly refused - which is
     * the price of not tightening the callers this replaced.
     *
     * $pixels is int|float on purpose. getimagesize() reads PNG IHDR dimensions as raw unsigned
     * 32-bit ints without sanity-checking them, so a 33-byte hand-built header can report
     * 4294967295x4294967295 and the product overflows PHP_INT_MAX into a float. A typed `int`
     * parameter throws a TypeError on that - uncaught in resizeImageToMax()'s caller, which is a
     * 500 on a flyer upload. The code this replaced compared floats and simply refused.
     *
     * Callers are responsible for restoring memory_limit afterwards; a raise left standing
     * outlives the one image it was for. restoreMemoryLimit() is the safe way to do it.
     */
    public static function canDecodePixels(
        int|float $pixels,
        int $ceilingBytes = self::IMAGE_MEMORY_CEILING_BYTES,
        int $floorPixels = self::VARIANT_MAX_PIXELS,
        int $bytesPerPixel = 4
    ): bool {
        // Before any arithmetic, and while $pixels may still be a float: everything below this
        // point is safely inside the integer range.
        if (! is_finite((float) $pixels) || $pixels < 1 || $pixels > self::IMAGE_MAX_PIXELS_CEILING) {
            return false;
        }

        $pixels = (int) $pixels;

        if ($pixels <= $floorPixels) {
            return true;
        }

        // $bytesPerPixel for the decode (4, the truecolor canvas, unless the format holds more:
        // decodeBytesPerPixel()), x2 for allocator overhead and the temp image created during
        // resampling, plus a fixed slice for the framework itself.
        $needed = memory_get_usage(true) + ($pixels * $bytesPerPixel * 2) + (16 * 1024 * 1024);

        // The ceiling caps the DECODE, not merely how far we are willing to raise. Checking it
        // after the "already fits" test below would mean a host with memory_limit=-1 (the default
        // in the official PHP Docker images) approves anything under IMAGE_MAX_PIXELS_CEILING and
        // hands GD a quarter-gigabyte allocation with no PHP limit left to turn an overrun into a
        // catchable fatal - a container OOM kill mid-job instead of a recorded skip, which the
        // queue then retries into. It also makes the figure both docs quote actually true.
        if ($needed > $ceilingBytes) {
            return false;
        }

        if ($needed <= self::parseMemoryLimit((string) ini_get('memory_limit'))) {
            return true;
        }

        @ini_set('memory_limit', ((int) ceil($needed / (1024 * 1024))).'M');

        return self::parseMemoryLimit((string) ini_get('memory_limit')) >= $needed;
    }

    /**
     * What one pixel of $mimeType costs while GD decodes it, for canDecodePixels().
     *
     * 4 is the truecolor canvas, and is what a JPEG costs: libjpeg hands GD one scanline at a
     * time. A PNG costs twice that, because PHP's bundled libgd reads the WHOLE image into a row
     * buffer (png_read_image()) and only then copies it into the canvas, so both are held at
     * once. Measured with PHP's bundled GD on a 6250x6250 RGBA PNG: 319MB at the peak of the
     * decode alone, 8.2 bytes a pixel, against 170MB (4.4) for the same picture as a JPEG.
     * Budgeted at 4, the x2 that is meant to cover the resample was spent before the resample
     * began, and a 39MP logo PNG uploaded as a profile photo was admitted at ~370MB inside the
     * 512MB scheduler container, which the kernel then killed each time the queue picked it up
     * (Sentry EVENTSCHEDULE-PHP-51, 2026-11-22). libgd strips 16-bit channels and expands to at
     * most RGBA before it reads, so 4 bytes of row buffer is the most a PNG can add.
     */
    public static function decodeBytesPerPixel(?string $mimeType): int
    {
        return $mimeType === 'image/png' ? 8 : 4;
    }

    /**
     * Put memory_limit back to what a caller saw before canDecodePixels() raised it.
     *
     * Lowering it is safe to attempt unconditionally: PHP's own handler REFUSES to set
     * memory_limit below what the process is currently holding - ini_set() returns false and the
     * value is left alone - so a restore can never strand the process under its own footprint.
     * (Measured, not assumed: allocate 40MB against a 128M limit and ini_set('16M') returns
     * bool(false) with the limit still reading 128M.)
     *
     * The consequence worth knowing is the other one: in that case the RAISE simply persists,
     * quietly. Every caller here destroys its GD resources first, so usage has come back down and
     * the restore takes; but "the limit is always put back" is a statement about the normal path,
     * not a guarantee.
     *
     * Only the empty and non-string cases are ours to handle: ini_get() returns false when it
     * cannot read the setting, and there is nothing useful to restore to.
     */
    public static function restoreMemoryLimit(string|false|null $previous): void
    {
        if (! is_string($previous) || $previous === '') {
            return;
        }

        @ini_set('memory_limit', $previous);
    }

    /**
     * Bytes in a memory_limit string. `-1` (no limit) reads as PHP_INT_MAX.
     *
     * An EMPTY string reads as 0, not as unlimited. canDecodePixels() calls this as
     * `parseMemoryLimit((string) ini_get('memory_limit'))`, and ini_get() returns false - which
     * casts to '' - when it cannot read the setting. Treating that as PHP_INT_MAX would let a
     * failure to read the limit approve the largest decode on offer, which is the wrong way round
     * for a value used to decide whether an allocation is safe.
     */
    public static function parseMemoryLimit(string $value): int
    {
        $value = trim($value);

        if ($value === '-1') {
            return PHP_INT_MAX;
        }

        if ($value === '') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $num = (int) $value;

        return match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int) $value,
        };
    }

    /**
     * Deterministic name for a derivative of a stored image.
     *
     * `flyer_abc123.png` at 480px becomes `flyer_abc123_w480.webp`. Deterministic on purpose:
     * regenerating overwrites rather than orphaning, and a caller holding only the original's
     * name can still address the derivative.
     */
    public static function variantFilename(string $storedName, int $width = self::VARIANT_WIDTH): string
    {
        $dir = pathinfo($storedName, PATHINFO_DIRNAME);
        $name = pathinfo($storedName, PATHINFO_FILENAME).'_w'.$width.'.webp';

        return ($dir && $dir !== '.' && $dir !== DIRECTORY_SEPARATOR) ? $dir.'/'.$name : $name;
    }

    /**
     * The disk path a stored image filename lives at. A delegate: the rule is StoredFiles::path(),
     * the same one every write path stores by, so a derivative written here is served by exactly
     * the same `/storage/...` or CDN URL as its original.
     */
    public static function storagePathFor(string $filename): string
    {
        return StoredFiles::path($filename);
    }

    /**
     * Public URL for a derivative filename recorded in an `image_variants` column.
     *
     * Delegates to storedUrl() deliberately: the derivative sits on the same disk in the same
     * directory as its original, so it has to resolve through the identical branch or a
     * selfhost install would serve `/storage/...` for the flyer and a CDN host for its thumbnail.
     */
    public static function variantUrl(?string $variantFilename): string
    {
        return self::storedUrl($variantFilename);
    }

    /**
     * Apply a JPEG's EXIF Orientation tag to an already-decoded GD image.
     *
     * GD ignores the tag: imagecreatefromjpeg() hands back the pixels exactly as stored, and
     * every re-encode below drops the tag entirely (WebP carries no EXIF at all). So a phone
     * photo that a browser renders upright - because a browser DOES honour the tag - comes out
     * of the resizer permanently on its side. That is the whole bug: upright on the event page,
     * rotated on the wall, the rail and /browse.
     *
     * The caller MUST take the return value: the rotate cases build a new resource and destroy
     * the one passed in.
     */
    public static function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('imagerotate')) {
            return $image;
        }

        $orientation = self::exifOrientation($path);

        // 1 is upright (exifOrientation() answers 1 for anything outside 2-8).
        if ($orientation === 1) {
            return $image;
        }

        // Four of the eight orientations are mirrored as well as turned. imageflip() is in place.
        if ($orientation === 2 || $orientation === 7) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4 || $orientation === 5) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        // imagerotate() turns COUNTER-clockwise, so the clockwise quarter turn an Orientation 6
        // photo needs is -90 (i.e. 270).
        $angle = match ($orientation) {
            3 => 180,
            5, 6, 7 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if (! $rotated) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * A JPEG's EXIF Orientation tag, 2-8, or 1 (upright) for anything else: no tag, a value the
     * tag cannot hold, a file that is not a JPEG, or no exif extension.
     *
     * exif_read_data() warns and returns false for anything that is not a JPEG or TIFF, so the
     * header is asked first rather than suppressing our way through every PNG the app resizes.
     * It reads only the APP1 segment at the head of the file, so a truncated copy of an original
     * (storedImageDimensions()) answers the same as the whole file.
     */
    public static function exifOrientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $info = @getimagesize($path);
        if (($info[2] ?? null) !== IMAGETYPE_JPEG) {
            return 1;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 0) : 0;

        return ($orientation >= 2 && $orientation <= 8) ? $orientation : 1;
    }

    /**
     * An image's size as a browser displays it: the header's width and height, swapped when the
     * EXIF tag turns the picture a quarter circle (orientations 5-8), because a browser honours
     * the tag and the header describes the sensor frame. Null for anything getimagesize() cannot
     * read.
     *
     * @return array{w: int, h: int}|null
     */
    public static function orientedImageSize(string $path): ?array
    {
        $info = @getimagesize($path);

        if ($info === false || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
            return null;
        }

        return self::orientedSize((int) $info[0], (int) $info[1], self::exifOrientation($path));
    }

    /**
     * @return array{w: int, h: int}
     */
    private static function orientedSize(int $width, int $height, int $orientation): array
    {
        return $orientation >= 5
            ? ['w' => $height, 'h' => $width]
            : ['w' => $width, 'h' => $height];
    }

    /**
     * The pixel size of a stored original, as displayed (see orientedImageSize()), read from its
     * first DIMENSIONS_READ_BYTES only - a header read, not a download of a multi-megabyte photo
     * off object storage. For `images:backfill-variants --dimensions`, which records the size of
     * originals whose derivatives were built before the pipeline recorded it.
     *
     * Null for anything that is not ours to read (demo_ images ship in the repo, and a legacy
     * http value is somebody else's), for a file the disk will not hand over, and for a header
     * that does not fit in the prefix. Never throws.
     *
     * @return array{w: int, h: int}|null
     */
    public static function storedImageDimensions(string $storedName): ?array
    {
        if ($storedName === '' || str_starts_with($storedName, 'demo_') || str_starts_with($storedName, 'http')) {
            return null;
        }

        try {
            $stream = Storage::readStream(self::storagePathFor($storedName));
        } catch (\Throwable) {
            return null;
        }

        if (! $stream) {
            return null;
        }

        $temp = tempnam(sys_get_temp_dir(), 'variant_dims_');

        try {
            $head = stream_get_contents($stream, self::DIMENSIONS_READ_BYTES);

            if (! is_string($head) || $head === '') {
                return null;
            }

            file_put_contents($temp, $head);

            return self::orientedImageSize($temp);
        } catch (\Throwable) {
            return null;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (file_exists($temp)) {
                @unlink($temp);
            }
        }
    }

    /**
     * Whether an image MOVES: an animated GIF, WebP or PNG. $mimeType is what getimagesize() read
     * from the bytes, so a GIF stored under a .jpg name is still a GIF here.
     *
     * GD decodes only the first frame of an animated GIF or PNG, so every derivative of one is a
     * still picture, and it cannot decode an animated WebP at all. generateStoredVariants() builds
     * the stills all the same - cards, the homepage wall and avatars keep still thumbnails - and
     * records `animated` beside them, which the page-width surfaces read to show the original
     * instead (HasImageVariants::imageIsAnimated()). resizeImageToMax() leaves one untouched,
     * since a re-encode would keep that first frame only.
     *
     * Reads the file's structure, never its pixels: a few header bytes for WebP and PNG, and for a
     * GIF a walk that seeks over each frame's image data.
     */
    public static function isAnimated(string $path, ?string $mimeType): bool
    {
        return match ($mimeType) {
            'image/gif' => self::gifFrameCount($path) > 1,
            'image/webp' => self::isAnimatedWebp($path),
            'image/png', 'image/apng' => self::isAnimatedPng($path),
            default => false,
        };
    }

    /**
     * How many frames a GIF has, counting no further than $stopAt; 0 for a file that is not a GIF.
     *
     * Walks the blocks rather than matching bytes: it counts image descriptors, seeking over every
     * colour table and every run of image data, and stops at the trailer or at anything it does not
     * recognise. Counting graphic control extensions instead is unreliable - they are optional, a
     * still GIF often carries one for its transparency, and the usual "\x00\x21\xF9\x04" pattern
     * misses the first frame unless the colour table before it happens to end in a zero byte.
     */
    public static function gifFrameCount(string $path, int $stopAt = 2): int
    {
        $handle = @fopen($path, 'rb');

        if (! $handle) {
            return 0;
        }

        try {
            // The signature and the logical screen descriptor, whose packed byte says whether a
            // global colour table follows and how large it is.
            $header = fread($handle, 13);

            if (! is_string($header) || strlen($header) < 13 || ! in_array(substr($header, 0, 6), ['GIF87a', 'GIF89a'], true)) {
                return 0;
            }

            if (ord($header[10]) & 0x80) {
                fseek($handle, 3 * (2 << (ord($header[10]) & 7)), SEEK_CUR);
            }

            // A run of data sub-blocks, each a length byte and that many bytes, ended by a zero.
            $skipSubBlocks = function () use ($handle): bool {
                while (($length = fgetc($handle)) !== false) {
                    if (($length = ord($length)) === 0) {
                        return true;
                    }

                    fseek($handle, $length, SEEK_CUR);
                }

                return false;
            };

            $frames = 0;

            while (($byte = fgetc($handle)) !== false) {
                $byte = ord($byte);

                if ($byte === 0x2C) {
                    // An image descriptor: one frame.
                    if (++$frames >= $stopAt) {
                        return $frames;
                    }

                    $descriptor = fread($handle, 9);

                    if (! is_string($descriptor) || strlen($descriptor) < 9) {
                        return $frames;
                    }

                    if (ord($descriptor[8]) & 0x80) {
                        fseek($handle, 3 * (2 << (ord($descriptor[8]) & 7)), SEEK_CUR);
                    }

                    // The LZW minimum code size, then the image data.
                    fgetc($handle);

                    if (! $skipSubBlocks()) {
                        return $frames;
                    }
                } elseif ($byte === 0x21) {
                    // An extension: its label, then its sub-blocks.
                    fgetc($handle);

                    if (! $skipSubBlocks()) {
                        return $frames;
                    }
                } else {
                    // The trailer, or bytes that are not a block.
                    return $frames;
                }
            }

            return $frames;
        } finally {
            fclose($handle);
        }
    }

    /**
     * An animated WebP is the extended format: its first chunk is VP8X, whose flags byte carries
     * the animation bit. A simple (VP8 or VP8L) WebP is always a still.
     */
    private static function isAnimatedWebp(string $path): bool
    {
        $head = @file_get_contents($path, false, null, 0, 21);

        return is_string($head)
            && strlen($head) === 21
            && substr($head, 0, 4) === 'RIFF'
            && substr($head, 8, 4) === 'WEBP'
            && substr($head, 12, 4) === 'VP8X'
            && (ord($head[20]) & 0x02) !== 0;
    }

    /**
     * An animated PNG (APNG) announces itself with an acTL chunk, which has to come before the
     * first image data, naming how many frames it plays. One frame is a still.
     */
    private static function isAnimatedPng(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if (! $handle) {
            return false;
        }

        try {
            if (fread($handle, 8) !== "\x89PNG\r\n\x1a\n") {
                return false;
            }

            // Each chunk: its length, its type, its data and a CRC.
            while (is_string($chunk = fread($handle, 8)) && strlen($chunk) === 8) {
                $type = substr($chunk, 4, 4);

                if ($type === 'acTL') {
                    $frames = fread($handle, 4);

                    return is_string($frames) && strlen($frames) === 4 && unpack('N', $frames)[1] > 1;
                }

                if ($type === 'IDAT' || $type === 'IEND') {
                    return false;
                }

                if (fseek($handle, unpack('N', $chunk)[1] + 4, SEEK_CUR) !== 0) {
                    return false;
                }
            }

            return false;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Write WebP derivatives of a stored image next to the original, on the same disk.
     *
     * Model-agnostic on purpose: it takes the raw stored filename (what
     * `events.flyer_image_url` holds), not a model, so `roles.profile_image_url` can reuse it
     * unchanged. GD cannot read from S3, so the original is streamed to a temp file first and
     * both temp files are removed in a `finally`.
     *
     * Every requested width shares ONE decode: the expensive half of this is pulling a
     * multi-megabyte original off object storage and handing it to GD, and doing that twice to
     * produce two thumbnails of the same file would double the job's cost for nothing.
     *
     * Never upscales: a source narrower than the target is re-encoded at its own width, which
     * is still a large win (the wall's originals are multi-megabyte PNGs). The returned
     * filename always names the REQUESTED width so the recorded key stays predictable.
     *
     * The result is keyed by width. `reason` is one of VARIANT_DETERMINISTIC_REASONS or
     * VARIANT_TRANSIENT_REASONS. `detail` is an optional human-readable note about the reason
     * (the source dimensions behind a `too_large`, the disk's own error behind a `read_failed` or
     * `write_failed` - see describeStorageFailure()); it is for display only and is never
     * persisted, so read it with `?? null`.
     *
     * `src` is the original's size as a browser displays it, after the EXIF rotation above
     * ({w, h}), or null where the original was never read - the same value on every width, since
     * they share one decode. It is what lets a page declare an image's width and height
     * (og:image:width, an <img>'s aspect ratio) for a file on object storage, which nothing can
     * measure at render time. A `too_large` skip carries the header's size, turned for EXIF
     * orientations 5-8 the same way: the image is refused for decoding, not for being unknown.
     * Read it with `?? null` too.
     *
     * `animated` is whether the original moves (isAnimated()): true or false wherever the file was
     * read, null where it never was, and the same on every width, like `src`. An animated GIF or
     * PNG still gets every width, built from the first frame GD decodes, because cards, the
     * homepage wall and avatars show still thumbnails; the page-width surfaces read the flag the
     * caller records and show the original, which moves (HasImageVariants::imageIsAnimated()). An
     * animated WebP, which GD cannot decode, is `unreadable` as before, with the flag beside it.
     *
     * @param  int[]  $widths
     * @return array<int, array{ok: bool, filename: ?string, reason: ?string, detail?: ?string, src?: ?array{w: int, h: int}, animated?: ?bool}>
     */
    public static function generateStoredVariants(
        string $storedName,
        array $widths = self::VARIANT_WIDTHS,
        int $ceilingBytes = self::IMAGE_MEMORY_CEILING_BYTES
    ): array {
        $widths = array_values(array_unique(array_map('intval', $widths)));
        // Smallest first: a width past UNMEASURED_VARIANT_WIDTH may stand on the one before it.
        sort($widths);

        // `detail` is display only: it reaches the console line and the log, never the recorded
        // `skipped` value, which stays the bare token the reason vocabulary is matched on.
        $skipAll = fn (string $reason, ?string $detail = null, ?array $src = null, ?bool $animated = null) => array_fill_keys(
            $widths,
            ['ok' => false, 'filename' => null, 'reason' => $reason, 'detail' => $detail, 'src' => $src, 'animated' => $animated]
        );

        if ($refusal = self::refusalBeforeReading($storedName)) {
            return $skipAll($refusal);
        }

        $sourcePath = self::storagePathFor($storedName);

        // Wrapped, and the two failure shapes kept apart. Storage::exists() is the first network
        // call in the pipeline and FilesystemAdapter::exists() has no try/catch of its own - unlike
        // readStream() and put() below - so an S3 HeadObject blip throws straight out of here. The
        // job's catch then recorded that as 'failed', which is DETERMINISTIC, so the backfill never
        // came back to the row and the event served its full-size original until somebody ran
        // --retry-skipped by hand. That is precisely what the transient/deterministic split exists
        // to prevent.
        //
        // A genuine 404 comes back as `false`, not an exception, so it stays 'missing' - catching
        // both would send really-absent originals round the retry loop forever.
        try {
            $exists = Storage::exists($sourcePath);
        } catch (\Throwable $e) {
            // Deliberately not report()ed: the backfill walks thousands of rows, and the caller
            // already reports whatever it decides to do about this - with this detail in it.
            return $skipAll('read_failed', self::describeStorageFailure($e));
        }

        if (! $exists) {
            return $skipAll('missing');
        }

        $tempIn = tempnam(sys_get_temp_dir(), 'variant_src_');
        $tempOut = tempnam(sys_get_temp_dir(), 'variant_out_');

        $sourceImage = null;

        // canDecodePixels() below may raise memory_limit for this one image. The backfill walks
        // thousands of rows in one process and the queue worker is long-lived, so the raise is
        // undone in the finally rather than left standing for everything that follows.
        $previousMemoryLimit = ini_get('memory_limit');

        try {
            // The driver, not Storage::readStream(): that is the same call wrapped in a catch of
            // UnableToReadFile that returns null and DROPS the exception, and the exception is the
            // only place the S3 error survives. Anything else still escapes, as it did through
            // the adapter.
            try {
                $read = Storage::getDriver()->readStream($sourcePath);
            } catch (UnableToReadFile $e) {
                return $skipAll('read_failed', self::describeStorageFailure($e));
            }

            if (! $read) {
                // The file exists (checked above), so this is the disk failing to hand it over -
                // worth retrying, unlike a genuinely missing original.
                return $skipAll('read_failed');
            }

            $write = fopen($tempIn, 'w');
            if (! $write) {
                fclose($read);

                return $skipAll('failed');
            }

            stream_copy_to_stream($read, $write);
            fclose($write);
            fclose($read);

            // Header-only read, BEFORE any GD allocation. Everything below this line depends
            // on it having passed.
            $info = @getimagesize($tempIn);
            if ($info === false) {
                return $skipAll('unreadable');
            }

            [$srcWidth, $srcHeight] = $info;
            $mimeType = $info['mime'] ?? null;

            if ($srcWidth < 1 || $srcHeight < 1) {
                return $skipAll('unreadable');
            }

            // From the file's structure, before any decode: GD only ever sees the first frame.
            $animated = self::isAnimated($tempIn, $mimeType);

            // Measured, not assumed: canDecodePixels() raises memory_limit where that is all
            // this needs and the platform is willing, so a 20MP flyer gets its derivatives in a
            // console session even though it stays refused inside a pinned 128MB worker.
            if (! self::canDecodePixels($srcWidth * $srcHeight, $ceilingBytes, bytesPerPixel: self::decodeBytesPerPixel($mimeType))) {
                // The header's size, as displayed: too large to decode is not the same as unknown,
                // and a page can still declare the original's dimensions from it.
                return $skipAll(
                    'too_large',
                    $srcWidth.'x'.$srcHeight.', '.round($srcWidth * $srcHeight / 1_000_000, 1).'MP',
                    self::orientedSize((int) $srcWidth, (int) $srcHeight, self::exifOrientation($tempIn)),
                    $animated
                );
            }

            $sourceImage = self::decodeImage($mimeType, $tempIn);

            if (! $sourceImage) {
                // GD cannot decode an animated WebP at all, which ends here: no still thumbnail,
                // so every surface shows the original, and the flag still says why it moves.
                return $skipAll('unreadable', null, null, $animated);
            }

            $sourceImage = self::applyExifOrientation($sourceImage, $tempIn);

            // Re-read from the resource rather than reusing the header values: orientations 5-8
            // turn the image a quarter circle, which SWAPS width and height, and scaling against
            // the pre-rotation numbers would squash the derivative.
            $srcWidth = imagesx($sourceImage);
            $srcHeight = imagesy($sourceImage);
            $src = ['w' => $srcWidth, 'h' => $srcHeight];

            $results = self::writeWidths($sourceImage, $storedName, $widths, $srcWidth, $srcHeight, $tempOut, $ceilingBytes, $src, $animated);

            return $results;
        } finally {
            if ($sourceImage) {
                imagedestroy($sourceImage);
            }
            if (file_exists($tempIn)) {
                @unlink($tempIn);
            }
            if (file_exists($tempOut)) {
                @unlink($tempOut);
            }
            // After imagedestroy(), so usage has had its best chance to come back down - but
            // restoreMemoryLimit() checks rather than trusting that.
            self::restoreMemoryLimit($previousMemoryLimit);
        }
    }

    /**
     * Why generateStoredVariants() makes nothing of a stored name before anything is read: no name,
     * a demo seed, an outside URL, or a GD with no WebP. Null when it may go on.
     */
    private static function refusalBeforeReading(string $storedName): ?string
    {
        if (! $storedName) {
            return 'missing';
        }

        // Demo seed flyers ship in the repo as small WebPs already; there is nothing to gain
        // and no storage disk to write to.
        if (str_starts_with($storedName, 'demo_')) {
            return 'demo';
        }

        // A few legacy rows hold a full URL rather than a stored filename.
        if (str_starts_with($storedName, 'http')) {
            return 'external';
        }

        // Before any decoding, and before any I/O: a GD built without WebP support has no
        // imagewebp(), and calling it is a fatal Error. On the `sync` queue (the selfhost
        // default) that Error propagates out of the Event save that dispatched the job and turns
        // a successful flyer upload into a 500.
        if (! function_exists('imagewebp')) {
            return 'unsupported';
        }

        return null;
    }

    /** The decoded original by its type, or null where GD cannot read it (generateStoredVariants()). */
    private static function decodeImage(?string $mimeType, string $tempIn): mixed
    {
        return match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($tempIn),
            'image/png' => @imagecreatefrompng($tempIn),
            'image/gif' => @imagecreatefromgif($tempIn),
            'image/webp' => @imagecreatefromwebp($tempIn),
            default => null,
        };
    }

    /**
     * Every width generateStoredVariants() asked for, written from the decoded original, smallest
     * first, each with the original's size and whether it moves.
     *
     * @param  int[]  $widths
     * @param  array{w: int, h: int}  $src
     */
    private static function writeWidths(\GdImage $sourceImage, string $storedName, array $widths, int $srcWidth, int $srcHeight, string $tempOut, int $ceilingBytes, array $src, ?bool $animated): array
    {
        $results = [];
        // The last width written, and what writing it returned.
        $written = null;

        foreach ($widths as $width) {
            // A width past what every slot could always afford is only worth a file when it
            // is a wider picture than the last one. An original that is no wider than that
            // one, or a resample this process cannot afford (the output alone is up to 44MB
            // at 3840, beside the decoded original), records that last picture again: the
            // same file under the wider key, which the page reads as "nothing wider" rather
            // than as a skip that would mark the whole row.
            if ($width > self::UNMEASURED_VARIANT_WIDTH) {
                $destWidth = min($width, $srcWidth);
                $destPixels = $destWidth * max(1, (int) round($srcHeight * ($destWidth / $srcWidth)));
                $narrower = $written !== null && $written[1]['ok'] ? $written[1] : null;

                if ($narrower && $written[0] >= $srcWidth) {
                    $results[$width] = $narrower;

                    continue;
                }

                // Always measured, whatever happened to the narrower one: with nothing to
                // stand in for it, a resample this process cannot afford is a skip, never a
                // fatal out-of-memory error inside the save that queued this on `sync`.
                if (! self::canDecodePixels($destPixels, $ceilingBytes, 0)) {
                    $results[$width] = $narrower ?? ['ok' => false, 'filename' => null, 'reason' => 'too_large', 'src' => $src, 'animated' => $animated];

                    continue;
                }
            }

            $results[$width] = self::writeStoredVariant($sourceImage, $storedName, $width, $srcWidth, $srcHeight, $tempOut)
                + ['src' => $src, 'animated' => $animated];
            $written = [$width, $results[$width]];
        }

        return $results;
    }

    /**
     * One width of generateStoredVariants(): resample the decoded source and put it on the disk.
     *
     * @return array{ok: bool, filename: ?string, reason: ?string}
     */
    private static function writeStoredVariant(\GdImage $sourceImage, string $storedName, int $width, int $srcWidth, int $srcHeight, string $tempOut): array
    {
        $skip = fn (string $reason, ?string $detail = null) => ['ok' => false, 'filename' => null, 'reason' => $reason, 'detail' => $detail];

        $destWidth = min($width, $srcWidth);
        $destHeight = max(1, (int) round($srcHeight * ($destWidth / $srcWidth)));

        $destImage = imagecreatetruecolor($destWidth, $destHeight);
        if (! $destImage) {
            return $skip('failed');
        }

        try {
            // WebP carries alpha, and a flyer with a transparent background would otherwise
            // resample onto black.
            imagealphablending($destImage, false);
            imagesavealpha($destImage, true);
            $transparent = imagecolorallocatealpha($destImage, 0, 0, 0, 127);
            imagefill($destImage, 0, 0, $transparent);

            imagecopyresampled(
                $destImage, $sourceImage,
                0, 0, 0, 0,
                $destWidth, $destHeight,
                $srcWidth, $srcHeight
            );

            if (! imagewebp($destImage, $tempOut, self::VARIANT_QUALITY)) {
                return $skip('failed');
            }

            $destName = self::variantFilename($storedName, $width);
            $stream = fopen($tempOut, 'r');
            if (! $stream) {
                return $skip('failed');
            }

            // Explicitly public: the do_spaces disk defaults to public visibility, but the
            // local/public disks and any future S3 bucket must not be left to a default.
            //
            // The driver call Storage::put() makes for a stream, with the same options and the
            // same two exceptions caught - but kept. put() returns false on a disk without
            // `throw` (do_spaces sets none) and discards the S3 error, which is how an outage
            // reached Sentry as a bare "write_failed". Transient: worth another attempt.
            $failure = null;

            try {
                Storage::getDriver()->writeStream(self::storagePathFor($destName), $stream, ['visibility' => 'public']);
            } catch (UnableToWriteFile|UnableToSetVisibility $e) {
                $failure = self::describeStorageFailure($e);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if ($failure !== null) {
                return $skip('write_failed', $failure);
            }

            return ['ok' => true, 'filename' => $destName, 'reason' => null];
        } finally {
            imagedestroy($destImage);
        }
    }

    /**
     * Write a single WebP derivative. Thin wrapper over generateStoredVariants().
     *
     * @return array{ok: bool, filename: ?string, reason: ?string, detail?: ?string}
     */
    public static function generateStoredVariant(string $storedName, int $width = self::VARIANT_WIDTH): array
    {
        return self::generateStoredVariants($storedName, [$width])[$width];
    }

    /**
     * Remove every derivative of a stored image.
     *
     * Called when the original is replaced or its row is deleted. Derivative names are DERIVED
     * from the original's, so once that filename is gone nothing can address them again and they
     * would sit on Spaces forever - a replaced flyer stranded one file per width, every time.
     *
     * Walks a list of widths rather than whatever the row recorded: the saving hook nulls the
     * variants column before this could read it, and a run that failed halfway may have written
     * a file it never got to record. By default the list is every width any slot generates
     * (allVariantWidths()), so the caller never has to know which slot built the files - a
     * deletion that misses a width strands that file for good. A width that was never generated
     * costs one no-op delete.
     *
     * Never throws. This is cleanup beside a save that has already been decided, and a disk that
     * cannot delete a stale thumbnail must not fail the user's edit.
     *
     * @param  int[]|null  $widths
     */
    public static function deleteStoredVariants(string $storedName, ?array $widths = null): void
    {
        // Demo flyers ship in the repo and legacy http values are not ours; neither has
        // derivatives, and storagePathFor() would name something that is not theirs.
        if (! $storedName || str_starts_with($storedName, 'demo_') || str_starts_with($storedName, 'http')) {
            return;
        }

        foreach ($widths ?? self::allVariantWidths() as $width) {
            try {
                Storage::delete(self::storagePathFor(self::variantFilename($storedName, $width)));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Save image data to storage with proper format
     */
    public static function saveImageData(string $imageData, string $imageUrl, string $filenamePrefix = 'flyer_'): string
    {
        // Create a temporary file with the image data
        $tempFile = tempnam(sys_get_temp_dir(), 'event_'.uniqid().'_');
        file_put_contents($tempFile, $imageData);

        try {
            // Determine file extension based on detected format
            $format = self::detectImageFormat($imageData, $imageUrl);
            $extension = self::getImageExtension($format);
            $filename = strtolower($filenamePrefix.Str::random(32).'.'.$extension);

            $file = new UploadedFile($tempFile, $filenamePrefix.'.'.$extension);
            StoredFiles::store($file, $filename);

            return $filename;
        } finally {
            // Clean up temporary file
            if (file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    /**
     * Validate uploaded file for security
     */
    public static function validateUploadedFile($file, int $maxBytes = 5242880): void
    {
        // Check if file upload was successful
        if (! $file->isValid()) {
            throw new \Exception('File upload failed');
        }

        if ($file->getSize() > $maxBytes) {
            throw new \Exception('File too large. Maximum size is '.round($maxBytes / 1048576).'MB.');
        }

        // Use ImageUtils to validate MIME type and format
        $allowedMimes = [
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/gif',
            'image/webp',
        ];

        if (! in_array($file->getMimeType(), $allowedMimes)) {
            throw new \Exception('Invalid file type. Only images are allowed.');
        }

        // Additional security check using ImageUtils format detection
        $imageData = file_get_contents($file->getRealPath());
        $imageUrl = $file->getClientOriginalName();
        $detectedFormat = self::detectImageFormat($imageData, $imageUrl);

        $allowedFormats = ['jpeg', 'jpg', 'png', 'gif', 'webp'];
        if (! in_array($detectedFormat, $allowedFormats)) {
            throw new \Exception('Invalid file format detected.');
        }
    }

    /**
     * Generate a thumbnail from a source image
     *
     * @param  string  $sourcePath  Path to source image
     * @param  string  $destPath  Path to save thumbnail
     * @param  int  $width  Target width
     * @param  int  $height  Target height
     * @param  int  $quality  JPEG quality (0-100)
     * @return bool True on success, false on failure
     */
    public static function generateThumbnail(string $sourcePath, string $destPath, int $width, int $height, int $quality = 80): bool
    {
        if (! file_exists($sourcePath)) {
            return false;
        }

        // Get source image info
        $imageInfo = getimagesize($sourcePath);
        if ($imageInfo === false) {
            return false;
        }

        $sourceWidth = $imageInfo[0];
        $sourceHeight = $imageInfo[1];
        $mimeType = $imageInfo['mime'];

        // Create source image resource based on type
        switch ($mimeType) {
            case 'image/png':
                $sourceImage = imagecreatefrompng($sourcePath);
                break;
            case 'image/jpeg':
                $sourceImage = imagecreatefromjpeg($sourcePath);
                break;
            case 'image/gif':
                $sourceImage = imagecreatefromgif($sourcePath);
                break;
            case 'image/webp':
                $sourceImage = imagecreatefromwebp($sourcePath);
                break;
            default:
                return false;
        }

        if ($sourceImage === false) {
            return false;
        }

        // Create destination image
        $destImage = imagecreatetruecolor($width, $height);
        if ($destImage === false) {
            imagedestroy($sourceImage);

            return false;
        }

        // Preserve transparency for the resampling process
        imagealphablending($destImage, false);
        imagesavealpha($destImage, true);

        // Resize/resample the image
        $result = imagecopyresampled(
            $destImage,
            $sourceImage,
            0, 0, 0, 0,
            $width, $height,
            $sourceWidth, $sourceHeight
        );

        if (! $result) {
            imagedestroy($sourceImage);
            imagedestroy($destImage);

            return false;
        }

        // Ensure destination directory exists
        $destDir = dirname($destPath);
        if (! is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        // Save as JPEG
        $result = imagejpeg($destImage, $destPath, $quality);

        // Clean up
        imagedestroy($sourceImage);
        imagedestroy($destImage);

        return $result;
    }

    /**
     * Generate a WebP version of a source image
     *
     * @param  string  $sourcePath  Path to source image
     * @param  string  $destPath  Path to save WebP file
     * @param  int  $quality  WebP quality (0-100)
     * @return bool True on success, false on failure
     */
    public static function generateWebP(string $sourcePath, string $destPath, int $quality = 80): bool
    {
        if (! file_exists($sourcePath)) {
            return false;
        }

        $imageInfo = getimagesize($sourcePath);
        if ($imageInfo === false) {
            return false;
        }

        $mimeType = $imageInfo['mime'];

        switch ($mimeType) {
            case 'image/png':
                $sourceImage = imagecreatefrompng($sourcePath);
                break;
            case 'image/jpeg':
                $sourceImage = imagecreatefromjpeg($sourcePath);
                break;
            default:
                return false;
        }

        if ($sourceImage === false) {
            return false;
        }

        // Preserve alpha transparency for PNGs
        if ($mimeType === 'image/png') {
            imagealphablending($sourceImage, true);
            imagesavealpha($sourceImage, true);
        }

        // Ensure destination directory exists
        $destDir = dirname($destPath);
        if (! is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $result = imagewebp($sourceImage, $destPath, $quality);

        imagedestroy($sourceImage);

        return $result;
    }

    /**
     * Resize an image in place so its longest side is at most $maxDim pixels.
     *
     * No-op if the image is already within the limit, or if it is animated (isAnimated()): GD
     * decodes the first frame only, so the re-encode stored a still picture in place of the
     * owner's animation. Preserves aspect ratio, transparency, and original format. Returns false
     * if the image is too large to safely decode within current memory limits.
     */
    public static function resizeImageToMax(
        string $path,
        int $maxDim = 2000,
        int $quality = 85,
        int $ceilingBytes = self::IMAGE_MEMORY_CEILING_BYTES,
        bool $reencodePhotos = false
    ): bool {
        if (! file_exists($path)) {
            return false;
        }

        $info = @getimagesize($path);
        if ($info === false) {
            return false;
        }

        [$srcWidth, $srcHeight] = $info;
        $mimeType = $info['mime'] ?? null;

        // $reencodePhotos rewrites a JPEG or WebP that is already small enough anyway, for a
        // surface that publishes the original (the gallery): the re-encode is what drops its
        // EXIF block, and with it the GPS position a phone photo carries.
        $reencode = $reencodePhotos && in_array($mimeType, ['image/jpeg', 'image/webp'], true);

        if ($srcWidth <= $maxDim && $srcHeight <= $maxDim && ! $reencode) {
            return true;
        }

        // Kept whole, frames and all, at its full size. The derivative pipeline still makes the
        // still thumbnails the cards show, and the flyer's page shows this original.
        if (self::isAnimated($path, $mimeType)) {
            return true;
        }

        // BEFORE canDecodePixels(), which raises memory_limit as a side effect. Capturing after
        // it snapshots the raised value, so the finally restores the raise to itself and the
        // process keeps it - and on a long-lived one that ratchets, because every later image
        // then measures against the already-raised limit. Callers include the web upload path,
        // which goes on to do the rest of an event save.
        $previousMemoryLimit = ini_get('memory_limit');

        try {
            // Refuse what will not fit rather than risk an OOM during decode. This was a flat
            // 16MP, a third hardcoded ceiling for the same GD decode that generateStoredVariants()
            // guarded at 12MP and AbstractEventDesign budgeted properly.
            //
            // The old 16MP stays as the unmeasured floor so this is purely additive: everything
            // that resized before still resizes, and 16MP up to whatever the ceiling affords now
            // resizes too. Tightening here would be the wrong direction - a refusal means the
            // ORIGINAL is stored at full size (SaveEvent ignores the return value), which is
            // exactly the oversized flyer the thumbnail pipeline then has to cope with.
            if (! self::canDecodePixels($srcWidth * $srcHeight, $ceilingBytes, floorPixels: 16_000_000)) {
                return false;
            }

            return self::resizeDecodedImage($path, $mimeType, $maxDim, $quality);
        } finally {
            self::restoreMemoryLimit($previousMemoryLimit);
        }
    }

    /**
     * The decode-and-rewrite half of resizeImageToMax(), split out so the memory_limit raised for
     * it is restored on every one of its exits rather than on the happy path only.
     */
    private static function resizeDecodedImage(string $path, ?string $mimeType, int $maxDim, int $quality): bool
    {
        switch ($mimeType) {
            case 'image/jpeg':
                $sourceImage = @imagecreatefromjpeg($path);
                break;
            case 'image/png':
                $sourceImage = @imagecreatefrompng($path);
                break;
            case 'image/gif':
                $sourceImage = @imagecreatefromgif($path);
                break;
            case 'image/webp':
                $sourceImage = @imagecreatefromwebp($path);
                break;
            default:
                return false;
        }

        if (! $sourceImage) {
            return false;
        }

        // This path re-encodes, and every encoder below drops the EXIF block, so a phone photo
        // would lose the only record of which way up it is. Applied here rather than at the top
        // because the early return above keeps the original bytes (and their tag) untouched.
        $sourceImage = self::applyExifOrientation($sourceImage, $path);

        // Orientations 5-8 swap width and height, so the destination has to be measured from the
        // ROTATED image, not from the header read before the decode.
        $srcWidth = imagesx($sourceImage);
        $srcHeight = imagesy($sourceImage);

        // Never up: a re-encode of a photo already inside the limit keeps its size.
        $scale = min(1, $maxDim / max($srcWidth, $srcHeight));
        $dstWidth = (int) round($srcWidth * $scale);
        $dstHeight = (int) round($srcHeight * $scale);

        $destImage = imagecreatetruecolor($dstWidth, $dstHeight);
        if (! $destImage) {
            imagedestroy($sourceImage);

            return false;
        }

        if (in_array($mimeType, ['image/png', 'image/gif', 'image/webp'], true)) {
            imagealphablending($destImage, false);
            imagesavealpha($destImage, true);
            $transparent = imagecolorallocatealpha($destImage, 0, 0, 0, 127);
            imagefill($destImage, 0, 0, $transparent);
        }

        imagecopyresampled(
            $destImage, $sourceImage,
            0, 0, 0, 0,
            $dstWidth, $dstHeight,
            $srcWidth, $srcHeight
        );

        $ok = match ($mimeType) {
            'image/jpeg' => imagejpeg($destImage, $path, $quality),
            'image/png' => imagepng($destImage, $path, 6),
            'image/gif' => imagegif($destImage, $path),
            'image/webp' => imagewebp($destImage, $path, $quality),
            default => false,
        };

        imagedestroy($sourceImage);
        imagedestroy($destImage);

        return $ok;
    }

    /**
     * An image's average colour as `#rrggbb`, or null when GD cannot read it: the placeholder a
     * gallery tile paints while the photo loads. One 1x1 resample of the decoded image, so it
     * costs about what the resize before it did.
     */
    public static function averageColor(string $path): ?string
    {
        $info = @getimagesize($path);

        if ($info === false) {
            return null;
        }

        // Captured BEFORE canDecodePixels(), which raises memory_limit, and put back on every
        // exit - the same ratchet resizeImageToMax() guards against.
        $previousMemoryLimit = ini_get('memory_limit');

        try {
            if (! self::canDecodePixels(($info[0] ?? 0) * ($info[1] ?? 0))) {
                return null;
            }

            return self::averageColorOfDecoded($path, $info['mime'] ?? null);
        } finally {
            self::restoreMemoryLimit($previousMemoryLimit);
        }
    }

    private static function averageColorOfDecoded(string $path, ?string $mime): ?string
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/gif' => @imagecreatefromgif($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };

        if (! $image) {
            return null;
        }

        $pixel = imagecreatetruecolor(1, 1);
        // A transparent PNG averages against white, which is what the page behind it mostly is.
        imagefill($pixel, 0, 0, imagecolorallocate($pixel, 255, 255, 255));
        imagecopyresampled($pixel, $image, 0, 0, 0, 0, 1, 1, imagesx($image), imagesy($image));
        $rgb = imagecolorat($pixel, 0, 0);

        imagedestroy($image);
        imagedestroy($pixel);

        return sprintf('#%02x%02x%02x', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
    }

    /**
     * Clean up temporary file from an UploadedFile object
     *
     * @param  UploadedFile  $file  The uploaded file to clean up
     */
    public static function cleanupUploadedFile(UploadedFile $file): void
    {
        $path = $file->getRealPath();
        if ($path && file_exists($path)) {
            @unlink($path);
        }
    }
}
