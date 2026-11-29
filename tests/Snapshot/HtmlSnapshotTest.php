<?php

namespace Tests\Snapshot;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminAlertService;
use App\Utils\AdminReauthUtils;
use App\Utils\GitHubUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\Support\QueryGuard;
use Tests\TestCase;

/**
 * Before-and-after snapshots of rendered pages for the refactor campaign (docs/REFACTOR_PLAN.md,
 * S0.2). Not part of either suite in phpunit.xml, so CI and tests/shard.php never run it; it does
 * nothing without SNAP_OUT:
 *
 *   SNAP_OUT=/tmp/snap/before php artisan test tests/Snapshot/HtmlSnapshotTest.php
 *   ... make the change ...
 *   SNAP_OUT=/tmp/snap/after php artisan test tests/Snapshot/HtmlSnapshotTest.php
 *   diff -ru /tmp/snap/before /tmp/snap/after
 *
 * Each run builds the same fixture (one owner with a team, a follower and a platform admin; an
 * event schedule with a sub-schedule, a venue and a curator; a plain, a weekly, a ticketed with a
 * sale, a password, a past and a draft event), at a frozen instant and with every outside request
 * refused, then GETs each page tests/Snapshot/urls.php lists as the viewer it names, flat and then
 * hosted (the subdomain group the suite itself never loads). It writes `<slug>.html` per page and
 * a `manifest.json` of status, redirect target and sha256.
 *
 * Every row gets an explicit id, because MySQL does not give back an auto-increment a rolled-back
 * transaction used, so ids, and the encoded ids in every link, would differ run to run. Only what
 * changes per request is masked: the CSRF token, CSP nonces, and the realtime beacon's signed
 * timestamp. Two runs of an unchanged tree must produce identical directories; if they do not,
 * mask the new source here rather than diffing around it.
 */
class HtmlSnapshotTest extends TestCase
{
    use CreatesScheduleData;
    use ForcesEnvironment;
    use RefreshDatabase;

    /** Any fixed instant: a Wednesday in July, noon UTC. */
    private const NOW = '2026-07-15 12:00:00';

    private ?string $out = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->out = getenv('SNAP_OUT') ?: null;
        if ($this->out === null) {
            $this->markTestSkipped('Set SNAP_OUT to a directory to take snapshots.');
        }

        // A snapshot records what the pages do, N+1s included; the suite is where they fail.
        // (The first run found one: the event page lazy loads Role::subscriptions once per
        // schedule the event is on, which no test reached because none lists an event on three.)
        QueryGuard::$enforce = false;
    }

    protected function tearDown(): void
    {
        // After the parent: its teardown asks QueryGuard for what is pending.
        parent::tearDown();

        QueryGuard::$enforce = null;
    }

    public function test_flat(): void
    {
        $this->capture('flat', $this->buildFixture());
    }

    public function test_hosted(): void
    {
        // The same sequence as RouteLoadTest::test_hosted_gp_routes_load(): leave the test's
        // transaction, rebuild the app as hosted, and close the new transaction ourselves.
        $this->leaveTestTransaction();
        $this->forceEnv('IS_HOSTED', 'true');
        $this->forceEnv('APP_TESTING', 'false');
        $this->refreshApplication();
        $this->app['db']->connection()->beginTransaction();

        try {
            $this->assertTrue(config('app.hosted'));
            $this->assertFalse(config('app.is_testing'), 'the subdomain group needs ! is_testing');
            $this->capture('hosted', $this->buildFixture());
        } finally {
            $connection = $this->app['db']->connection();
            if ($connection->getPdo() && $connection->getPdo()->inTransaction()) {
                $connection->rollBack();
            }
        }
    }

    private function buildFixture(): array
    {
        $this->travelTo(Carbon::parse(self::NOW, 'UTC'));
        Http::preventStrayRequests();
        Setting::set(GitHubUtils::STARS_KEY, '4321');

        $user = fn (int $id, string $name, bool $admin = false) => tap(User::factory()->create([
            'id' => $id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@gmail.com',
            'email_verified_at' => now(),
            'timezone' => 'America/New_York',
            'language_code' => 'en',
        ]), function (User $u) use ($admin) {
            if ($admin) {
                $u->is_admin = true;
                $u->save();
            }
        });

        $users = [
            'owner' => $user(9001, 'Olive Owner'),
            'admin' => $user(9002, 'Adam Admin'),
            'viewer' => $user(9003, 'Vera Viewer'),
            'follower' => $user(9004, 'Fay Follower'),
            'platform' => $user(9005, 'Pat Platform', true),
        ];

        $talent = $this->createRole($users['owner'], 'talent', ['id' => 9101, 'subdomain' => 'snaptalent', 'name' => 'Snap Talent']);
        $venue = $this->createVenueWithAddress($users['owner'], ['id' => 9102, 'subdomain' => 'snapvenue', 'name' => 'Snap Venue']);
        $curator = $this->createCurator($users['owner'], ['id' => 9103, 'subdomain' => 'snapcurator', 'name' => 'Snap Curator']);

        $talent->users()->attach($users['admin']->id, ['level' => 'admin']);
        $talent->users()->attach($users['viewer']->id, ['level' => 'viewer']);
        $this->followRole($users['follower'], $talent);

        $group = new Group;
        $group->id = 9151;
        $group->role_id = $talent->id;
        $group->name = 'Main Stage';
        $group->slug = 'main-stage';
        $group->save();

        $at = fn (int $days, int $hour = 20) => now()->addDays($days)->setTime($hour, 0)->format('Y-m-d H:i:s');

        $events = [
            'concert' => $this->createEvent($talent, ['id' => 9201, 'name' => 'Snapshot Concert', 'slug' => 'snapshot-concert', 'starts_at' => $at(7)]),
            'weekly' => $this->createRecurringEvent($talent, ['id' => 9202, 'name' => 'Weekly Jam', 'slug' => 'weekly-jam', 'starts_at' => $at(0, 19)]),
            'gala' => $this->createEvent($talent, ['id' => 9203, 'name' => 'Ticketed Gala', 'slug' => 'ticketed-gala', 'starts_at' => $at(21), 'tickets_enabled' => true, 'ticket_currency_code' => 'USD']),
            'secret' => $this->createEvent($talent, ['id' => 9204, 'name' => 'Secret Show', 'slug' => 'secret-show', 'starts_at' => $at(10), 'event_password' => 'opensesame']),
            'past' => $this->createEvent($talent, ['id' => 9205, 'name' => 'Last Month', 'slug' => 'last-month', 'starts_at' => $at(-30)]),
            'draft' => $this->createEvent($talent, ['id' => 9206, 'name' => 'Draft Idea', 'slug' => 'draft-idea', 'starts_at' => $at(14), 'is_draft' => true]),
        ];

        // The concert is on the sub-schedule, at the venue, and listed by the curator.
        $events['concert']->roles()->updateExistingPivot($talent->id, ['group_id' => $group->id]);
        $events['concert']->roles()->attach($venue->id, ['is_accepted' => true]);
        $events['concert']->roles()->attach($curator->id, ['is_accepted' => true]);

        $ticket = $this->createTicket($events['gala'], ['id' => 9301, 'type' => 'General', 'price' => 25, 'quantity' => 100]);
        $this->createSale($events['gala'], $talent, [
            'id' => 9401, 'name' => 'Bea Buyer', 'email' => 'bea.buyer@gmail.com',
            'payment_amount' => 25, 'secret' => str_repeat('s', 32), 'user_id' => $users['follower']->id,
        ], $ticket);

        return [
            'users' => $users,
            'talent' => $talent->fresh(),
            'venue' => $venue->fresh(),
            'curator' => $curator->fresh(),
            'group' => $group,
            'events' => array_map(fn (Event $e) => $e->fresh(), $events),
        ];
    }

    private function capture(string $mode, array $fixture): void
    {
        $pages = (require __DIR__.'/urls.php')[$mode]($fixture);
        $dir = $this->out.'/'.$mode;
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $manifest = [];
        foreach ($pages as [$slug, $url, $viewer]) {
            $this->assertArrayNotHasKey($slug, $manifest, "{$slug} is listed twice in tests/Snapshot/urls.php");

            // Each page as its own request, the way production serves it. `userRoles` is a
            // singleton, so in one test app it outlives the request that built it: without this,
            // every page after the first signed-in one was drawn with that first user's schedules.
            $this->app->forgetInstance('userRoles');
            AdminAlertService::flush();
            Auth::forgetGuards();
            $this->flushSession();
            if ($viewer !== 'guest') {
                $this->actingAs($fixture['users'][$viewer]);
            }
            if ($viewer === 'platform') {
                // The platform admin's pages ask for the password again first.
                $this->withSession([AdminReauthUtils::SESSION_KEY => now()->timestamp]);
            }

            $response = $this->get($url);
            $body = self::normalize((string) $response->baseResponse->getContent(), $this->app['session.store']->token());

            file_put_contents("{$dir}/{$slug}.html", $body);
            $manifest[$slug] = [
                'url' => $url,
                'viewer' => $viewer,
                'status' => $response->getStatusCode(),
                'location' => $response->headers->get('Location'),
                'sha256' => hash('sha256', $body),
            ];
        }

        file_put_contents("{$dir}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        $ok = count(array_filter($manifest, fn ($m) => $m['status'] === 200));
        fwrite(STDERR, "\n{$mode}: ".count($manifest)." pages, {$ok} answered 200, written to {$dir}\n");
        $this->assertGreaterThan(count($manifest) / 2, $ok, 'most pages should answer 200; a broken fixture looks like this');
    }

    /**
     * Mask only what differs between two requests for the same page: the session's CSRF token,
     * replaced wherever the page wrote it (a meta tag, hidden inputs, request headers in a
     * script), CSP nonces, the realtime beacon's signed timestamp, and the forms' draft token.
     */
    public static function normalize(string $html, ?string $token = null): string
    {
        if ($token !== null && $token !== '') {
            $html = str_replace($token, '__CSRF__', $html);
        }

        return preg_replace([
            '/(name="csrf-token" content=")[^"]*/',
            '/(name="_token" value=")[^"]*/',
            '/(nonce=")[^"]*/',
            '/("t":)\d+(,"sig":")[^"]*/',
            '/(draftToken: ")[0-9a-f]{32}/',
        ], [
            '$1__CSRF__',
            '$1__CSRF__',
            '$1__NONCE__',
            '${1}0${2}__SIG__',
            '$1__DRAFT__',
        ], $html);
    }
}
