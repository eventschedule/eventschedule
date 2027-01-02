<?php

namespace Tests\Feature;

use App\Models\CustomDomainSetting;
use App\Models\Event;
use App\Models\EventFaq;
use App\Models\FederatedEvent;
use App\Models\FederatedInstance;
use App\Models\MarketingCopyHost;
use App\Models\Newsletter;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\SetupRequest;
use App\Models\SetupTopic;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapArea;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Setups\SetupKeys;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The pages people open most, and the ones a browser polls, ask the database the same number of
 * times whatever the size of what they list: the N+1 check, page by page.
 *
 * One schedule is grown from a small size to a larger one (events with tickets and sales, a
 * series, followers, a team, sub-schedules, requests waiting, newsletters, visits, other
 * schedules on a curator's list) and each page is measured cold at both sizes
 * (TestCase::assertQueriesDoNotGrow). A page whose count grows asks once per row somewhere; the
 * failure names the queries that grew. Each page also has a budget, the most queries it may run
 * at the larger size, so a page that gets heavier in a flat way is seen too: when one is raised
 * on purpose, say why in the commit.
 *
 * Every request here also passes through QueryGuard, which fails on an Eloquent relation lazy
 * loaded per row even where the count does not grow (a list capped below the sizes used here).
 *
 * A page added to the app that lists anything belongs here. A case whose count may grow on
 * purpose goes in GROWS with the reason.
 */
class PageQueryScalingTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /**
     * The most queries each page may run at the larger size. Measured 2026-10-22 and given a
     * little room; lower one when a page gets lighter.
     */
    private const BUDGETS = [
        // page => budget, // measured
        'guest schedule page' => 26, // 23
        'guest schedule list layout' => 26, // 23
        'guest embed' => 21, // 18
        'guest event page' => 44, // 40
        'guest calendar events api' => 20, // 17
        'guest past events api' => 7, // 4
        'guest curator page' => 25, // 21; one more since 2026-12-10: the robots meta asks whether a schedule with no description has an accepted event
        'guest rss feed' => 10, // 7
        'guest ical feed' => 10, // 7
        'guest schedule sitemap' => 11, // 8
        'guest request form' => 14, // 11
        'guest booking page' => 14, // 11
        'dashboard' => 88, // 80
        'following' => 20, // 17
        'schedule tab' => 47, // 42
        'requests tab' => 29, // 28
        'events graphic' => 19, // 16
        'events graphic list' => 15, // 12: the coming events again, for how many have no flyer
        'events graphic logos' => 17, // 14
        'followers tab' => 38, // 36
        'team tab' => 30, // 29
        // Every schedule tab asks once whether it has a Participants tab to show (ParticipantDirectory::hasAny()).
        'promoters tab' => 39, // 36
        'participants tab' => 37, // 34
        'participant booking' => 27, // 24
        'plan tab' => 31, // 30
        'availability tab' => 31, // 29
        'appointments tab' => 36, // 34
        'schedule settings' => 39, // 34 (+1: the Add performers to events switch, new_event_settings)
        'event form' => 74, // 66 (the Participants tab's bookings for the picker and the Lineup row's links; +1 for whether the owning schedule adds performers; +2 for which of its schedules have a say over it, LinkRights)
        'sales' => 35, // 31
        'attendee import' => 35,
        'analytics' => 54, // 49
        'realtime data' => 12, // 9
        'realtime summary' => 9, // 6
        'realtime activity' => 21, // 18
        'newsletters' => 18, // 15
        'boost' => 23, // 20
        'account settings' => 20, // 17
        'check-in stats' => 14, // 11
        'admin dashboard' => 9, // 6
        'admin dashboard recent' => 18, // 15
        'admin dashboard growth' => 15, // 12
        'admin schedules' => 20, // 17
        'admin revenue' => 37, // 33
        'admin queue' => 39, // 35
        'admin realtime data' => 23, // 20
        'admin realtime trends' => 12, // 9
        'admin realtime so far' => 11, // 8
        'admin blocked' => 18, // 15
        'admin copies' => 14,
        'admin setups' => 18,
        'browse' => 18, // 15
        'browse other sites' => 21, // 18
        'api events' => 16, // 13
        'api schedules' => 12, // 9
        'api categories' => 6, // 3
        'guest vendor map' => 24, // 21
        'guest vendor map band' => 31, // 28
        'guest vendor map event' => 40, // 37
    ];

    /** Pages whose count may grow with the data, and by how much, with the reason. */
    private const GROWS = [
        // The card of coming events asks each event it shows for the seats passes hold
        // (EventStock::passReservedSeats()), so it grows until it shows HomeDashboard::COMING events
        // and no further. Measured: one query between 2 and 5 of everything.
        'dashboard' => ['slack' => 1],
    ];

    private User $owner;

    private User $admin;

    private Role $venue;

    private Role $talent;

    private Role $curator;

    /** @var Role[] the acts grow() books on the venue's nights */
    private array $acts = [];

    private string $apiKey;

    private int $size = 0;

    /** @var list<Event> */
    private array $events = [];

    /** A market of its own (another owner, so no list of "your schedules" grows by it). */
    private Role $market;

    private Event $marketDay;

    private VendorMap $vendorMap;

    private VendorMapArea $hangar;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['app.hosted' => true, 'app.is_nexus' => true]);
        $this->travelTo('2026-06-15 12:00:00');

        $this->owner = $this->createOwner();
        $this->admin = $this->createOwner(true);
        $this->venue = $this->createRole($this->owner, 'venue', ['name' => 'Harbor Hall', 'accept_requests' => true]);
        // Served on its own domain with the subdomain as the main address, so every list that
        // names one of its events asks which address is main (CustomDomainSetting): once a page.
        $this->talent = $this->createRole($this->owner, 'talent', [
            'name' => 'The Harbor Band',
            'custom_domain' => 'https://harbor-band.test',
            'custom_domain_host' => 'harbor-band.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'active',
        ]);
        CustomDomainSetting::store($this->talent, CustomDomainSetting::SUBDOMAIN);
        $this->curator = $this->createCurator($this->owner, ['name' => 'Harbor Guide']);

        $raw = 'testapikey_'.Str::random(24);
        $this->owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $this->owner->api_key_hash = Hash::make($raw);
        $this->owner->save();
        $this->apiKey = $raw;

        // A weekly market on today's weekday, with its vendor map.
        $this->market = $this->createRole($this->createOwner(), 'venue', ['name' => 'Riverside Market', 'timezone' => 'UTC']);
        $this->marketDay = $this->createRecurringEvent($this->market, [
            'name' => 'Monday market',
            'starts_at' => now()->subWeeks(2)->setTime(18, 0)->format('Y-m-d H:i:s'),
            'days_of_week' => '0100000',
            'creator_role_id' => $this->market->id,
        ]);
        $this->vendorMap = VendorMap::create(['role_id' => $this->market->id, 'enabled' => true, 'kind' => 'market', 'event_id' => $this->marketDay->id]);
        $this->hangar = VendorMapArea::create(['vendor_map_id' => $this->vendorMap->id, 'name' => 'Hangar', 'color' => '#16a34a']);
    }

    /** Bring every list the pages read up to $n rows. */
    private function grow(int $n): void
    {
        for ($i = $this->size + 1; $i <= $n; $i++) {
            $when = now()->addDays(3 + $i)->setTime(19, 0);

            $event = $this->createEvent($this->venue, [
                'name' => 'Night '.$i,
                'starts_at' => $when->format('Y-m-d H:i:s'),
                'creator_role_id' => $this->venue->id,
                'tickets_enabled' => true,
                'ticket_currency_code' => 'USD',
            ]);
            $event->roles()->attach($this->talent->id, ['is_accepted' => true]);
            $event->roles()->attach($this->curator->id, ['is_accepted' => true]);
            $ticket = $this->createTicket($event, ['price' => 10 + $i, 'quantity' => 100]);
            // A promoter link per round, credited with the round's sale (the Promoters tab).
            $promoter = PromoterLink::create(['role_id' => $this->venue->id, 'name' => 'Promoter '.$i, 'code' => 'promoter-'.$i, 'commission_percent' => 10]);
            $this->createSale($event, $this->venue, ['name' => 'Buyer '.$i, 'email' => "buyer{$i}@gmail.com", 'payment_amount' => 10 + $i, 'promoter_link_id' => $promoter->id], $ticket);
            $this->events[] = $event;
            // An answered question on the first event each round: its FAQ on the guest event page.
            EventFaq::forceCreate(['event_id' => $this->events[0]->id, 'question' => 'Question '.$i.'?', 'answer' => 'Answer '.$i, 'anchor' => 'question-'.$i, 'sort_order' => $i]);

            // An act on the venue's own night with booking details (a contact at an agency and a
            // rider link), and one booked by name only: the Participants tab and its card.
            $act = $this->createRole($this->createOwner(), 'talent', ['name' => 'Act '.$i]);
            $event->roles()->attach($act->id, ['is_accepted' => true]);
            $booking = new ParticipantBooking(['name' => 'Act '.$i, 'notes' => 'Fee '.$i]);
            $booking->role_id = $this->venue->id;
            $booking->participant_id = $act->id;
            $booking->save();
            $agent = new ParticipantBookingContact(['label' => 'Agent', 'name' => 'Agent '.$i, 'organisation' => 'Agency '.$i, 'email_address' => "agent{$i}@gmail.com"]);
            $agent->participant_booking_id = $booking->id;
            $agent->save();
            $rider = new ParticipantBookingItem(['kind' => 'link', 'label' => 'Tech rider', 'url' => 'https://files.example.net/rider-'.$i, 'viewers_can_see' => true]);
            $rider->participant_booking_id = $booking->id;
            $rider->save();
            $byName = new ParticipantBooking(['name' => 'Asked '.$i]);
            $byName->role_id = $this->venue->id;
            $byName->save();
            $this->acts[] = $act;

            // A likely copy and a watched site per round (/admin/copies).
            foreach (['copy' => 'copy', 'clear' => 'watched'] as $status => $name) {
                MarketingCopyHost::create(['host' => "{$name}{$i}.example.net", 'source' => 'referrer', 'visits' => $i,
                    'first_seen_at' => now(), 'last_seen_at' => now(), 'status' => $status, 'markers' => ['layout', 'phrases'], 'copy_found_at' => now()]);
            }

            // A request that waits, one that was made, and a topic of its own per round (/admin/setups).
            foreach ([SetupRequest::HELD, SetupRequest::LIVE] as $status) {
                $asked = SetupRequest::create(['email' => "asked{$i}{$status}@example.com", 'words' => 'A club', 'language_code' => 'en',
                    'door' => 'words', 'status' => $status, 'role_id' => $this->venue->id]);
                SetupTopic::create(['setup_request_id' => $asked->id, 'topic' => SetupKeys::TOPICS[$i % count(SetupKeys::TOPICS)]]);
            }

            $this->createRecurringEvent($this->venue, ['name' => 'Weekly '.$i, 'creator_role_id' => $this->venue->id, 'days_of_week' => '0000100']);

            // A schedule of the owner's own: the sidebar, the dashboard and every page that lists
            // "your schedules" read each one's plan.
            $this->createRole($this->owner, 'talent', ['name' => 'Side project '.$i]);

            $this->followRole($this->createOwner(), $this->venue);
            $this->followRole($this->createOwner(), $this->venue, 'admin');
            $this->createGroup($this->venue, ['name' => 'Room '.$i]);

            // Another organizer's schedule: one event on the curator's list, one asking the venue.
            $other = $this->createRole($this->createOwner(), 'talent', ['name' => 'Visiting Act '.$i]);
            // With a flyer, so it is one of /browse's posters too.
            $listed = $this->createEvent($other, ['name' => 'Guest set '.$i, 'creator_role_id' => $other->id, 'starts_at' => $when->copy()->addHour()->format('Y-m-d H:i:s'), 'flyer_image_url' => 'flyer_'.$i.'.jpg']);
            $listed->roles()->attach($this->curator->id, ['is_accepted' => true]);
            $request = $this->createEvent($other, ['name' => 'Asks to play '.$i, 'creator_role_id' => $other->id, 'starts_at' => $when->copy()->addDay()->format('Y-m-d H:i:s')]);
            $request->roles()->attach($this->venue->id, ['is_accepted' => null]);
            $this->followRole($this->owner, $other);

            Newsletter::create([
                'role_id' => $this->venue->id,
                'user_id' => $this->owner->id,
                'type' => 'schedule',
                'subject' => 'News '.$i,
                'status' => 'draft',
                'template' => 'modern',
            ]);

            $this->createAppointmentType($this->venue, ['name' => 'Studio session '.$i]);

            // Three stalls a round on the vendor map: a vendor with a page, one with a page who
            // is not coming today, and a name only (/map, the band, the market's event page).
            $today = now()->format('Y-m-d');
            foreach (['page', 'away', 'name'] as $j => $what) {
                $spot = VendorMapSpot::create(['vendor_map_id' => $this->vendorMap->id, 'label' => (string) ($i * 10 + $j), 'area_id' => $this->hangar->id,
                    'x' => 60 * $i, 'y' => 60 * $j, 'w' => 50, 'h' => 40]);
                $page = $what === 'name' ? null : $this->createRole($this->createOwner(), 'talent', ['name' => 'Stall keeper '.$i.$what]);
                VendorMapOccupant::create(['vendor_map_id' => $this->vendorMap->id, 'spot_id' => $spot->id, 'event_date' => '*', 'kind' => 'present',
                    'status' => 'approved', 'vendor_role_id' => $page?->id, 'placeholder_name' => $page ? null : 'Stand '.$i, 'categories' => ['produce']]);
                if ($what === 'away') {
                    VendorMapOccupant::create(['vendor_map_id' => $this->vendorMap->id, 'spot_id' => $spot->id, 'event_date' => $today, 'kind' => 'absent',
                        'status' => 'approved', 'vendor_role_id' => $page->id]);
                }
            }

            // An event another site shares here, on a schedule of its own (/browse).
            $site = FederatedInstance::firstOrCreate(['instance_id' => 'scaling-site'], [
                'site_url' => 'https://other-site.test',
                'name' => 'Other site',
                'secret' => str_repeat('a', 40),
                'status' => FederatedInstance::STATUS_APPROVED,
            ]);
            $listing = FederatedEvent::create([
                'federated_instance_id' => $site->id,
                'external_id' => 'scaling-'.$i,
                'url' => 'https://other-site.test/e/'.$i,
                'name' => 'Shared night '.$i,
                'schedule_name' => 'Shared schedule '.$i,
                'schedule_url' => 'https://other-site.test/s'.$i,
                'timezone' => 'UTC',
                'starts_at' => $when->copy()->addHours(2),
                'next_occurrence_at' => $when->copy()->addHours(2),
            ]);
            $listing->image_path = 'federated_'.$i.'.jpg';
            $listing->save();

            DB::table('realtime_hits')->insert([
                'hit_key' => str_pad(dechex($i), 32, '0', STR_PAD_LEFT),
                'visitor_key' => str_pad(dechex($i), 16, 'a', STR_PAD_LEFT),
                'consented' => true,
                'owner_visible' => true,
                'surface' => 'gp',
                'path' => '/'.$this->venue->subdomain,
                'role_id' => $this->venue->id,
                'device' => 'desktop',
                'browser' => 'Chrome',
                'os' => 'macOS',
                'country' => 'US',
                'hb' => 60,
                'started_at' => RealtimeTracker::ts(now()),
                'last_seen_at' => RealtimeTracker::ts(now()),
                'engaged_at' => RealtimeTracker::ts(now()),
            ]);
        }

        $this->size = max($this->size, $n);
    }

    public static function pages(): array
    {
        $pages = [
            // The guest portal
            'guest schedule page', 'guest schedule list layout', 'guest embed', 'guest event page',
            'guest calendar events api', 'guest past events api', 'guest curator page',
            'guest rss feed', 'guest ical feed', 'guest schedule sitemap', 'guest request form', 'guest booking page',
            'guest vendor map', 'guest vendor map band', 'guest vendor map event',
            // The admin portal
            'dashboard', 'following', 'schedule tab', 'events graphic', 'events graphic list', 'events graphic logos', 'requests tab', 'followers tab', 'team tab', 'promoters tab', 'plan tab',
            'availability tab', 'appointments tab', 'participants tab', 'participant booking', 'schedule settings', 'event form', 'sales', 'attendee import', 'analytics',
            'realtime data', 'realtime summary', 'realtime activity', 'newsletters', 'boost', 'account settings',
            'check-in stats',
            // The platform admin
            'admin dashboard', 'admin dashboard recent', 'admin dashboard growth', 'admin schedules', 'admin revenue', 'admin queue', 'admin realtime data',
            'admin realtime trends', 'admin realtime so far', 'admin blocked', 'admin copies', 'admin setups',
            // The API
            'api events', 'api schedules', 'api categories',
            // The marketing site's pages that list
            'browse', 'browse other sites',
        ];

        return array_combine($pages, array_map(fn ($page) => [$page], $pages));
    }

    /**
     * Mutation: drop 'creatorRole' from the eager loads of the guest list, or from the dashboard's
     * `userRoles` with(['subscriptions', 'user']) in AppServiceProvider.
     */
    #[DataProvider('pages')]
    public function test_a_page_asks_no_more_as_its_lists_grow(string $page): void
    {
        $grows = self::GROWS[$page] ?? null;

        [$small, $large] = $this->assertQueriesDoNotGrow(
            fn (int $n) => $this->grow($n),
            fn () => $this->visit($page),
            [2, 5],
            $grows['slack'] ?? 0,
            self::BUDGETS[$page] ?? null,
            $page,
        );

        // QUERY_BUDGET_PRINT=1 prints what each page ran, for setting or lowering a budget.
        if (getenv('QUERY_BUDGET_PRINT')) {
            fwrite(STDERR, sprintf("QUERY_BUDGET %s %d %d\n", $page, $small, $large));
        }

        $this->assertArrayHasKey($page, self::BUDGETS, "{$page} has no budget: it ran {$large} queries at the larger size. Add it to BUDGETS.");
    }

    private function visit(string $page): TestResponse
    {
        $owner = $this->owner->fresh();
        $admin = $this->admin->fresh();
        $sub = $this->venue->subdomain;
        $event = $this->events[0];
        $year = (int) now()->addDays(4)->format('Y');
        $month = (int) now()->addDays(4)->format('n');

        $asAdmin = fn () => $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin);
        $api = fn () => $this->withHeaders(['X-API-Key' => $this->apiKey]);

        $response = match ($page) {
            'guest schedule page' => $this->get('/'.$sub),
            'guest schedule list layout' => $this->get('/'.$sub.'?layout=list'),
            'guest embed' => $this->get('/'.$sub.'?embed=true'),
            'guest event page' => $this->get($this->guestEventUrl($this->venue, $event)),
            'guest calendar events api' => $this->getJson('/'.$sub.'/api/calendar-events?year='.$year.'&month='.$month),
            'guest past events api' => $this->getJson('/'.$sub.'/api/past-events'),
            'guest curator page' => $this->get('/'.$this->curator->subdomain),
            'guest rss feed' => $this->get('/'.$sub.'/feed/rss'),
            'guest ical feed' => $this->get('/'.$sub.'/feed/ical'),
            'guest schedule sitemap' => $this->get('/'.$sub.'/sitemap.xml'),
            'guest request form' => $this->followingRedirects()->get('/'.$sub.'/request'),
            'guest booking page' => $this->get('/'.$sub.'/book'),
            'guest vendor map' => $this->get('/'.$this->market->subdomain.'/map'),
            'guest vendor map band' => $this->get('/'.$this->market->subdomain),
            'guest vendor map event' => $this->get($this->guestEventUrl($this->market, $this->marketDay)),

            'browse' => $this->get('/browse'),
            'browse other sites' => $this->get('/browse?show=network'),

            'dashboard' => $this->actingAs($owner)->get(route('home')),
            'following' => $this->actingAs($owner)->get(route('following')),
            'schedule tab', 'requests tab', 'followers tab', 'team tab', 'promoters tab', 'plan tab', 'availability tab', 'appointments tab', 'participants tab' => $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $sub, 'tab' => explode(' ', $page)[0]])),
            // One act's booking details: its contacts, files and links, and the organisations of
            // every other booking on the schedule (the agency suggestions), which grow each round.
            'participant booking' => $this->actingAs($owner)->get(route('participant_booking.show', ['subdomain' => $sub, 'by' => 'p', 'ref' => UrlUtils::encodeId($this->acts[0]->id)])),
            'events graphic' => $this->actingAs($owner)->get(route('event.generate_graphic', ['subdomain' => $sub])),
            'events graphic list' => $this->actingAs($owner)->getJson(route('event.graphic_events', ['subdomain' => $sub])),
            'events graphic logos' => $this->actingAs($owner)->getJson(route('event.graphic_header_logos', ['subdomain' => $sub])),
            'schedule settings' => $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $sub])),
            'event form' => $this->actingAs($owner)->get(route('event.edit', ['subdomain' => $sub, 'hash' => UrlUtils::encodeId($event->id)])),
            'sales' => $this->actingAs($owner)->get(route('sales')),
            'attendee import' => $this->actingAs($owner)->get(route('sales.import')),
            'analytics' => $this->actingAs($owner)->get(route('analytics')),
            'realtime data' => $this->actingAs($owner)->getJson(route('analytics.realtime.data')),
            'realtime summary' => $this->actingAs($owner)->getJson(route('analytics.realtime.summary')),
            'realtime activity' => $this->actingAs($owner)->getJson(route('analytics.realtime.activity')),
            'newsletters' => $this->actingAs($owner)->get(route('newsletter.index')),
            'boost' => $this->actingAs($owner)->get(route('boost.index')),
            'account settings' => $this->actingAs($owner)->get(route('profile.edit')),
            'check-in stats' => $this->actingAs($owner)->getJson(route('checkin.stats', ['event_id' => UrlUtils::encodeId($event->id)])),

            'admin dashboard' => $asAdmin()->get(route('admin.dashboard')),
            // The cards the dashboard fetches as they near the screen (newest schedules and events;
            // sign-ups, sources and upcoming events), which are the parts of it that list things.
            'admin dashboard recent' => $asAdmin()->get(route('admin.dashboard.panel', ['panel' => 'recent'])),
            'admin dashboard growth' => $asAdmin()->get(route('admin.dashboard.panel', ['panel' => 'growth'])),
            'admin schedules' => $asAdmin()->get(route('admin.schedules')),
            'admin revenue' => $asAdmin()->get(route('admin.revenue')),
            'admin queue' => $asAdmin()->get(route('admin.queue')),
            'admin realtime data' => $asAdmin()->getJson(route('admin.realtime.data')),
            'admin realtime trends' => $asAdmin()->getJson(route('admin.realtime.trends')),
            'admin realtime so far' => $asAdmin()->getJson(route('admin.realtime.so_far')),
            'admin blocked' => $asAdmin()->get(route('admin.blocked')),
            'admin copies' => $asAdmin()->get(route('admin.copies')),
            'admin setups' => $asAdmin()->get(route('admin.setups')),

            'api events' => $api()->getJson('/api/events'),
            'api schedules' => $api()->getJson('/api/schedules'),
            'api categories' => $api()->getJson('/api/categories'),
        };

        // The vendor map's pages are measured with the map ON them, not a page that left it out.
        $marker = ['guest vendor map' => 'vm-row is-absent', 'guest vendor map band' => 'gk-vm-band', 'guest vendor map event' => 'gk-vm-grid'][$page] ?? null;
        if ($marker) {
            $response->assertSee($marker, false);
        }

        return $response->assertOk();
    }
}
