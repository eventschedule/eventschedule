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
use App\Utils\UrlUtils;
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
        $this->assertEqualsWithDelta([0.05, 0.25, 0.1, 0.5], array_values($boxes[0]), 0.001);
        $this->assertEqualsWithDelta([0.3, 0.3, 0.4, 0.4], array_values($boxes[2]), 0.001);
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
            ], array_fill(0, 9, ['kind' => 'text', 'text' => "one\ntwo ".str_repeat('a', 400)]), array_fill(0, 60, ['kind' => 'picture', 'file' => $file])),
        ]);

        $this->assertSame(['on', 'height', 'color', 'picture', 'items'], array_keys($clean));
        $this->assertSame([true, 0.5, '#112233', null], [$clean['on'], $clean['height'], $clean['color'], $clean['picture']]);
        $this->assertEquals(['kind' => 'picture', 'file' => $file, 'name' => '', 'x' => 0, 'y' => 0.5, 'size' => 1.5, 'round' => false, 'ring' => '#abcdef'], $clean['items'][0]);
        $texts = array_values(array_filter($clean['items'], fn ($item) => $item['kind'] === 'text'));
        $this->assertCount(HeaderDesign::MOST_TEXTS, $texts);
        $this->assertSame(HeaderDesign::TEXT_LENGTH, mb_strlen($texts[0]['text']));
        $this->assertStringStartsWith('one two', $texts[0]['text']);
        $this->assertCount(HeaderDesign::MOST_PICTURES, array_filter($clean['items'], fn ($item) => $item['kind'] === 'picture'));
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

        $logos = $this->actingAs($this->owner)->getJson($this->to('graphic_header_logos'))->assertOk()->json('logos');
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

    public function test_nothing_is_drawn_differently_without_a_design(): void
    {
        $event = $this->createEvent($this->role, ['flyer_image_url' => 'demo_flyer_jazz.webp']);
        $draw = fn (array $options) => (new EventGraphicGenerator($this->role, collect([$event]), 'row', false, $options))->generate();

        $this->assertTrue($draw([]) === $draw(['header_design' => null]));
    }
}
