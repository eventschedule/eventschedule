<?php

namespace App\Services\Setups;

use App\Models\SetupRequest;
use App\Services\Media\ImageUtils;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The pictures of a setup request, drawn again from their pixels before anybody looks at them: what the
 * screen reads, what the reader reads and what is put on the schedule are the very same bytes, so a
 * file that shows one thing to one program and another to the next shows one thing to all three, and
 * nothing beside the picture (its EXIF, a comment, a second file behind it) goes any further.
 *
 * They wait where participants' files do: private, on the DEFAULT disk, because on hosted the job that
 * reads them runs in another container than the page that took them.
 */
final class SetupPictures
{
    public const FOLDER = 'setup-pictures';

    public const MAX = 10;

    /** What the door allows a picture to weigh is less; this is where reading one stops. */
    private const MAX_BYTES = 12 * 1024 * 1024;

    private const MAX_SIDE = 1800;

    private const HEADER_WIDE = 1200;

    /** @param  array<int, string>  $jpegs  by the picture's place in the request, from 1; an unreadable one is missing */
    private function __construct(private readonly array $jpegs, private readonly int $came) {}

    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.default'));
    }

    public static function of(SetupRequest $request): self
    {
        $rows = array_slice((array) $request->pictures, 0, self::MAX);
        $jpegs = [];
        foreach (array_values($rows) as $at => $row) {
            $bytes = self::bytes((string) ($row['path'] ?? ''));
            $jpegs[$at + 1] = $bytes === null ? null : self::draw($bytes);
        }

        return new self(array_filter($jpegs, is_string(...)), count($rows));
    }

    /**
     * Pictures that are no request's, for the command that tries the reader by hand.
     *
     * @param  list<string>  $pictures
     */
    public static function fromBytes(array $pictures): self
    {
        $jpegs = [];
        foreach ($pictures as $at => $bytes) {
            $jpegs[$at + 1] = self::draw($bytes);
        }

        return new self(array_filter($jpegs, is_string(...)), count($pictures));
    }

    /** How many came, the unreadable ones with them: what a picture's number is counted in. */
    public function count(): int
    {
        return $this->came;
    }

    /** @return list<int> the numbers of the pictures forModel() gives, in its order */
    public function numbers(): array
    {
        return array_keys($this->jpegs);
    }

    /**
     * Those that would be cut or blurred in the wide strip at the top of a page: narrower than 4:3, or
     * under 1200 pixels wide. Measured as drawn, so a phone's photo counts the way up it is seen.
     *
     * @return list<int>
     */
    public function small(): array
    {
        return array_keys(array_filter($this->jpegs, function (string $jpeg): bool {
            [$wide, $high] = getimagesizefromstring($jpeg) ?: [0, 1];

            return $wide < self::HEADER_WIDE || $wide * 3 < $high * 4;
        }));
    }

    /** @return list<array{data: string, mime: string}> */
    public function forModel(): array
    {
        return array_values(array_map(fn (string $jpeg) => ['data' => $jpeg, 'mime' => 'image/jpeg'], $this->jpegs));
    }

    /** One of them as a file of its own, which the save that takes it may write over. */
    public function file(?int $at): ?UploadedFile
    {
        $jpeg = $this->jpegs[$at] ?? null;
        if ($jpeg === null) {
            return null;
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'setup');
        if (file_put_contents($path, $jpeg) === false) {
            return null;
        }

        return new UploadedFile($path, 'picture.jpg', 'image/jpeg', null, true);
    }

    /** From its pixels alone; null when it is no picture, or too large to open. */
    private static function draw(string $bytes): ?string
    {
        $local = (string) tempnam(sys_get_temp_dir(), 'setup');
        $limit = ini_get('memory_limit');
        try {
            if (file_put_contents($local, $bytes) === false) {
                return null;
            }
            $size = @getimagesize($local);
            if (! $size || ! ImageUtils::canDecodePixels($size[0] * $size[1], bytesPerPixel: ImageUtils::decodeBytesPerPixel($size['mime']))) {
                return null;
            }
            $image = @imagecreatefromstring($bytes);

            return $image ? self::jpeg(ImageUtils::applyExifOrientation($image, $local)) : null;
        } finally {
            @unlink($local);
            ImageUtils::restoreMemoryLimit($limit);
        }
    }

    private static function bytes(string $path): ?string
    {
        if (! preg_match('#^'.self::FOLDER.'/[A-Za-z0-9_\-/]+\.[a-z]{3,4}$#D', $path)) {
            return null;
        }

        $stream = self::disk()->exists($path) ? self::disk()->readStream($path) : null;
        if (! $stream) {
            return null;
        }
        $bytes = (string) stream_get_contents($stream, self::MAX_BYTES + 1);
        fclose($stream);

        return $bytes === '' || strlen($bytes) > self::MAX_BYTES ? null : $bytes;
    }

    private static function jpeg(\GdImage $image): string
    {
        [$wide, $high] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::MAX_SIDE / max($wide, $high));
        [$w, $h] = [max(1, (int) round($wide * $scale)), max(1, (int) round($high * $scale))];
        $drawn = imagecreatetruecolor($w, $h);
        // What is see-through is laid on white, for every reader alike.
        imagefill($drawn, 0, 0, (int) imagecolorallocate($drawn, 255, 255, 255));
        imagecopyresampled($drawn, $image, 0, 0, 0, 0, $w, $h, $wide, $high);
        ob_start();
        imagejpeg($drawn, null, 88);

        return (string) ob_get_clean();
    }
}
