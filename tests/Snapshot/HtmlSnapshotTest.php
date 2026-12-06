<?php

namespace Tests\Snapshot;

use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedItem;
use App\Models\EventTemplate;
use App\Models\Group;
use App\Models\NewsletterUnsubscribe;
use App\Models\ParticipantBooking;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\RoleTransfer;
use App\Models\SeatingPlan;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\AdminReauthUtils;
use App\Services\Marketing\GitHubUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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

    /**
     * The schedule admin page's tabs with something on each (S2.4): the same fixture, and then
     * what the flat run's tabs are empty of, written to its own directory so the flat pages stay
     * exactly as they were. Requests waiting (a gig, appointment bookings), a team with days off
     * and a handover open, followers and subscribers past one page, a feed, promoter links, a
     * template, participants, seating plans and a vendor map at the venue, a curator listing two
     * venues of one name and an event in another timezone, and two schedules with no events.
     */
    public function test_admin(): void
    {
        $this->capture('admin', $this->buildAdminFixture());
    }

    private function buildAdminFixture(): array
    {
        $f = $this->buildFixture();
        $users = $f['users'];
        $talent = $f['talent'];
        $venue = $f['venue'];
        $curator = $f['curator'];
        $events = $f['events'];
        $at = fn (int $days, int $hour = 20) => now()->addDays($days)->setTime($hour, 0)->format('Y-m-d H:i:s');
        $person = fn (int $id, string $name) => User::factory()->create([
            'id' => $id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@gmail.com',
            'email_verified_at' => now(),
            'timezone' => 'America/New_York',
            'language_code' => 'en',
        ]);

        // The team: a day off each, and the owner handing the schedule over.
        $talent->users()->updateExistingPivot($users['admin']->id, ['dates_unavailable' => json_encode(['2026-07-20'])]);
        $talent->users()->updateExistingPivot($users['viewer']->id, ['dates_unavailable' => json_encode(['2026-07-22', '2026-07-23'])]);
        // Two members of one name: the Team tab's own sort only ever orders a tie, because
        // Role::members() orders by name first (ScheduleAdminTabsCharacterizationTest pins it).
        foreach ([9030 => 'a.same@gmail.com', 9031 => 'z.same@gmail.com'] as $id => $email) {
            $same = User::factory()->create(['id' => $id, 'name' => 'Sam Same', 'email' => $email, 'email_verified_at' => now(), 'timezone' => 'America/New_York', 'language_code' => 'en']);
            $talent->users()->attach($same->id, ['level' => 'admin', 'dates_unavailable' => json_encode([$id === 9030 ? '2026-07-24' : '2026-07-25'])]);
        }
        $transfer = new RoleTransfer;
        $transfer->role_id = $talent->id;
        $transfer->from_user_id = $users['owner']->id;
        $transfer->to_email = 'next.owner@gmail.com';
        $transfer->save();

        // Followers past one page, each followed at its own minute; one runs a schedule of its own.
        $band = $this->createRole($users['owner'], 'talent', ['id' => 9110, 'subdomain' => 'snapband', 'name' => 'Snap Band']);
        for ($i = 0; $i < 11; $i++) {
            $fan = $person(9010 + $i, 'Fan Number'.chr(65 + $i));
            $fan->roles()->attach($talent->id, ['level' => 'follower', 'created_at' => now()->subMinutes(30 - $i)]);
            if ($i === 3) {
                $band->users()->attach($fan->id, ['level' => 'admin']);
            }
        }

        // Subscribers: confirmed, pending, unsubscribed here, unsubscribed only from another
        // schedule, and one whose address has an account.
        $subscriber = function (int $id, string $email, bool $confirmed, int $minutes) use ($talent) {
            $row = new RoleSubscriber;
            $row->forceFill([
                'id' => $id, 'role_id' => $talent->id, 'email' => $email, 'name' => ucfirst(strtok($email, '@')),
                'token' => str_repeat((string) ($id % 10), 32), 'confirmed_at' => $confirmed ? now()->subDays(3) : null,
                'created_at' => now()->subMinutes($minutes), 'updated_at' => now()->subMinutes($minutes),
            ])->save();
        };
        $subscriber(9501, 'sub.confirmed@gmail.com', true, 10);
        $subscriber(9502, 'sub.pending@gmail.com', false, 9);
        $subscriber(9503, 'sub.gone@gmail.com', true, 8);
        $subscriber(9504, 'sub.elsewhere@gmail.com', true, 7);
        $subscriber(9505, 'fan.numbera@gmail.com', true, 6);
        NewsletterUnsubscribe::create(['role_id' => $talent->id, 'email' => 'sub.gone@gmail.com', 'unsubscribed_at' => now()->subDay()]);
        NewsletterUnsubscribe::create(['role_id' => $venue->id, 'email' => 'sub.elsewhere@gmail.com', 'unsubscribed_at' => now()->subDay()]);

        // Requests waiting: a gig another schedule asked for (here and at the venue), and
        // appointment bookings (one to decide, one cancelled, one whose only sale expired).
        $gig = $this->createEvent($band, ['id' => 9210, 'name' => 'Asked Gig', 'slug' => 'asked-gig', 'starts_at' => $at(12), 'creator_role_id' => $band->id, 'tickets_enabled' => true]);
        $gig->roles()->attach($talent->id, ['is_accepted' => null]);
        $gig->roles()->attach($venue->id, ['is_accepted' => null]);
        // A sale on a request that is not a booking: the Appointments count leaves it out. Ticketed,
        // and not the schedule's own, so no promoter link may point at it.
        $this->createSale($gig, $band, ['id' => 9409, 'name' => 'Gig Goer', 'email' => 'gig.goer@gmail.com', 'secret' => str_repeat('g', 32)]);
        $type = $this->createAppointmentType($talent, ['id' => 9601, 'name' => 'Lesson', 'slug' => 'lesson']);
        foreach ([[9211, 'Lesson booked', false, 'paid'], [9212, 'Lesson called off', true, 'paid'], [9213, 'Lesson lapsed', false, 'expired']] as $n => [$id, $name, $cancelled, $status]) {
            $booking = $this->createEvent($talent, [
                'id' => $id, 'name' => $name, 'slug' => 'lesson-'.$id, 'starts_at' => $at(3 + $n, 15),
                'creator_role_id' => $talent->id, 'appointment_type_id' => $type->id, 'is_cancelled' => $cancelled,
            ]);
            // Waiting for a decision (createEvent() reads a null is_accepted as accepted).
            $booking->roles()->updateExistingPivot($talent->id, ['is_accepted' => null]);
            $this->createSale($booking, $talent, ['id' => 9410 + $n, 'name' => 'Pupil '.$n, 'email' => 'pupil'.$n.'@gmail.com', 'status' => $status, 'secret' => str_repeat((string) $n, 32)]);
        }

        // Asked at different minutes, so the tab's order is the query's and not a tie's.
        foreach ([9210, 9211, 9212, 9213] as $n => $id) {
            DB::table('events')->where('id', $id)->update(['created_at' => now()->subMinutes(40 - $n)]);
        }

        // In the first hours of the first day the July grid draws (Sunday June 28 in New York, still
        // Saturday in UTC): the month's query is bounded in the schedule's own timezone.
        $this->createEvent($talent, ['id' => 9225, 'name' => 'Early Bird', 'slug' => 'early-bird', 'starts_at' => '2026-06-28 06:00:00', 'creator_role_id' => $talent->id]);

        // On the Schedule tab: an event with no date yet. A template on its own tab.
        // (createEvent() gives a null start its default, so the date is taken off afterwards.)
        $this->createEvent($talent, ['id' => 9214, 'name' => 'Someday Show', 'slug' => 'someday-show', 'creator_role_id' => $talent->id]);
        DB::table('events')->where('id', 9214)->update(['starts_at' => null]);
        EventTemplate::create(['role_id' => $talent->id, 'user_id' => $users['owner']->id, 'name' => 'Usual night', 'template_data' => ['name' => 'Usual night']]);

        // Promoter links (one archived, which sorts last whatever its name), and the events a link
        // may and may not point at.
        PromoterLink::create(['role_id' => $talent->id, 'name' => 'Zoe Zed', 'code' => 'zoe', 'commission_percent' => 10]);
        PromoterLink::create(['role_id' => $talent->id, 'name' => 'Aaron Archived', 'code' => 'aaron'])->forceFill(['archived_at' => now()->subDay()])->save();
        foreach ([
            [9215, 'Free Signup', ['rsvp_enabled' => true]],
            [9216, 'Ticketed Draft', ['tickets_enabled' => true, 'is_draft' => true]],
            [9217, 'Ticketed Cancelled', ['tickets_enabled' => true, 'is_cancelled' => true]],
            [9218, 'Ticketed Last Week', ['tickets_enabled' => true, 'starts_at' => $at(-7)]],
            [9219, 'Ticketed Weekly Since May', ['tickets_enabled' => true, 'starts_at' => $at(-60), 'days_of_week' => '0001000', 'recurring_frequency' => 'weekly']],
        ] as [$id, $name, $attrs]) {
            $this->createEvent($talent, $attrs + ['id' => $id, 'name' => $name, 'slug' => Str::slug($name), 'creator_role_id' => $talent->id, 'starts_at' => $at(5)]);
        }
        $events['gala']->forceFill(['creator_role_id' => $talent->id])->save();
        $events['concert']->forceFill(['creator_role_id' => $talent->id])->save();

        // A feed whose stored counts are stale: one item to decide, one imported draft.
        $feedUrl = 'https://calendar.example.org/town.ics';
        $feed = EventFeed::create([
            'role_id' => $talent->id, 'added_by' => $users['owner']->id, 'name' => 'Town calendar', 'url' => $feedUrl,
            'url_hash' => EventFeed::hashOf($feedUrl), 'host' => '93.184.216.34', 'kind' => EventFeed::KIND_CALENDAR,
            'source_timezone' => 'America/New_York', 'can_see_leaving' => true, 'publish_mode' => EventFeed::DRAFT,
            'left_action' => EventFeed::LEFT_CANCEL, 'baseline_batch' => 'abcdef012345',
        ]);
        DB::table('event_feeds')->where('id', $feed->id)->update(['waiting_count' => 4, 'decide_count' => 3]);
        foreach ([['a', null, EventFeedItem::STATE_DECIDE], ['b', $events['draft']->id, EventFeedItem::STATE_IMPORTED]] as [$key, $eventId, $state]) {
            DB::table('event_feed_items')->insert([
                'event_feed_id' => $feed->id, 'external_key' => str_repeat($key, 64), 'external_id' => 'item-'.$key,
                'event_id' => $eventId, 'state' => $state, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Participants: an act on the concert, and one booked by name only, hidden.
        $events['concert']->roles()->attach($band->id, ['is_accepted' => true]);
        $booked = new ParticipantBooking(['name' => 'Booked By Name']);
        $booked->role_id = $talent->id;
        $booked->hidden_at = now()->subDay();
        $booked->save();
        // The act's own booking: a contact a viewer may not search by, and a link only the team sees.
        $actBooking = new ParticipantBooking(['name' => 'Snap Band']);
        $actBooking->role_id = $talent->id;
        $actBooking->participant_id = $band->id;
        $actBooking->save();
        DB::table('participant_booking_contacts')->insert(['participant_booking_id' => $actBooking->id, 'name' => 'Kit Keeper', 'organisation' => 'Quiet Agency', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('participant_booking_items')->insert(['participant_booking_id' => $actBooking->id, 'kind' => 'link', 'label' => 'Rider', 'url' => 'https://example.org/rider', 'created_at' => now(), 'updated_at' => now()]);

        // The venue: seating plans (one deleted) and a vendor map with a vendor waiting.
        // Weeks from Monday, and a night on the Tuesday before July begins, which the July grid
        // draws because the week it falls in does.
        $venue->forceFill(['first_day_of_week' => 1])->save();
        $this->createEvent($venue, ['id' => 9223, 'name' => 'June Closer', 'slug' => 'june-closer', 'starts_at' => $at(-15), 'creator_role_id' => $venue->id]);
        SeatingPlan::create(['role_id' => $venue->id, 'name' => 'Upper Room']);
        SeatingPlan::create(['role_id' => $venue->id, 'name' => 'Main Hall']);
        SeatingPlan::create(['role_id' => $venue->id, 'name' => 'Old Barn', 'is_deleted' => true]);
        $map = VendorMap::create(['role_id' => $venue->id, 'kind' => 'market', 'width' => 1000, 'height' => 700]);
        $spot = DB::table('vendor_map_spots')->insertGetId(['vendor_map_id' => $map->id, 'label' => '1', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 50, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['Waiting Baker' => 'pending', 'Waiting Potter' => 'pending', 'Settled Florist' => 'approved'] as $name => $status) {
            $row = new VendorMapOccupant(['vendor_map_id' => $map->id, 'spot_id' => $spot, 'event_date' => '*', 'kind' => 'present', 'placeholder_name' => $name]);
            $row->status = $status;
            $row->save();
        }

        // The curator: two venues of one name in one city, each on an event it lists, and an
        // event of its own in another timezone.
        foreach ([9111, 9112] as $n => $id) {
            $hall = $this->createVenueWithAddress($users['owner'], ['id' => $id, 'subdomain' => 'snaphall'.$n, 'name' => 'Dup Hall', 'address1' => ($n + 1).' Main St']);
            $listed = $this->createEvent($hall, ['id' => 9220 + $n, 'name' => 'Hall Night '.$n, 'slug' => 'hall-night-'.$n, 'starts_at' => $at(9 + $n), 'creator_role_id' => $hall->id]);
            $listed->roles()->attach($curator->id, ['is_accepted' => true]);
        }
        $curator->users()->attach($users['viewer']->id, ['level' => 'viewer']);
        // And one with no date yet, which only a schedule that is not a curator lists as unscheduled.
        $this->createEvent($curator, ['id' => 9224, 'name' => 'Curator Someday', 'slug' => 'curator-someday', 'creator_role_id' => $curator->id]);
        DB::table('events')->where('id', 9224)->update(['starts_at' => null]);
        $this->createEvent($curator, ['id' => 9222, 'name' => 'Tokyo Time', 'slug' => 'tokyo-time', 'starts_at' => $at(6), 'creator_role_id' => $curator->id, 'timezone' => 'Asia/Tokyo']);

        // Two schedules with no events: one claimed (it offers an import), one not.
        $empty = $this->createRole($users['owner'], 'talent', ['id' => 9113, 'subdomain' => 'snapempty', 'name' => 'Snap Empty']);
        $empty->users()->attach($users['viewer']->id, ['level' => 'viewer']);
        $this->createRole($users['owner'], 'talent', ['id' => 9114, 'subdomain' => 'snapunclaimed', 'name' => 'Snap Unclaimed', 'email_verified_at' => null]);

        $f['talent'] = $talent->fresh();
        $f['venue'] = $venue->fresh();
        $f['curator'] = $curator->fresh();
        $f['appointmentType'] = $type;

        return $f;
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
     * script), CSP nonces, the realtime beacon's signed timestamp, and the forms' draft token (inline, and in the event
     * form's data island since F1 moved its script into resources/js/pages/event-edit.js).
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
            '/(galleryDraftToken\(\) \{ return ")[0-9a-f]{32}/',
        ], [
            '$1__CSRF__',
            '$1__CSRF__',
            '$1__NONCE__',
            '${1}0${2}__SIG__',
            '$1__DRAFT__',
            '$1__DRAFT__',
        ], $html);
    }
}
