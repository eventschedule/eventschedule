<?php

namespace App\Services\Graphics;

use GdImage;

/**
 * One line in a poster's lettering: heavy, narrow and a little worn, as hand-made event boards have
 * it. Latin and digits are set in Anton and Hebrew in Karantina (resources/fonts, both under the
 * Open Font License); a line with any other script is not drawn, and the caller sets it plainly.
 */
final class PosterLettering
{
    private const LATIN = 'Anton-Regular.ttf';

    private const HEBREW = 'Karantina-Bold.ttf';

    /** Karantina's letters are shorter than Anton's at one size; this makes them stand as tall. */
    private const HEBREW_SIZE = 1.45;

    /** A size in points draws Anton's digits this many pixels tall, for each point. */
    private const DIGIT_HEIGHT = 1.147;

    /** Drawn this much larger and brought down, so the specks are finer than a pixel is. */
    private const SCALE = 3;

    /**
     * Draw the line centred in the box, its digits $height pixels tall or as tall as fits the width.
     * False, with nothing drawn, for a line these fonts cannot set. The characters in $marked
     * (VisualText::pieces()) are in the second color.
     *
     * @param  array<int, true>  $marked
     */
    public static function draw(GdImage $im, string $text, int $x, int $y, int $width, int $boxHeight, int $height, int $color, array $marked = [], ?int $second = null): bool
    {
        $text = trim($text);
        if ($text === '' || ! self::canSet($text)) {
            return false;
        }

        $size = $height * self::SCALE / self::DIGIT_HEIGHT;
        $pieces = self::measure($text, $size, $marked);
        $lineWidth = array_sum(array_column($pieces, 'advance'));
        if ($lineWidth > $width * self::SCALE) {
            $size *= $width * self::SCALE / $lineWidth;
            $pieces = self::measure($text, $size, $marked);
            $lineWidth = array_sum(array_column($pieces, 'advance'));
        }

        // Room around the line for a stroke that leaves its own box (a slash, a comma)
        $pad = (int) ceil($size / 2);
        $tall = (int) ceil($size * self::DIGIT_HEIGHT);
        $layerWidth = (int) ceil($lineWidth) + ($pad * 2);
        $layerHeight = $tall + ($pad * 2);
        $layer = imagecreatetruecolor($layerWidth, $layerHeight);
        imagealphablending($layer, false);
        $clear = (127 << 24) | ($color & 0xFFFFFF);
        imagefilledrectangle($layer, 0, 0, $layerWidth, $layerHeight, $clear);

        imagealphablending($layer, true);
        $cursor = (float) $pad;
        foreach ($pieces as $piece) {
            imagettftext($layer, $piece['size'], 0, (int) round($cursor), $pad + $tall, ($piece['marked'] ? $second ?? $color : $color) & 0xFFFFFF, $piece['font'], $piece['text']);
            $cursor += $piece['advance'];
        }
        self::wear($layer, $layerWidth, $layerHeight, $clear, $text);

        imagecopyresampled(
            $im, $layer,
            (int) round($x + (($width - ($layerWidth / self::SCALE)) / 2)),
            (int) round($y + (($boxHeight - ($layerHeight / self::SCALE)) / 2)),
            0, 0,
            (int) round($layerWidth / self::SCALE), (int) round($layerHeight / self::SCALE),
            $layerWidth, $layerHeight
        );
        imagedestroy($layer);

        return true;
    }

    /** How many pixels wide draw() sets a line whose digits are $height tall, given the room. */
    public static function width(string $text, int $height, array $marked = []): int
    {
        return (int) ceil(array_sum(array_column(self::measure(trim($text), $height * self::SCALE / self::DIGIT_HEIGHT, $marked), 'advance')) / self::SCALE);
    }

    /** Whether both fonts together hold every letter of it. */
    public static function canSet(string $text): bool
    {
        return function_exists('imagettftext')
            && preg_match('/^[\x{0020}-\x{017F}\x{05D0}-\x{05EA}\x{05F3}\x{05F4}\x{2010}-\x{2014}\x{2018}-\x{201D}]+$/u', $text) === 1;
    }

    /** @return array<int, array{text: string, font: string, size: float, advance: int, marked: bool}> */
    private static function measure(string $text, float $size, array $marked): array
    {
        return array_map(function (array $piece) use ($size) {
            $hebrew = $piece[1] === 'hebrew';
            $font = resource_path('fonts/'.($hebrew ? self::HEBREW : self::LATIN));
            $pointSize = $hebrew ? $size * self::HEBREW_SIZE : $size;
            $box = imagettfbbox($pointSize, 0, $font, $piece[0]);

            return ['text' => $piece[0], 'font' => $font, 'size' => $pointSize, 'advance' => $box[2], 'marked' => ! empty($piece[2])];
        }, VisualText::pieces($text, $marked));
    }

    /** Specks of the ground showing through, the same ones each time a line is drawn. */
    private static function wear(GdImage $layer, int $width, int $height, int $clear, string $text): void
    {
        imagealphablending($layer, false);

        $seed = crc32($text);
        $next = function (int $below) use (&$seed): int {
            $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;

            return intdiv($seed, 65536) % max(1, $below);
        };

        $speck = max(2, (int) round($height / 70));
        for ($i = intdiv($width * $height, $speck * $speck * 26); $i > 0; $i--) {
            $across = 1 + $next($speck * 2);
            imagefilledellipse($layer, $next($width), $next($height), $across, 1 + $next($speck * 2), $clear);
        }
    }
}
