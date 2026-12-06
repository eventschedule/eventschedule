<?php

namespace Tests\Feature;

use App\Models\Newsletter;
use App\Models\Role;
use App\Rules\YouTubeUrl;
use App\Services\Links\YouTubeLinks;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A newsletter's video block reads its link as every other video in the app does, through
 * YouTubeLinks. It used to carry a pattern of its own, in the save (SanitizesNewsletterContent)
 * and again in the render (NewsletterService), which knew watch, youtu.be and shorts links only:
 * a live stream's link (youtube.com/live/<id>) was saved as an empty link with nothing said, and
 * the block sent no video.
 *
 * The links that pattern took and that play on YouTube are still taken, because YouTubeLinks was
 * widened to read them: music.youtube.com and gaming.youtube.com, an address typed without its
 * https://, and a youtu.be link with a slash after the id.
 */
class NewsletterVideoLinkTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const ID = 'dQw4w9WgXcQ';

    private const WATCH = 'https://www.youtube.com/watch?v='.self::ID;

    private function savedVideoUrl(string $url): string
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);

        $this->actingAs($owner)
            ->withHeaders(['X-Save-Before-Action' => '1', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->post(route('newsletter.store', ['role_id' => UrlUtils::encodeId($role->id)]), [
                'subject' => 'Live tonight',
                'template' => 'modern',
                'blocks' => json_encode([['id' => 'v1', 'type' => 'video', 'data' => ['url' => $url]]]),
            ])
            ->assertOk();

        $blocks = Newsletter::where('role_id', $role->id)->latest('id')->firstOrFail()->blocks;
        $video = collect($blocks)->firstWhere('type', 'video');

        return $video['data']['url'];
    }

    private function render(Role $role, string $url): string
    {
        $newsletter = new Newsletter([
            'role_id' => $role->id,
            'subject' => 'Live tonight',
            'blocks' => [['id' => 'v1', 'type' => 'video', 'data' => ['url' => $url]]],
            'template' => 'modern',
            'style_settings' => Newsletter::defaultStyleSettings(),
        ]);
        $newsletter->setRelation('role', $role);

        return app(NewsletterService::class)->renderHtml($newsletter);
    }

    public function test_a_live_link_is_saved_as_its_video(): void
    {
        $this->assertSame(self::WATCH, $this->savedVideoUrl('https://www.youtube.com/live/'.self::ID.'?si=abc'));
    }

    public function test_a_stored_live_link_is_sent_as_its_video(): void
    {
        $html = $this->render($this->createRole($this->createOwner()), 'https://www.youtube.com/live/'.self::ID);

        $this->assertStringContainsString('href="'.self::WATCH.'"', $html);
        $this->assertStringContainsString('/yt-thumb/'.self::ID.'?q=hq', $html);
    }

    /** What the newsletter keeps is what the app's own reading of the link says, link by link. */
    public function test_the_newsletter_keeps_what_youtube_links_reads(): void
    {
        $links = [
            'https://www.youtube.com/watch?v='.self::ID,
            'https://youtu.be/'.self::ID.'?si=x',
            'https://youtube.com/shorts/'.self::ID,
            'https://www.youtube.com/live/'.self::ID,
            'https://www.youtube.com/v/'.self::ID,
            'https://WWW.YouTube.com/watch?v='.self::ID,
            '  https://youtu.be/'.self::ID.'  ',
            'https://www.youtube.com/embed/'.self::ID,
            'https://www.youtube.com/watch?xv='.self::ID,
            'https://www.notyoutube.com/watch?v='.self::ID,
            'https://youtu.be/'.self::ID.'XYZ',
            'https://vimeo.com/123',
            '',
        ];

        foreach ($links as $url) {
            $this->assertSame(YouTubeLinks::getCanonicalYouTubeUrl(trim($url)) ?? '', $this->savedVideoUrl($url), $url);
        }
    }

    /** Links the newsletter's own pattern took, which play on YouTube, are still taken. */
    public function test_the_links_the_newsletter_took_that_play_are_still_taken(): void
    {
        foreach ([
            'https://music.youtube.com/watch?v='.self::ID.'&si=x',
            'https://gaming.youtube.com/watch?v='.self::ID,
            'youtu.be/'.self::ID,
            'www.youtube.com/watch?v='.self::ID,
            'youtube.com/shorts/'.self::ID,
            'https://youtu.be/'.self::ID.'/',
        ] as $url) {
            $this->assertSame(self::ID, YouTubeLinks::extractYouTubeVideoId($url), $url);
            $this->assertSame(self::WATCH, $this->savedVideoUrl($url), $url);
        }
    }

    /** The widening is the app's, so a schedule's video form takes a YouTube Music link too. */
    public function test_a_youtube_music_link_is_a_video_everywhere(): void
    {
        $this->assertTrue((new YouTubeUrl)->passes('video_url', 'https://music.youtube.com/watch?v='.self::ID));
        $this->assertSame('https://www.youtube-nocookie.com/embed/'.self::ID, YouTubeLinks::getYouTubeEmbed('https://music.youtube.com/watch?v='.self::ID));
    }
}
