<?php

namespace Tests\Support;

use App\Services\Graphics\VisualText;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A picture somebody might send with a setup request, drawn here so that the set needs no files.
 *
 *  - lines: [text, height in points, grey from 0 (black) to 255 (white)], from the top
 *  - busy: a crowded photo under them, as far as a program can make one
 *  - corner: one more line, small, in the bottom corner over the busy part
 *  - turned: degrees, anticlockwise
 *  - photo: taken with a phone: a sheet on a dark table, lit from one side, a little out of focus
 *  - mark: a round sign above the lines, as a logo has
 */
final class SetupPicture
{
    private const WIDE = 1000;

    private const HIGH = 1300;

    /**
     * @param  array{lines: list<array{0: string, 1: int, 2: int}>, busy?: bool, corner?: string, turned?: int, photo?: bool, mark?: bool}  $picture
     * @return array{data: string, mime: string}
     */
    public static function draw(array $picture): array
    {
        $image = imagecreatetruecolor(self::WIDE, self::HIGH);
        imagefill($image, 0, 0, self::grey($image, 255));
        if ($picture['busy'] ?? false) {
            self::crowd($image);
        }

        $y = 60;
        if ($picture['mark'] ?? false) {
            imagefilledellipse($image, 500, 330, 420, 420, self::grey($image, 30));
            imagefilledellipse($image, 500, 330, 300, 300, self::grey($image, 255));
            imagefilledpolygon($image, [500, 200, 610, 420, 390, 420], self::grey($image, 30));
            $y = 600;
        }
        foreach ($picture['lines'] as [$text, $size, $grey]) {
            $y += (int) ($size * 1.9);
            if ($picture['busy'] ?? false) {
                imagefilledrectangle($image, 50, $y - (int) ($size * 1.3), self::WIDE - 50, $y + (int) ($size * 0.5), self::grey($image, 250));
            }
            self::write($image, $text, $size, 60, $y, self::grey($image, $grey));
        }
        if (isset($picture['corner'])) {
            self::write($image, $picture['corner'], 15, 470, self::HIGH - 40, self::grey($image, 235));
        }
        $photo = $picture['photo'] ?? false;
        if ($picture['turned'] ?? 0) {
            $image = imagerotate($image, $picture['turned'], self::grey($image, $photo ? 70 : 255));
        }
        if ($photo) {
            self::shade($image);
        }

        ob_start();
        imagejpeg($image, null, $photo ? 60 : 90);

        return ['data' => (string) ob_get_clean(), 'mime' => 'image/jpeg'];
    }

    private static function write(\GdImage $image, string $text, int $size, int $x, int $y, int $ink): void
    {
        foreach (VisualText::pieces($text) as [$piece, $script]) {
            $font = resource_path('fonts/'.['latin' => 'NotoSans', 'hebrew' => 'NotoSansHebrew', 'arabic' => 'NotoSansArabic'][$script].'-Regular.ttf');
            $box = (array) imagettftext($image, $size, 0, $x, $y, $ink, $font, $piece);
            $x = (int) $box[2];
        }
    }

    private static function shade(\GdImage $image): void
    {
        for ($x = 0; $x < imagesx($image); $x++) {
            $dark = (int) round(127 - 70 * $x / imagesx($image));
            imageline($image, $x, 0, $x, imagesy($image), (int) imagecolorallocatealpha($image, 20, 15, 10, $dark));
        }
        imagefilter($image, IMG_FILTER_GAUSSIAN_BLUR);
    }

    /** The same crowd each time: what the model is asked about must not change from run to run. */
    private static function crowd(\GdImage $image): void
    {
        $random = new Randomizer(new Mt19937(7));
        for ($i = 0; $i < 1400; $i++) {
            $shade = imagecolorallocatealpha($image, $random->getInt(20, 190), $random->getInt(20, 150), $random->getInt(20, 130), $random->getInt(20, 80));
            imagefilledellipse($image, $random->getInt(0, self::WIDE), $random->getInt(0, self::HIGH), $random->getInt(15, 150), $random->getInt(15, 190), (int) $shade);
        }
    }

    private static function grey(\GdImage $image, int $grey): int
    {
        return (int) imagecolorallocate($image, $grey, $grey, $grey);
    }
}
