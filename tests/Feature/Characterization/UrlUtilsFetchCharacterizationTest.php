<?php

namespace Tests\Feature\Characterization;

use App\Services\Links\ShortLinks;
use App\Services\Outbound\LinkPreview;
use App\Services\Outbound\SafeFetch;
use App\Utils\UrlUtils;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * UrlUtils's outbound side (the SSRF guard, the guarded fetches and the link preview), pinned
 * before it moves to classes of its own (lane 18). Every address is an IP literal or faked: no
 * test here reaches the network.
 */
class UrlUtilsFetchCharacterizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_redirects_are_followed_hop_by_hop_and_each_hop_is_vetted(): void
    {
        Http::fake([
            'https://93.184.216.34/a' => Http::response('', 302, ['Location' => '/b']),
            'https://93.184.216.34/b' => Http::response('', 301, ['Location' => 'https://93.184.216.35/c']),
            'https://93.184.216.35/c' => Http::response('done', 200),
            'https://93.184.216.34/inside' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin']),
            'https://93.184.216.34/nowhere' => Http::response('', 302),
        ]);

        $followed = SafeFetch::safeHttpGetWithUrl('https://93.184.216.34/a', ['X-Test' => '1'], 10, 4);
        $this->assertSame('https://93.184.216.35/c', $followed['url']);
        $this->assertSame('done', $followed['response']->body());

        $short = SafeFetch::safeHttpGetWithUrl('https://93.184.216.34/a', [], 10, 1);
        $this->assertSame('https://93.184.216.34/b', $short['url']);
        $this->assertSame(301, $short['response']->status());

        $none = SafeFetch::safeHttpGetWithUrl('https://93.184.216.34/a', [], 10, 0);
        $this->assertSame('https://93.184.216.34/a', $none['url']);
        $this->assertSame(302, $none['response']->status());

        $this->assertSame(['response' => null, 'url' => 'http://127.0.0.1/admin'], SafeFetch::safeHttpGetWithUrl('https://93.184.216.34/inside', [], 10, 4));
        $this->assertSame(['response' => null, 'url' => 'http://127.0.0.1/'], SafeFetch::safeHttpGetWithUrl('http://127.0.0.1/', [], 10, 4));
        $this->assertSame(302, SafeFetch::safeHttpGetWithUrl('https://93.184.216.34/nowhere', [], 10, 4)['response']->status());
        $this->assertSame('done', SafeFetch::safeHttpGet('https://93.184.216.34/a')->body());
        $this->assertSame('', SafeFetch::safeHttpGetWithUrl(['not', 'a', 'string'], [], 10, 4)['url']);
        $this->assertSame(['response' => null, 'url' => 'https://93.184.216.34/a'], SafeFetch::safeHttpGetWithUrl('https://93.184.216.34/a', [], 0, 4));

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://93.184.216.34/a'
            && $request->header('X-Test') === ['1'] && $request->header('Accept-Encoding') === ['identity']);
    }

    public function test_a_compressed_body_is_inflated_and_an_unknown_encoding_refused(): void
    {
        Http::fake([
            'https://93.184.216.34/gz' => Http::response(gzencode('hello'), 200, ['Content-Encoding' => ' GZIP ']),
            'https://93.184.216.34/xgz' => Http::response(gzencode('hello'), 200, ['Content-Encoding' => 'x-gzip']),
            'https://93.184.216.34/deflate' => Http::response(gzcompress('hello'), 200, ['Content-Encoding' => 'deflate']),
            'https://93.184.216.34/identity' => Http::response('plain', 200, ['Content-Encoding' => 'identity']),
            'https://93.184.216.34/none' => Http::response('plain', 200, ['Content-Encoding' => 'None']),
            'https://93.184.216.34/br' => Http::response('x', 200, ['Content-Encoding' => 'br']),
            'https://93.184.216.34/broken' => Http::response('not gzip at all', 200, ['Content-Encoding' => 'gzip']),
        ]);

        $gz = SafeFetch::safeHttpGet('https://93.184.216.34/gz');
        $this->assertSame('hello', $gz->body());
        $this->assertSame('', $gz->header('Content-Encoding'));
        $this->assertSame('hello', SafeFetch::safeHttpGet('https://93.184.216.34/xgz')->body());
        $this->assertSame('hello', SafeFetch::safeHttpGet('https://93.184.216.34/deflate')->body());
        $this->assertSame('plain', SafeFetch::safeHttpGet('https://93.184.216.34/identity')->body());
        $this->assertSame('plain', SafeFetch::safeHttpGet('https://93.184.216.34/none')->body());
        $this->assertNull(SafeFetch::safeHttpGet('https://93.184.216.34/br'));
        $this->assertNull(SafeFetch::safeHttpGet('https://93.184.216.34/broken'));
    }

    public function test_safe_fetch_answers_the_body_of_a_success_only(): void
    {
        Http::fake([
            'https://93.184.216.34/ok' => Http::response('body', 200),
            'https://93.184.216.34/missing' => Http::response('gone', 404),
        ]);

        $this->assertSame('body', SafeFetch::safeFetch('https://93.184.216.34/ok'));
        $this->assertNull(SafeFetch::safeFetch('https://93.184.216.34/missing'));
        $this->assertNull(SafeFetch::safeFetch('http://10.0.0.1/'));
        Http::assertSent(fn (ClientRequest $request) => $request->header('User-Agent') === ['EventSchedule/1.0']);
    }

    public function test_transfer_failures_and_the_size_cap_are_told_apart(): void
    {
        $capped = new RequestException('cut', new Request('GET', 'https://a.test'), null, null, ['errno' => CURLE_WRITE_ERROR]);
        $stated = new RequestException('big', new Request('GET', 'https://a.test'), null, null, ['errno' => CURLE_FILESIZE_EXCEEDED]);
        $other = new RequestException('tls', new Request('GET', 'https://a.test'), null, null, ['errno' => 35]);
        $bare = new RequestException('none', new Request('GET', 'https://a.test'));

        $this->assertTrue(SafeFetch::stoppedBySizeCap($capped));
        $this->assertTrue(SafeFetch::stoppedBySizeCap($stated));
        $this->assertFalse(SafeFetch::stoppedBySizeCap($other));
        $this->assertFalse(SafeFetch::stoppedBySizeCap($bare));

        $this->assertSame($capped, SafeFetch::transferFailure($capped));
        $this->assertSame($capped, SafeFetch::transferFailure(new ConnectionException('x', 0, $capped)));
        $this->assertNull(SafeFetch::transferFailure(new ConnectionException('x')));
        $this->assertNull(SafeFetch::transferFailure(new \RuntimeException('x')));
    }

    public function test_the_capped_sink_takes_what_fits(): void
    {
        $sink = SafeFetch::cappedSink(5);
        $sink->write('abc');
        $sink->rewind();
        $this->assertSame('abc', $sink->getContents());
        $this->assertTrue($sink->isWritable());
    }

    public function test_the_preview_image_options_are_as_they_are_today(): void
    {
        $options = (new \ReflectionMethod(LinkPreview::class, 'imageCurlOptions'))
            ->invoke(null, 'https://example.com/a.png', ['host' => 'example.com', 'port' => 443, 'ip' => '93.184.216.34']);
        $progress = $options[CURLOPT_PROGRESSFUNCTION];
        unset($options[CURLOPT_PROGRESSFUNCTION]);

        $this->assertSame([
            CURLOPT_URL => 'https://example.com/a.png',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'EventSchedule/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ['example.com:443:93.184.216.34'],
            CURLOPT_MAXFILESIZE => 5242880,
            CURLOPT_NOPROGRESS => false,
        ], $options);
        $this->assertSame(0, $progress(null, 0, 5242880));
        $this->assertSame(1, $progress(null, 0, 5242881));

        $ipv6 = (new \ReflectionMethod(LinkPreview::class, 'imageCurlOptions'))
            ->invoke(null, 'https://example.com/a.png', ['host' => 'example.com', 'port' => 8443, 'ip' => '2606:4700::1111']);
        $this->assertSame(['example.com:8443:[2606:4700::1111]'], $ipv6[CURLOPT_RESOLVE]);
    }

    public function test_a_link_preview_of_an_address_the_server_may_not_ask_is_nothing(): void
    {
        $this->assertNull(LinkPreview::getUrlInfo('http://127.0.0.1/video'));
        $this->assertNull(LinkPreview::getUrlInfo('javascript:alert(1)'));
        $this->assertSame(['redirect_url' => 'http://10.0.0.1/', 'image_path' => null], LinkPreview::getUrlMetadata('http://10.0.0.1/'));
    }

    public function test_link_metadata_follows_the_page_and_reads_its_picture_only_from_a_public_address(): void
    {
        Http::fake([
            'https://93.184.216.34/event' => Http::response('', 302, ['Location' => '/final']),
            'https://93.184.216.34/final' => Http::response('<meta property="og:image" content="http://127.0.0.1/a.png">', 200),
            'https://93.184.216.34/gone' => Http::response('<meta property="og:image" content="https://93.184.216.34/a.png">', 404),
            'https://93.184.216.34/plain' => Http::response('<p>no picture</p>', 200),
            'https://93.184.216.34/inside' => Http::response('', 302, ['Location' => 'http://127.0.0.1/']),
        ]);

        $this->assertSame(['redirect_url' => 'https://93.184.216.34/final', 'image_path' => null], LinkPreview::getUrlMetadata('https://93.184.216.34/event'));
        $this->assertSame(['redirect_url' => 'https://93.184.216.34/gone', 'image_path' => null], LinkPreview::getUrlMetadata('https://93.184.216.34/gone'));
        $this->assertSame(['redirect_url' => 'https://93.184.216.34/plain', 'image_path' => null], LinkPreview::getUrlMetadata('https://93.184.216.34/plain'));
        $this->assertSame(['redirect_url' => 'https://93.184.216.34/inside', 'image_path' => null], LinkPreview::getUrlMetadata('https://93.184.216.34/inside'));
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://93.184.216.34/event'
            && $request->header('User-Agent') === ['EventSchedule/1.0'] && $request->header('Accept-Language') === ['en-US,en;q=0.5']);
    }

    public function test_reserved_path_slugs_come_from_a_schedules_path_and_host_only(): void
    {
        $cache = new \ReflectionProperty(ShortLinks::class, 'reservedPathSlugs');
        $cache->setValue(null, null);
        Route::domain('{subdomain}.lane18.test')->get('only-on-a-tenant-host/x', fn () => 'x');
        Route::domain('api.lane18.test')->get('only-on-another-host', fn () => 'x');
        Route::get('{subdomain}/Only-Under-A-Schedule', fn () => 'x');
        Route::getRoutes()->refreshNameLookups();

        $slugs = ShortLinks::reservedPathSlugs();
        $cache->setValue(null, null);

        $this->assertContains('only-on-a-tenant-host', $slugs);
        $this->assertContains('only-under-a-schedule', $slugs);
        $this->assertNotContains('only-on-another-host', $slugs);
    }

    public function test_normalize_host_answers_as_it_does_today(): void
    {
        $normalise = new \ReflectionMethod(SafeFetch::class, 'normalizeHost');

        $this->assertSame('::1', $normalise->invoke(null, '[::1]'));
        $this->assertSame('example.com', $normalise->invoke(null, ' EXAMPLE.com '));
        $this->assertSame('fe80::1', $normalise->invoke(null, '[fe80::1%25eth0]'));
        $this->assertSame('fe80::1', $normalise->invoke(null, 'fe80::1%eth0'));
        $this->assertSame('', $normalise->invoke(null, 'exa%2ample.com'));
        $this->assertSame('a', $normalise->invoke(null, '[a]'));
        $this->assertSame('', $normalise->invoke(null, '[]'));
        $this->assertSame('', $normalise->invoke(null, '['));
        $this->assertSame('a_b-c.d', $normalise->invoke(null, 'a_b-c.d'));
        $this->assertSame('', $normalise->invoke(null, 'ⓔxample.com'));
        $this->assertSame('::ffff:127.0.0.1', $normalise->invoke(null, '[::FFFF:127.0.0.1]'));
        $this->assertSame('', $normalise->invoke(null, 'host name'));
        $this->assertSame(':a', $normalise->invoke(null, ':a%25b'));
    }

    public function test_blocked_addresses_answer_as_they_do_today(): void
    {
        $this->assertSame(false, SafeFetch::isBlockedIp('93.184.216.34'));
        $this->assertSame(true, SafeFetch::isBlockedIp('127.0.0.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('10.1.2.3'));
        $this->assertSame(true, SafeFetch::isBlockedIp('172.16.0.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('192.168.1.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('169.254.169.254'));
        $this->assertSame(true, SafeFetch::isBlockedIp('100.64.0.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('198.18.0.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('198.19.255.255'));
        $this->assertSame(false, SafeFetch::isBlockedIp('198.20.0.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('198.51.100.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('198.51.100.200'));
        $this->assertSame(true, SafeFetch::isBlockedIp('203.0.113.5'));
        $this->assertSame(true, SafeFetch::isBlockedIp('192.0.2.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('0.0.0.0'));
        $this->assertSame(true, SafeFetch::isBlockedIp('255.255.255.255'));
        $this->assertSame(false, SafeFetch::isBlockedIp('224.0.0.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('::1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('::'));
        $this->assertSame(true, SafeFetch::isBlockedIp('::ffff:127.0.0.1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('::ffff:93.184.216.34'));
        $this->assertSame(true, SafeFetch::isBlockedIp('64:ff9b::7f00:1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('64:ff9b::5db8:d822'));
        $this->assertSame(true, SafeFetch::isBlockedIp('fc00::1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('fd12:3456::1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('fe80::1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('ff02::1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('100::1'));
        $this->assertSame(false, SafeFetch::isBlockedIp('100::1:0:0:0:1'));
        $this->assertSame(true, SafeFetch::isBlockedIp('2001:db8::1'));
        $this->assertSame(false, SafeFetch::isBlockedIp('2002:7f00:1::1'));
        $this->assertSame(false, SafeFetch::isBlockedIp('2606:4700::1111'));
        $this->assertSame(false, SafeFetch::isBlockedIp('2001::1'));
        $this->assertSame(false, SafeFetch::isBlockedIp('not-an-ip'));
        $this->assertSame(false, SafeFetch::isBlockedIp(''));
    }

    public function test_redirect_locations_resolve_as_they_do_today(): void
    {
        $resolve = new \ReflectionMethod(SafeFetch::class, 'resolveRedirectUrl');

        $this->assertSame('https://b.com/x', $resolve->invoke(null, 'https://b.com/x', 'https://a.com/p/q'));
        $this->assertSame('https://b.com/x', $resolve->invoke(null, '//b.com/x', 'https://a.com/p/q'));
        $this->assertSame('http://b.com/x', $resolve->invoke(null, '//b.com/x', 'http://a.com/'));
        $this->assertSame('https://a.com:8443/x?y=1', $resolve->invoke(null, '/x?y=1', 'https://a.com:8443/p/q'));
        $this->assertSame('https://a.com/p/x', $resolve->invoke(null, 'x', 'https://a.com/p/q'));
        $this->assertSame('https://a.com/x', $resolve->invoke(null, 'x', 'https://a.com'));
        $this->assertSame('https://a.com/p/x', $resolve->invoke(null, 'x', 'https://a.com/p/'));
        $this->assertSame('https://a.com/x', $resolve->invoke(null, '  /x  ', 'https://a.com/p'));
        $this->assertSame(null, $resolve->invoke(null, '', 'https://a.com/'));
        $this->assertSame(null, $resolve->invoke(null, '/x', 'not a url'));
        $this->assertSame('HTTPS://B.COM', $resolve->invoke(null, 'HTTPS://B.COM', 'https://a.com/'));
        $this->assertSame('https://a.com/mailto:a@b.com', $resolve->invoke(null, 'mailto:a@b.com', 'https://a.com/'));
        $this->assertSame('https://a.com/https:///x', $resolve->invoke(null, 'https:///x', 'https://a.com/'));
        $this->assertSame('https://a.com/p/q/../x', $resolve->invoke(null, '../x', 'https://a.com/p/q/r'));
    }

    public function test_targets_and_pinned_options_are_as_they_are_today(): void
    {
        $this->assertSame(['url' => 'https://93.184.216.34/a', 'scheme' => 'https', 'host' => '93.184.216.34', 'port' => 443, 'ip' => '93.184.216.34', 'ips' => [0 => '93.184.216.34']], SafeFetch::validatedTarget('https://93.184.216.34/a'));
        $this->assertSame([181 => 3, 182 => 3], SafeFetch::safePinnedCurlOptions('https://93.184.216.34/a'));
        $this->assertSame(true, SafeFetch::isUrlSafe('https://93.184.216.34/a'));
        $this->assertSame(['url' => 'http://93.184.216.34:8080/a', 'scheme' => 'http', 'host' => '93.184.216.34', 'port' => 8080, 'ip' => '93.184.216.34', 'ips' => [0 => '93.184.216.34']], SafeFetch::validatedTarget('http://93.184.216.34:8080/a'));
        $this->assertSame([181 => 3, 182 => 3], SafeFetch::safePinnedCurlOptions('http://93.184.216.34:8080/a'));
        $this->assertSame(true, SafeFetch::isUrlSafe('http://93.184.216.34:8080/a'));
        $this->assertSame(['url' => 'https://[2606:4700::1111]/x', 'scheme' => 'https', 'host' => '2606:4700::1111', 'port' => 443, 'ip' => '2606:4700::1111', 'ips' => [0 => '2606:4700::1111']], SafeFetch::validatedTarget('https://[2606:4700::1111]/x'));
        $this->assertSame([181 => 3, 182 => 3], SafeFetch::safePinnedCurlOptions('https://[2606:4700::1111]/x'));
        $this->assertSame(true, SafeFetch::isUrlSafe('https://[2606:4700::1111]/x'));
        $this->assertSame(['url' => 'HTTPS://93.184.216.34', 'scheme' => 'https', 'host' => '93.184.216.34', 'port' => 443, 'ip' => '93.184.216.34', 'ips' => [0 => '93.184.216.34']], SafeFetch::validatedTarget('HTTPS://93.184.216.34'));
        $this->assertSame([181 => 3, 182 => 3], SafeFetch::safePinnedCurlOptions('HTTPS://93.184.216.34'));
        $this->assertSame(true, SafeFetch::isUrlSafe('HTTPS://93.184.216.34'));
        $this->assertSame(null, SafeFetch::validatedTarget('http://127.0.0.1/'));
        $this->assertSame(null, SafeFetch::safePinnedCurlOptions('http://127.0.0.1/'));
        $this->assertSame(false, SafeFetch::isUrlSafe('http://127.0.0.1/'));
        $this->assertSame(null, SafeFetch::validatedTarget('ftp://93.184.216.34/'));
        $this->assertSame(null, SafeFetch::safePinnedCurlOptions('ftp://93.184.216.34/'));
        $this->assertSame(false, SafeFetch::isUrlSafe('ftp://93.184.216.34/'));
    }
}
