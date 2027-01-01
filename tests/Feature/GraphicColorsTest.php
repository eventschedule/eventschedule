<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Queries\Events\GraphicEvents;
use App\Services\Graphics\Designs\GridDesign;
use App\Services\Graphics\Designs\ListDesign;
use App\Services\Graphics\Designs\RowDesign;
use App\Services\Graphics\SavedGraphic;
use App\Utils\ColorUtils;
use App\View\Schedules\GraphicPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Any color for the dates and the border of an Events graphic: the color chosen is the color drawn,
 * and a date can be read whatever stands behind it.
 */
class GraphicColorsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['timezone' => 'UTC', 'background' => 'solid', 'background_color' => '#fdf6d8']);
    }

    /** A flyer that is white, black, grey and red in turn: no color reads on all of it. */
    #[DataProvider('layouts')]
    public function test_a_date_in_any_color_reads_on_any_flyer(string $layout, ?string $position): void
    {
        foreach (['#ffe000', '#d6a326', '#ff0000', '#777777', '#000040', '#ffffff', '#000000', '#1d9e4b'] as $color) {
            $design = $this->design($layout, ['date_position' => $position, 'date_color' => $color, 'qr_codes' => false]);
            $design->ink = (int) hexdec(substr($color, 1));
            $design->flyer = $this->stripes();
            $design->generate();

            $this->assertNotEmpty($design->lines, "{$layout} {$position} wrote no date in {$color}");
            $this->assertGreaterThanOrEqual(4.5, round(min($design->lines), 2), "{$layout} {$position} in {$color}");
        }
    }

    public static function layouts(): array
    {
        return [
            'grid on the flyer' => ['grid', 'overlay'], 'grid above it' => ['grid', 'above'],
            'rows on the flyer' => ['row', 'overlay'], 'rows above it' => ['row', 'above'],
            'list' => ['list', null],
        ];
    }

    public function test_a_date_that_reads_as_it_is_gets_nothing_behind_it(): void
    {
        $above = function (?string $color): \GdImage {
            $design = $this->design('row', ['date_position' => 'above', 'date_style' => 'poster', 'date_color' => $color, 'qr_codes' => false]);
            $design->flyer = $this->stripes();

            return imagecreatefromstring($design->generate());
        };
        // The corner of the date's line, where no letter is
        $corner = fn (\GdImage $im) => sprintf('#%06x', imagecolorat($im, 13, 13) & 0xFFFFFF);

        $this->assertSame('#fdf6d8', $corner($above(null)));
        $this->assertSame('#fdf6d8', $corner($above('#7a1010')));
        $this->assertNotSame('#fdf6d8', $corner($above('#ffe000')), 'yellow on cream has nothing behind it');
    }

    public function test_the_border_takes_any_color_and_the_named_ones_stay(): void
    {
        $corner = function (?string $border): string {
            $design = $this->design('grid', ['border' => $border]);
            $design->flyer = $this->stripes();

            return sprintf('#%06x', imagecolorat(imagecreatefromstring($design->generate()), 0, 0) & 0xFFFFFF);
        };

        $this->assertSame('#2f7d6b', $corner('#2F7D6B'));
        $this->assertSame('#000000', $corner('black'));
        $this->assertSame('#fdf6d8', $corner(null));
        $this->assertSame('#fdf6d8', $corner('teal'), 'a word that is no color drew a border');
    }

    public function test_the_colors_are_kept_shown_and_drawn_for_everything_made_from_the_settings(): void
    {
        $this->createEvent($this->role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'flyer_image_url' => 'demo_flyer_jazz-card.webp']);
        $ask = ['date_position' => 'above', 'qr_codes' => 0, 'date_color' => '#1d9e4b', 'border' => '#2f7d6b'];

        $this->save(['layout' => 'row', 'qr_codes' => false] + $ask)->assertOk();
        $shown = GraphicPage::pageSettings($this->role->fresh());
        $this->assertSame(['#1d9e4b', '#2f7d6b'], [$shown['date_color'], $shown['border']]);

        $preview = $this->actingAs($this->owner)->getJson(route('event.generate_graphic_data', ['subdomain' => $this->role->subdomain, 'type' => 'image', 'layout' => 'row'] + $ask))->assertOk()->json('image');
        $role = $this->role->fresh();
        $saved = (new SavedGraphic($role))->draw(GraphicEvents::saved($role)->poster());
        $this->assertTrue($preview === base64_encode($saved), 'the saved graphic is not the one in the preview');

        $plain = $this->actingAs($this->owner)->getJson(route('event.generate_graphic_data', ['subdomain' => $this->role->subdomain, 'type' => 'image', 'layout' => 'row', 'date_color' => ''] + $ask))->json('image');
        $this->assertTrue($preview !== $plain, 'the color of the date changed nothing');
    }

    public function test_what_is_no_color_is_refused(): void
    {
        foreach (['red', '#12', '#abc', '#12345g', 'url(x)'] as $bad) {
            $this->save(['border' => $bad])->assertStatus(422);
            $this->save(['date_color' => $bad])->assertStatus(422);
        }
        $this->save(['border' => 'accent', 'date_color' => null])->assertOk();

        // And one that stands in the settings all the same draws as none.
        $this->role->fresh()->forceFill(['graphic_settings' => ['border' => 'red', 'date_color' => ['#ffffff']]])->save();
        $shown = GraphicPage::pageSettings($this->role->fresh());
        $this->assertSame(['', ''], [$shown['date_color'], $shown['border']]);
    }

    private function save(array $settings)
    {
        return $this->actingAs($this->owner)->postJson(route('event.save_graphic_settings', ['subdomain' => $this->role->subdomain]), $settings);
    }

    private function stripes(): string
    {
        $im = imagecreatetruecolor(400, 500);
        foreach ([[255, 255, 255], [0, 0, 0], [128, 128, 128], [200, 30, 30]] as $i => $rgb) {
            imagefilledrectangle($im, $i * 100, 0, ($i * 100) + 99, 499, imagecolorallocate($im, ...$rgb));
        }
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    private function events(): Collection
    {
        return collect(range(1, 2))->map(fn (int $i) => $this->createEvent($this->role, [
            'starts_at' => now()->addDays($i)->setTime(20, 0)->toDateTimeString(),
            'flyer_image_url' => "https://images.example.test/flyer{$i}.png",
        ])->fresh());
    }

    /** One of the three designs, which notes how well each line in the color `ink` can be read. */
    private function design(string $layout, array $options): GridDesign|RowDesign|ListDesign
    {
        return match ($layout) {
            'grid' => new class($this->role, $this->events(), false, $options) extends GridDesign
            {
                use ReadsItsDates;
            },
            'row' => new class($this->role, $this->events(), false, $options) extends RowDesign
            {
                use ReadsItsDates;
            },
            'list' => new class($this->role, $this->events(), false, $options) extends ListDesign
            {
                use ReadsItsDates;
            },
        };
    }
}

/** What the three designs in this file have in common: a flyer by hand, and a look at each line before it is written. */
trait ReadsItsDates
{
    /** @var array<int, float> the least contrast each line in the chosen color had with what was under it */
    public array $lines = [];

    public int $ink = 0;

    private array $last = [];

    public string $flyer = '';

    protected function fetchImageData(string $url, int $timeout = 30): string|false
    {
        return $this->flyer;
    }

    protected function addText(string $text, int $x, int $y, int $fontSize, int $color, string $weight = 'regular', ?bool $isRtl = null): void
    {
        // Rows writes a plain date twice, a pixel apart: the second lies on the first
        $again = $this->last === [$text, $x - 1, $y];
        $this->last = [$text, $x, $y];
        if ($color === $this->ink && ! $again) {
            $font = $this->getSmartFontPath($text, $weight);
            $least = 21.0;
            for ($atX = $x; $atX < $x + $this->getTextWidth($text, $fontSize, $font); $atX++) {
                for ($atY = $y; $atY < $y + 14; $atY++) {
                    $ground = sprintf('#%06x', imagecolorat($this->im, $atX, $atY) & 0xFFFFFF);
                    $least = min($least, ColorUtils::getContrastRatio($ground, sprintf('#%06x', $color)));
                }
            }
            $this->lines[] = $least;
        }
        parent::addText($text, $x, $y, $fontSize, $color, $weight, $isRtl);
    }
}
