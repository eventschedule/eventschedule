<?php

namespace App\Services\Outbound;

use App\Services\Admin\UsageTrackingService;
use App\Services\Links\YouTubeLinks;
use Illuminate\Support\Facades\Cache;

/**
 * Videos found on YouTube for an act (the YouTube Data API, with the install's backend key), kept
 * only when they play on another site.
 */
final class YouTubeSearch
{
    /** Set by fakeFetch(). Never consulted outside a test run. */
    private static ?\Closure $fakeFetcher = null;

    /**
     * Stand in for the requests to the YouTube Data API in tests: the closure receives the address
     * and returns what fetch() would have, [the response body or false, the HTTP status]. Pass null
     * to remove it.
     */
    public static function fakeFetch(?\Closure $fetcher): void
    {
        self::$fakeFetcher = $fetcher;
    }

    /**
     * One GET to the YouTube Data API, over cURL rather than file_get_contents: HTTPS only, at most
     * 1 MB, ten seconds. [the response body or false, the HTTP status].
     *
     * @return array{0: string|false, 1: int}
     */
    private static function fetch(string $url): array
    {
        if (self::$fakeFetcher !== null && app()->runningUnitTests()) {
            return (self::$fakeFetcher)($url);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'EventSchedule/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, // Only HTTPS for Google API
            CURLOPT_MAXFILESIZE => 1048576, // 1MB limit
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return [$response, $httpCode];
    }

    /** find()'s answers: videos came back (perhaps none), or the search could not be asked at all. */
    public const OK = 'ok';

    /** No key on this install, or the key's daily quota is spent: nothing was searched. */
    public const UNAVAILABLE = 'unavailable';

    /** YouTube answered with an error, or did not answer. */
    public const FAILED = 'failed';

    /** An empty query, or one longer than MAX_QUERY characters. */
    public const INVALID = 'invalid';

    public const MAX_QUERY = 100;

    /** One search costs 100 quota units of the install's 10,000 a day, so an answer is kept a week. */
    private const CACHE_DAYS = 7;

    /** The videos for $query, in YouTube's own order of relevance (see find()). */
    public static function searchYouTube($query, $maxResults = 6)
    {
        return self::find((string) $query, maxResults: (int) $maxResults)['videos'];
    }

    /**
     * Videos for an act, in YouTube's order of relevance, each marked with how well its channel
     * and title name the act ($name, the query when not given): 'strong', 'weak' or 'none'. The
     * most-viewed video used to come first, which for a common name was somebody else's.
     *
     * $region (a schedule's country, ISO 3166 alpha-2) keeps to videos that play there, and
     * $language (ISO 639-1) leans the ranking toward it; both are left out when unknown. A search
     * that worked is kept a week per query, region and language, so reopening a page costs nothing.
     *
     * @return array{status: string, videos: array<int, array<string, mixed>>}
     */
    public static function find(string $query, ?string $region = null, ?string $language = null, ?string $name = null, int $maxResults = 6): array
    {
        $query = trim($query);
        $maxResults = max(1, min($maxResults, 6));

        if ($query === '' || mb_strlen($query) > self::MAX_QUERY) {
            return ['status' => self::INVALID, 'videos' => []];
        }

        $apiKey = config('services.google.backend');
        if (! $apiKey) {
            return ['status' => self::UNAVAILABLE, 'videos' => []];
        }

        $region = is_string($region) && preg_match('/^[A-Za-z]{2}$/', $region) ? strtoupper($region) : null;
        $language = is_string($language) && preg_match('/^([A-Za-z]{2})(?:[-_].*)?$/', $language, $m) ? strtolower($m[1]) : null;

        $cacheKey = 'youtube_search:'.sha1(mb_strtolower($query).'|'.$region.'|'.$language.'|'.$maxResults);
        $answer = Cache::get($cacheKey);

        if (! is_array($answer)) {
            $answer = self::ask($query, $apiKey, $region, $language, $maxResults);

            if ($answer['status'] === self::OK) {
                Cache::put($cacheKey, $answer, now()->addDays($answer['videos'] ? self::CACHE_DAYS : 1));
            }
        }

        $name = trim((string) $name) !== '' ? (string) $name : $query;
        foreach ($answer['videos'] as $i => $video) {
            $answer['videos'][$i]['match'] = self::matchStrength($name, $video);
        }

        return $answer;
    }

    /** Words that mark a channel as an artist's own ("Adele - Topic", "AdeleVEVO", "גושן - ערוץ רשמי"). */
    private const ARTIST_MARKS = ['official', 'officiel', 'oficial', 'vevo', 'topic', 'רשמי', 'הרשמי'];

    /** Words any channel may carry. Taken off only for a name of two words or more: "Jazz Channel" is not the act "Jazz". */
    private const GENERIC_WORDS = ['music', 'channel', 'tv', 'band', 'records', 'ערוץ', 'הערוץ'];

    /**
     * How well a video names the act: 'strong' when its channel IS the act's (the same words, give
     * or take a leading "the" and the marks of an artist's own channel, "official", "VEVO",
     * "- Topic"), 'weak' when only its title names the act, 'none' otherwise. Only a strong match is
     * ever chosen for the owner in advance, so a channel that merely shares a word with the act
     * ("Jazz TV" for "Jazz Trio", "The Beatles" for "The Beatles Tribute") is never one.
     */
    public static function matchStrength(string $name, array $video): string
    {
        $act = self::words($name);
        if (! $act) {
            return 'none';
        }

        $channel = self::words((string) ($video['channelTitle'] ?? ''));
        $channel = array_values(array_filter($channel, fn (string $word) => in_array($word, $act, true)
            || (! in_array($word, self::ARTIST_MARKS, true) && (count($act) < 2 || ! in_array($word, self::GENERIC_WORDS, true)))));

        if ($channel === $act) {
            return 'strong';
        }

        return self::containsWords(self::normalise((string) ($video['title'] ?? '')), self::normalise($name)) ? 'weak' : 'none';
    }

    /**
     * A name as its words, lower case, without accents or punctuation, a glued "VEVO" or capital
     * ("AdeleVEVO", "AdeleOfficial") split off, and a leading "the" dropped where words remain.
     *
     * @return array<int, string>
     */
    private static function words(string $text): array
    {
        $text = (string) preg_replace('/(\p{Ll})(\p{Lu})/u', '$1 $2', $text);
        $text = (string) preg_replace('/(\p{L})(vevo)\b/iu', '$1 $2', $text);
        // "Official channel" says the same as "official": an artist's own.
        $text = str_replace([' official channel ', ' הערוץ הרשמי ', ' ערוץ רשמי '], ' official ', ' '.self::normalise($text).' ');
        $words = array_values(array_filter(explode(' ', $text), fn ($word) => $word !== ''));

        if (count($words) > 1 && $words[0] === 'the') {
            array_shift($words);
        }

        return $words;
    }

    /** Lower case, accents and punctuation gone, one space between words. */
    private static function normalise(string $text): string
    {
        $text = mb_strtolower(trim($text));
        if (class_exists(\Normalizer::class)) {
            $text = (string) \Normalizer::normalize($text, \Normalizer::FORM_D);
            $text = (string) preg_replace('/\p{Mn}+/u', '', $text);
        }
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Whether $words appear in $text as whole words, in order. */
    private static function containsWords(string $text, string $words): bool
    {
        return $words !== '' && str_contains(' '.$text.' ', ' '.$words.' ');
    }

    /**
     * The two requests to the YouTube Data API behind find(): search.list (100 units) and
     * videos.list for the playability pass (1 unit).
     *
     * @return array{status: string, videos: array<int, array<string, mixed>>}
     */
    private static function ask(string $query, string $apiKey, ?string $region, ?string $language, int $maxResults): array
    {
        // Over-fetch candidates: search.list costs 100 quota units per call whatever maxResults
        // is, so asking for more is free, and the status pass below discards some of them.
        $fetchCount = min(max($maxResults * 2, 12), 50);

        // First, search for videos.
        //
        // videoEmbeddable and videoSyndicated are what keep YouTube's "Playback on other websites
        // has been disabled by the video owner" error off the guest pages. Without them the
        // most-viewed match for a bare artist name is very often the official label upload, which
        // is exactly the kind that refuses to embed - and nothing downstream notices, because a
        // non-embeddable video still has a perfectly good thumbnail. Both filters require
        // type=video, which is set below.
        //
        // Keep videoSyndicated even though the status pass below re-checks embeddability:
        // syndication has NO counterpart in videos.list?part=status, so this request is the only
        // place it can be expressed. Dropping it silently reopens that whole class of failure.
        //
        // The region is the schedule's own country, never a fixed one: until 2026-12 every install
        // asked for Israel's, and lost every video blocked there.
        $searchUrl = 'https://www.googleapis.com/youtube/v3/search'
            .'?key='.$apiKey
            .'&q='.urlencode($query)
            .'&type=video'
            .'&order=relevance'
            .'&maxResults='.$fetchCount
            .'&part=snippet'
            .'&videoEmbeddable=true'
            .'&videoSyndicated=true'
            .($region ? '&regionCode='.$region : '')
            .($language ? '&relevanceLanguage='.$language : '');

        [$response, $httpCode] = self::fetch($searchUrl);

        if ($response === false || $httpCode !== 200) {
            // A spent quota is not a failure of this search: nothing will work until tomorrow,
            // and the page says so rather than "no videos found".
            if ($httpCode === 403 && is_string($response) && preg_match('/quotaExceeded|dailyLimitExceeded|rateLimitExceeded/', $response)) {
                \Log::warning('YouTube search quota exceeded');

                return ['status' => self::UNAVAILABLE, 'videos' => []];
            }

            \Log::error('Failed to search YouTube: '.json_encode($response));

            return ['status' => self::FAILED, 'videos' => []];
        }

        UsageTrackingService::track(UsageTrackingService::YOUTUBE_SEARCH);

        $data = json_decode($response, true);

        if (! isset($data['items']) || ! is_array($data['items'])) {
            return ['status' => self::FAILED, 'videos' => []];
        }

        $videos = [];
        $videoIds = [];

        // Extract video IDs and basic info
        foreach ($data['items'] as $item) {
            if (isset($item['id']['videoId']) && isset($item['snippet'])) {
                $videoId = $item['id']['videoId'];
                $snippet = $item['snippet'];

                // Validate video ID format
                if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
                    $watchUrl = 'https://www.youtube.com/watch?v='.$videoId;

                    $videoIds[] = $videoId;
                    $videos[$videoId] = [
                        'id' => $videoId,
                        'title' => html_entity_decode($snippet['title'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'description' => html_entity_decode($snippet['description'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'channelTitle' => html_entity_decode($snippet['channelTitle'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'thumbnail' => $snippet['thumbnails']['medium']['url'] ?? null,
                        'url' => $watchUrl,
                        // So the matcher can preview the candidate in the same player the guest
                        // pages use, rather than judging it by its thumbnail alone.
                        'embed_url' => YouTubeLinks::getYouTubeEmbed($watchUrl),
                        'publishedAt' => $snippet['publishedAt'] ?? null,
                        'viewCount' => 0,
                        'likeCount' => 0,
                    ];
                }
            }
        }

        // If we have video IDs, try to get statistics and playability status. part is free - the
        // call costs one quota unit however many parts and ids it carries - so status rides along
        // with statistics rather than costing a second request. videoEmbeddable above is the
        // primary filter; this is the second line of defence, and the only one that catches a
        // video deleted or made private since the search index was built.
        if (! empty($videoIds)) {
            $videoIdsString = implode(',', $videoIds);
            $statsUrl = 'https://www.googleapis.com/youtube/v3/videos'
                .'?key='.$apiKey
                .'&id='.$videoIdsString
                .'&part=statistics,status';

            [$statsResponse, $statsHttpCode] = self::fetch($statsUrl);

            $statusItems = [];

            if ($statsResponse !== false && $statsHttpCode === 200) {
                $statsData = json_decode($statsResponse, true);

                if (isset($statsData['items']) && is_array($statsData['items'])) {
                    $statusItems = $statsData['items'];

                    foreach ($statsData['items'] as $item) {
                        if (isset($item['id']) && isset($item['statistics'])) {
                            $videoId = $item['id'];
                            $statistics = $item['statistics'];

                            if (isset($videos[$videoId])) {
                                $videos[$videoId]['viewCount'] = (int) ($statistics['viewCount'] ?? 0);
                                $videos[$videoId]['likeCount'] = (int) ($statistics['likeCount'] ?? 0);
                            }
                        }
                    }
                }
            }

            // Only prune when the status pass actually came back with something. A failed or empty
            // videos.list response must not empty the result set - that would turn a transient API
            // blip into "no videos found", and the search filter has already done the main work.
            if ($statusItems) {
                $videos = self::rejectUnplayableVideos($videos, $statusItems);
            }
        }

        // YouTube's order of relevance, trimmed back to what the caller asked for.
        return ['status' => self::OK, 'videos' => array_slice(array_values($videos), 0, $maxResults)];
    }

    /**
     * Drop search hits that will not actually play in an embedded player.
     *
     * Split out from searchYouTube() so it can be tested without an HTTP call. YouTube's search
     * index happily returns videos that are gone, private, or embedding-disabled; each of those
     * renders as "Video unavailable" inside the iframe on the guest pages, with nothing anywhere
     * in the admin portal to hint at it.
     *
     * @param  array  $videos  candidates keyed by video id
     * @param  array  $statusItems  the items array of a videos.list?part=status response
     * @return array the surviving candidates, still keyed by video id
     */
    public static function rejectUnplayableVideos(array $videos, array $statusItems): array
    {
        $statusById = [];

        foreach ($statusItems as $item) {
            if (isset($item['id'])) {
                $statusById[$item['id']] = $item['status'] ?? [];
            }
        }

        foreach (array_keys($videos) as $videoId) {
            // Absent from the response entirely: deleted, private, or otherwise no longer there.
            if (! isset($statusById[$videoId])) {
                unset($videos[$videoId]);

                continue;
            }

            if (! self::isPlayableStatus($statusById[$videoId])) {
                unset($videos[$videoId]);
            }
        }

        return $videos;
    }

    /**
     * Whether a videos.list `status` object describes a video that will play when embedded.
     *
     * Strict comparisons throughout: a missing key means the API did not vouch for the video, and
     * the whole point here is to stop guessing.
     */
    public static function isPlayableStatus(array $status): bool
    {
        return ($status['embeddable'] ?? null) === true
            && ($status['privacyStatus'] ?? null) === 'public'
            && ($status['uploadStatus'] ?? null) === 'processed';
    }
}
