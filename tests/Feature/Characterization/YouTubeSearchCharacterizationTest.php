<?php

namespace Tests\Feature\Characterization;

use App\Services\Admin\UsageTrackingService;
use App\Services\Outbound\YouTubeSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Pins YouTubeSearch::searchYouTube() on either side of its two requests to the YouTube Data API,
 * which a test stands in for with fakeFetch(): when nothing is asked, the search and statistics
 * addresses, which hits are kept and how they are read, the counts laid over them, the unplayable
 * ones dropped only when the status pass answered, and the order (YouTube's) and number returned.
 */
class YouTubeSearchCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    private array $asked = [];

    private array $replies = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google.backend' => 'yt-key', 'app.hosted' => true]);
        YouTubeSearch::fakeFetch(function (string $url) {
            $this->asked[] = $url;

            return array_shift($this->replies) ?? [false, 0];
        });
    }

    protected function tearDown(): void
    {
        YouTubeSearch::fakeFetch(null);

        parent::tearDown();
    }

    private function hit(string $id, string $title, array $snippet = []): array
    {
        return ['id' => ['videoId' => $id], 'snippet' => $snippet + [
            'title' => $title,
            'description' => 'About &quot;'.$title.'&quot;',
            'channelTitle' => 'Band &amp; Co',
            'thumbnails' => ['medium' => ['url' => 'https://i.ytimg.com/'.$id.'.jpg']],
            'publishedAt' => '2026-01-02T03:04:05Z',
        ]];
    }

    private function stats(string $id, int $views, string $privacy = 'public', bool $embeddable = true): array
    {
        return ['id' => $id, 'statistics' => ['viewCount' => (string) $views, 'likeCount' => '7'], 'status' => ['uploadStatus' => 'processed', 'privacyStatus' => $privacy, 'embeddable' => $embeddable]];
    }

    public function test_nothing_is_asked_for_a_bad_query_or_without_a_key(): void
    {
        $this->assertSame([], YouTubeSearch::searchYouTube(''));
        $this->assertSame([], YouTubeSearch::searchYouTube(str_repeat('a', 101)));
        config(['services.google.backend' => null]);
        $this->assertSame([], YouTubeSearch::searchYouTube('Band'));
        $this->assertSame([], $this->asked);
    }

    public function test_a_failed_search_is_nothing_and_is_logged(): void
    {
        Log::spy();
        $this->replies = [['{"error":1}', 403]];

        $this->assertSame([], YouTubeSearch::searchYouTube('Band'));
        Log::shouldHaveReceived('error')->with('Failed to search YouTube: '.json_encode('{"error":1}'))->once();

        $this->replies = [[false, 0]];
        $this->assertSame([], YouTubeSearch::searchYouTube('Band'));
        $this->replies = [['{"items":"none"}', 200]];
        $this->assertSame([], YouTubeSearch::searchYouTube('Band'));
        $this->assertCount(3, $this->asked);
    }

    public function test_the_hits_are_read_counted_pruned_and_ordered(): void
    {
        $this->replies = [
            [json_encode(['items' => [
                $this->hit('aaaaaaaaaaa', 'First &amp; best'),
                $this->hit('bad id', 'Not kept'),
                ['id' => ['videoId' => 'ccccccccccc']],
                $this->hit('ddddddddddd', 'Gone private'),
                $this->hit('eeeeeeeeeee', 'Most seen', ['thumbnails' => []]),
                $this->hit('fffffffffff', 'Not counted'),
            ]]), 200],
            [json_encode(['items' => [
                $this->stats('aaaaaaaaaaa', 10),
                $this->stats('ddddddddddd', 999, 'private'),
                $this->stats('eeeeeeeeeee', 500),
                ['id' => 'fffffffffff', 'status' => ['uploadStatus' => 'processed', 'privacyStatus' => 'public', 'embeddable' => true]],
            ]]), 200],
        ];

        $videos = YouTubeSearch::searchYouTube('Band & Co', 2);

        $this->assertSame([
            'https://www.googleapis.com/youtube/v3/search?key=yt-key&q=Band+%26+Co&type=video&order=relevance&maxResults=12&part=snippet&videoEmbeddable=true&videoSyndicated=true',
            'https://www.googleapis.com/youtube/v3/videos?key=yt-key&id=aaaaaaaaaaa,ddddddddddd,eeeeeeeeeee,fffffffffff&part=statistics,status',
        ], $this->asked);
        // YouTube's own order of relevance: the most-viewed one no longer jumps the queue.
        $this->assertSame(['aaaaaaaaaaa', 'eeeeeeeeeee'], array_column($videos, 'id'));
        $this->assertSame([
            'id' => 'aaaaaaaaaaa',
            'title' => 'First & best',
            'description' => 'About "First & best"',
            'channelTitle' => 'Band & Co',
            'thumbnail' => 'https://i.ytimg.com/aaaaaaaaaaa.jpg',
            'url' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa',
            'embed_url' => 'https://www.youtube-nocookie.com/embed/aaaaaaaaaaa',
            'publishedAt' => '2026-01-02T03:04:05Z',
            'viewCount' => 10,
            'likeCount' => 7,
            'match' => 'strong',
        ], $videos[0]);
        $this->assertNull($videos[1]['thumbnail']);
        $this->assertSame(1, (int) DB::table('usage_daily')->where('operation', UsageTrackingService::YOUTUBE_SEARCH)->sum('count'));
    }

    public function test_a_failed_status_pass_prunes_nothing_and_at_most_six_come_back(): void
    {
        $items = [];
        foreach (range(1, 8) as $n) {
            $items[] = $this->hit(str_repeat((string) $n, 11), 'Video '.$n);
        }
        $this->replies = [[json_encode(['items' => $items]), 200], [json_encode(['items' => [$this->stats('11111111111', 5, 'private')]]), 500]];

        $videos = YouTubeSearch::searchYouTube('Band', 20);

        $this->assertSame(['11111111111', '22222222222', '33333333333', '44444444444', '55555555555', '66666666666'], array_column($videos, 'id'));
        $this->assertStringContainsString('&maxResults=12&', $this->asked[0]);
    }
}
