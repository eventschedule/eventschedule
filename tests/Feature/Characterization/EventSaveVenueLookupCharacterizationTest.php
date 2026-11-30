<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Repos\EventRepo;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The venue section of EventRepo::saveEvent() beyond EventSaveVenueCharacterizationTest
 * (REFACTOR_PLAN.md S2.7): which existing venue the normalized lookup lands on when several share
 * a name, a venue that went away while the form was open, what a new venue is made with, the
 * owner found by a verified phone, and the edits an unclaimed venue picked by id takes.
 */
class EventSaveVenueLookupCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private function venue(array $attrs): Role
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

    private function eventsAt(Role $venue, int $count, Role $by): void
    {
        for ($i = 0; $i < $count; $i++) {
            $event = $this->createEvent($by);
            $event->roles()->attach($venue->id, ['is_accepted' => true]);
        }
    }

    private function venueOf(Event $event): ?int
    {
        return $event->roles()->where('roles.type', 'venue')->value('roles.id');
    }

    public function test_the_lookup_needs_the_same_city_and_the_same_country(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['country_code' => 'us']);
        $otherCity = $this->venue(['name' => 'Blue Hall', 'city' => 'Shelbyville', 'country_code' => 'us']);
        $otherCountry = $this->venue(['name' => 'Blue Hall', 'city' => 'Springfield', 'country_code' => 'ca']);

        $this->postCreateEvent($owner, $role, [
            'venue_name' => 'Blue Hall',
            'venue_city' => 'Springfield',
            'venue_country_code' => 'US',
        ])->assertRedirect();

        $landed = $this->venueOf($this->latestEvent());
        $this->assertNotContains($landed, [$otherCity->id, $otherCountry->id]);
        $this->assertSame(3, Role::where('type', 'venue')->where('name', 'Blue Hall')->count());
    }

    public function test_without_a_posted_country_the_schedule_country_is_the_one_looked_for(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['country_code' => 'gb']);
        $american = $this->venue(['name' => 'Red Hall', 'city' => 'Springfield', 'country_code' => 'us']);

        $this->postCreateEvent($owner, $role, [
            'venue_name' => 'Red Hall',
            'venue_city' => 'Springfield',
        ])->assertRedirect();

        $landed = $this->venueOf($this->latestEvent());
        $this->assertNotSame($american->id, $landed);
        $this->assertSame('gb', Role::find($landed)->country_code);
    }

    public function test_among_matches_a_venue_with_an_address_wins_then_the_busiest_then_the_oldest(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['country_code' => 'us']);

        $busy = $this->venue(['name' => 'Green Hall', 'city' => 'Springfield', 'country_code' => 'us']);
        $this->eventsAt($busy, 3, $role);
        $withEmail = $this->venue(['name' => 'Green Hall', 'city' => 'Springfield', 'country_code' => 'us', 'email' => 'green@gmail.com']);

        $this->postCreateEvent($owner, $role, [
            'venue_name' => 'Green Hall',
            'venue_city' => 'Springfield',
        ])->assertRedirect();
        $this->assertSame($withEmail->id, $this->venueOf($this->latestEvent()));

        $quiet = $this->venue(['name' => 'Gold Hall', 'city' => 'Springfield', 'country_code' => 'us']);
        $busier = $this->venue(['name' => 'Gold Hall', 'city' => 'Springfield', 'country_code' => 'us']);
        $this->eventsAt($busier, 2, $role);

        $this->postCreateEvent($owner, $role, [
            'name' => 'Second',
            'venue_name' => 'Gold Hall',
            'venue_city' => 'Springfield',
        ])->assertRedirect();
        $this->assertSame($busier->id, $this->venueOf($this->latestEvent()));
        $this->assertNotSame($quiet->id, $busier->id);
    }

    public function test_a_matched_venue_already_followed_is_not_followed_twice(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $venue = $this->venue(['name' => 'Known Hall', 'city' => 'Springfield']);
        $this->followRole($owner, $venue);

        $this->postCreateEvent($owner, $role, [
            'venue_name' => 'Known Hall',
            'venue_city' => 'Springfield',
        ])->assertRedirect();

        $this->assertSame($venue->id, $this->venueOf($this->latestEvent()));
        $this->assertSame(1, $owner->roles()->where('roles.id', $venue->id)->count());
    }

    public function test_a_venue_deleted_while_the_form_was_open_is_neither_kept_nor_made_again(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $gone = $this->venue(['name' => 'Gone Hall', 'city' => 'Springfield', 'is_deleted' => true]);
        $venuesBefore = Role::where('type', 'venue')->count();

        $request = new Request($this->eventPayload([
            'venue_id' => UrlUtils::encodeId($gone->id),
            'venue_name' => 'Gone Hall',
            'venue_city' => 'Springfield',
        ]));
        $request->setUserResolver(fn () => $owner);
        $this->actingAs($owner);

        $event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($role, $request, null, true, 'America/New_York'))->event;

        $this->assertNull($this->venueOf($event));
        $this->assertSame($venuesBefore, Role::where('type', 'venue')->count());
    }

    public function test_a_new_venue_takes_its_english_name_and_website(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->postCreateEvent($owner, $role, [
            'venue_name' => 'Salle Neuve',
            'venue_name_en' => 'New Room',
            'venue_website' => 'https://salle-neuve.fr',
            'venue_city' => 'Lyon',
        ])->assertRedirect();

        $venue = Role::where('type', 'venue')->where('name', 'Salle Neuve')->firstOrFail();
        $this->assertSame('New Room', $venue->name_en);
        $this->assertSame('https://salle-neuve.fr', $venue->website);
    }

    public function test_a_new_venue_whose_phone_a_verified_user_holds_becomes_theirs(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $holder = User::factory()->create(['phone' => '+14155550142', 'phone_verified_at' => now(), 'default_role_id' => null]);

        $this->postCreateEvent($owner, $role, [
            'venue_name' => 'Phone Hall',
            'venue_phone' => '+14155550142',
        ])->assertRedirect();

        $venue = Role::where('type', 'venue')->where('name', 'Phone Hall')->firstOrFail();
        $this->assertSame($holder->id, $venue->user_id);
        $this->assertNotNull($venue->phone_verified_at);
        $this->assertDatabaseHas('role_user', ['role_id' => $venue->id, 'user_id' => $holder->id, 'level' => 'owner']);
        $this->assertSame($venue->id, $holder->fresh()->default_role_id);
        $this->assertDatabaseHas('role_user', ['role_id' => $venue->id, 'user_id' => $owner->id, 'level' => 'follower']);
    }

    public function test_a_new_venue_matched_by_email_takes_the_phone_verification_only_for_the_same_phone(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        User::factory()->create(['email' => 'same@gmail.com', 'email_verified_at' => now(), 'phone' => '+14155550150', 'phone_verified_at' => now()]);
        User::factory()->create(['email' => 'other@gmail.com', 'email_verified_at' => now(), 'phone' => '+14155550151', 'phone_verified_at' => now()]);

        $this->postCreateEvent($owner, $role, [
            'venue_name' => 'Same Phone Hall',
            'venue_email' => 'same@gmail.com',
            'venue_phone' => '+14155550150',
        ])->assertRedirect();
        $this->postCreateEvent($owner, $role, [
            'name' => 'Second',
            'venue_name' => 'Other Phone Hall',
            'venue_email' => 'other@gmail.com',
            'venue_phone' => '+14155550199',
        ])->assertRedirect();

        $this->assertNotNull(Role::where('name', 'Same Phone Hall')->firstOrFail()->phone_verified_at);
        $this->assertNull(Role::where('name', 'Other Phone Hall')->firstOrFail()->phone_verified_at);
    }

    public function test_an_unclaimed_venue_picked_by_id_takes_the_posted_details(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $venue = $this->venue(['name' => 'Old Name', 'city' => 'Old Town', 'postal_code' => '00000', 'country_code' => 'ca']);

        $this->postCreateEvent($owner, $role, [
            'venue_id' => UrlUtils::encodeId($venue->id),
            'venue_name' => 'New Name',
            'venue_email' => 'new-name@gmail.com',
            'venue_city' => 'New Town',
            'venue_postal_code' => '12345',
            'venue_country_code' => 'US',
        ])->assertRedirect();

        $venue = $venue->fresh();
        $this->assertSame('New Name', $venue->name);
        $this->assertSame('new-name@gmail.com', $venue->email);
        $this->assertSame('New Town', $venue->city);
        $this->assertSame('12345', $venue->postal_code);
        $this->assertSame('us', $venue->country_code);
    }
}
