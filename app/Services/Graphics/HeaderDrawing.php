<?php

namespace App\Services\Graphics;

use App\Services\Storage\StoredFiles;
use Closure;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Draws a built header (HeaderDesign). It is always drawn at one size, WIDTH across, and brought to
 * the width of the graphic it goes on, so the picture in the editor and the header of every layout
 * are the same drawing: there is no second renderer in the browser that could differ from it. The
 * editor lays its handles over boxes(), what each item covered here.
 */
final class HeaderDrawing
{
    public const WIDTH = 3200;

    /** A band is this many times as tall as its letters, and reaches this far past them, in letter heights. */
    private const BAND_HEIGHT = 2.0;

    private const BAND_ENDS = 0.85;

    /** How much of a round picture's diameter its ring takes on each side. */
    private const RING = 0.025;

    private const PLAIN_FONTS = ['latin' => 'NotoSans-Bold.ttf', 'hebrew' => 'NotoSansHebrew-Bold.ttf', 'arabic' => 'NotoSansArabic-Bold.ttf'];

    private GdImage $im;

    private int $height;

    /** @var array<int, array{x: float, y: float, w: float, h: float, ratio?: float}> */
    private array $boxes = [];

    /** How wide the picture being drawn is for its height, whatever it is cut to. */
    private ?float $ratio = null;

    /**
     * @param  array  $design  from HeaderDesign
     * @param  Closure(string): string  $words  fills the variables of a line of text
     */
    public function __construct(array $design, Closure $words)
    {
        $this->height = max(1, (int) round(self::WIDTH * $design['height']));
        $this->im = imagecreatetruecolor(self::WIDTH, $this->height);
        imagealphablending($this->im, true);
        imagefilledrectangle($this->im, 0, 0, self::WIDTH, $this->height, self::ink($design['color']));

        if ($design['picture'] && $ground = $this->open($design['picture'])) {
            $this->cover($ground);
        }

        foreach ($design['items'] as $item) {
            $this->ratio = null;
            [$x, $y, $width, $height] = match ($item['kind']) {
                'text' => $this->text($item, $words($item['text'])),
                'strip' => $this->strip($item),
                default => $this->picture($item),
            };
            $this->boxes[] = [
                'x' => round($x / self::WIDTH, 5),
                'y' => round($y / $this->height, 5),
                'w' => round($width / self::WIDTH, 5),
                'h' => round($height / $this->height, 5),
            ] + ($this->ratio === null ? [] : ['ratio' => $this->ratio]);
        }
    }

    public function image(): GdImage
    {
        return $this->im;
    }

    /** @return array<int, array{x: float, y: float, w: float, h: float, ratio?: float}> what each item covers, in shares of the header, and a picture's own shape */
    public function boxes(): array
    {
        return $this->boxes;
    }

    private static function ink(string $hex): int
    {
        return (int) hexdec(substr($hex, 1));
    }

    /** A stored picture, or null when the file is gone. Each is let go once it is drawn: forty at once are too much to hold. */
    private function open(string $file): ?GdImage
    {
        $bytes = Storage::get(StoredFiles::path($file));

        return $bytes ? (@imagecreatefromstring($bytes) ?: null) : null;
    }

    /** The background picture over the whole header, its middle kept where the shapes differ. */
    private function cover(GdImage $ground): void
    {
        [$width, $height] = [imagesx($ground), imagesy($ground)];
        $scale = max(self::WIDTH / $width, $this->height / $height);
        $cropWidth = min($width, (int) ceil(self::WIDTH / $scale));
        $cropHeight = min($height, (int) ceil($this->height / $scale));

        imagecopyresampled($this->im, $ground, 0, 0, intdiv($width - $cropWidth, 2), intdiv($height - $cropHeight, 2), self::WIDTH, $this->height, $cropWidth, $cropHeight);
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} */
    private function picture(array $item): array
    {
        $picture = $this->open($item['file']);
        $this->ratio = $picture ? round(imagesx($picture) / imagesy($picture), 4) : 1.0;
        $tall = max(4, (int) round($item['size'] * $this->height));
        $wide = $item['round'] || ! $picture ? $tall : max(4, (int) round($tall * imagesx($picture) / imagesy($picture)));
        if ($wide > self::WIDTH) {
            $tall = max(4, (int) round($tall * self::WIDTH / $wide));
            $wide = self::WIDTH;
        }
        $x = (int) round($item['x'] * self::WIDTH - $wide / 2);
        $y = (int) round($item['y'] * $this->height - $tall / 2);

        if ($picture && $item['round']) {
            $this->disc($picture, $x, $y, $tall, $item);
        } elseif ($picture) {
            imagecopyresampled($this->im, $picture, $x, $y, 0, 0, $wide, $tall, imagesx($picture), imagesy($picture));
        }

        return [$x, $y, $wide, $tall];
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} */
    private function strip(array $item): array
    {
        $wide = max(4, (int) round($item['width'] * self::WIDTH));
        $tall = max(4, (int) round($item['size'] * $this->height));
        $x = (int) round($item['x'] * self::WIDTH - $wide / 2);
        $y = (int) round($item['y'] * $this->height - $tall / 2);

        $item['round']
            ? $this->round($x, $y, $wide, $tall, self::ink($item['color']))
            : imagefilledrectangle($this->im, $x, $y, $x + $wide - 1, $y + $tall - 1, self::ink($item['color']));

        return [$x, $y, $wide, $tall];
    }

    /**
     * A logo in a circle of color, inside a ring when it has one. At an 'inside' of 1 all of the
     * logo is in the circle, with a little air, or a photo fills it (LogoShape); larger, it is cut by it.
     */
    private function disc(GdImage $picture, int $x, int $y, int $across, array $item): void
    {
        $edge = $item['ring'] !== '' ? max(1, (int) round($across * self::RING)) : 0;
        $inner = $across - 2 * $edge;
        if ($edge) {
            // Half a pixel under the picture's own edge, so no ground shows between the two.
            $this->round($x, $y, $across, $across, self::ink($item['ring']), $inner / 2 - 1);
        }

        $shape = new LogoShape($picture);
        $scale = $inner / 2 * LogoShape::AIR * $item['inside'] / $shape->reach;
        $layer = imagecreatetruecolor($inner, $inner);
        imagefilledrectangle($layer, 0, 0, $inner, $inner, self::ink($item['fill']));
        imagecopyresampled(
            $layer, $picture,
            (int) round($inner / 2 - $shape->x * $scale), (int) round($inner / 2 - $shape->y * $scale), 0, 0,
            max(1, (int) round(imagesx($picture) * $scale)), max(1, (int) round(imagesy($picture) * $scale)), imagesx($picture), imagesy($picture)
        );
        imagealphablending($layer, false);

        $radius = $inner / 2;
        for ($row = 0; $row < $inner; $row++) {
            for ($column = 0; $column < $inner; $column++) {
                $covered = $radius - hypot($column + 0.5 - $radius, $row + 0.5 - $radius) + 0.5;
                if ($covered >= 1) {
                    // The rest of the row is inside, as far as the mirror of this column.
                    $column = max($column, $inner - $column - 2);

                    continue;
                }
                $color = imagecolorat($layer, $column, $row);
                $alpha = 127 - (int) round((127 - ($color >> 24 & 0x7F)) * max(0, $covered));
                imagesetpixel($layer, $column, $row, $alpha << 24 | $color & 0xFFFFFF);
            }
        }

        imagecopy($this->im, $layer, $x + $edge, $y + $edge, 0, 0, $inner, $inner);
    }

    /**
     * A filled shape with round ends and smooth edges: a disc where it is as wide as tall. $hole
     * is the radius of the middle left out of a disc, for a ring.
     */
    private function round(int $x, int $y, int $width, int $height, int $color, float $hole = 0): void
    {
        $radius = min($width, $height) / 2;
        for ($row = 0; $row < $height; $row++) {
            $down = $row + 0.5 < $radius ? $radius - $row - 0.5 : max(0, $row + 0.5 - ($height - $radius));
            for ($column = 0; $column < $width; $column++) {
                $from = $column + 0.5;
                $side = $from < $radius ? $radius - $from : max(0, $from - ($width - $radius));
                $away = hypot($side, $down);
                $covered = min(1, max(0, $radius - $away + 0.5)) - ($hole > 0 ? min(1, max(0, $hole - $away + 0.5)) : 0);
                if ($covered >= 1 && $hole <= 0) {
                    $end = $width - $column - 1;
                    imageline($this->im, $x + $column, $y + $row, $x + max($column, $end), $y + $row, $color);
                    $column = max($column, $end);

                    continue;
                }
                if ($covered > 0) {
                    imagesetpixel($this->im, $x + $column, $y + $row, (127 - (int) round(127 * $covered)) << 24 | $color);
                }
            }
        }
    }

    /**
     * One line on its band. *Words between stars* take the second color when there is one; the
     * stars themselves are never drawn.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function text(array $item, string $line): array
    {
        [$line, $marked] = self::marks($line);
        $ink = self::ink($item['color']);
        $second = self::ink($item['mark'] ?: $item['color']);
        $tall = max(4, (int) round($item['size'] * $this->height));
        $poster = $item['style'] === 'poster' && PosterLettering::canSet($line);

        $wide = $line === '' ? 0 : ($poster ? PosterLettering::width($line, $tall, $marked) : $this->plainWidth($line, $tall, $marked));
        if ($wide > self::WIDTH) {
            $tall = max(4, (int) floor($tall * self::WIDTH / $wide));
            $wide = self::WIDTH;
        }

        $bandTall = (int) round($tall * ($item['band'] ? self::BAND_HEIGHT : 1.3));
        $bandWide = (int) round(max($wide + ($item['band'] ? 2 * self::BAND_ENDS * $tall : 0), $item['band'] ? $item['band_width'] * self::WIDTH : 0, $bandTall));
        $x = (int) round($item['x'] * self::WIDTH - $bandWide / 2);
        $y = (int) round($item['y'] * $this->height - $bandTall / 2);
        if ($item['band']) {
            $this->round($x, $y, $bandWide, $bandTall, self::ink($item['band']));
        }

        if ($line !== '') {
            $poster
                ? PosterLettering::draw($this->im, $line, $x, $y, $bandWide, $bandTall, $tall, $ink, $marked, $second)
                : $this->plain($line, $x + intdiv($bandWide - $wide, 2), $y + intdiv($bandTall + $tall, 2), $tall, $marked, $ink, $second);
        }

        return [$x, $y, $bandWide, $bandTall];
    }

    /**
     * The line without its stars, and which of its characters stood between two of them. A star
     * with no partner is a star.
     *
     * @return array{0: string, 1: array<int, true>}
     */
    private static function marks(string $line): array
    {
        $parts = explode('*', $line);
        if (count($parts) % 2 === 0) {
            $last = array_pop($parts);
            $parts[array_key_last($parts)] .= '*'.$last;
        }

        $marked = [];
        $at = 0;
        foreach ($parts as $i => $part) {
            $length = (int) preg_match_all('/\X/u', $part);
            for ($end = $at + $length; $at < $end; $at++) {
                if ($i % 2 === 1) {
                    $marked[$at] = true;
                }
            }
        }

        // Counted from the first letter that is drawn: a space before a star is trimmed away.
        $line = implode('', $parts);
        $shift = strlen($line) - strlen(ltrim($line));

        return [trim($line), array_combine(array_map(fn (int $at) => $at - $shift, array_keys($marked)), $marked)];
    }

    /** The size at which Noto's capitals and digits are $tall pixels. */
    private static function plainSize(int $tall): float
    {
        return $tall * 0.75 / 0.714;
    }

    private function plainWidth(string $line, int $tall, array $marked): int
    {
        return (int) ceil(array_sum(array_map(
            fn (array $piece) => imagettfbbox(self::plainSize($tall), 0, resource_path('fonts/'.self::PLAIN_FONTS[$piece[1]]), $piece[0])[2],
            VisualText::pieces($line, $marked)
        )));
    }

    private function plain(string $line, int $x, int $baseline, int $tall, array $marked, int $ink, int $second): void
    {
        $size = self::plainSize($tall);
        foreach (VisualText::pieces($line, $marked) as $piece) {
            $font = resource_path('fonts/'.self::PLAIN_FONTS[$piece[1]]);
            imagettftext($this->im, $size, 0, $x, $baseline, ! empty($piece[2]) ? $second : $ink, $font, $piece[0]);
            $x += imagettfbbox($size, 0, $font, $piece[0])[2];
        }
    }
}
