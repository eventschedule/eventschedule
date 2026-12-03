<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The venue a save puts its event at, as Save\ResolveVenue::handle() decides it (docs/
 * REFACTOR_PLAN.md, lane 14g), for the breaks planted in it that EventSaveVenueCharacterizationTest,
 * EventSaveVenueLookupCharacterizationTest and the import tests did not catch.
 *
 * Driven by direct SaveEvent calls, the handed request bound as the global one too.
 *
 * Planted breaks this file does not hold, because nothing reachable can tell them apart:
 * - The lookup run without a posted name: NameMatch::normalizeForMatch() of nothing is '', which
 *   the lookup's own `$normName !== ''` turns away.
 * - The lookup run for a name that normalizes to nothing ('***'): RoleObserver::saving() stores an
 *   empty normalization as NULL, so `name_normalized = ''` finds no venue.
 * - The posted country compared as sent rather than lowercased: roles.country_code is compared
 *   under the column's case-insensitive collation, so 'US' finds 'us' either way.
 * - The country written to an unclaimed venue as sent rather than lowercased: RoleObserver::saving()
 *   normalizes every schedule's country code (CountryUtils::normalizeCountryCode()) as it saves.
 * - A matched venue followed by a saver who has just claimed it: the claim leaves an owner row
 *   (claimVenueOwnership()'s syncWithoutDetaching), which the `$alreadyFollows` check then finds.
 * - The venue handed back read again (`$venue?->fresh()`): every write in handle() is saved before
 *   it returns, and what a fresh copy drops (the lookup's events_count, the new row's
 *   wasRecentlyCreated) is read by nothing after it.
 */
class ResolveVenueStepsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function save(User $actor, Role $schedule, array $fields, ?Event $event = null, bool $follow = true): Event
    {
        $this->actingAs($actor);

        $request = new Request(array_merge([
            'name' => $event?->name ?? 'Venue Night',
            'starts_at' => '2027-03-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $actor);
        $this->app->instance('request', $request);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event?->fresh(), $follow, $schedule->timezone))->event;
    }

    /** A venue nobody owns, as an import leaves one. */
    private function stubVenue(array $attrs): Role
    {
        $venue = new Role;
        $venue->subdomain = 'v'.strtolower(Str::random(12));
        $venue->type = 'venue';
        $venue->timezone = 'America/New_York';
        foreach ($attrs as $key => $value) {
            $venue->{$key} = $value;
        }
        $venue->save();

        return $venue->fresh();
    }

    private function venueOf(Event $event): ?Role
    {
        return $event->fresh()->roles()->where('roles.type', 'venue')->first();
    }

    /** Any one of the venue's details, with no name and no venue picked, makes a venue of it. */
    public function test_any_one_venue_detail_makes_a_venue(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');

        foreach ([
            'venue_address1' => ['address1', '12 Harbour Road'],
            'venue_city' => ['city', 'Lisbon'],
            'venue_email' => ['email', 'bookings-hall@gmail.com'],
            'venue_website' => ['website', 'https://harbour-hall.example.org'],
        ] as $field => [$column, $value]) {
            $venue = $this->venueOf($this->save($owner, $talent, ['name' => 'Night at '.$column, $field => $value]));

            $this->assertNotNull($venue, $field.' alone makes a venue');
            $this->assertSame($value, $venue->{$column});
        }
    }

    /** The lookup finds venues only: a performer by the same name in the same city is not the venue. */
    public function test_the_lookup_never_lands_on_a_schedule_that_is_not_a_venue(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent', ['country_code' => 'us']);
        $act = $this->createRole($this->createOwner(), 'talent', ['name' => 'Harbour Hall', 'city' => 'Portland', 'country_code' => 'us']);

        $venue = $this->venueOf($this->save($owner, $talent, ['venue_name' => 'Harbour Hall', 'venue_city' => 'Portland', 'venue_country_code' => 'us']));

        $this->assertNotNull($venue);
        $this->assertNotSame($act->id, $venue->id);
        $this->assertSame('venue', $venue->type);
    }

    /** Among matches with nothing else between them, the oldest venue is the one the event goes to. */
    public function test_among_equal_matches_the_oldest_venue_wins(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent', ['country_code' => 'us']);
        $older = $this->stubVenue(['name' => 'Twin Hall', 'city' => 'Springfield', 'country_code' => 'us']);
        $newer = $this->stubVenue(['name' => 'Twin Hall', 'city' => 'Springfield', 'country_code' => 'us']);
        $this->assertGreaterThan($older->id, $newer->id, 'fixture');

        $venue = $this->venueOf($this->save($owner, $talent, ['venue_name' => 'Twin Hall', 'venue_city' => 'Springfield']));

        $this->assertSame($older->id, $venue->id);
    }

    /** A new venue keeps the second address line and the state it was given. */
    public function test_a_new_venue_takes_its_second_address_line_and_state(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');

        $venue = $this->venueOf($this->save($owner, $talent, [
            'venue_name' => 'Upstairs Room', 'venue_address1' => '5 Mill Lane', 'venue_address2' => 'Second floor', 'venue_city' => 'Burlington', 'venue_state' => 'VT',
        ]));

        $this->assertSame('Second floor', $venue->address2);
        $this->assertSame('VT', $venue->state);
    }

    /** A phone number nobody has verified gives nobody the new venue. */
    public function test_an_unverified_phone_does_not_make_its_holder_the_owner(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        User::factory()->create(['phone' => '+14155550199', 'phone_verified_at' => null]);

        $venue = $this->venueOf($this->save($owner, $talent, ['venue_name' => 'Unverified Phone Hall', 'venue_phone' => '+14155550199']));

        $this->assertNull($venue->user_id);
        $this->assertSame(0, DB::table('role_user')->where('role_id', $venue->id)->where('level', 'owner')->count());
    }

    /** A door that does not ask for follows (followNewRoles false) leaves a matched venue unfollowed. */
    public function test_a_matched_venue_is_followed_only_when_the_door_asks(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $known = $this->stubVenue(['name' => 'Matched Hall', 'city' => 'Springfield']);

        $venue = $this->venueOf($this->save($owner, $talent, ['venue_name' => 'Matched Hall', 'venue_city' => 'Springfield'], follow: false));

        $this->assertSame($known->id, $venue->id);
        $this->assertSame(0, $owner->roles()->where('roles.id', $known->id)->count());
    }

    /** A venue somebody owns, picked by id, takes none of the details the form posts with it. */
    public function test_an_owned_venue_picked_by_id_keeps_its_details(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $owned = $this->createRole($this->createOwner(), 'venue', ['name' => 'Owned Hall', 'city' => 'Springfield', 'address1' => '1 Main St']);

        $this->save($owner, $talent, [
            'venue_id' => UrlUtils::encodeId($owned->id), 'venue_submitted' => '1',
            'venue_name' => 'Owned Hall', 'venue_city' => 'Elsewhere', 'venue_address1' => '9 Other Rd',
        ]);

        $owned = $owned->fresh();
        $this->assertSame('Springfield', $owned->city);
        $this->assertSame('1 Main St', $owned->address1);
    }

    /**
     * An unclaimed venue picked by id takes the phone, street and state the form posts, and keeps its
     * name when the name comes back empty, even from the form that may clear its other details.
     */
    public function test_an_unclaimed_venue_picked_by_id_takes_its_details_but_never_a_blank_name(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $open = $this->stubVenue(['name' => 'Open Hall', 'city' => 'Springfield']);

        $this->save($owner, $talent, [
            'venue_id' => UrlUtils::encodeId($open->id), 'venue_submitted' => '1', 'venue_details_editable' => '1',
            'venue_name' => '', 'venue_city' => 'Springfield', 'venue_phone' => '+14155550123', 'venue_address1' => '7 Quay St', 'venue_state' => 'IL',
        ]);

        $open = $open->fresh();
        $this->assertSame('Open Hall', $open->name);
        $this->assertSame('+14155550123', $open->phone);
        $this->assertSame('7 Quay St', $open->address1);
        $this->assertSame('IL', $open->state);
    }

    /** An unclaimed venue's country is changed only by a country given, and is stored lowercase. */
    public function test_an_unclaimed_venues_country_is_never_cleared_and_stored_lowercase(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $open = $this->stubVenue(['name' => 'Border Hall', 'city' => 'Springfield', 'country_code' => 'us']);
        $picked = ['venue_id' => UrlUtils::encodeId($open->id), 'venue_submitted' => '1', 'venue_details_editable' => '1', 'venue_name' => 'Border Hall'];

        $event = $this->save($owner, $talent, $picked + ['venue_country_code' => '']);
        $this->assertSame('us', $open->fresh()->country_code);

        $this->save($owner, $talent, $picked + ['venue_country_code' => 'CA'], $event);
        $this->assertSame('ca', $open->fresh()->country_code);
    }
}
