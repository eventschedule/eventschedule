<?php

namespace Tests\Feature;

use App\Actions\Schedules\DeleteSchedule;
use App\Actions\Schedules\DeleteScheduleInput;
use App\Models\Role;
use App\Models\User;
use App\Services\Graphics\EventGraphicGenerator;
use App\Services\Graphics\EventTextGenerator;
use App\Services\Graphics\GraphicLink;
use App\Services\Graphics\HeaderDesign;
use App\Services\Graphics\HeaderDrawing;
use App\Services\Graphics\HeaderPictures;
use App\Services\Graphics\LogoShape;
use App\Utils\UrlUtils;
use App\View\Schedules\GraphicEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** "Build it here": the header of the Events graphic put together on its page (HeaderDesign, HeaderDrawing). */
class GraphicHeaderTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'curator', ['name' => 'Town Board', 'accent_color' => '#112233', 'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d')]);
    }

    private function to(string $name, array $more = []): string
    {
        return route('event.'.$name, ['subdomain' => $this->role->subdomain] + $more);
    }

    /** A picture of one color, added to the header's shelf as the page adds it. */
    private function picture(string $hex = '#00ff00', int $width = 60, int $height = 60): string
    {
        return $this->actingAs($this->owner)->post($this->to('graphic_header_pictures'), ['picture' => $this->png($hex, $width, $height)], ['Accept' => 'application/json'])->assertOk()->json('file');
    }

    private function png(string $hex, int $width, int $height): UploadedFile
    {
        $im = imagecreatetruecolor($width, $height);
        imagefilledrectangle($im, 0, 0, $width, $height, (int) hexdec(substr($hex, 1)));
        $path = tempnam(sys_get_temp_dir(), 'header_test_');
        imagepng($im, $path);

        return new UploadedFile($path, 'The hall.png', 'image/png', null, true);
    }

    private function design(array $items = [], array $more = []): array
    {
        return $more + ['on' => true, 'height' => 0.2, 'color' => '#336699', 'picture' => null, 'items' => $items];
    }

    private function draw(array $design): HeaderDrawing
    {
        return new HeaderDrawing(HeaderDesign::clean($this->role->refresh(), $design), fn (string $text) => $text);
    }

    /** The color at a place of a drawing, both given in shares of it. */
    private function at(\GdImage $im, float $x, float $y): string
    {
        return sprintf('#%06x', imagecolorat($im, (int) (imagesx($im) * $x), (int) (imagesy($im) * $y)) & 0xFFFFFF);
    }

    private function assertNear(string $expected, string $actual, string $message = ''): void
    {
        foreach ([1, 3, 5] as $i) {
            $this->assertEqualsWithDelta(hexdec(substr($expected, $i, 2)), hexdec(substr($actual, $i, 2)), 6, trim("{$message} {$expected} against {$actual}"));
        }
    }

    private function save(array $settings): TestResponse
    {
        return $this->actingAs($this->owner)->postJson($this->to('save_graphic_settings'), $settings);
    }

    public function test_each_thing_is_drawn_where_it_was_put(): void
    {
        $file = $this->picture();
        $drawing = $this->draw($this->design([
            ['kind' => 'picture', 'file' => $file, 'x' => 0.1, 'y' => 0.5, 'size' => 0.5],
            ['kind' => 'picture', 'file' => $file, 'x' => 0.9, 'y' => 0.5, 'size' => 0.5, 'round' => true, 'ring' => '#ff0000'],
            ['kind' => 'text', 'text' => 'Tonight', 'x' => 0.5, 'y' => 0.5, 'size' => 0.2, 'color' => '#ffffff', 'band' => '#000000', 'band_width' => 0.4],
        ]));
        $im = $drawing->image();

        $this->assertSame([HeaderDrawing::WIDTH, 640], [imagesx($im), imagesy($im)]);
        $this->assertSame('#336699', $this->at($im, 0.25, 0.5), 'the header\'s own color between them');
        // A square of half the height is 320 of 3200 wide: 0.05 to 0.15.
        foreach ([['#00ff00', 0.1, 0.5], ['#00ff00', 0.052, 0.27], ['#336699', 0.045, 0.5], ['#336699', 0.1, 0.22],
            // Cut round: nothing in its corner, the ring at its edge, the picture in its middle.
            ['#336699', 0.853, 0.27], ['#ff0000', 0.852, 0.5], ['#00ff00', 0.9, 0.5]] as [$color, $x, $y]) {
            $this->assertNear($color, $this->at($im, $x, $y), "at {$x}, {$y}");
        }
        $this->assertSame(['#000000', '#336699'], [$this->at($im, 0.32, 0.5), $this->at($im, 0.295, 0.5)], 'the band is as wide as it was made');

        $boxes = $drawing->boxes();
        $this->assertEqualsWithDelta([0.05, 0.25, 0.1, 0.5, 1.0], array_values($boxes[0]), 0.001);
        $this->assertEqualsWithDelta([0.3, 0.3, 0.4, 0.4], array_values($boxes[2]), 0.001);
    }

    public function test_a_strip_of_color_lies_behind_what_is_put_on_it(): void
    {
        $strip = ['kind' => 'strip', 'x' => 0.5, 'y' => 0.5, 'width' => 0.8, 'size' => 0.5, 'color' => '#117755', 'round' => true];
        $drawing = $this->draw($this->design([$strip, ['kind' => 'picture', 'file' => $this->picture(), 'x' => 0.5, 'y' => 0.5, 'size' => 0.3]]));
        $im = $drawing->image();
        foreach ([['#117755', 0.2, 0.5], ['#117755', 0.3, 0.27], ['#00ff00', 0.5, 0.5], ['#336699', 0.05, 0.5], ['#336699', 0.5, 0.22], ['#336699', 0.102, 0.27]] as [$color, $x, $y]) {
            $this->assertNear($color, $this->at($im, $x, $y), "at {$x}, {$y}");
        }
        $this->assertEqualsWithDelta([0.1, 0.25, 0.8, 0.5], array_values($drawing->boxes()[0]), 0.001);
        $this->assertNear('#117755', $this->at($this->draw($this->design([['round' => false] + $strip]))->image(), 0.102, 0.27), 'square ends reach into the corner');
    }

    public function test_a_logo_cut_round_is_whole_in_its_circle_on_its_own_ground(): void
    {
        // A wide name: red at its far left and far right, on white with a broad margin.
        $wide = imagecreatetruecolor(400, 200);
        imagefilledrectangle($wide, 0, 0, 400, 200, 0xFFFFFF);
        imagefilledrectangle($wide, 60, 85, 339, 114, 0x0000FF);
        imagefilledrectangle($wide, 60, 85, 79, 114, 0xFF0000);
        imagefilledrectangle($wide, 320, 85, 339, 114, 0xFF0000);
        $shape = new LogoShape($wide);
        $this->assertSame(['#ffffff', 2.0], [$shape->ground, $shape->ratio]);
        $this->assertEqualsWithDelta([200, 100, 141], [$shape->x, $shape->y, $shape->reach], 6, 'the margin is no part of it');

        $path = tempnam(sys_get_temp_dir(), 'header_test_');
        imagepng($wide, $path);
        $added = $this->actingAs($this->owner)->post($this->to('graphic_header_pictures'), ['picture' => new UploadedFile($path, 'wide.png', 'image/png', null, true)], ['Accept' => 'application/json'])->assertOk();
        $this->assertEquals(['#ffffff', 2], [$added->json('fill'), $added->json('ratio')]);

        $round = ['kind' => 'picture', 'file' => $added->json('file'), 'x' => 0.5, 'y' => 0.5, 'size' => 1, 'round' => true, 'fill' => '#ffff00'];
        $im = $this->draw($this->design([$round]))->image();
        $red = fn (\GdImage $im, int $from, int $to) => count(array_filter(range($from, $to, 2), function (int $x) use ($im) {
            $color = imagecolorat($im, $x, 320);

            return ($color >> 16 & 0xFF) > 200 && ($color >> 8 & 0xFF) < 90 && ($color & 0xFF) < 90;
        }));
        $this->assertGreaterThan(10, $red($im, 1284, 1400), 'its left end is there');
        $this->assertGreaterThan(10, $red($im, 1800, 1916), 'and its right');
        $this->assertNear('#ffff00', sprintf('#%06x', imagecolorat($im, 1600, 12) & 0xFFFFFF), 'the color chosen around it');

        $larger = $this->draw($this->design([['inside' => 2] + $round]))->image();
        $this->assertSame(0, $red($larger, 1284, 1916), 'larger, its ends are cut');
    }

    public function test_a_photo_that_is_about_square_fills_its_circle_and_a_wide_one_is_whole(): void
    {
        $reach = function (int $width, int $height): float {
            $im = imagecreatetruecolor($width, $height);
            imagefilledrectangle($im, 0, 0, $width, intdiv($height, 2), 0xCC3311);
            imagefilledrectangle($im, 0, intdiv($height, 2), $width, $height, 0x115522);

            return (new LogoShape($im))->reach;
        };
        $this->assertLessThan(50, $reach(100, 100));
        $this->assertGreaterThan(150, $reach(300, 100));
    }

    public function test_the_color_around_a_logo_is_the_one_it_has(): void
    {
        $ground = function (?int $fill, int $letters): string {
            $im = imagecreatetruecolor(100, 100);
            imagealphablending($im, false);
            imagefilledrectangle($im, 0, 0, 100, 100, $fill ?? 127 << 24);
            imagefilledrectangle($im, 30, 40, 70, 60, $letters);

            return (new LogoShape($im))->ground;
        };
        $this->assertSame(['#123456', '#ffffff', '#000000'], [$ground(0x123456, 0xFFFFFF), $ground(null, 0x202020), $ground(null, 0xFAFAFA)]);
    }

    public function test_the_last_in_the_list_stands_in_front(): void
    {
        $green = ['kind' => 'picture', 'file' => $this->picture(), 'x' => 0.5, 'y' => 0.5, 'size' => 0.5];
        $red = ['file' => $this->picture('#ff0000')] + $green;

        $this->assertNear('#ff0000', $this->at($this->draw($this->design([$green, $red]))->image(), 0.5, 0.5));
        $this->assertNear('#00ff00', $this->at($this->draw($this->design([$red, $green]))->image(), 0.5, 0.5));
    }

    public function test_a_background_picture_covers_the_header_around_its_middle(): void
    {
        $file = $this->actingAs($this->owner)->post($this->to('graphic_header_pictures'), ['picture' => $this->png('#884422', 400, 400), 'background' => 1], ['Accept' => 'application/json'])->json('file');
        $im = $this->draw($this->design([], ['picture' => $file]))->image();

        foreach ([[0.001, 0.01], [0.999, 0.99], [0.5, 0.5]] as [$x, $y]) {
            $this->assertNear('#884422', $this->at($im, $x, $y));
        }
    }

    public function test_words_between_stars_take_the_second_color_in_either_direction(): void
    {
        foreach (['poster', 'plain'] as $style) {
            foreach (['*Tonight* in town' => 'left', '*הערב* בעיר 01/1' => 'right'] as $text => $side) {
                $im = $this->draw($this->design([['kind' => 'text', 'text' => $text, 'x' => 0.5, 'y' => 0.5, 'size' => 0.4, 'color' => '#ffffff', 'mark' => '#ff0000', 'style' => $style]], ['color' => '#000000']))->image();
                $red = $white = [];
                for ($x = 0; $x < imagesx($im); $x += 2) {
                    for ($y = 0; $y < imagesy($im); $y += 4) {
                        $color = imagecolorat($im, $x, $y) & 0xFFFFFF;
                        if ($color === 0xFF0000) {
                            $red[] = $x;
                        } elseif ($color === 0xFFFFFF) {
                            $white[] = $x;
                        }
                    }
                }
                $this->assertNotEmpty($red, "{$style} {$text}");
                $this->assertNotEmpty($white, "{$style} {$text}");
                $side === 'left'
                    ? $this->assertLessThan(min($white), max($red), "{$style} {$text}")
                    : $this->assertGreaterThan(max($white), min($red), "{$style} {$text}");
            }
        }
    }

    public function test_the_page_shows_what_the_graphic_has_in_every_layout(): void
    {
        $this->createEvent($this->role, ['name' => 'Show', 'flyer_image_url' => 'demo_flyer_jazz.webp', 'starts_at' => now()->addDay()->setTime(20, 0)->format('Y-m-d H:i:s')]);
        $design = $this->design([
            ['kind' => 'picture', 'file' => $this->picture(), 'x' => 0.1, 'y' => 0.5, 'size' => 0.8],
            ['kind' => 'picture', 'file' => $this->picture('#ff0000'), 'x' => 0.9, 'y' => 0.5, 'size' => 0.8],
        ]);
        $seen = imagecreatefromstring((string) base64_decode(substr($this->actingAs($this->owner)->postJson($this->to('graphic_header_draw'), ['header_design' => $design])->assertOk()->json('image'), strlen('data:image/jpeg;base64,'))));
        $this->assertEqualsWithDelta(0.2, imagesy($seen) / imagesx($seen), 0.001);

        foreach (['grid', 'row', 'list'] as $layout) {
            $data = $this->actingAs($this->owner)->post($this->to('preview_graphic'), ['type' => 'image', 'layout' => $layout, 'header_design' => json_encode($design)])->assertOk()->json('image');
            $im = imagecreatefromstring((string) base64_decode($data));
            $tall = round(imagesx($im) * 0.2);
            foreach ([0.01, 0.1, 0.5, 0.9, 0.99] as $x) {
                foreach ([0.04, 0.5, 0.96] as $y) {
                    $this->assertNear($this->at($seen, $x, $y), $this->at($im, $x, $tall * $y / imagesy($im)), "{$layout} at {$x}, {$y}");
                }
            }

            // And the picture it drew before is still what a page that is not building one gets.
            $plain = imagecreatefromstring((string) base64_decode($this->post($this->to('preview_graphic'), ['type' => 'image', 'layout' => $layout])->json('image')));
            $this->assertEqualsWithDelta(imagesy($plain) + $tall, imagesy($im), 1, $layout);
        }
    }

    public function test_the_saved_header_is_on_the_download_and_the_public_link(): void
    {
        $this->createEvent($this->role, ['name' => 'Show', 'flyer_image_url' => 'demo_flyer_jazz.webp', 'starts_at' => now()->addDay()->setTime(20, 0)->format('Y-m-d H:i:s')]);
        $design = $this->design([['kind' => 'text', 'text' => 'Hello', 'x' => 0.8, 'y' => 0.5, 'size' => 0.3]], ['color' => '#123456']);
        $this->save(['header_design' => $design, 'link_enabled' => true])->assertOk();

        foreach ([$this->to('download_graphic'), GraphicLink::url($this->role->refresh())] as $address) {
            $im = imagecreatefromstring($this->get($address)->assertOk()->getContent());
            $this->assertSame('#123456', $this->at($im, 0.1, 0.02), $address);
        }

        // Switched back to a picture, the header goes and its design waits for its return.
        $this->save(['header_design' => ['on' => false] + $design])->assertOk();
        $this->assertNotSame('#123456', $this->at(imagecreatefromstring($this->get($this->to('download_graphic'))->getContent()), 0.1, 0.02));
        $this->assertCount(1, $this->role->refresh()->graphic_settings['header_design']['items']);
    }

    public function test_the_days_date_is_written_by_the_captions_names(): void
    {
        $this->travelTo(now()->setDate(2030, 3, 5)->setTime(12, 0));
        $words = 'on {day_pad}/{month} {date_dmy} {date_full_mdy} {schedule_name}';
        $this->assertSame('on 05/3 5/3 03/05/2030 Town Board', EventTextGenerator::parseScheduleVariables($this->role, $words));

        $draw = fn () => $this->actingAs($this->owner)->postJson($this->to('graphic_header_draw'), ['header_design' => $this->design([['kind' => 'text', 'text' => '{day_pad}/{month}', 'x' => 0.5, 'y' => 0.5, 'size' => 0.5]])])->json('image');
        $today = $draw();
        $this->assertSame($today, $draw());
        $this->travel(1)->days();
        $this->assertNotSame($today, $draw(), 'tomorrow it says tomorrow');
    }

    public function test_a_design_keeps_only_what_it_may_hold(): void
    {
        $file = $this->picture();
        $other = $this->createRole($this->createOwner(), 'venue');
        $theirs = HeaderPictures::newName('png');
        $other->writeOperationalColumns(['graphic_settings' => json_encode(['header_pictures' => [$theirs => time()]])]);

        $clean = HeaderDesign::clean($this->role->refresh(), [
            'on' => '1', 'height' => 9, 'color' => 'red;}', 'picture' => '../../.env', 'more' => 'x',
            'items' => array_merge([
                ['kind' => 'picture', 'file' => $file, 'x' => -4, 'y' => 'NaN', 'size' => 99, 'ring' => '#ABCDEF', 'url' => 'https://example.com/a.png'],
                ['kind' => 'picture', 'file' => $theirs],
                ['kind' => 'picture', 'file' => 'https://example.com/a.png'],
                ['kind' => 'picture', 'file' => 'graphic_header_../../x.png'],
                'text', ['kind' => 'shape'],
            ], array_fill(0, 9, ['kind' => 'text', 'text' => "one\ntwo ".str_repeat('a', 400)]), array_fill(0, 60, ['kind' => 'picture', 'file' => $file]), array_fill(0, 30, ['kind' => 'strip', 'width' => 7, 'color' => 'url(x)'])),
        ]);

        $this->assertSame(['on', 'height', 'color', 'picture', 'items'], array_keys($clean));
        $this->assertSame([true, 0.5, '#112233', null], [$clean['on'], $clean['height'], $clean['color'], $clean['picture']]);
        $this->assertEquals(['kind' => 'picture', 'file' => $file, 'name' => '', 'x' => 0, 'y' => 0.5, 'size' => 1.5, 'round' => false, 'ring' => '#abcdef', 'inside' => 1, 'fill' => '#ffffff', 'row' => false, 'from' => ''], $clean['items'][0]);
        $texts = array_values(array_filter($clean['items'], fn ($item) => $item['kind'] === 'text'));
        $this->assertCount(HeaderDesign::MOST_TEXTS, $texts);
        $this->assertSame(HeaderDesign::TEXT_LENGTH, mb_strlen($texts[0]['text']));
        $this->assertStringStartsWith('one two', $texts[0]['text']);
        $this->assertCount(HeaderDesign::MOST_PICTURES, array_filter($clean['items'], fn ($item) => $item['kind'] === 'picture'));
        $strips = array_values(array_filter($clean['items'], fn ($item) => $item['kind'] === 'strip'));
        $this->assertCount(HeaderDesign::MOST_STRIPS, $strips);
        $this->assertEquals(['kind' => 'strip', 'x' => 0.5, 'y' => 0.5, 'width' => 1, 'size' => 0.3, 'color' => '#000000', 'round' => true], $strips[0]);
        $this->assertSame([$file], HeaderDesign::files($clean));
    }

    public function test_a_picture_is_drawn_again_small_and_only_a_picture_is_taken(): void
    {
        $file = $this->picture('#00ff00', 2000, 1000);
        $this->assertMatchesRegularExpression('/^graphic_header_[a-z0-9]{32}\.(png|jpg)$/', $file);
        $this->assertSame([640, 320], array_slice(getimagesizefromstring(Storage::get('public/'.$file)), 0, 2));

        $this->actingAs($this->owner)->post($this->to('graphic_header_pictures'), ['picture' => UploadedFile::fake()->createWithContent('a.png', '<svg onload="x()"></svg>')], ['Accept' => 'application/json'])->assertStatus(422);
        // An address is never fetched: the request preventStrayRequests() would refuse is not made.
        $this->postJson($this->to('graphic_header_pictures'), ['picture' => 'https://example.com/a.png'])->assertStatus(422);
        $this->assertCount(1, Storage::files('public'));
    }

    public function test_a_small_file_that_holds_a_huge_picture_is_not_opened(): void
    {
        // 72 megapixels of one color, in black and white: a real picture in a file of a few KB.
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 9000, 8000, 1, 0, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat("\0", (1 + 9000 / 8) * 8000), 9)).$chunk('IEND', '');
        $this->assertLessThan(20000, strlen($png));
        $this->assertSame([9000, 8000], array_slice(getimagesizefromstring($png), 0, 2));

        foreach (['0', '1'] as $background) {
            $this->actingAs($this->owner)->post($this->to('graphic_header_pictures'), ['picture' => UploadedFile::fake()->createWithContent('a.png', $png), 'background' => $background], ['Accept' => 'application/json'])->assertStatus(422);
        }
        $this->assertSame([], Storage::files('public'));
    }

    public function test_the_logos_on_offer_are_its_own_and_its_coming_venues(): void
    {
        $this->png('#0000ff', 80, 80)->storeAs('public', 'own.png');
        $this->png('#ff0000', 80, 80)->storeAs('public', 'hall.png');
        \DB::table('roles')->where('id', $this->role->id)->update(['profile_image_url' => 'own.png']);
        $hall = $this->createRole($this->owner, 'venue', ['name' => 'The Hall', 'profile_image_url' => 'hall.png']);
        $this->createRole($this->owner, 'venue', ['name' => 'Not on', 'profile_image_url' => 'hall.png']);
        $far = $this->createRole($this->owner, 'venue', ['name' => 'Far', 'profile_image_url' => 'https://example.com/a.png']);
        foreach ([$hall, $far] as $venue) {
            $event = $this->createEvent($this->role, ['name' => 'At '.$venue->name, 'flyer_image_url' => 'demo_flyer_jazz.webp', 'starts_at' => now()->addDay()->format('Y-m-d H:i:s')]);
            $event->roles()->attach($venue->id, ['is_accepted' => true]);
        }

        $answer = $this->actingAs($this->owner)->getJson($this->to('graphic_header_logos'))->assertOk();
        $logos = $answer->json('logos');
        $this->assertSame(['Far'], $answer->json('missing'), 'a venue with no picture of its own is named, and one not on is not');
        $this->assertSame(['{first_event_date}', '{last_event_date}'], array_keys($answer->json('dates')));
        $this->assertStringContainsString((string) now()->addDay()->day, $answer->json('dates.{first_event_date}'));
        $this->assertSame([['Town Board', true], ['The Hall', false]], array_map(fn ($logo) => [$logo['name'], $logo['own']], $logos));

        $file = $this->postJson($this->to('graphic_header_pictures'), ['logo' => $logos[1]['id']])->assertOk()->assertJson(['name' => 'The Hall'])->json('file');
        $this->assertNotSame('hall.png', $file, 'a copy: the venue may replace its own tomorrow');
        $this->assertNear('#ff0000', $this->at(imagecreatefromstring(Storage::get('public/'.$file)), 0.5, 0.5));

        foreach ([$far, $this->createRole($this->createOwner(), 'venue', ['profile_image_url' => 'hall.png'])] as $not) {
            $this->postJson($this->to('graphic_header_pictures'), ['logo' => UrlUtils::encodeId($not->id)])->assertStatus(422);
        }
    }

    public function test_a_picture_goes_when_the_saved_header_lets_it_go(): void
    {
        $one = $this->picture();
        $two = $this->picture('#ff0000');
        $tried = $this->picture('#0000ff');
        $on = fn (string $file) => ['kind' => 'picture', 'file' => $file];
        $this->save(['header_design' => $this->design([$on($one), $on($two)])])->assertOk();
        $this->assertCount(3, Storage::files('public'), 'one tried a minute ago may still be on an open page');

        $this->save(['layout' => 'row'])->assertOk();
        $this->save(['header_pictures' => ['x.png' => 1], 'header_design' => $this->design([$on($two)])])->assertOk();
        Storage::assertMissing('public/'.$one);
        Storage::assertExists(['public/'.$two, 'public/'.$tried]);
        $this->assertSame([$two, $tried], array_keys($this->role->refresh()->graphic_settings['header_pictures']));

        $this->travel(25)->hours();
        $this->save(['header_design' => $this->design([$on($two)])])->assertOk();
        Storage::assertMissing('public/'.$tried);
        Storage::assertExists('public/'.$two);

        app(DeleteSchedule::class)->handle(new DeleteScheduleInput($this->role->refresh(), $this->owner));
        Storage::assertMissing('public/'.$two);
    }

    public function test_the_shelf_has_an_end(): void
    {
        $shelf = [];
        for ($i = 0; $i < HeaderPictures::MOST; $i++) {
            $shelf[HeaderPictures::newName('png')] = now()->getTimestamp();
        }
        $this->role->writeOperationalColumns(['graphic_settings' => json_encode(['header_pictures' => $shelf])]);

        $this->actingAs($this->owner)->post($this->to('graphic_header_pictures'), ['picture' => $this->png('#00ff00', 20, 20)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJson(['error' => __('messages.graphic_header_full')]);
        $this->assertCount(0, Storage::files('public'));
    }

    public function test_a_viewer_sees_the_header_and_is_not_handed_its_editor(): void
    {
        $this->save(['header_design' => $this->design([['kind' => 'text', 'text' => 'Hello']])])->assertOk();
        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->actingAs($viewer)->get($this->to('generate_graphic'))->assertOk()->assertSee('"headerEditor":null', false)->assertDontSee('header_built', false);
        $this->actingAs($this->owner)->get($this->to('generate_graphic'))->assertOk()->assertSee('v-bind="headerEditor.tag"', false)
            ->assertSee(json_encode(__('messages.graphic_header_keys')), false);
    }

    public function test_the_codes_under_a_text_are_offered_as_what_they_write(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(12, 0));
        $tokens = fn () => array_map(fn ($token) => $token['label'].': '.$token['value'], GraphicEditor::tokens($this->role->refresh()));
        $this->assertSame(['Today: 01/01', 'Day: Friday', 'Month: January', 'Year: 2027', 'First event: ', 'Last event: ', 'Schedule name: '], $tokens());
        $this->assertSame('{day_pad}/{month_pad}', GraphicEditor::tokens($this->role)[0]['token']);

        $this->travelTo(now()->setDate(2027, 3, 5)->setTime(12, 0));
        $this->assertSame('Today: 05/03', $tokens()[0]);
        $this->role->writeOperationalColumns(['country_code' => 'us']);
        $this->assertSame('Today: 03/05', $tokens()[0]);
    }

    public function test_no_header_keeps_the_picture_for_later(): void
    {
        $this->createEvent($this->role, ['name' => 'Show', 'flyer_image_url' => 'demo_flyer_jazz.webp', 'starts_at' => now()->addDay()->setTime(20, 0)->format('Y-m-d H:i:s')]);
        $drawn = fn () => $this->actingAs($this->owner)->get($this->to('download_graphic'))->assertOk()->getContent();
        $tried = fn (array $more) => base64_decode($this->post($this->to('preview_graphic'), ['type' => 'image', 'layout' => 'grid'] + $more)->assertOk()->json('image'));
        $none = $drawn();

        // By the address of a picture on this install: the drawing reads the disk a test replaces.
        $this->role->writeOperationalColumns(['graphic_settings' => json_encode(['header_image_url' => config('app.url').'/images/demo/demo_flyer_jazz.jpg'])]);
        $with = $drawn();
        $this->assertFalse($none === $with);
        $this->assertTrue($none === $tried(['header_hidden' => '1']), 'tried on the page before it is saved');

        $this->save(['header_hidden' => true])->assertOk();
        $this->assertTrue($none === $drawn());
        $this->assertTrue($with === $tried(['header_hidden' => '0']));
        $this->assertNotEmpty($this->role->refresh()->graphic_settings['header_image_url']);
        $this->save(['header_hidden' => false])->assertOk();
        $this->assertTrue($with === $drawn());

        $this->save(['header_hidden' => true])->assertOk();
        $this->post($this->to('graphic_upload_header_image'), ['header_image' => $this->png('#00ff00', 800, 200)], ['Accept' => 'application/json'])->assertOk();
        $this->assertArrayNotHasKey('header_hidden', $this->role->refresh()->graphic_settings, 'a new picture is shown');
    }

    public function test_nothing_is_drawn_differently_without_a_design(): void
    {
        $event = $this->createEvent($this->role, ['flyer_image_url' => 'demo_flyer_jazz.webp']);
        $draw = fn (array $options) => (new EventGraphicGenerator($this->role, collect([$event]), 'row', false, $options))->generate();

        $this->assertTrue($draw([]) === $draw(['header_design' => null]));
    }
}
