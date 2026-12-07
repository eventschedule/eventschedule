<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The pictures this server hands out itself so that a visitor's browser asks nobody else for them:
 * a YouTube video's thumbnail, a Google map of a schedule's address, and an imported event's picture
 * before the event is saved.
 */
class ProxiedPicturesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const VIDEO = 'c1_Picture-';

    /** Every file a test here can leave behind. */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
        $this->forget();
    }

    protected function tearDown(): void
    {
        $this->forget();
        Cache::flush();

        parent::tearDown();
    }

    private function forget(): void
    {
        foreach (array_merge($this->files, glob(storage_path('app/youtube_thumb_cache/'.self::VIDEO.'*')) ?: []) as $file) {
            @unlink($file);
        }
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(320, 180);
        imagefilledrectangle($image, 0, 0, 320, 180, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image, null, 95);

        return ob_get_clean();
    }

    private function youtube(?string $body = null, array $headers = ['Content-Type' => 'image/jpeg'], int $status = 200): void
    {
        Http::fake(['i.ytimg.com/*' => Http::response($body ?? $this->jpeg(), $status, $headers)]);
    }

    private function linkTheVideo(): Role
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        DB::table('roles')->where('id', $role->id)->update(['youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v='.self::VIDEO]])]);

        return $role;
    }

    private function cached(string $suffix): string
    {
        return storage_path('app/youtube_thumb_cache/'.self::VIDEO.'_'.$suffix.'.jpg');
    }

    private function bytes($response): string
    {
        $base = $response->baseResponse;

        return method_exists($base, 'getFile') ? file_get_contents($base->getFile()->getPathname()) : $base->getContent();
    }

    public function test_a_thumbnail_is_fetched_once_and_kept_for_a_month(): void
    {
        $this->linkTheVideo();
        $this->youtube();

        $first = $this->get('/yt-thumb/'.self::VIDEO)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('max-age=86400', $first->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $first->headers->get('Cache-Control'));
        $this->assertSame($this->jpeg(), $this->bytes($first));
        $this->assertSame($this->jpeg(), file_get_contents($this->cached('mq')));
        Http::assertSent(fn ($request) => $request->url() === 'https://i.ytimg.com/vi/'.self::VIDEO.'/mqdefault.jpg');

        $second = $this->get('/yt-thumb/'.self::VIDEO)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('max-age=86400', $second->headers->get('Cache-Control'));
        $this->assertSame($this->jpeg(), $this->bytes($second));
        Http::assertSentCount(1);

        // The large one is a picture of its own.
        $this->get('/yt-thumb/'.self::VIDEO.'?q=hq')->assertOk();
        Http::assertSentCount(2);
        $this->assertFileExists($this->cached('hq'));

        touch($this->cached('mq'), time() - 31 * 24 * 60 * 60);
        clearstatcache();
        $this->get('/yt-thumb/'.self::VIDEO)->assertOk();
        Http::assertSentCount(3);
        $this->assertSame([], glob(storage_path('app/youtube_thumb_cache/'.self::VIDEO.'*.tmp')));
    }

    /** The play mark is drawn into the plain picture, which need not be fetched for it again. */
    public function test_a_play_mark_is_drawn_into_the_picture(): void
    {
        $this->linkTheVideo();
        $this->youtube();

        $this->get('/yt-thumb/'.self::VIDEO)->assertOk();
        $marked = $this->bytes($this->get('/yt-thumb/'.self::VIDEO.'?play=1')->assertOk());
        Http::assertSentCount(1);
        $this->assertFileExists($this->cached('mq_play'));
        $this->assertSame($marked, $this->bytes($this->get('/yt-thumb/'.self::VIDEO.'?play=1')->assertOk()));

        $image = imagecreatefromstring($marked);
        $this->assertSame([320, 180], [imagesx($image), imagesy($image)]);
        // White in the middle of the triangle, the picture itself in the corner.
        $middle = imagecolorsforindex($image, imagecolorat($image, 163, 90));
        $corner = imagecolorsforindex($image, imagecolorat($image, 5, 5));
        $this->assertGreaterThan(220, min($middle['red'], $middle['green'], $middle['blue']));
        $this->assertGreaterThan(170, $corner['red']);
        $this->assertLessThan(70, $corner['green']);
        // And the plain one is as it was.
        $this->assertSame($this->jpeg(), file_get_contents($this->cached('mq')));
    }

    /** A picture nothing can be drawn on goes out plain, and is not kept as the marked one. */
    public function test_a_picture_that_cannot_be_drawn_on_goes_out_plain(): void
    {
        $this->linkTheVideo();
        $this->youtube('not really a picture');

        $this->assertSame('not really a picture', $this->bytes($this->get('/yt-thumb/'.self::VIDEO.'?play=1')->assertOk()->assertHeader('Content-Type', 'image/jpeg')));
        $this->assertFileExists($this->cached('mq'));
        $this->assertFileDoesNotExist($this->cached('mq_play'));
    }

    public function test_a_video_nothing_links_to_is_fetched_for_a_signed_in_person_only(): void
    {
        $this->youtube();
        // The underscore in the id is a wildcard to LIKE, and must not be read as one.
        $role = $this->createRole($this->createOwner(), 'talent');
        DB::table('roles')->where('id', $role->id)->update(['youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v=c1xPicture-']])]);

        $this->get('/yt-thumb/'.self::VIDEO)->assertNotFound();
        Http::assertSentCount(0);

        $this->actingAs($this->createOwner())->get('/yt-thumb/'.self::VIDEO)->assertOk();
        Http::assertSentCount(1);
    }

    /** A video YouTube has no picture of is asked about once a day. */
    public function test_a_missing_thumbnail_is_remembered(): void
    {
        $this->linkTheVideo();
        $this->youtube('gone', ['Content-Type' => 'image/jpeg'], 404);

        $this->get('/yt-thumb/'.self::VIDEO)->assertNotFound();
        $this->get('/yt-thumb/'.self::VIDEO)->assertNotFound();
        Http::assertSentCount(1);
        // Each size for itself.
        $this->get('/yt-thumb/'.self::VIDEO.'?q=hq')->assertNotFound();
        Http::assertSentCount(2);

        $this->travel(25)->hours();
        $this->get('/yt-thumb/'.self::VIDEO)->assertNotFound();
        Http::assertSentCount(3);
    }

    public function test_an_answer_that_is_not_a_picture_is_not_kept(): void
    {
        $this->linkTheVideo();
        $this->youtube('<html>', ['Content-Type' => 'text/html']);

        $this->get('/yt-thumb/'.self::VIDEO)->assertNotFound();
        $this->assertFileDoesNotExist($this->cached('mq'));
    }

    /** A failure in transit is not an answer: the next request asks again. */
    public function test_a_failed_fetch_is_asked_again(): void
    {
        $this->linkTheVideo();
        Http::fake(['i.ytimg.com/*' => fn () => throw new ConnectionException('down')]);
        $this->get('/yt-thumb/'.self::VIDEO)->assertNotFound();
        $this->assertFalse(Cache::has('yt-thumb-missing:'.self::VIDEO.':mq'));
    }

    private function placed(): Role
    {
        $role = $this->createRole($this->createOwner());
        DB::table('roles')->where('id', $role->id)->update(['geo_lat' => 40.5, 'geo_lon' => -73.25]);
        foreach (['600x200', '600x400'] as $size) {
            $this->files[] = storage_path('app/map_cache/'.$role->id.'_'.$size.'.png');
        }
        $this->forget();

        return $role->fresh();
    }

    public function test_a_map_is_fetched_once_and_kept_for_a_month(): void
    {
        $role = $this->placed();
        $address = '/map-image/'.UrlUtils::encodeId($role->id);
        Http::fake(['maps.googleapis.com/*' => Http::response('a map')]);
        $this->get($address)->assertNotFound();
        Http::assertSentCount(0);

        config(['services.google.backend' => 'a-key']);

        $first = $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('max-age=86400', $first->headers->get('Cache-Control'));
        $this->assertSame('a map', $this->bytes($first));
        Http::assertSent(function ($request) use ($role) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $at = $role->geo_lat.','.$role->geo_lon;

            return $query === ['center' => $at, 'zoom' => '15', 'size' => '600x200', 'scale' => '2', 'markers' => 'color:red|'.$at, 'key' => 'a-key'];
        });

        $second = $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('max-age=86400', $second->headers->get('Cache-Control'));
        $this->assertSame('a map', $this->bytes($second));
        Http::assertSentCount(1);

        // One of two sizes, and any other is the first.
        $this->get($address.'?size=600x400')->assertOk();
        Http::assertSentCount(2);
        $this->get($address.'?size=6000x6000')->assertOk();
        Http::assertSentCount(2);

        touch($this->files[0], time() - 31 * 24 * 60 * 60);
        clearstatcache();
        $this->get($address)->assertOk();
        Http::assertSentCount(3);
    }

    public function test_a_map_that_cannot_be_drawn_is_not_found(): void
    {
        config(['services.google.backend' => 'a-key']);
        Http::fake(['maps.googleapis.com/*' => Http::sequence()->push('no', 403)->push('yes')]);

        $this->get('/map-image/'.UrlUtils::encodeId($this->createRole($this->createOwner())->id))->assertNotFound();
        $this->get('/map-image/'.UrlUtils::encodeId(99999999))->assertNotFound();
        $this->get('/map-image/unreadable')->assertNotFound();
        Http::assertSentCount(0);

        $role = $this->placed();
        $this->get('/map-image/'.UrlUtils::encodeId($role->id))->assertNotFound();
        $this->assertFileDoesNotExist($this->files[0]);
        $this->get('/map-image/'.UrlUtils::encodeId($role->id))->assertOk();
    }

    /** Only an import's own picture, and never a way out of its folder. */
    public function test_an_imported_picture_is_shown_before_the_event_is_saved(): void
    {
        $folder = storage_path('app/temp');
        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }
        $this->files = [$folder.'/event_c1pic.jpg', $folder.'/other_c1pic.jpg', $folder.'/event_c1 pic.jpg'];
        foreach ($this->files as $file) {
            file_put_contents($file, $this->jpeg());
        }

        $this->assertSame($this->jpeg(), $this->bytes($this->get('/tmp/event-image/event_c1pic.jpg')->assertOk()));
        $this->get('/tmp/event-image/other_c1pic.jpg')->assertNotFound();
        $this->get('/tmp/event-image/event_none.jpg')->assertNotFound();
        $this->get('/tmp/event-image/event_c1%20pic.jpg')->assertNotFound();
        $this->get('/tmp/event-image')->assertNotFound();
    }
}
