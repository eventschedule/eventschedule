<?php

namespace App\Services\Links;

/**
 * A YouTube link read as a video: its id, the canonical watch address, the privacy-enhanced embed,
 * and the thumbnail served through this install.
 */
final class YouTubeLinks
{
    public static function getYouTubeThumbnail($url)
    {
        $videoId = self::extractYouTubeVideoId($url);

        // Through this install (ImageProxyController::youtubeThumbnail()), never i.ytimg.com directly: a
        // thumbnail is shown before anyone chooses to play the video.
        if ($videoId && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
            return route('youtube.thumbnail', ['id' => $videoId]);
        }

        return null;
    }

    public static function extractYouTubeVideoId($url)
    {
        $parsedUrl = parse_url($url);

        // An address typed without its scheme ("youtu.be/<id>") is read as a browser's address
        // bar reads it.
        if (is_array($parsedUrl) && ! isset($parsedUrl['scheme']) && ! isset($parsedUrl['host'])) {
            $parsedUrl = parse_url('https://'.$url);
        }

        // YouTube Music and the old YouTube Gaming play the same videos, under the same ids.
        $host = isset($parsedUrl['host']) ? strtolower($parsedUrl['host']) : '';
        if (! in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'gaming.youtube.com', 'youtu.be'])) {
            return null;
        }

        if ($host === 'youtu.be') {
            // A slash after the id ("youtu.be/<id>/") still plays it.
            $videoId = trim($parsedUrl['path'] ?? '', '/');
        } else {
            if (isset($parsedUrl['path'])) {
                $path = ltrim($parsedUrl['path'], '/');
                $pathParts = explode('/', $path);

                if (count($pathParts) >= 2 && in_array($pathParts[0], ['watch', 'v', 'shorts', 'live'])) {
                    $videoId = $pathParts[1];
                } else {
                    if (isset($parsedUrl['query'])) {
                        parse_str($parsedUrl['query'], $queryParams);
                        $videoId = isset($queryParams['v']) ? $queryParams['v'] : null;
                    } else {
                        $videoId = null;
                    }
                }
            } else {
                $videoId = null;
            }
        }

        if (isset($videoId) && $videoId && preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
            return $videoId;
        }

        return null;
    }

    public static function getYouTubeEmbed($url)
    {
        $videoId = self::extractYouTubeVideoId($url);

        if ($videoId) {
            return 'https://www.youtube-nocookie.com/embed/'.$videoId;
        }

        return false;
    }

    public static function getCanonicalYouTubeUrl($url)
    {
        $videoId = self::extractYouTubeVideoId($url);

        if ($videoId) {
            return 'https://www.youtube.com/watch?v='.$videoId;
        }

        return null;
    }
}
