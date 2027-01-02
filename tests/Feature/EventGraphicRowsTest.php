<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Services\Graphics\Designs\RowDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Rows layout as a board made by hand: every flyer whole, rows that come out even, the date
 * large on the background, a border around it all, and codes only where they are wanted. Pictures
 * are handed to the design by overriding fetchImageData(), so nothing is read from the network.
 */
class EventGraphicRowsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const HEADER_URL = 'https://images.example.test/header.png';

    public function test_the_rows_hold_about_the_same_and_no_flyer_is_left_alone(): void
    {
        $this->assertSame([3, 4], $this->rowSizes(7));
        $this->assertSame([6, 6], $this->rowSizes(12));
        $this->assertSame([5], $this->rowSizes(5));
        $this->assertSame([2, 2], $this->rowSizes(4, ['max_per_row' => 3]));
        $this->assertSame([1, 1, 1], $this->rowSizes(3, ['max_per_row' => 1]));
    }

    /** Four corners in four colors: a flyer cropped to a row's shape lost two of them. */
    public function test_a_flyer_is_drawn_whole(): void
    {
        $design = $this->design(2, ['qr_codes' => false], sizes: [[400, 500], [600, 400]]);
        $im = $this->picture($design);

        [$gap, $margin] = [9, 10];
        $width = $design->getWidth() - (2 * $margin) - $gap;
        // At one height the first is 0.8 of it wide and the second 1.5
        $height = (int) round($width / 2.3);
        $first = (int) round($height * 0.8);

        foreach ([[$margin, $first], [$margin + $first + $gap, (int) round($height * 1.5)]] as [$x, $w]) {
            $this->assertNear([220, 20, 20], $this->rgb($im, $x + 6, $margin + 6), 'top left');
            $this->assertNear([20, 160, 20], $this->rgb($im, $x + $w - 7, $margin + 6), 'top right');
            $this->assertNear([20, 20, 220], $this->rgb($im, $x + 6, $margin + $height - 7), 'bottom left');
            $this->assertNear([220, 200, 20], $this->rgb($im, $x + $w - 7, $margin + $height - 7), 'bottom right');
        }
    }

    public function test_one_tall_flyer_does_not_become_a_wall(): void
    {
        $this->assertLessThanOrEqual(620, $this->design(1, [], sizes: [[400, 800]])->getHeight());
    }

    public function test_a_header_as_wide_as_the_rows_is_drawn_whole(): void
    {
        $header = $this->solid(1600, 220, [220, 20, 20]);
        imagefilledrectangle($header, 0, 0, 1599, 20, imagecolorallocate($header, 20, 160, 20));

        $im = $this->picture($this->design(6, ['header_image_url' => self::HEADER_URL], $header));

        $this->assertNear([20, 160, 20], $this->rgb($im, 5, 2));
    }

    public function test_the_codes_can_be_left_off_and_are_drawn_otherwise(): void
    {
        $drawn = function (array $options): int {
            $design = $this->design(3, $options);
            $design->generate();

            return $design->codes;
        };

        $this->assertSame(3, $drawn([]));
        $this->assertSame(3, $drawn(['qr_codes' => true]));
        $this->assertSame(0, $drawn(['qr_codes' => false]));
    }

    /**
     * Pressed as hard as PNG can be, twenty flyers held a web worker for four times as long, for a
     * file three percent smaller. The two top bits of the second byte of the picture's data say how
     * hard it was pressed (RFC 1950, FLEVEL), and 3 is the hardest.
     */
    public function test_the_finished_picture_is_not_pressed_at_the_slowest_level(): void
    {
        $file = $this->design(3)->generate();
        $data = strpos($file, 'IDAT');

        $this->assertNotFalse($data);
        $this->assertLessThan(3, ord($file[$data + 5]) >> 6);
    }

    public function test_the_border_goes_around_the_graphic_and_covers_none_of_it(): void
    {
        $header = $this->solid(1600, 200, [220, 20, 20]);
        $plain = $this->design(3, ['header_image_url' => self::HEADER_URL], $header);
        $framed = $this->design(3, ['header_image_url' => self::HEADER_URL, 'border' => 'black'], $header);
        $this->picture($plain);
        $im = $this->picture($framed);

        $border = intdiv($framed->getWidth() - $plain->getWidth(), 2);
        $this->assertGreaterThanOrEqual(8, $border);
        $this->assertSame($plain->getHeight() + ($border * 2), $framed->getHeight());
        $this->assertSame([$framed->getWidth(), $framed->getHeight()], [imagesx($im), imagesy($im)]);

        foreach ([[0, 0], [imagesx($im) - 1, imagesy($im) - 1], [$border - 1, 300]] as [$x, $y]) {
            $this->assertNear([0, 0, 0], $this->rgb($im, $x, $y), "border at {$x},{$y}");
        }
        $this->assertNear([220, 20, 20], $this->rgb($im, $border, $border), 'the header starts inside it');
        $headerEnds = $border + (int) (200 * $plain->getWidth() / 1600);
        $this->assertNear([0, 0, 0], $this->rgb($im, $border + 2, $headerEnds + 1), 'the line under the header');
    }

    /** The date was small white letters on a grey bar; now it is written on the background itself. */
    #[DataProvider('dateStyles')]
    public function test_the_date_reads_on_a_light_and_on_a_dark_background(?string $style): void
    {
        foreach (['#ffffff' => 0, '#101010' => 255] as $ground => $ink) {
            // An ink that cannot be read there is not used, whatever the schedule's font color is
            $role = $this->schedule(['background' => 'solid', 'background_color' => $ground, 'font_color' => $ground]);
            $im = $this->picture($this->design(2, ['date_position' => 'above', 'date_style' => $style], role: $role));

            $found = 0;
            for ($y = 12; $y < 58; $y++) {
                for ($x = 0; $x < imagesx($im); $x++) {
                    $found += $this->rgb($im, $x, $y) === [$ink, $ink, $ink] ? 1 : 0;
                }
            }
            $this->assertGreaterThan(400, $found, "no letters in {$ink} on {$ground}");
        }
    }

    public static function dateStyles(): array
    {
        return ['plain' => [null], 'poster' => ['poster']];
    }

    /**
     * The Hebrew and Arabic fonts hold no digits, so each one came out as the same empty box: two
     * different dates drew the same picture.
     */
    #[DataProvider('days')]
    public function test_the_digits_of_a_date_are_drawn(string $language, string $day, ?string $style): void
    {
        $role = $this->schedule(['language_code' => $language, 'background' => 'solid', 'background_color' => '#ffffff']);
        $drawn = fn (string $text) => sha1($this->design(1, [
            'date_position' => 'above', 'date_style' => $style, 'overlay_text' => $text, 'qr_codes' => false,
        ], role: $role)->generate());

        $this->assertNotSame($drawn($day.' 18'), $drawn($day.' 14'));
    }

    public static function days(): array
    {
        return [
            'hebrew' => ['he', 'ג׳', null],
            'hebrew poster' => ['he', 'ג׳', 'poster'],
            'arabic' => ['ar', 'ثلاثاء', null],
            'arabic, which the poster faces do not hold' => ['ar', 'ثلاثاء', 'poster'],
            'english' => ['en', 'Tue', 'poster'],
        ];
    }

    private function rowSizes(int $events, array $options = []): array
    {
        $rows = new \ReflectionProperty(RowDesign::class, 'rowAssignments');

        return array_map('count', $rows->getValue($this->design($events, $options)));
    }

    private function schedule(array $attributes = []): Role
    {
        return $this->createRole($this->createOwner(), 'venue', $attributes + ['timezone' => 'UTC']);
    }

    private function design(int $events, array $options = [], ?\GdImage $header = null, ?Role $role = null, array $sizes = []): RowDesign
    {
        $role ??= $this->schedule();
        $list = collect(range(0, $events - 1))->map(function (int $i) use ($role) {
            $event = $this->createEvent($role, ['starts_at' => now()->addDays($i + 1)->setTime(20, 0)->toDateTimeString()]);
            $event->forceFill(['flyer_image_url' => "https://images.example.test/flyer{$i}.png"])->saveQuietly();

            return $event->fresh();
        });

        $pictures = [self::HEADER_URL => $header ? $this->png($header) : false];
        foreach ($list as $i => $event) {
            [$w, $h] = $sizes[$i] ?? [400, 500];
            $pictures[$event->flyer_image_url] = $this->png($this->corners($w, $h));
        }

        return new class($role, $list, false, $options, $pictures) extends RowDesign
        {
            public int $codes = 0;

            public function __construct(Role $role, $events, bool $directRegistration, array $options, private array $pictures)
            {
                parent::__construct($role, $events, $directRegistration, $options);
            }

            protected function fetchImageData(string $url, int $timeout = 30): string|false
            {
                return $this->pictures[$url] ?? false;
            }

            protected function drawsQrCodes(): bool
            {
                $draws = parent::drawsQrCodes();
                $this->codes += $draws ? 1 : 0;

                return $draws;
            }
        };
    }

    private function picture(RowDesign $design): \GdImage
    {
        return imagecreatefromstring($design->generate());
    }

    private function solid(int $width, int $height, array $rgb): \GdImage
    {
        $im = imagecreatetruecolor($width, $height);
        imagefilledrectangle($im, 0, 0, $width, $height, imagecolorallocate($im, ...$rgb));

        return $im;
    }

    private function corners(int $width, int $height): \GdImage
    {
        $im = $this->solid($width, $height, [128, 128, 128]);
        $box = 40;
        foreach ([[0, 0, [220, 20, 20]], [1, 0, [20, 160, 20]], [0, 1, [20, 20, 220]], [1, 1, [220, 200, 20]]] as [$right, $low, $rgb]) {
            $x = $right * ($width - $box);
            $y = $low * ($height - $box);
            imagefilledrectangle($im, $x, $y, $x + $box, $y + $box, imagecolorallocate($im, ...$rgb));
        }

        return $im;
    }

    private function png(\GdImage $im): string
    {
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    private function rgb(\GdImage $im, int $x, int $y): array
    {
        $color = imagecolorsforindex($im, imagecolorat($im, $x, $y));

        return [$color['red'], $color['green'], $color['blue']];
    }

    private function assertNear(array $expected, array $actual, string $message = ''): void
    {
        foreach ($expected as $i => $channel) {
            $this->assertEqualsWithDelta($channel, $actual[$i], 12, $message.' got '.implode(',', $actual));
        }
    }
}
