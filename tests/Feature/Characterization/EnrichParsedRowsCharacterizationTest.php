<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Ai\EventParser;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what EventParser::enrichParsedEvents() does with rows it is handed, ahead of the method
 * being cut into named steps: which category and which list answer a name is matched to (exact,
 * then either way round, then a close spelling), the performer's other fields, a link shim
 * unwrapped for a feed, a flyer that does not cover a row's own picture, each way a venue and a
 * performer are matched or left alone, and the already-on-the-schedule hints. No model is asked:
 * the rows are built here, as the model or a feed would have written them.
 */
class EnrichParsedRowsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-10 16:00:00', 'UTC'));
        Http::preventStrayRequests();

        $this->owner = $this->createOwner();
        $this->actingAs($this->owner);
    }

    private function row(string $time, array $overrides = []): array
    {
        return array_merge(['event_name' => 'Jazz Night', 'event_date_time' => '2026-10-20 '.$time, 'event_address' => ''], $overrides);
    }

    private function placeholderVenue(array $attrs): Role
    {
        $venue = new Role;
        $venue->type = 'venue';
        $venue->subdomain = 'venue'.strtolower(Str::random(10));
        foreach ($attrs as $key => $value) {
            $venue->{$key} = $value;
        }
        $venue->save();

        return $venue->fresh();
    }

    public function test_categories_and_list_answers_are_matched_exactly_then_either_way_then_closely(): void
    {
        $role = $this->createRole($this->owner, 'curator', ['event_custom_fields' => [
            'room' => ['name' => 'Room', 'type' => 'dropdown', 'options' => 'Large Hall, Large, Small Room, Garden Theatre'],
            'tags' => ['name' => 'Tags', 'type' => 'multiselect', 'options' => 'Large Hall, Large, Small Room, Garden Theatre'],
        ]]);
        $schema = (new \ReflectionMethod(EventParser::class, 'parseSchema'))->invoke(null, $role);
        $schema['categories'] = [1 => 'Music & Arts', 2 => 'Music', 3 => 'Comedy Club', 4 => 'Theatre', 5 => 'Garden Theatre'];

        $answers = ['large', 'The Small Room West Wing', 'Gard Thtr', 'Gardn'];
        $rows = [];
        foreach (['music', 'Comedy', 'Theatre Night', 'Theater', 'Gardn'] as $i => $category) {
            $rows[] = $this->row('1'.$i.':00', ['category_name' => $category, 'custom_field_room' => $answers[$i] ?? '']);
        }
        $rows[] = $this->row('19:00', ['custom_field_tags' => 'large, The Small Room West Wing, Gardn, Lrg Hal']);

        $events = EventParser::enrichParsedEvents($role, $rows, ['schema' => $schema]);

        $this->assertSame([2, 3, 4, 4, null], array_column(array_slice($events, 0, 5), 'category_id'));
        $this->assertSame(
            [['room' => 'Large'], ['room' => 'Small Room'], ['room' => 'Garden Theatre'], null, null, ['tags' => 'Large, Small Room, Large Hall']],
            array_map(fn ($event) => $event['custom_field_values'] ?? null, $events)
        );
    }

    public function test_a_performer_keeps_every_field_and_a_feed_link_is_unwrapped(): void
    {
        $role = $this->createRole($this->owner, 'curator');

        [$event] = EventParser::enrichParsedEvents($role, [$this->row('20:00', [
            'performer_name' => 'להקה', 'performer_name_en' => 'The Troupe', 'performer_email' => 'troupe@gmail.com', 'performer_website' => 'https://troupe.example',
        ])]);
        $this->assertSame(['name' => 'להקה', 'name_en' => 'The Troupe', 'email' => 'troupe@gmail.com', 'website' => 'https://troupe.example'], $event['performers'][0]);

        $events = EventParser::enrichParsedEvents($role, [
            $this->row('20:00', ['registration_url' => 'https://www.google.com/url?q=https%3A%2F%2F93.184.216.34%2Fshow&sa=D', 'social_image' => 'its-own.jpg']),
            $this->row('21:00'),
        ], ['source' => 'ics', 'uploaded_image' => ['path' => 'flyer.jpg']]);
        $this->assertSame('https://93.184.216.34/show', $events[0]['registration_url']);
        $this->assertSame('its-own.jpg', $events[0]['social_image']);
        $this->assertSame('flyer.jpg', $events[1]['social_image']);
    }

    public function test_each_way_a_venue_is_matched_or_left_alone(): void
    {
        $role = $this->createRole($this->owner, 'curator', ['country_code' => 'us']);
        $this->createRole($this->owner, 'venue', ['name' => 'Old Barn', 'is_deleted' => true]);
        $byEnglish = $this->createRole($this->owner, 'venue', ['name' => 'בית העם', 'name_en' => 'House of the People']);
        $this->createRole($this->owner, 'venue', ['name' => 'Twin Hall']);
        $busier = $this->createRole($this->owner, 'venue', ['name' => 'Twin Hall']);
        $this->createEvent($role)->roles()->attach($busier->id, ['is_accepted' => true]);
        $this->placeholderVenue(['name' => 'Red Hall', 'city' => 'Austin', 'country_code' => 'ca']);
        $byAddress = $this->placeholderVenue(['name' => 'Whatever', 'city' => 'Austin', 'country_code' => 'us', 'address1' => '9 Oak St']);
        $this->placeholderVenue(['name' => 'Blue Note', 'city' => 'Austin', 'country_code' => 'us']);
        $withEmail = $this->placeholderVenue(['name' => 'Blue Note', 'city' => 'Austin', 'country_code' => 'us', 'email' => 'note@gmail.com']);
        $connected = $this->placeholderVenue(['name' => 'Barn X', 'address1' => '12 Pine Rd']);
        $this->createEvent($role)->roles()->attach($connected->id, ['is_accepted' => true]);

        $events = EventParser::enrichParsedEvents($role, [
            $this->row('10:00', ['venue_name' => 'Old Barn']),
            $this->row('11:00', ['venue_name' => 'Somewhere', 'venue_name_en' => 'House of the People']),
            $this->row('12:00', ['venue_name' => 'Twin Hall']),
            $this->row('13:00', ['venue_name' => 'Red Hall', 'event_city' => 'Austin', 'event_country_code' => 'us']),
            $this->row('14:00', ['venue_name' => 'Different', 'event_address' => '9 Oak St', 'event_city' => 'Austin', 'event_country_code' => 'us']),
            $this->row('15:00', ['venue_name' => 'Blue Note', 'event_city' => 'Austin', 'event_country_code' => 'us']),
            $this->row('16:00', ['venue_name' => 'Not It', 'event_address' => '12 Pine Rd']),
        ]);

        $this->assertSame(
            [null, UrlUtils::encodeId($byEnglish->id), UrlUtils::encodeId($busier->id), null, UrlUtils::encodeId($byAddress->id), UrlUtils::encodeId($withEmail->id), UrlUtils::encodeId($connected->id)],
            array_map(fn ($event) => $event['venue_id'] ?? null, $events)
        );
        $this->assertSame($byAddress->getGuestUrl(), $events[4]['venue_url']);
        $this->assertTrue($events[4]['venue_is_editable']);
    }

    public function test_each_way_a_performer_is_matched_or_left_alone(): void
    {
        $role = $this->createRole($this->owner, 'curator', ['country_code' => 'us']);
        $byEnglish = $this->createRole($this->createOwner(), 'talent', ['name' => 'להקה', 'name_en' => 'The Troupe', 'country_code' => 'us']);
        $this->createRole($this->createOwner(), 'talent', ['name' => 'Gone Band', 'country_code' => 'us', 'is_deleted' => true]);
        $withEmail = $this->createRole($this->createOwner(), 'talent', ['name' => 'Duo', 'country_code' => 'us']);
        $this->createRole($this->createOwner(), 'talent', ['name' => 'Duo', 'country_code' => 'us', 'email' => null]);
        $connected = $this->createRole($this->createOwner(), 'talent', ['name' => 'Far Band', 'country_code' => 'fr']);
        $this->createEvent($role)->roles()->attach($connected->id, ['is_accepted' => true]);

        $events = EventParser::enrichParsedEvents($role, [
            $this->row('10:00', ['performer_name' => 'הלהקה', 'performer_name_en' => 'The Troupe']),
            $this->row('11:00', ['performer_name' => 'Gone Band']),
            $this->row('12:00', ['performer_name' => 'Duo']),
            $this->row('13:00', ['performer_name' => 'Far Band']),
        ]);

        $this->assertSame(
            [UrlUtils::encodeId($byEnglish->id), null, UrlUtils::encodeId($withEmail->id), UrlUtils::encodeId($connected->id)],
            array_map(fn ($event) => $event['performers'][0]['talent_id'] ?? null, $events)
        );
    }

    public function test_the_hints_point_at_the_schedules_own_coming_event_and_the_address_first(): void
    {
        Http::fake(['93.184.216.34/*' => Http::response('<html></html>', 200)]);
        $role = $this->createRole($this->owner, 'curator');
        $other = $this->createRole($this->createOwner(), 'curator');
        $venue = $this->placeholderVenue(['name' => 'Corner Hall', 'address1' => '5 Elm St']);
        $band = $this->createRole($this->createOwner(), 'talent', ['name' => 'The Band']);
        $kol = $this->createRole($this->createOwner(), 'talent', ['name' => 'Kol Band']);

        $this->createEvent($role, ['creator_role_id' => $role->id, 'registration_url' => 'https://93.184.216.34/past', 'starts_at' => '2026-09-01 00:00:00']);
        $this->createEvent($other, ['creator_role_id' => $other->id, 'registration_url' => 'https://93.184.216.34/theirs', 'starts_at' => '2026-10-25 00:00:00']);
        $unlisted = $this->createEvent($role, ['creator_role_id' => $role->id, 'registration_url' => 'https://93.184.216.34/mine', 'starts_at' => '2026-10-26 00:00:00']);
        $unlisted->roles()->detach($role->id);
        // 20:00 in New York on the 20th: one event at the address, one with the band.
        $atAddress = $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => '2026-10-21 00:00:00']);
        $atAddress->roles()->attach($venue->id, ['is_accepted' => true]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => '2026-10-21 00:00:00'])->roles()->attach($band->id, ['is_accepted' => true]);
        $withKol = $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => '2026-10-22 00:00:00']);
        $withKol->roles()->attach($kol->id, ['is_accepted' => true]);

        $events = EventParser::enrichParsedEvents($role, [
            $this->row('20:00', ['event_date_time' => '2026-10-24 20:00', 'registration_url' => 'https://93.184.216.34/past']),
            $this->row('20:00', ['event_date_time' => '2026-10-23 20:00', 'registration_url' => 'https://93.184.216.34/theirs']),
            $this->row('20:00', ['event_date_time' => '2026-10-27 20:00', 'registration_url' => 'https://93.184.216.34/mine']),
            $this->row('20:00', ['event_address' => '5 Elm St', 'performer_name' => 'The Band']),
            $this->row('20:00', ['event_date_time' => '2026-10-21 20:00', 'performer_name' => 'קול', 'performer_name_en' => 'Kol Band']),
        ]);

        $this->assertArrayNotHasKey('event_id', $events[0]);
        $this->assertArrayNotHasKey('event_id', $events[1]);
        $this->assertSame(UrlUtils::encodeId($unlisted->id), $events[2]['event_id']);
        $this->assertSame($unlisted->getGuestUrl(), $events[2]['event_url']);
        $this->assertFalse($events[2]['is_curated']);
        $this->assertSame(UrlUtils::encodeId($atAddress->id), $events[3]['event_id']);
        $this->assertSame(UrlUtils::encodeId($withKol->id), $events[4]['event_id']);
    }
}
