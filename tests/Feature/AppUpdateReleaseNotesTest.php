<?php

namespace Tests\Feature;

use App\Mail\AppUpdateAvailable;
use App\Models\User;
use App\Services\Admin\AdminAlertService;
use App\Services\AppUpdateService;
use App\Services\Updates\PublishedRelease;
use App\Services\Updates\ReleaseNotes;
use App\Services\Updates\UpdateProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\SkipsCheckoutWalk;
use Tests\TestCase;

/**
 * What a release changes, read on the App Update pages and in the email, from the list of releases
 * the daily check asks GitHub for. Before, both pages linked GitHub.
 */
class AppUpdateReleaseNotesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $admin;

    private int $asked = 0;

    private const RELEASES = [
        ['tag_name' => 'v1.0.103', 'published_at' => '2026-12-03T18:42:58Z', 'assets' => [['name' => 'eventschedule.zip', 'size' => 5, 'browser_download_url' => 'https://github.com/x.zip']], 'body' => "- Added: Polls [Learn more](https://example.com/docs/polls)\r\n- Fixed: A thing & another\r\n\r\n![shot](https://example.com/shot.png)\r\n\r\n<script>alert(1)</script><div id=\"app\" style=\"color:red\" onclick=\"x()\">Plain</div>\r\n\r\n[bad](javascript:alert(1))"],
        ['tag_name' => 'v1.0.102', 'published_at' => null, 'assets' => [], 'body' => '- Added: Passes'],
        ['tag_name' => 'v1.0.101', 'published_at' => '2026-12-01T18:42:58Z', 'assets' => [], 'body' => ''],
        ['tag_name' => 'v1.0.100', 'published_at' => '2026-11-30T18:42:58Z', 'assets' => [], 'body' => '- Added: Vouchers'],
        ['tag_name' => 'v1.0.99', 'published_at' => '2026-11-29T18:42:58Z', 'assets' => [], 'body' => '- Added: Ancient things'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.is_nexus' => false, 'app.is_testing' => false, 'app.hosted' => false,
            'app.url' => config('app.url') ?: 'http://localhost',
            'self-update.version_installed' => 'v1.0.100',
            'self-update.finish_updates' => true,
        ]);
        $this->githubLists(self::RELEASES);
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        });
        AdminAlertService::flush();
        $this->admin = $this->createOwner(true);
    }

    private function githubLists(mixed $releases): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.github.com/*' => function () use ($releases) {
            $this->asked++;

            return Http::response($releases);
        }]);
    }

    /** Both App Update pages, as their panel reads. @return array<string, string> */
    private function panels(): array
    {
        $panels = [];

        foreach ([route('admin.app_update'), route('profile.edit')] as $page) {
            $html = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->admin)->get($page)->assertOk()->getContent();
            $start = strpos($html, 'data-app-update-panel');
            $panels[$page] = substr($html, $start, strpos($html, 'app-update-mail', $start) - $start);
        }

        return $panels;
    }

    private function new(string $version): string
    {
        return __('messages.app_update_whats_new', ['version' => '<bdi dir="ltr">'.$version.'</bdi>']);
    }

    /** Everything between the version here and the one waiting: somebody two behind gets both. */
    public function test_the_pages_say_what_every_version_they_are_behind_changed(): void
    {
        foreach ($this->panels() as $page => $panel) {
            $this->assertStringContainsString($this->new('v1.0.103'), $panel, $page);
            $this->assertStringContainsString('<li>Fixed: A thing &amp; another', $panel, $page);
            $this->assertStringContainsString('December 3, 2026', $panel, $page);
            $this->assertStringContainsString('<li>Added: Passes</li>', $panel, $page);
            $this->assertStringNotContainsString('Vouchers', $panel, $page.': the version that is here');
            $this->assertStringNotContainsString('Ancient', $panel, $page);

            // The newest is open, the one before it a click away; and the list of them all.
            $this->assertSame(1, preg_match_all('/<details[^>]*\sopen\s*>/', $panel), $page);
            $this->assertSame(2, substr_count($panel, '<details'), $page);
            $this->assertStringContainsString('href="https://github.com/eventschedule/eventschedule/releases"', $panel, $page);
            $this->assertStringNotContainsString('releases/tag/', $panel, $page.': no link to what is on the page');
        }

        $this->assertSame(1, $this->asked, 'with the version, in one call');
    }

    /** A draft and a prerelease are listed beside the releases, and are neither offered nor read out. */
    public function test_a_release_that_is_not_out_is_not_the_newest(): void
    {
        $listed = [['tag_name' => 'v1.0.105', 'draft' => true, 'body' => 'Drafted'], ['tag_name' => 'v1.0.104', 'prerelease' => true, 'body' => 'Tried out'], ...self::RELEASES];

        $newest = PublishedRelease::newest($listed, 'eventschedule.zip');

        $this->assertSame('v1.0.103', $newest->version);
        $this->assertSame('v1.0.103', $newest->notes[0]['version']);
        $this->assertNull(PublishedRelease::newest(array_slice($listed, 0, 2), 'eventschedule.zip'));
        $this->assertNull(PublishedRelease::newest(['message' => 'Not Found'], 'eventschedule.zip'));
    }

    /** Whoever wrote them, they are text: no script, no styling, no id of ours, and nothing loaded from elsewhere. */
    public function test_notes_bring_nothing_but_words(): void
    {
        foreach ($this->panels() as $page => $panel) {
            $this->assertStringContainsString('Plain', $panel, $page);
            $this->assertMatchesRegularExpression('#<a href="https://example.com/docs/polls"[^>]*target="_blank"#', $panel, $page);

            foreach (['shot.png', '<img', 'alert(1)', 'id="app"', 'color:red', 'onclick', 'javascript:'] as $not) {
                $this->assertStringNotContainsString($not, $panel, $page);
            }
        }
    }

    /** With none waiting, the version that is here, folded away. */
    public function test_an_install_that_is_up_to_date_can_read_what_it_has(): void
    {
        $this->githubLists([]);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.100', 600);
        Cache::put(AppUpdateService::RELEASE_KEY, PublishedRelease::newest(array_slice(self::RELEASES, 3), 'eventschedule.zip')->toArray(), 600);

        foreach ($this->panels() as $page => $panel) {
            $this->assertStringContainsString($this->new('v1.0.100'), $panel, $page);
            $this->assertStringContainsString('Vouchers', $panel, $page);
            $this->assertStringNotContainsString('Ancient', $panel, $page);
            $this->assertSame(0, preg_match_all('/<details[^>]*\sopen\s*>/', $panel), $page);
        }

        // Just updated, it is open.
        Cache::put(UpdateProgress::KEY, ['step' => 'done', 'at' => time(), 'from' => 'v1.0.99', 'to' => 'v1.0.100'], 600);
        foreach ($this->panels() as $page => $panel) {
            $this->assertSame(1, preg_match_all('/<details[^>]*\sopen\s*>/', $panel), $page);
        }
    }

    /** A release whose notes are not written yet, or a cache of the version before this one: the link it always was. */
    #[DataProvider('releasesWithoutNotes')]
    public function test_a_release_without_notes_is_linked(array $cached): void
    {
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.103', 600);
        Cache::put(AppUpdateService::RELEASE_KEY, ['version' => 'v1.0.103'] + $cached, 600);

        foreach ($this->panels() as $page => $panel) {
            $this->assertStringNotContainsString('<details', $panel, $page);
            $this->assertStringContainsString('releases/tag/v1.0.103', $panel, $page);
        }
    }

    public static function releasesWithoutNotes(): array
    {
        return [
            'none' => [[]],
            'not a list' => [['notes' => 'x']],
            'a list of something else' => [['notes' => ['x', ['version' => 'v1.0.103'], ['version' => ['v'], 'body' => 'x'], ['body' => 'x']]]],
        ];
    }

    public function test_an_answer_that_is_no_list_of_releases_has_no_notes(): void
    {
        $this->assertSame([], ReleaseNotes::fromGithub(['message' => 'API rate limit exceeded', 'documentation_url' => 'https://docs.github.com']));
        $this->assertSame([], ReleaseNotes::fromGithub(null));
        $this->assertSame([], ReleaseNotes::fromGithub([['tag_name' => 5, 'body' => 'x'], ['tag_name' => 'v1', 'body' => ['x']]]));
        $this->assertCount(10, ReleaseNotes::fromGithub(array_fill(0, 30, ['tag_name' => 'v1', 'body' => 'x'])), 'GitHub lists thirty');
    }

    public function test_the_email_says_what_is_new(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();

        $this->artisan('app:check-version')->assertSuccessful();

        Mail::assertSent(AppUpdateAvailable::class, function (AppUpdateAvailable $mail) {
            $html = $mail->render();
            $this->assertStringContainsString('Fixed: A thing &amp; another', $html);
            $this->assertStringNotContainsString('Passes', $html, 'the version that is out, not those before it');
            $this->assertStringNotContainsString('shot.png', $html);

            return true;
        });
        $this->assertSame(1, $this->asked);
    }
}
