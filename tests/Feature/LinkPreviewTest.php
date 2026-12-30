<?php

namespace Tests\Feature;

use App\Services\Outbound\LinkPreview;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A video link's title and thumbnail, as noembed gives them (LinkPreview::getUrlInfo()). */
class LinkPreviewTest extends TestCase
{
    private const VIDEO = 'https://93.184.216.34/watch?v=a&t=1';

    public function test_a_link_is_named_as_noembed_names_it(): void
    {
        Http::preventStrayRequests();
        Http::fake(['noembed.com/*' => Http::response(['title' => 'Live', 'thumbnail_url' => 'https://i.example/1.jpg', 'url' => 'x'])]);

        $this->assertEquals((object) ['name' => 'Live', 'url' => self::VIDEO, 'thumbnail_url' => 'https://i.example/1.jpg'], LinkPreview::getUrlInfo(self::VIDEO.'/'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['url'] === self::VIDEO.'/' && $request['dataType'] === 'json' && $request->hasHeader('User-Agent', 'EventSchedule/1.0'));
    }

    /** @return array<string, array{0: \Closure}> */
    public static function silences(): array
    {
        return [
            'an error' => [fn () => Http::response(['title' => 'No'], 500)],
            'no JSON' => [fn () => Http::response('<html>')],
            'neither of the two' => [fn () => Http::response(['error' => 'no matching providers found'])],
            'something else in their place' => [fn () => Http::response(['title' => null, 'thumbnail_url' => ['x']])],
            'no answer' => [fn () => throw new ConnectionException('timed out')],
        ];
    }

    #[DataProvider('silences')]
    public function test_a_link_nobody_can_name_is_still_a_link(\Closure $answer): void
    {
        Http::fake(['noembed.com/*' => $answer]);

        $this->assertEquals((object) ['name' => '', 'url' => self::VIDEO, 'thumbnail_url' => ''], LinkPreview::getUrlInfo(self::VIDEO));
    }

    public function test_an_address_inside_the_network_is_never_asked_about(): void
    {
        Http::fake();

        $this->assertNull(LinkPreview::getUrlInfo('http://127.0.0.1/video'));
        Http::assertNothingSent();
    }
}
