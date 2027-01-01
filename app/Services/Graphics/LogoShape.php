<?php

namespace App\Services\Graphics;

use App\Services\Storage\StoredFiles;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Where the drawing in a logo's picture is, without the empty ground around it, so that a logo cut
 * round for a header can be made as large as it goes with nothing of it lost: a wide name would lose
 * its ends, and a badge saved with a broad margin would stand lost in the middle of its circle.
 *
 * Read off a small copy. Ground is what is see-through, and the one color all four corners share.
 * A picture that has neither and is about square is a photo or a painted badge from edge to edge: it
 * fills the circle, because whole inside it, it would be a square on a white plate.
 */
final class LogoShape
{
    /** How much of a circle a logo that is all inside it may use. */
    public const AIR = 0.94;

    /** The longest side of the copy that is read. */
    private const SAMPLE = 96;

    /** How far apart, in any of red, green and blue, two pixels of one plain ground may be: a JPEG is never quite flat. */
    private const SAME = 36;

    /** The middle of the drawing, and how far from there its furthest point is, in pixels of the picture. */
    public readonly float $x;

    public readonly float $y;

    public readonly float $reach;

    /** The color to put around it: the ground it already has, or white, or black around light letters with no ground. */
    public readonly string $ground;

    public readonly float $ratio;

    public function __construct(GdImage $picture)
    {
        [$width, $height] = [imagesx($picture), imagesy($picture)];
        $this->ratio = round($width / $height, 4);
        $scale = min(1, self::SAMPLE / max($width, $height));
        [$wide, $tall] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
        $small = imagecreatetruecolor($wide, $tall);
        imagealphablending($small, false);
        imagecopyresampled($small, $picture, 0, 0, 0, 0, $wide, $tall, $width, $height);

        $edge = self::edge($small, $wide, $tall);
        $drawn = self::drawn($small, $wide, $tall, $edge);
        $this->ground = $edge === null ? self::around($drawn) : sprintf('#%06x', $edge);

        $across = array_column($drawn, 0) ?: [0, $wide - 1];
        $down = array_column($drawn, 1) ?: [0, $tall - 1];
        [$x, $y] = [(min($across) + max($across) + 1) / 2, (min($down) + max($down) + 1) / 2];
        $reach = $drawn === [] ? hypot($wide, $tall) / 2 : max(array_map(
            fn (array $at) => hypot(abs($at[0] + 0.5 - $x) + 0.5, abs($at[1] + 0.5 - $y) + 0.5), $drawn
        ));

        $this->x = $x * $width / $wide;
        $this->y = $y * $height / $tall;
        if ($edge === null && count($drawn) === $wide * $tall && max($this->ratio, 1 / $this->ratio) < 1.25) {
            $this->reach = min($width, $height) / 2 * self::AIR * 0.99;

            return;
        }
        // A speck on an empty page is not blown up to fill the circle.
        $this->reach = max($reach * $width / $wide, max($width, $height) * 0.15);
    }

    /** The shape of a stored picture, or null when the file is gone. */
    public static function stored(string $file): ?self
    {
        $picture = @imagecreatefromstring((string) Storage::get(StoredFiles::path($file)));

        return $picture ? new self($picture) : null;
    }

    /** The one color of the four corners, or null where they differ or are see-through. */
    private static function edge(GdImage $small, int $wide, int $tall): ?int
    {
        $corners = array_map(fn (array $at) => imagecolorat($small, ...$at), [[0, 0], [$wide - 1, 0], [0, $tall - 1], [$wide - 1, $tall - 1]]);
        foreach ($corners as $corner) {
            if (self::clear($corner) || self::apart($corner, $corners[0]) > self::SAME) {
                return null;
            }
        }

        return $corners[0] & 0xFFFFFF;
    }

    /** @return array<int, array{0: int, 1: int, 2: int}> each pixel that is no ground: across, down, its color */
    private static function drawn(GdImage $small, int $wide, int $tall, ?int $edge): array
    {
        $drawn = [];
        for ($y = 0; $y < $tall; $y++) {
            for ($x = 0; $x < $wide; $x++) {
                $color = imagecolorat($small, $x, $y);
                if (! self::clear($color) && ($edge === null || self::apart($color, $edge) > self::SAME)) {
                    $drawn[] = [$x, $y, $color & 0xFFFFFF];
                }
            }
        }

        return $drawn;
    }

    /** White, unless what is drawn is so light itself that white would hide it. */
    private static function around(array $drawn): string
    {
        $light = array_map(fn (array $at) => 0.299 * ($at[2] >> 16 & 0xFF) + 0.587 * ($at[2] >> 8 & 0xFF) + 0.114 * ($at[2] & 0xFF), $drawn);

        return $light !== [] && array_sum($light) / count($light) > 215 ? '#000000' : '#ffffff';
    }

    private static function clear(int $color): bool
    {
        return ($color >> 24 & 0x7F) > 90;
    }

    private static function apart(int $one, int $other): int
    {
        return max(abs(($one >> 16 & 0xFF) - ($other >> 16 & 0xFF)), abs(($one >> 8 & 0xFF) - ($other >> 8 & 0xFF)), abs(($one & 0xFF) - ($other & 0xFF)));
    }
}
