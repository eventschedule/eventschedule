<?php

namespace Tests\Feature\Characterization;

use App\Models\DiscoveryHiddenSchedule;
use App\Models\Event;
use App\Models\FederatedEvent;
use App\Models\FederatedInstance;
use App\Models\Role;
use App\Services\Marketing\BrowseWall;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the platform shows strangers of everybody's schedules and events: the homepage's wall,
 * /browse, /search and the rail on /for-talent. One rule (whose schedule counts, which events may
 * be shown at all) stands behind all four, and each adds its own.
 */
class DiscoveryCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['app.search_exclude_country' => '']);
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }

    /** A schedule called "Quartz {$name}". $columns are written past the save hooks. */
    private function schedule(string $name, array $columns = [], string $type = 'venue'): Role
    {
        $role = $this->createRole($this->createOwner(), $type, ['name' => 'Quartz '.$name]);

        if ($columns) {
            DB::table('roles')->where('id', $role->id)->update($columns);
        }

        return $role->fresh();
    }

    /** An event of that schedule's, with a flyer, called "Quartz {$name}". */
    private function event(Role $role, string $name, array $columns = []): Event
    {
        $event = $this->createEvent($role, [
            'name' => 'Quartz '.$name,
            'creator_role_id' => $role->id,
            'starts_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'flyer_image_url' => strtolower(preg_replace('/\W+/', '-', $name)).'.png',
        ]);

        if ($columns) {
            DB::table('events')->where('id', $event->id)->update($columns);
        }

        return $event->fresh();
    }

    private function names($response, string $key): array
    {
        return $response->assertOk()->viewData($key)
            ->map(fn ($row) => str_replace('Quartz ', '', $row->name))->sort()->values()->all();
    }

    private function surfaces(): array
    {
        Cache::flush();
        $this->settleForTheHomepage();
        $search = $this->get('/search?q=quartz');

        return [
            'home' => $this->names($this->get('/'), 'discoverEvents'),
            'browse' => $this->names($this->get('/browse'), 'events'),
            'search' => $this->names($search, 'events'),
            'schedules' => $this->names($search, 'schedules'),
        ];
    }

    public function test_only_a_listed_schedule_somebody_runs_and_has_verified_counts(): void
    {
        $standings = [
            'Verified' => [],
            'Phoned' => ['email_verified_at' => null, 'phone' => '+15550001111', 'phone_verified_at' => now()],
            'Unverified' => ['email_verified_at' => null],
            'Unphoned' => ['email_verified_at' => null, 'phone' => '+15550001112'],
            'Unlisted' => ['is_unlisted' => true],
            'Ownerless' => ['user_id' => null],
            'Deleted' => ['is_deleted' => true],
        ];
        foreach ($standings as $name => $columns) {
            $role = $this->schedule($name);
            $this->event($role, $name);
            if ($columns) {
                DB::table('roles')->where('id', $role->id)->update($columns);
            }
        }

        $shown = ['Phoned', 'Verified'];
        $this->assertSame(['home' => $shown, 'browse' => $shown, 'search' => $shown, 'schedules' => $shown], $this->surfaces());
    }

    public function test_only_a_public_accepted_event_is_shown(): void
    {
        $columns = [
            'Public' => [],
            'Private' => ['is_private' => true],
            'Draft' => ['is_draft' => true],
            'Cancelled' => ['is_cancelled' => true],
            'Locked' => ['event_password' => 'opensesame'],
            'Hidden' => ['is_hidden_from_discovery' => true],
            'Bare' => ['flyer_image_url' => null],
            'Junk' => ['name' => 'Test event', 'short_description' => 'quartz'],
        ];
        foreach ($columns as $name => $change) {
            $this->event($this->schedule($name.' hall'), $name, $change);
        }
        $asked = $this->event($this->schedule('Asked hall'), 'Asked');
        DB::table('event_role')->where('event_id', $asked->id)->update(['is_accepted' => null]);
        $declined = $this->event($this->schedule('Declined hall'), 'Declined');
        DB::table('event_role')->where('event_id', $declined->id)->update(['is_accepted' => false]);
        // On a listed schedule that has not accepted it, and accepted by one that is not listed.
        $between = $this->event($this->schedule('Between hall', ['is_unlisted' => true]), 'Between');
        $between->roles()->attach($this->schedule('Between other')->id, ['is_accepted' => null]);

        $found = $this->surfaces();
        $this->assertSame(['Public'], $found['home']);
        $this->assertSame(['Public'], $found['browse']);
        // A search result needs no picture.
        $this->assertSame(['Bare', 'Public'], $found['search']);
    }

    public function test_upcoming_is_from_the_start_of_today_with_every_series_and_whatever_still_runs(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        $at = fn (int $hours) => now()->addHours($hours)->format('Y-m-d H:i:s');

        $this->event($this->schedule('A hall'), 'This morning', ['starts_at' => $at(-6), 'duration' => 1]);
        $this->event($this->schedule('B hall'), 'Yesterday', ['starts_at' => $at(-30), 'duration' => 2]);
        $this->event($this->schedule('C hall'), 'Weekly since spring', ['starts_at' => $at(-24 * 60), 'days_of_week' => '1111111', 'recurring_frequency' => 'weekly']);
        $this->event($this->schedule('D hall'), 'Festival', ['starts_at' => $at(-40), 'duration' => 72]);
        $this->event($this->schedule('E hall'), 'Festival gone', ['starts_at' => $at(-240), 'duration' => 48]);

        $found = $this->surfaces();
        $this->assertSame(['Festival', 'This morning', 'Weekly since spring'], $found['search']);
        // To the minute, on both walls.
        $this->assertSame(['Festival', 'Weekly since spring'], $found['browse']);
        $this->assertSame(['Festival', 'Weekly since spring'], $found['home']);
    }

    /** The soonest first. /search puts what began before today last; the homepage knows when a series is next on. */
    public function test_the_soonest_are_first(): void
    {
        foreach (['Third' => 30, 'First' => 2, 'Second' => 9] as $name => $days) {
            $this->event($this->schedule($name.' hall'), $name, ['starts_at' => now()->addDays($days)->format('Y-m-d H:i:s')]);
        }
        $this->event($this->schedule('Series hall'), 'Series', ['starts_at' => now()->subDays(90)->format('Y-m-d H:i:s'), 'days_of_week' => '1111111', 'recurring_frequency' => 'weekly']);

        $order = fn ($response, $key) => $response->viewData($key)->map(fn ($e) => str_replace('Quartz ', '', $e->name))->values()->all();
        $this->settleForTheHomepage();
        $this->assertSame(['Series', 'First', 'Second', 'Third'], $order($this->get('/'), 'discoverEvents'));
        $this->assertSame(['First', 'Second', 'Third', 'Series'], $order($this->get('/search?q=quartz'), 'events'));
    }

    public function test_a_country_can_be_kept_out(): void
    {
        config(['app.search_exclude_country' => 'DE']);

        $this->event($this->schedule('Home', ['country_code' => 'us']), 'Home');
        $this->event($this->schedule('Excluded', ['country_code' => 'de']), 'Excluded');
        $this->event($this->schedule('Nowhere', ['country_code' => null]), 'Nowhere');
        $both = $this->event($this->schedule('Both', ['country_code' => 'fr']), 'Both');
        $both->roles()->attach($this->schedule('Across', ['country_code' => 'DE'])->id, ['is_accepted' => true]);

        $found = $this->surfaces();
        $this->assertSame(['Home'], $found['home']);
        $this->assertSame(['Home'], $found['browse']);
        $this->assertSame(['Home'], $found['search']);
        $this->assertSame(['Both', 'Home'], $found['schedules']);
    }

    public function test_search_reads_the_names_the_town_and_the_short_descriptions(): void
    {
        $this->schedule('Aaa', ['name' => 'The Amethyst']);
        $this->schedule('Bbb', ['name' => 'In town', 'city' => 'Amethystville']);
        $this->schedule('Ccc', ['name' => 'In words', 'short_description' => 'A room of amethyst']);
        $this->schedule('Ddd', ['name' => 'By address', 'subdomain' => 'amethystroom']);
        $this->schedule('Eee', ['name' => 'Address inside', 'subdomain' => 'theamethyst']);
        $hidden = $this->schedule('Ggg', ['name' => 'Amethyst hidden']);
        DiscoveryHiddenSchedule::create(['role_id' => $hidden->id]);

        $hall = $this->schedule('Hall');
        $this->event($hall, 'x', ['name' => 'An amethyst evening']);
        $this->event($hall, 'y', ['name' => 'Said in words', 'short_description' => 'Amethyst and gold']);
        $this->event($hall, 'z', ['name' => 'Said at length', 'description' => 'Amethyst']);

        $response = $this->get('/search?q='.urlencode('  amethyst '));
        $this->assertSame('amethyst', $response->viewData('query'));
        $this->assertTrue($response->viewData('searched'));
        $this->assertSame(['By address', 'In town', 'In words', 'The Amethyst'], $this->names($response, 'schedules'));
        $this->assertSame(['An amethyst evening', 'Said in words'], $this->names($response, 'events'));
    }

    public function test_search_waits_for_two_letters_and_reads_a_wildcard_as_a_character(): void
    {
        $this->event($this->schedule('Hall'), 'Night');
        $this->event($this->schedule('Percent'), 'x', ['name' => 'Fifty %_ off']);

        $one = $this->get('/search?q=q');
        $this->assertFalse($one->viewData('searched'));
        $this->assertSame([], $this->names($one, 'schedules'));
        $this->assertSame([], $this->names($one, 'events'));

        $this->assertSame(['Fifty %_ off'], $this->names($this->get('/search?q='.urlencode('%_')), 'events'));
        $this->assertSame([], $this->names($this->get('/search?q='.urlencode('%_')), 'schedules'));
    }

    /** A list where words belong, or nothing at all, is a search for nothing. */
    public function test_a_search_for_a_list_finds_nothing(): void
    {
        foreach (['/search?q[]=quartz', '/search?q[a][b]=quartz', '/search?q=', '/search'] as $address) {
            $page = $this->get($address)->assertOk();
            $this->assertSame(['', false], [$page->viewData('query'), $page->viewData('searched')], $address);
        }
    }

    private function listing(array $attributes, array $instance = []): FederatedEvent
    {
        $site = FederatedInstance::create(array_merge([
            'instance_id' => (string) Str::uuid(),
            'site_url' => 'https://'.Str::lower(Str::random(6)).'.test',
            'name' => 'Operator',
            'secret' => str_repeat('a', 40),
            'status' => FederatedInstance::STATUS_APPROVED,
        ], $instance));
        $start = now()->addHours(30);
        $listing = FederatedEvent::create(array_merge([
            'federated_instance_id' => $site->id,
            'external_id' => Str::random(8),
            'url' => $site->site_url.'/venue/show',
            'name' => 'Elsewhere',
            'language' => 'en',
            'country_code' => 'FR',
            'city' => 'Paris',
            'timezone' => 'Europe/Paris',
            'starts_at' => $start,
            'next_occurrence_at' => $start,
        ], $attributes));
        $listing->image_path = 'federated_flyer.jpg';
        $listing->save();

        return $listing;
    }

    /** A listing has no schedule here, so it is also found by the names it carries. */
    public function test_search_finds_other_sites_events_by_every_name_they_carry(): void
    {
        $this->listing(['name' => 'Named garnet']);
        $this->listing(['name' => 'By its words', 'short_description' => 'A garnet night']);
        $this->listing(['name' => 'By its schedule', 'schedule_name' => 'Garnet Club']);
        $this->listing(['name' => 'By its venue', 'venue_name' => 'The Garnet']);
        $this->listing(['name' => 'By its town', 'city' => 'Garnet']);
        $this->listing(['name' => 'Another']);

        $cards = fn () => collect($this->get('/search?q=garnet')->assertOk()->viewData('networkCards'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['By its schedule', 'By its town', 'By its venue', 'By its words', 'Named garnet'], $cards());

        config(['app.is_nexus' => false]);
        $this->assertSame([], $cards());
    }

    public function test_the_network_view_is_narrowed_by_country_language_and_site(): void
    {
        $this->listing(['name' => 'French', 'language' => 'fr']);
        $german = $this->listing(['name' => 'German', 'language' => 'de', 'country_code' => 'DE']);
        $this->listing(['name' => 'Swiss', 'language' => 'de', 'country_code' => 'CH']);

        $page = function (string $query) {
            $response = $this->get('/browse'.$query)->assertOk();
            $tiles = array_filter($response->viewData('wall')['tiles'], fn ($tile) => ! empty($tile['remote']));
            $names = array_column($tiles, 'name');
            sort($names);

            return [$response->viewData('networkView'), $names];
        };

        $this->assertSame([false, ['French', 'German', 'Swiss']], $page(''));
        $this->assertSame([true, ['French', 'German', 'Swiss']], $page('?show=network'));
        $this->assertSame([true, ['French', 'German', 'Swiss']], $page('?federated_limit=24'));
        $this->assertSame([true, ['German']], $page('?country=de'));
        $this->assertSame([true, ['German', 'Swiss']], $page('?language=de'));
        // `lang` is the page's own language, and the filter only beside one that can mean nothing else.
        $this->assertSame([false, ['French', 'German', 'Swiss']], $page('?lang=de'));
        $this->assertSame('', $this->get('/browse?lang=de')->viewData('federatedLanguage'));
        $this->assertSame([true, ['German', 'Swiss']], $page('?show=network&lang=de'));
        $this->assertSame([true, ['German']], $page('?instance='.UrlUtils::encodeId($german->federated_instance_id)));
        $this->assertSame([true, []], $page('?instance=unreadable'));
        // A list where a word belongs is no filter at all.
        $this->assertSame([false, ['French', 'German', 'Swiss']], $page('?country[]=de'));

        $response = $this->get('/browse?show=network&lang=de');
        $this->assertSame(['CH', 'DE', 'FR'], $response->viewData('federatedCountries'));
        $this->assertSame(['de', 'fr'], $response->viewData('federatedLanguages'));
        $this->assertSame('de', $response->viewData('federatedLanguage'));
        $this->assertSame([], $this->get('/browse')->viewData('federatedCountries'));

        $site = $this->get('/browse?instance='.UrlUtils::encodeId($german->federated_instance_id));
        $this->assertSame('German', $site->viewData('instanceListing')->name);
        $this->assertNull($response->viewData('instanceListing'));
    }

    /** 24 at a time: whatever is asked for is brought to a whole number of pages. */
    public function test_the_network_view_grows_a_page_at_a_time(): void
    {
        $this->listing([]);

        foreach (['' => 24, '&federated_limit=1' => 24, '&federated_limit=47' => 24, '&federated_limit=48' => 48, '&federated_limit=9999' => 192] as $query => $limit) {
            $this->assertSame($limit, $this->get('/browse?show=network'.$query)->assertOk()->viewData('federatedLimit'), $query);
        }
        $this->assertSame(24, BrowseWall::LIMIT);
    }

    public function test_the_hidden_lists_are_an_admins(): void
    {
        $this->event($this->schedule('Hall'), 'Pulled', ['is_hidden_from_discovery' => true]);
        DiscoveryHiddenSchedule::create(['role_id' => $this->schedule('Gone')->id]);

        $guest = $this->get('/browse');
        $this->assertFalse($guest->viewData('browseAdmin'));
        $this->assertCount(0, $guest->viewData('hiddenEvents'));
        $this->assertCount(0, $guest->viewData('hiddenSchedules'));

        $admin = $this->actingAs($this->createOwner(true));
        $page = $admin->get('/browse');
        $this->assertTrue($page->viewData('browseAdmin'));
        $this->assertSame(['Pulled'], $this->names($page, 'hiddenEvents'));
        $this->assertSame(['Quartz Gone'], $page->viewData('hiddenSchedules')->map(fn ($row) => $row->role->name)->values()->all());
        $this->assertCount(0, $admin->get('/browse?show=network')->viewData('hiddenEvents'));
    }

    /** The rail on /for-talent: shows by event schedules, each with a picture. */
    public function test_the_talent_rail_is_of_performers(): void
    {
        $act = $this->schedule('Act', [], 'talent');
        $this->event($act, 'On stage');
        $this->event($act, 'Pulled', ['is_hidden_from_discovery' => true]);
        $this->event($this->schedule('Faceless', [], 'talent'), 'No picture', ['flyer_image_url' => null]);
        $this->event($this->schedule('Faced', ['profile_image_url' => 'face.png'], 'talent'), 'A face', ['flyer_image_url' => null]);
        $this->event($this->schedule('Hall'), 'At a venue');

        $this->assertSame(['A face', 'On stage'], $this->names($this->get('/for-talent'), 'talentEvents'));
    }

    /** One press of "Hide schedule" says how many events it took, before and after. */
    public function test_hiding_a_schedule_says_how_many_events_went(): void
    {
        $hall = $this->schedule('Hall');
        $this->event($hall, 'One');
        $this->event($hall, 'Two');
        $admin = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->createOwner(true));
        $press = fn (int $hide) => $admin->post(route('marketing.discovery.schedule', UrlUtils::encodeId($hall->id)), ['hide' => $hide, 'anchor' => 'events'])
            ->assertRedirect(route('marketing.browse').'#events')->getSession()->get('message');

        $this->assertSame('2 upcoming events from Quartz Hall are now hidden from the homepage, Browse and search.', $press(1));
        $this->assertSame('2 upcoming events from Quartz Hall are now hidden from the homepage, Browse and search.', $press(1));
        $this->assertSame('Quartz Hall is back on the homepage, Browse and search, with 2 upcoming events.', $press(0));
        $this->assertSame(0, DiscoveryHiddenSchedule::count());
    }

    /** A click sent out to another site counts for a listing that could be shown, and for no other. */
    public function test_a_click_out_is_counted_for_what_is_listed(): void
    {
        $listed = $this->listing([]);
        $blocked = $this->listing([]);
        $blocked->block();

        foreach ([$listed, $blocked] as $listing) {
            $this->post(route('marketing.federation.click', UrlUtils::encodeId($listing->id)))->assertNoContent();
        }
        $this->post(route('marketing.federation.click', 'unreadable'))->assertNoContent();

        $this->assertSame([$listed->federated_instance_id => 1], DB::table('federation_clicks_daily')->pluck('clicks', 'federated_instance_id')->map(fn ($n) => (int) $n)->all());
    }

    /** Another site's listing is blocked and unblocked from the page, by a confirmed admin alone. */
    public function test_a_listing_is_blocked_by_a_confirmed_admin(): void
    {
        $listing = $this->listing([]);
        $press = fn () => $this->from('/browse')->post(route('marketing.federation.block', UrlUtils::encodeId($listing->id)));

        $this->actingAs($this->createOwner());
        $press()->assertForbidden();

        $this->actingAs($this->createOwner(true));
        $press()->assertRedirect('/browse')->assertSessionHas('error', __('messages.admin_confirm_password'));
        $this->assertFalse($listing->fresh()->isBlocked());

        $this->withSession(['admin_password_confirmed_at' => now()->timestamp]);
        $press()->assertRedirect('/browse')->assertSessionHas('message', __('messages.saved'));
        $this->assertTrue($listing->fresh()->isBlocked());
        $press()->assertRedirect('/browse');
        $this->assertFalse($listing->fresh()->isBlocked());
        $this->assertSame(['Blocked federated listing', 'Unblocked federated listing'], DB::table('audit_logs')->where('model_type', 'FederatedEvent')->orderBy('id')->pluck('metadata')->all());
    }

    /** With no Azure app on the install, a comparison page sells no Outlook sync. */
    public function test_a_comparison_page_names_outlook_only_where_it_is_offered(): void
    {
        $said = function (string $page) {
            $data = $this->get($page)->assertOk()->baseResponse->original->getData();

            return substr_count(json_encode([$data['key_advantages'] ?? null, $data['why_choose'] ?? null, $data['faq'] ?? null, $data['comparison_rows'] ?? null, $data['why_switch'] ?? null]), 'Outlook');
        };

        foreach (['/addevent-alternative', '/doodle-replacement'] as $page) {
            config(['services.microsoft.client_id' => null, 'services.microsoft.client_secret' => null]);
            $this->assertSame(0, $said($page), $page);
            config(['services.microsoft.client_id' => 'id', 'services.microsoft.client_secret' => 'secret']);
            $this->assertGreaterThan(0, $said($page), $page);
        }
    }

    /** The hub sets the app beside each competitor in six lines, the same six wherever it can. */
    public function test_the_comparison_hub_has_six_lines_for_each_competitor(): void
    {
        $page = $this->get('/compare')->assertOk();
        $headToHead = $page->viewData('headToHead');

        $this->assertSame('eventbrite', array_key_first($headToHead));
        $this->assertSame(['Platform fees', 'Paid plan price', 'Free plan', 'Ticketing', 'Calendar sync, both ways', 'Open source'], array_column($headToHead['eventbrite']['rows'], 'feature'));
        $this->assertSame('marketing.compare_google_calendar', $headToHead['google-calendar']['route']);
        foreach ($headToHead as $slug => $entry) {
            $this->assertCount(6, $entry['rows'], $slug);
        }
        $this->assertSame(['Pricing & Fees', 'Events & Ticketing', 'Integrations', 'Customization', 'Unique Features', 'Platform'], array_keys($page->viewData('sections')));
    }
}
