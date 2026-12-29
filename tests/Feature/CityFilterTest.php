<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\GuestCalendarEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The City filter on a schedule's guest page (a nationwide event guide asked for one, 2026-12):
 * a select in the filter panel, above Venue, offered where the events are in two or more
 * cities, carried in the address as ?city= (which an embed reads too), and done by the server
 * where the list is too long to load whole, or a city whose events all come after the cut
 * would never be offered.
 */
class CityFilterTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $curator;

    private Role $manchester;

    private Role $leeds;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = $this->createOwner();
        $this->curator = $this->createCurator($owner);
        $this->manchester = $this->createVenueWithAddress($owner, ['name' => 'The Hall', 'city' => 'Manchester', 'country_code' => 'gb']);
        $this->leeds = $this->createVenueWithAddress($owner, ['name' => 'The Shed', 'city' => 'Leeds', 'country_code' => 'gb']);
    }

    private function listedAt(?Role $venue, array $attrs = []): Event
    {
        $event = $this->createEvent($this->curator, $attrs + ['creator_role_id' => $this->curator->id]);
        if ($venue) {
            $event->roles()->attach($venue->id, ['is_accepted' => true]);
        }

        return $event->fresh();
    }

    private function eventsUrl(string $query = ''): string
    {
        return route('role.calendar_events', ['subdomain' => $this->curator->subdomain]).'?list=1'.$query;
    }

    public function test_the_payload_names_each_events_city(): void
    {
        $this->listedAt($this->manchester, ['name' => 'Gig']);
        $this->listedAt(null, ['name' => 'Stream', 'event_url' => 'https://example.org/live']);

        $json = $this->getJson($this->eventsUrl())->assertOk()->json();
        $events = collect($json['events'])->keyBy('name');

        $this->assertSame('Manchester', $events['Gig']['venue_city']);
        $this->assertSame('manchester', $events['Gig']['venue_city_key']);
        $this->assertSame('gb', $events['Gig']['venue_country']);
        // An event with no venue city is under "All cities" only.
        $this->assertNull($events['Stream']['venue_city_key']);

        // The whole list is here: the page works its cities out from the events.
        $this->assertArrayNotHasKey('cities', $json);
    }

    public function test_one_city_spelt_two_ways_is_one_key(): void
    {
        $this->assertSame('manchester', GuestCalendarEvents::cityKey("  Manchester\u{00A0} "));
        $this->assertSame('los angeles', GuestCalendarEvents::cityKey('Los   Angeles'), 'an article stays: the key is the address');
        $this->assertSame('', GuestCalendarEvents::cityKey(null));
    }

    public function test_a_password_protected_event_does_not_give_its_city_away(): void
    {
        $this->listedAt($this->manchester, ['name' => 'Locked', 'event_password' => 'secret']);

        $event = collect($this->getJson($this->eventsUrl())->assertOk()->json('events'))->firstWhere('name', 'Locked');

        $this->assertNotNull($event);
        $this->assertNull($event['venue_city']);
        $this->assertNull($event['venue_city_key']);
    }

    /**
     * "Show more past events" builds its rows elsewhere (RoleCalendarController::eventToVueArray())
     * and must carry what the filters read, or every row it loads is hidden while a City, Free
     * only or a custom field is chosen (v1.0.156 review).
     */
    public function test_past_events_loaded_later_carry_what_the_filters_read(): void
    {
        $past = now()->subDays(3)->setTime(18, 0)->format('Y-m-d H:i:s');
        $this->listedAt($this->manchester, ['name' => 'Old gig', 'starts_at' => $past, 'rsvp_enabled' => true]);
        $this->listedAt($this->leeds, ['name' => 'Old locked', 'starts_at' => $past, 'event_password' => 'secret']);

        $url = '/'.$this->curator->subdomain.'/api/past-events?before='.urlencode(now()->toDateTimeString());
        $events = collect($this->getJson($url)->assertOk()->json('events'))->keyBy('name');

        $this->assertSame('Manchester', $events['Old gig']['venue_city']);
        $this->assertSame('manchester', $events['Old gig']['venue_city_key']);
        $this->assertSame('gb', $events['Old gig']['venue_country']);
        $this->assertTrue($events['Old gig']['is_free']);
        $this->assertSame([], $events['Old gig']['custom_field_values']);
        // A password-protected event gives none of it away, as in the month's payload.
        $this->assertNull($events['Old locked']['venue_city_key']);
        $this->assertNull($events['Old locked']['venue_city']);
    }

    public function test_the_server_narrows_the_list_to_a_city_and_names_every_city(): void
    {
        $this->listedAt($this->manchester, ['name' => 'Gig']);
        $this->listedAt($this->leeds, ['name' => 'Play']);
        // Another venue in the same city, spelt otherwise.
        $owner = $this->manchester->user;
        $other = $this->createVenueWithAddress($owner, ['name' => 'The Club', 'city' => 'manchester ', 'country_code' => 'gb']);
        $this->listedAt($other, ['name' => 'Club night']);

        $json = $this->getJson($this->eventsUrl('&city='.rawurlencode('MANCHESTER')))->assertOk()->json();

        $this->assertEqualsCanonicalizing(['Gig', 'Club night'], collect($json['events'])->pluck('name')->all());
        $this->assertSame('manchester', $json['city']);
        $cities = collect($json['cities'])->keyBy('key');
        $this->assertSame(2, $cities['manchester']['count']);
        $this->assertSame(1, $cities['leeds']['count']);
        $this->assertSame('Leeds', $cities['leeds']['label']);

        // A city nobody is in leaves an empty list, not the whole one.
        $this->assertSame([], $this->getJson($this->eventsUrl('&city=nowhere'))->assertOk()->json('events'));
        // ?city[]= is not a city.
        $this->assertCount(3, $this->getJson($this->eventsUrl('&city[]=leeds'))->assertOk()->json('events'));
    }

    /**
     * The cities a long list offers, and the events the server finds in one, are the cities the
     * cards show (v1.0.156 review): a password-protected event names no city on its card, so it
     * is not counted under one either, or the select would say where it is; and an event a venue
     * created and then moved to another venue is at the new one only (Event::venueAmong()),
     * though the first venue keeps its link to it.
     */
    public function test_the_cities_offered_are_the_cities_the_cards_show(): void
    {
        $lyon = $this->createVenueWithAddress($this->manchester->user, ['name' => 'La Salle', 'city' => 'Lyon', 'country_code' => 'fr']);
        $this->listedAt($lyon, ['name' => 'Locked', 'event_password' => 'secret']);
        $moved = $this->listedAt($this->manchester, ['name' => 'Moved', 'creator_role_id' => $this->manchester->id]);
        $moved->roles()->attach($this->leeds->id, ['is_accepted' => true]);
        $this->assertSame($this->leeds->id, $moved->fresh()->venue->id, 'the card puts it at Leeds');

        $json = $this->getJson($this->eventsUrl('&city=leeds'))->assertOk()->json();
        $this->assertSame(['leeds' => 1], collect($json['cities'])->pluck('count', 'key')->all());
        $this->assertSame(['Moved'], collect($json['events'])->pluck('name')->all());

        $this->assertSame([], $this->getJson($this->eventsUrl('&city=manchester'))->assertOk()->json('events'), 'not at its first venue any more');
        $this->assertSame([], $this->getJson($this->eventsUrl('&city=lyon'))->assertOk()->json('events'));

        // An event a venue created and still holds is at that venue.
        $this->listedAt($this->manchester, ['name' => 'Stays', 'creator_role_id' => $this->manchester->id]);
        $this->assertSame(['Stays'], collect($this->getJson($this->eventsUrl('&city=manchester'))->assertOk()->json('events'))->pluck('name')->all());
        $this->assertSame(['leeds' => 1, 'manchester' => 1], collect($this->getJson($this->eventsUrl('&city=leeds'))->json('cities'))->pluck('count', 'key')->sortKeys()->all());
    }

    public function test_a_list_cut_at_its_limit_offers_every_city_and_finds_the_late_ones(): void
    {
        $first = $this->listedAt($this->leeds, ['starts_at' => now()->addDays(2)->setTime(12, 0)->format('Y-m-d H:i:s')]);

        // 400 more in Leeds, written straight to the table: the list's cap is 400 rows.
        $row = (array) DB::table('events')->where('id', $first->id)->first();
        $links = DB::table('event_role')->where('event_id', $first->id)->get()->map(fn ($link) => (array) $link);
        unset($row['id']);
        $rows = [];
        for ($i = 1; $i <= 400; $i++) {
            $rows[] = ['starts_at' => now()->addDays(3)->setTime(12, 0)->addMinutes($i)->format('Y-m-d H:i:s'), 'slug' => 'leeds-'.$i] + $row;
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('events')->insert($chunk);
        }
        $pivots = [];
        foreach (DB::table('events')->where('id', '>', $first->id)->pluck('id') as $id) {
            foreach ($links as $link) {
                unset($link['id']);
                $pivots[] = ['event_id' => $id] + $link;
            }
        }
        foreach (array_chunk($pivots, 200) as $chunk) {
            DB::table('event_role')->insert($chunk);
        }

        // And one in Manchester, after all of them.
        $this->listedAt($this->manchester, ['name' => 'Late gig', 'starts_at' => now()->addDays(30)->setTime(12, 0)->format('Y-m-d H:i:s')]);

        $json = $this->getJson($this->eventsUrl())->assertOk()->json();
        $this->assertTrue($json['truncated']);
        $this->assertNotContains('Late gig', collect($json['events'])->pluck('name')->all(), 'past the cut');
        $this->assertSame(['leeds' => 401, 'manchester' => 1], collect($json['cities'])->pluck('count', 'key')->sortKeys()->all(), 'every city, counted over every upcoming event');
        $this->assertSame('', $json['city']);

        $city = $this->getJson($this->eventsUrl('&city=manchester'))->assertOk()->json();
        $this->assertSame(['Late gig'], collect($city['events'])->pluck('name')->all());
        $this->assertFalse($city['truncated']);
    }

    public function test_the_page_reads_the_city_from_the_address(): void
    {
        $this->listedAt($this->manchester);

        $page = $this->get('/'.$this->curator->subdomain.'?city='.rawurlencode(' MANCHESTER '))->assertOk()->getContent();
        $this->assertStringContainsString('selectedCity: "manchester",', $page);
        $this->assertStringContainsString('initialCityLabel: "MANCHESTER",', $page, 'labels a city no loaded event is in');

        // An embed reads it too (it never writes the address: syncFiltersToUrl() returns there).
        $embed = $this->get('/'.$this->curator->subdomain.'?embed=true&city=leeds')->assertOk()->getContent();
        $this->assertStringContainsString('selectedCity: "leeds",', $embed);

        $this->assertStringContainsString('selectedCity: "",', $this->get('/'.$this->curator->subdomain.'?city[]=x')->assertOk()->getContent());
    }

    public function test_both_panels_offer_the_city_above_the_venue_from_two_cities(): void
    {
        $this->listedAt($this->manchester);
        $page = $this->get('/'.$this->curator->subdomain)->assertOk()->getContent();

        foreach (['m', 'd'] as $panel) {
            $city = strpos($page, 'id="filter-city-'.$panel.'"');
            $venue = strpos($page, 'id="filter-venue-'.$panel.'"');
            $this->assertNotFalse($city, 'the '.$panel.' panel has the City select');
            $this->assertLessThan($venue, $city, 'directly above Venue');
        }
        $this->assertSame(2, substr_count($page, '<div v-if="cityFilterShown" class="px-6 py-4'));
        // A city is a venue's own text: drawn from data, never compiled.
        $this->assertStringContainsString('<option v-for="city in uniqueCities" :key="city.key" :value="city.key" v-text="cityOptionText(city)"></option>', $page);
        $this->assertStringContainsString('"city":"City","all_cities":"All cities"', $page);

        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        // Two or more cities, or one chosen (a shared link that can be seen and cleared).
        $this->assertStringContainsString('return this.uniqueCities.length > 1 || !!this.selectedCity;', $script);
        $this->assertStringContainsString('if (!except.city && this.selectedCity && event.venue_city_key !== this.selectedCity) {', $script);
        // In the address, written with replaceState as the other filters are, and read on Back.
        $this->assertStringContainsString("url.searchParams.set('city', this.selectedCity);", $script);
        $this->assertStringContainsString("this.selectedCity = this.normKey((params.get('city') || '').slice(0, 255));", $script);
        // Asked of the server only once a payload said the list is too long to load whole.
        $this->assertStringContainsString("return this.serverCities && this.selectedCity ? '&city=' + encodeURIComponent(this.selectedCity) : '';", $script);
        // A city view is in the address, so Back may put it back as it was left.
        $this->assertStringNotContainsString('this.selectedCity || this.showFreeOnly', $script);
    }

    /**
     * A payload is cached under the city it was asked for (v1.0.156 review): the key was built
     * before the cached copy was drawn, and the address after, once that copy had said the list
     * is too long to load whole, so a city's list was stored under the key of the whole list
     * and drawn as "All cities" on the next visit.
     */
    public function test_a_payload_is_cached_under_the_city_it_was_asked_for(): void
    {
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));

        $this->assertSame(2, substr_count($script, 'const filterParams = this.fetchFilterParams();'), 'read once, in both loaders');
        $this->assertSame(2, substr_count($script, "url += '&lang=' + encodeURIComponent(this.languageCode) + filterParams;"));
        $this->assertStringContainsString('_${cacheKeySuffix}${filterParams}`;', $script);
        $this->assertStringContainsString('_list${this.listAnchor}${filterParams}`;', $script);
        $this->assertSame(2, substr_count($script, 'this.fetchFilterParams()'), 'and nowhere else');
    }

    public function test_the_picture_of_a_schedule_carries_the_same_city_fields(): void
    {
        // The picture is of the month that is on: in its last days the gig would fall into the next.
        $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(12, 0));
        $this->listedAt($this->manchester, ['name' => 'Gig']);

        $page = $this->get('/'.$this->curator->subdomain.'?graphic=1')->assertOk()->getContent();

        $this->assertStringContainsString('"venue_city":"Manchester","venue_city_key":"manchester","venue_country":"gb"', $page);
    }

    public function test_a_city_link_does_not_lead_with_the_schedules_next_event_elsewhere(): void
    {
        $this->listedAt($this->leeds, ['name' => 'Leeds lead']);

        $this->assertStringContainsString('id="gp-next-event"', $this->get('/'.$this->curator->subdomain.'?layout=calendar')->assertOk()->getContent());
        $this->assertStringNotContainsString('id="gp-next-event"', $this->get('/'.$this->curator->subdomain.'?layout=calendar&city=manchester')->assertOk()->getContent());
    }
}
