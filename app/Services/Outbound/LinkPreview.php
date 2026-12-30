<?php

namespace App\Services\Outbound;

use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * What a link is, read from the page it opens: a video's title and thumbnail (noembed), a page's
 * final address and its Open Graph picture, fetched through SafeFetch's guard.
 */
final class LinkPreview
{
    public static function getUrlInfo($url)
    {
        // Validate and sanitize URL
        if (! SafeFetch::isUrlSafe($url)) {
            return null;
        }

        [$title, $thumbnail] = Cache::store('array')->get(self::aheadKey($url)) ?? self::titleAndThumbnail($url);

        $obj = new \stdClass;
        $obj->name = $title;
        $obj->url = rtrim($url, '/');
        $obj->thumbnail_url = $thumbnail;

        return $obj;
    }

    /**
     * Ask about a link now, for a save that must not wait for an answer once it has begun to write:
     * what comes back, nothing included, is what getUrlInfo() says of it in this process for the
     * next minutes.
     */
    public static function askAhead(mixed $url): void
    {
        if (is_string($url) && SafeFetch::isUrlSafe($url)) {
            Cache::store('array')->put(self::aheadKey($url), self::titleAndThumbnail($url), now()->addMinutes(5));
        }
    }

    private static function aheadKey(string $url): string
    {
        return 'link_preview_'.hash('sha256', $url);
    }

    /** @return array{0: string, 1: string} both empty when noembed does not say */
    private static function titleAndThumbnail(string $url): array
    {
        try {
            $response = Http::withUserAgent('EventSchedule/1.0')
                ->connectTimeout(5)
                ->timeout(10)
                ->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['http', 'https']]])
                ->get('https://noembed.com/embed?dataType=json&url='.urlencode($url));
        } catch (ConnectionException|GuzzleException) {
            return ['', ''];
        }

        $said = $response->successful() ? $response->json() : null;
        $text = fn (string $key) => is_array($said) && is_string($said[$key] ?? null) ? $said[$key] : '';

        return [$text('title'), $text('thumbnail_url')];
    }

    private const MAX_IMAGE_BYTES = 5242880;

    public static function getUrlMetadata($url)
    {
        $result = [
            'redirect_url' => $url,
            'image_path' => null,
        ];

        // Validate URL before any request (each fetch hop is re-validated below).
        if (SafeFetch::validatedTarget($url) === null) {
            return $result;
        }

        try {
            // Follow redirects safely (each hop re-validated + IP-pinned) so the
            // og:image is read from the final page rather than a 3xx body.
            $followed = SafeFetch::safeHttpGetFollowing($url, [
                'User-Agent' => 'EventSchedule/1.0',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.5',
            ], 15, 4);

            $response = $followed['response'];
            if ($response === null) {
                return $result;
            }

            $result['redirect_url'] = $followed['url'];

            $httpCode = $response->status();
            $html = $response->successful() ? $response->body() : '';

            // Process social image
            if ($httpCode >= 200 && $httpCode < 400 && ! empty($html)) {
                // Look for Open Graph image meta tag
                if (preg_match('/<meta[^>]*property=["\']og:image["\'][^>]*content=["\']([^"\']*)["\']/', $html, $matches) ||
                    preg_match('/<meta[^>]*content=["\']([^"\']*)["\'][^>]*property=["\']og:image["\']/', $html, $matches)) {

                    if ($imageUrl = $matches[1]) {
                        // Validate image URL
                        if (SafeFetch::isUrlSafe($imageUrl)) {
                            // Use secure method to download image
                            $imageContents = self::downloadImageSecurely($imageUrl);
                            if ($imageContents !== false) {
                                $extension = pathinfo(parse_url($imageUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg';
                                // Validate extension
                                $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                                if (in_array(strtolower($extension), $allowedExtensions)) {
                                    // Use Laravel's storage directory instead of /tmp for security
                                    $tempDir = storage_path('app/temp');
                                    if (! is_dir($tempDir)) {
                                        mkdir($tempDir, 0700, true);
                                    }
                                    $filename = $tempDir.'/event_'.strtolower(\Str::random(32)).'.'.$extension;

                                    if (file_put_contents($filename, $imageContents) !== false) {
                                        $result['image_path'] = $filename;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            // Log error but don't expose it
            \Log::warning('URL metadata fetch failed: '.$e->getMessage());
        }

        return $result;
    }

    /**
     * How a preview image is fetched: no redirects, pinned to the vetted address, and no larger
     * than MAX_IMAGE_BYTES. The size is held two ways. CURLOPT_MAXFILESIZE refuses a stated
     * length up front; the progress callback stops a body that states none (before curl 8.4
     * the first did nothing for one sent in chunks). Answering non-zero is how it says stop.
     *
     * @param  array{host:string,port:int,ip:string}  $target
     * @return array<int, mixed>
     */
    private static function imageCurlOptions(string $imageUrl, array $target): array
    {
        return [
            CURLOPT_URL => $imageUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'EventSchedule/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => SafeFetch::pinnedCurlResolve($target),
            CURLOPT_MAXFILESIZE => self::MAX_IMAGE_BYTES,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static fn ($handle, $expected, $received) => $received > self::MAX_IMAGE_BYTES ? 1 : 0,
        ];
    }

    /**
     * Securely download image with size and type validation
     */
    private static function downloadImageSecurely($imageUrl)
    {
        // Re-validate and capture the vetted IP for pinning (defeats rebinding).
        $target = SafeFetch::validatedTarget($imageUrl);
        if ($target === null) {
            return false;
        }

        $ch = curl_init();
        curl_setopt_array($ch, self::imageCurlOptions($imageUrl, $target));

        $imageData = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

        if ($imageData === false || $httpCode !== 200) {
            return false;
        }

        // Validate content type
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (! in_array($contentType, $allowedTypes)) {
            return false;
        }

        // Validate actual image data
        $imageInfo = getimagesizefromstring($imageData);
        if ($imageInfo === false) {
            return false;
        }

        return $imageData;
    }
}
