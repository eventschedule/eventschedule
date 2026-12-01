<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Services\Ai\GeminiClient;
use App\Services\Schedules\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins how a schedule is given an address, and how it gives one up, ahead of the move of Role's
 * subdomain methods (REFACTOR_PLAN.md P-B group D): cleanSubdomain()'s order of resolving a name
 * Str::slug cannot read (the caller's English, then a translation asked as a NAME, then
 * romanization, then random), the demo- prefix, the reserved list, the length bounds;
 * isCleanSubdomain(), isLossySlug(), transliterateToAscii(); generateSubdomain()'s shortest free
 * start and number suffix; releasedSubdomain(); and rewriteApprovedSubdomainReferences().
 *
 * The model's translation is faked through GeminiClient::fakeResponses(); every prompt it was asked
 * is kept, so a test can say whether, and how, it was asked.
 */
class SubdomainsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @var list<string> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->answer(null);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        parent::tearDown();
    }

    /** The model answers every translation with $answer (a string), nothing (null), or by throwing. */
    private function answer(string|\Throwable|null $answer): void
    {
        GeminiClient::fakeResponses(function ($prompt) use ($answer) {
            $this->asked[] = $prompt;
            if ($answer instanceof \Throwable) {
                throw $answer;
            }

            return $answer === null ? null : [['translation' => $answer]];
        });
    }

    private function assertRandom(string $subdomain): void
    {
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $subdomain);
    }

    public function test_a_readable_name_is_slugged_and_bounded(): void
    {
        $this->assertSame('live-music', Subdomains::cleanSubdomain('Live Music'));
        $this->assertSame('demonight', Subdomains::cleanSubdomain('Demo Night'));
        $this->assertRandom(Subdomains::cleanSubdomain('admin'));
        $this->assertRandom(Subdomains::cleanSubdomain('event'));
        $this->assertRandom(Subdomains::cleanSubdomain('ab'));
        $this->assertSame('abc', Subdomains::cleanSubdomain('abc'));
        $this->assertSame([], $this->asked);

        $this->assertSame(str_repeat('a', 50), Subdomains::cleanSubdomain(str_repeat('a', 60)));
        // Cut at 50, then a hyphen the cut left at the end is dropped.
        $this->assertSame(str_repeat('a', 49), Subdomains::cleanSubdomain(str_repeat('a', 49).' bcd'));
        $this->assertSame(str_repeat('a', 50), Subdomains::cleanSubdomain(str_repeat('a', 50)));
    }

    public function test_the_callers_english_comes_first_when_it_reads(): void
    {
        $this->answer('something else');
        $this->assertSame('private-pool', Subdomains::cleanSubdomain('בריכה פרטית', 'Private Pool'));
        $this->assertSame([], $this->asked);

        // Too short, or itself mostly unreadable: the model is asked instead.
        $this->assertSame('something-else', Subdomains::cleanSubdomain('בריכה פרטית', 'PP'));
        $this->assertSame('something-else', Subdomains::cleanSubdomain('בריכה פרטית', 'בריכה פרטית xyz'));
    }

    public function test_the_translation_is_asked_as_a_name_and_must_read(): void
    {
        $this->answer('private pool');
        $this->assertSame('private-pool', Subdomains::cleanSubdomain('בריכה פרטית'));
        $this->assertCount(1, $this->asked);
        $this->assertStringContainsString('The text is a NAME', $this->asked[0]);

        // A translation too short or itself unreadable falls through to romanization.
        $romanized = Str::slug(Subdomains::transliterateToAscii('רותם רם'));
        $this->assertSame('rwtm-rm', $romanized);
        $this->answer('pp');
        $this->assertSame($romanized, Subdomains::cleanSubdomain('רותם רם'));
        $this->answer('רותם xyz');
        $this->assertSame($romanized, Subdomains::cleanSubdomain('רותם רם'));
        $this->answer(new \RuntimeException('quota'));
        $this->assertSame($romanized, Subdomains::cleanSubdomain('רותם רם'));
        $this->answer(null);
        $this->assertSame($romanized, Subdomains::cleanSubdomain('רותם רם'));

        // Romanized to two letters or fewer: random.
        $this->assertRandom(Subdomains::cleanSubdomain('רם'));
    }

    public function test_what_is_clean_and_what_slugging_lost(): void
    {
        $this->assertTrue(Subdomains::isCleanSubdomain('live-music'));
        $this->assertFalse(Subdomains::isCleanSubdomain('Live-Music'));
        $this->assertFalse(Subdomains::isCleanSubdomain('admin'));
        $this->assertFalse(Subdomains::isCleanSubdomain('demo-night'));
        $this->assertFalse(Subdomains::isCleanSubdomain('ab'));
        $this->assertFalse(Subdomains::isCleanSubdomain('רותם'));
        $this->assertSame([], $this->asked);

        $this->assertFalse(Subdomains::isLossySlug('abc', 'abc'));
        $this->assertTrue(Subdomains::isLossySlug('abcdef', 'ab'));
        $this->assertFalse(Subdomains::isLossySlug('abcd', 'ab'));
        $this->assertTrue(Subdomains::isLossySlug('١٢٣٤', ''));
        $this->assertFalse(Subdomains::isLossySlug('', ''));
        $this->assertFalse(Subdomains::isLossySlug('!!!', ''));

        $this->assertSame('unicode', Subdomains::transliterateToAscii('Ünïcödé'));
    }

    public function test_a_new_schedule_takes_the_shortest_free_start(): void
    {
        $owner = $this->createOwner();

        $this->assertSame('live', Subdomains::generateSubdomain('Live Music Shop'));
        $this->assertSame('live-music-shop', Subdomains::generateSubdomain('Live Music Shop', null, false));
        $this->assertSame('app-night', Subdomains::generateSubdomain('App Night'));
        $this->assertSame('private', Subdomains::generateSubdomain('בריכה פרטית', 'Private Pool'));
        $this->assertRandom(Subdomains::generateSubdomain(''));

        $this->createRole($owner, 'venue', ['subdomain' => 'live']);
        $this->assertSame('live-music', Subdomains::generateSubdomain('Live Music Shop'));
        $this->createRole($owner, 'venue', ['subdomain' => 'live-music']);
        $this->createRole($owner, 'venue', ['subdomain' => 'live-music-shop']);
        $this->assertSame('live-music-shop1', Subdomains::generateSubdomain('Live Music Shop'));
        $this->createRole($owner, 'venue', ['subdomain' => 'live-music-shop1']);
        $this->assertSame('live-music-shop2', Subdomains::generateSubdomain('Live Music Shop'));
        $this->assertSame('live-music-shop2', Subdomains::generateSubdomain('Live Music Shop', null, false));
    }

    public function test_a_released_name(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['subdomain' => 'jazzclub']);
        $this->assertSame('jazzclub-deleted-'.$role->id, (new Subdomains($role))->releasedSubdomain());

        $role->subdomain_before_delete = 'oldname';
        $this->assertSame('oldname-deleted-'.$role->id, (new Subdomains($role))->releasedSubdomain());

        $this->createRole($owner, 'venue', ['subdomain' => 'oldname-deleted-'.$role->id]);
        $this->assertSame('oldname-deleted-'.$role->id.'-2', (new Subdomains($role))->releasedSubdomain());

        // A row may hold its own released name already.
        $role->subdomain_before_delete = null;
        $role->subdomain = 'held-deleted-'.$role->id;
        DB::table('roles')->where('id', $role->id)->update(['subdomain' => $role->subdomain]);
        $this->assertSame('held-deleted-'.$role->id.'-deleted-'.$role->id, (new Subdomains($role))->releasedSubdomain());

        $suffix = '-deleted-'.$role->id;
        $long = str_repeat('a', 50 - strlen($suffix) - 1).'-bcdef';
        $role->subdomain_before_delete = $long;
        $this->assertSame(str_repeat('a', 50 - strlen($suffix) - 1).$suffix, (new Subdomains($role))->releasedSubdomain());
        $this->assertLessThanOrEqual(50, strlen((new Subdomains($role))->releasedSubdomain()));

        $role->subdomain_before_delete = '---';
        $this->assertSame('schedule'.$suffix, (new Subdomains($role))->releasedSubdomain());
    }

    public function test_approve_lists_follow_a_name_that_changes_hands(): void
    {
        $owner = $this->createOwner();
        $a = $this->createCurator($owner, ['approved_subdomains' => ['jazz_club', 'other']]);
        $b = $this->createCurator($owner, ['approved_subdomains' => ['jazzxclub']]);
        $c = $this->createCurator($owner, ['approved_subdomains' => ['jazz_club', 'renamed']]);
        $d = $this->createCurator($owner, ['approved_subdomains' => ['jazz_club']]);
        // Found by the LIKE, which ignores case, and left alone by the exact match after it.
        $e = $this->createCurator($owner, ['approved_subdomains' => ['JAZZ_CLUB']]);
        $stamp = now()->subDays(3)->startOfSecond();
        DB::table('roles')->whereIn('id', [$a->id, $b->id, $c->id, $d->id, $e->id])->update(['updated_at' => $stamp]);

        $this->assertSame(3, Subdomains::rewriteApprovedSubdomainReferences('jazz_club', 'renamed'));
        $this->assertSame(['renamed', 'other'], $a->fresh()->approved_subdomains);
        $this->assertSame(['jazzxclub'], $b->fresh()->approved_subdomains);
        $this->assertSame(['renamed'], $c->fresh()->approved_subdomains);
        $this->assertSame(['renamed'], $d->fresh()->approved_subdomains);
        $this->assertSame(['JAZZ_CLUB'], $e->fresh()->approved_subdomains);
        $this->assertEquals($stamp, $a->fresh()->updated_at);

        $this->assertSame(3, Subdomains::rewriteApprovedSubdomainReferences('renamed', null));
        $this->assertSame(['other'], $a->fresh()->approved_subdomains);
        $this->assertNull($c->fresh()->approved_subdomains);
        $this->assertNull(DB::table('roles')->where('id', $d->id)->value('approved_subdomains'));
        $this->assertSame(0, Subdomains::rewriteApprovedSubdomainReferences('nobody', 'x'));
    }
}
