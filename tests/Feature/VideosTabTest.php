<?php

namespace Tests\Feature;

use App\Services\Outbound\YouTubeSearch;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The curator's Videos tab (2026-12 review): the search says when it cannot run rather than
 * "nothing found", keeps YouTube's order and chooses only a video whose channel is the act's, asks
 * for the schedule's own region and never Israel's for everybody, is asked once a week per query,
 * and offers only acts nobody runs, with a Skip that can be taken back.
 */
class VideosTabTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private array $asked = [];

    private array $replies = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google.backend' => 'yt-key']);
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

    private function hit(string $id, string $title, string $channel): array
    {
        return ['id' => ['videoId' => $id], 'snippet' => ['title' => $title, 'channelTitle' => $channel, 'thumbnails' => ['medium' => ['url' => 'https://i.ytimg.com/'.$id.'.jpg']]]];
    }

    private function playable(string $id, int $views): array
    {
        return ['id' => $id, 'statistics' => ['viewCount' => (string) $views], 'status' => ['uploadStatus' => 'processed', 'privacyStatus' => 'public', 'embeddable' => true]];
    }

    /** A curator, its owner, and an act nobody runs on one of its upcoming events. */
    private function curatorWithAct(array $act = []): array
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator', ['country_code' => 'gb', 'language_code' => 'en']);
        $talent = $this->createRole($this->createOwner(), 'talent', $act + ['name' => 'The Lanterns', 'email_verified_at' => null]);
        DB::table('role_user')->where('role_id', $talent->id)->delete();
        $this->createEvent($curator, ['starts_at' => now()->addDays(5)->format('Y-m-d H:i:s')])->roles()->attach($talent->id, ['is_accepted' => true]);

        return [$owner, $curator, $talent];
    }

    public function test_without_a_key_the_search_is_unavailable_never_nothing_found(): void
    {
        config(['services.google.backend' => null]);
        [$owner, $curator] = $this->curatorWithAct();

        $this->actingAs($owner)
            ->getJson(route('role.search_youtube', ['subdomain' => $curator->subdomain, 'q' => 'The Lanterns']))
            ->assertOk()
            ->assertJson(['success' => false, 'status' => 'unavailable', 'message' => __('messages.youtube_search_unavailable')]);

        $this->actingAs($owner)
            ->getJson(route('role.talent_roles_without_videos', ['subdomain' => $curator->subdomain]))
            ->assertOk()
            ->assertJsonPath('search_available', false);

        $this->assertSame([], $this->asked);
    }

    public function test_a_spent_quota_is_unavailable_too(): void
    {
        [$owner, $curator] = $this->curatorWithAct();
        $this->replies = [['{"error":{"errors":[{"reason":"quotaExceeded"}]}}', 403]];

        $this->actingAs($owner)
            ->getJson(route('role.search_youtube', ['subdomain' => $curator->subdomain, 'q' => 'The Lanterns']))
            ->assertOk()
            ->assertJson(['success' => false, 'status' => 'unavailable']);
    }

    public function test_the_search_keeps_youtubes_order_marks_the_acts_channel_and_asks_in_the_schedules_region(): void
    {
        [$owner, $curator] = $this->curatorWithAct();
        $this->replies = [
            [json_encode(['items' => [
                $this->hit('aaaaaaaaaaa', 'Lantern festival 2024', 'City TV'),
                $this->hit('bbbbbbbbbbb', 'The Lanterns - Live at the Roundhouse', 'The Lanterns Official'),
                $this->hit('ccccccccccc', 'A cover of The Lanterns', 'Somebody Else'),
            ]]), 200],
            [json_encode(['items' => [$this->playable('aaaaaaaaaaa', 900000), $this->playable('bbbbbbbbbbb', 50), $this->playable('ccccccccccc', 10)]]), 200],
        ];

        $videos = $this->actingAs($owner)
            ->getJson(route('role.search_youtube', ['subdomain' => $curator->subdomain, 'q' => 'The Lanterns live', 'name' => 'The Lanterns']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('videos');

        $this->assertSame(['aaaaaaaaaaa', 'bbbbbbbbbbb', 'ccccccccccc'], array_column($videos, 'id'), 'the most-viewed one does not jump the queue');
        $this->assertSame(['none', 'strong', 'weak'], array_column($videos, 'match'));
        $this->assertStringContainsString('&regionCode=GB&relevanceLanguage=en', $this->asked[0]);
        $this->assertStringNotContainsString('regionCode=IL', $this->asked[0]);

        // Asked again within the week: answered from the cache, nothing asked of YouTube.
        $this->actingAs($owner)
            ->getJson(route('role.search_youtube', ['subdomain' => $curator->subdomain, 'q' => 'the lanterns LIVE', 'name' => 'The Lanterns']))
            ->assertOk()
            ->assertJsonPath('videos.1.id', 'bbbbbbbbbbb');
        $this->assertCount(2, $this->asked);
    }

    public function test_a_long_hebrew_name_is_counted_in_characters(): void
    {
        $name = str_repeat('א', 60);

        $this->replies = [[json_encode(['items' => []]), 200]];
        $this->assertSame(YouTubeSearch::OK, YouTubeSearch::find($name)['status']);
        $this->assertSame(YouTubeSearch::INVALID, YouTubeSearch::find(str_repeat('א', 101))['status']);
    }

    public function test_an_act_somebody_runs_is_neither_offered_nor_written_even_when_unverified(): void
    {
        [$owner, $curator, $placeholder] = $this->curatorWithAct();
        // Owned and run, but its address is not verified (on hosted a change of email clears it).
        $owned = $this->createRole($this->createOwner(), 'talent', ['name' => 'Run By Someone', 'email_verified_at' => null]);
        $this->createEvent($curator, ['starts_at' => now()->addDays(6)->format('Y-m-d H:i:s')])->roles()->attach($owned->id, ['is_accepted' => true]);

        $names = collect($this->actingAs($owner)
            ->getJson(route('role.talent_roles_without_videos', ['subdomain' => $curator->subdomain]))
            ->assertOk()
            ->json('acts'))->pluck('name')->all();

        $this->assertSame(['The Lanterns'], $names);

        $this->actingAs($owner)
            ->postJson(route('role.save_videos', ['subdomain' => $curator->subdomain]), ['role_id' => $owned->id, 'videos' => [['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Live']]])
            ->assertStatus(403);
        $this->assertNull($owned->fresh()->youtube_links);
    }

    public function test_a_skip_is_listed_and_can_be_taken_back(): void
    {
        [$owner, $curator, $talent] = $this->curatorWithAct();
        $list = fn () => $this->actingAs($owner)->getJson(route('role.talent_roles_without_videos', ['subdomain' => $curator->subdomain]))->assertOk();

        $this->actingAs($owner)
            ->postJson(route('role.save_videos', ['subdomain' => $curator->subdomain]), ['role_id' => $talent->id, 'videos' => []])
            ->assertOk();

        $this->assertSame('[]', $talent->fresh()->youtube_links);
        $this->assertSame([], $list()->json('acts'));
        $this->assertSame(['The Lanterns'], array_column($list()->json('skipped'), 'name'));

        $this->actingAs($owner)
            ->postJson(route('role.restore_video_act', ['subdomain' => $curator->subdomain]), ['role_id' => $talent->id])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertNull($talent->fresh()->youtube_links);
        $this->assertSame(['The Lanterns'], array_column($list()->json('acts'), 'name'));
        $this->assertSame([], $list()->json('skipped'));
    }

    public function test_taking_back_a_skip_is_for_the_curators_editors_only(): void
    {
        [, $curator, $talent] = $this->curatorWithAct(['youtube_links' => '[]']);

        $this->actingAs($this->createOwner())
            ->postJson(route('role.restore_video_act', ['subdomain' => $curator->subdomain]), ['role_id' => $talent->id])
            ->assertStatus(403);

        $this->assertSame('[]', $talent->fresh()->youtube_links);
    }

    public function test_only_the_acts_own_channel_is_a_strong_match(): void
    {
        $strong = fn (string $name, string $channel) => YouTubeSearch::matchStrength($name, ['channelTitle' => $channel, 'title' => '']);

        foreach ([
            ['The Lanterns', 'The Lanterns Official'],
            ['The Lanterns', 'Lanterns - Topic'],
            ['The Lanterns', 'LanternsVEVO'],
            ['Adele', 'AdeleOfficial'],
            ['Band of Horses', 'Band of Horses'],
            ['Music Band', 'Music Band Official'],
            ['The Band', 'The Band Official'],
            ['The The', 'The The'],
            ['גושן', 'גושן - ערוץ רשמי'],
            ['גושן', 'גושן הרשמי'],
        ] as [$act, $channel]) {
            $this->assertSame('strong', $strong($act, $channel), "$channel for $act");
        }

        // A channel that only shares a word with the act is somebody else's, and a generic word is
        // not taken off a one-word name.
        foreach ([
            ['Jazz Trio', 'Jazz TV'],
            ['Rock Night with The Hollows', 'Rock Channel'],
            ['The Beatles Tribute', 'The Beatles'],
            ['Tel Aviv Jazz Orchestra', 'Tel Aviv'],
            ['Noa', 'Noa Kirel'],
            ['The The', 'The Music Channel'],
            ['The The', 'The Official'],
            ['Jazz', 'Jazz Channel'],
            ['Salsa', 'Salsa Music'],
            ['Blues', 'Blues TV'],
        ] as [$act, $channel]) {
            $this->assertSame('none', $strong($act, $channel), "$channel for $act");
        }

        $this->assertSame('weak', YouTubeSearch::matchStrength('Noa', ['channelTitle' => 'Concert Clips', 'title' => 'Noa - live in Jaffa']));
    }

    public function test_a_query_or_name_that_is_not_text_is_refused_not_a_500(): void
    {
        [$owner, $curator] = $this->curatorWithAct();

        $this->actingAs($owner)
            ->getJson(route('role.search_youtube', ['subdomain' => $curator->subdomain]).'?q[]=x&name[]=y')
            ->assertOk()
            ->assertJson(['success' => false, 'message' => __('messages.query_required')]);
    }

    public function test_taking_back_an_act_that_was_not_skipped_says_so(): void
    {
        [$owner, $curator, $talent] = $this->curatorWithAct();

        $this->actingAs($owner)
            ->postJson(route('role.restore_video_act', ['subdomain' => $curator->subdomain]), ['role_id' => $talent->id])
            ->assertOk()
            ->assertJson(['success' => false]);
    }

    public function test_clearing_videos_from_an_event_leaves_an_act_somebody_runs_alone(): void
    {
        [$owner, $curator] = $this->curatorWithAct();
        $links = json_encode([['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Live', 'type' => 'youtube']]);
        // Run by its owner, whose address is not verified.
        $owned = $this->createRole($this->createOwner(), 'talent', ['email_verified_at' => null, 'youtube_links' => $links]);
        $event = $this->createEvent($curator);
        $event->roles()->attach($owned->id, ['is_accepted' => true]);

        $this->actingAs($owner)->post(route('event.clear_videos', [
            'subdomain' => $curator->subdomain,
            'event_hash' => UrlUtils::encodeId($event->id),
            'role_hash' => UrlUtils::encodeId($owned->id),
        ]));

        $this->assertSame($links, $owned->fresh()->youtube_links);
    }

    public function test_the_tab_prints_its_island_and_names_its_module(): void
    {
        [$owner, $curator] = $this->curatorWithAct();

        $html = $this->actingAs($owner)
            ->get(route('role.view_admin', ['subdomain' => $curator->subdomain, 'tab' => 'videos']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="videos-app" data-vue-root', $html);
        $this->assertStringContainsString('window.VideosTabConfig', $html);
        $this->assertStringContainsString(e(__('messages.videos_lead')), $html);
        $this->assertStringContainsString("'resources/js/pages/videos-tab.js'", file_get_contents(base_path('vite.config.js')));
    }
}
