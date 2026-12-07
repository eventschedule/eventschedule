<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * GET /api/events under each of its filters, and what a create or an update may call by its name (a
 * sub-schedule, a venue, a performer), before they left ApiEventController (docs/REFACTOR_PLAN.md,
 * lane C2).
 */
class ApiEventNamesAndFiltersCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private array $key;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->owner = $this->createOwner();
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $this->owner->api_key_hash = Hash::make($raw);
        $this->owner->save();
        $this->key = ['X-API-Key' => $raw];
    }

    /** The names listed, in the order they are. */
    private function listed(array $filters): array
    {
        return array_column($this->getJson('/api/events?'.http_build_query($filters), $this->key)->assertOk()->json('data'), 'name');
    }

    private function event(Role $role, string $name, array $attrs = []): Event
    {
        return $this->createEvent($role, $attrs + ['name' => $name, 'creator_role_id' => $role->id, 'starts_at' => '2030-05-10 12:00:00']);
    }

    public function test_each_filter_of_the_list(): void
    {
        $hall = $this->createRole($this->owner, 'venue', ['name' => 'Hall']);
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Act']);

        $early = $this->event($hall, 'Early 100%', ['starts_at' => '2030-05-01 23:30:00', 'category_id' => 3, 'external_id' => 'ext-1']);
        $late = $this->event($act, 'Late', ['starts_at' => '2030-05-20 00:00:00', 'tickets_enabled' => true, 'external_id' => 'ext-1']);
        $late->roles()->attach($hall->id, ['is_accepted' => true]);
        $series = $this->event($act, 'Weekly', ['starts_at' => '2030-05-25 12:00:00', 'days_of_week' => '0100000', 'recurring_frequency' => 'weekly', 'rsvp_enabled' => true]);
        DB::table('events')->where('id', $series->id)->update(['is_cancelled' => true]);
        $group = $act->groups()->create(['name' => 'Nights', 'slug' => 'nights']);
        $series->roles()->updateExistingPivot($act->id, ['group_id' => $group->id]);

        // Not listed under anything: a booking, and somebody else's.
        $booking = $this->event($hall, 'Booking');
        $type = $this->createAppointmentType($hall);
        DB::table('events')->where('id', $booking->id)->update(['appointment_type_id' => $type->id]);
        $this->event($this->createRole($this->createOwner(), 'venue'), 'Theirs');

        $this->assertSame(['Weekly', 'Late', 'Early 100%'], $this->listed([]));
        $this->assertSame(['Late', 'Early 100%'], $this->listed(['subdomain' => $hall->subdomain]));
        $this->assertSame(['Weekly', 'Late'], $this->listed(['subdomain' => $act->subdomain]));
        $this->assertSame([], $this->listed(['subdomain' => 'nobody']));
        $this->assertSame(['Weekly', 'Late'], $this->listed(['starts_after' => '2030-05-20']));
        $this->assertSame(['Early 100%'], $this->listed(['starts_before' => '2030-05-01']));
        $this->assertSame(['Late'], $this->listed(['starts_after' => '2030-05-02', 'starts_before' => '2030-05-20']));
        $this->assertSame(['Late', 'Early 100%'], $this->listed(['venue_id' => UrlUtils::encodeId($hall->id)]));
        $this->assertSame([], $this->listed(['venue_id' => UrlUtils::encodeId($act->id)]), 'a performer is no venue');
        $this->assertSame(['Early 100%'], $this->listed(['category_id' => 3]));
        $this->assertSame(['Early 100%'], $this->listed(['name' => '0%']));
        $this->assertSame([], $this->listed(['name' => 'E%y']));
        $this->assertSame([], $this->listed(['name' => 'La_e']));
        $this->assertSame(['Weekly', 'Late', 'Early 100%'], $this->listed(['name' => 'l']));
        $this->assertSame(['Weekly'], $this->listed(['schedule_type' => 'recurring']));
        $this->assertSame(['Late', 'Early 100%'], $this->listed(['schedule_type' => 'single']));
        $this->assertSame(['Late'], $this->listed(['tickets_enabled' => 1]));
        $this->assertSame(['Weekly', 'Early 100%'], $this->listed(['tickets_enabled' => 0]));
        $this->assertSame(['Weekly'], $this->listed(['rsvp_enabled' => 'true']));
        $this->assertSame(['Late', 'Early 100%'], $this->listed(['rsvp_enabled' => 'false']));
        $this->assertSame(['Weekly'], $this->listed(['is_cancelled' => 'true']));
        $this->assertSame(['Late', 'Early 100%'], $this->listed(['is_cancelled' => '0']));
        $this->assertSame(['Weekly', 'Late', 'Early 100%'], $this->listed(['is_cancelled' => '']));
        $this->assertSame(['Weekly'], $this->listed(['group_id' => UrlUtils::encodeId($group->id)]));

        // An id in another system is the owning schedule's: Late is on the hall's list too.
        $this->assertSame(['Late', 'Early 100%'], $this->listed(['external_id' => 'ext-1']));
        $this->assertSame(['Early 100%'], $this->listed(['external_id' => 'ext-1', 'subdomain' => $hall->subdomain]));
        $this->assertSame([], $this->listed(['external_id' => 'ext-2']));

        $page = $this->getJson('/api/events?per_page=2', $this->key)->assertOk()->json('meta');
        $this->assertSame([1, 1, 2, 2, 2, 3, url('/api/events')], [$page['current_page'], $page['from'], $page['last_page'], $page['per_page'], $page['to'], $page['total'], $page['path']]);
        $this->assertSame(['Early 100%'], $this->listed(['per_page' => 2, 'page' => 2]));
        $this->getJson('/api/events?per_page=501', $this->key)->assertStatus(422)->assertJsonPath('error', 'Validation failed');
    }

    public function test_an_external_id_is_looked_up_among_the_callers_own_schedules(): void
    {
        $hall = $this->createRole($this->owner, 'venue', ['name' => 'Hall']);
        $theirs = $this->createRole($this->createOwner(), 'talent', ['name' => 'Theirs']);
        $event = $this->event($theirs, 'On my list', ['external_id' => 'ext-9']);
        $event->roles()->attach($hall->id, ['is_accepted' => true]);

        $this->assertSame(['On my list'], $this->listed([]), 'the caller may edit it');
        $this->assertSame([], $this->listed(['external_id' => 'ext-9']));
        $this->assertSame(['On my list'], $this->listed(['external_id' => 'ext-9', 'subdomain' => $theirs->subdomain]));
    }

    private function create(Role $role, array $fields)
    {
        return $this->postJson('/api/events/'.$role->subdomain, $fields + ['name' => 'New', 'starts_at' => '2030-05-10 12:00:00'], $this->key);
    }

    private function change(Event $event, array $fields)
    {
        return $this->putJson('/api/events/'.UrlUtils::encodeId($event->id), $fields, $this->key);
    }

    private function names(string $encoded): array
    {
        return Event::find(UrlUtils::decodeId($encoded))->roles()->orderBy('roles.id')->pluck('name')->all();
    }

    public function test_a_sub_schedule_is_named_by_its_slug(): void
    {
        $hall = $this->createRole($this->owner, 'venue', ['name' => 'Hall']);
        $group = $hall->groups()->create(['name' => 'Nights', 'slug' => 'nights']);
        $this->createRole($this->owner, 'venue')->groups()->create(['name' => 'Days', 'slug' => 'days']);

        $id = $this->create($hall, ['schedule' => 'nights'])->assertCreated()->json('data.id');
        $event = Event::find(UrlUtils::decodeId($id));
        $this->assertSame($group->id, $event->roles()->where('roles.id', $hall->id)->first()->pivot->group_id);

        $this->create($hall, ['schedule' => 'days'])->assertStatus(422)->assertExactJson(['error' => 'Sub-schedule not found']);
        $this->change($event, ['schedule' => 'days'])->assertStatus(422)->assertExactJson(['error' => 'Sub-schedule not found']);
    }

    public function test_a_venue_is_named_by_its_name_and_address_among_the_callers(): void
    {
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Act']);
        $mine = $this->createRole($this->owner, 'venue', ['name' => 'Hall', 'address1' => '1 Side St']);
        $followed = $this->createRole($this->createOwner(), 'venue', ['name' => 'Annex', 'address1' => '2 Back Rd']);
        $followed->users()->attach($this->owner->id, ['level' => 'follower']);
        $this->createRole($this->createOwner(), 'venue', ['name' => 'Stranger', 'address1' => '3 Far Ave']);
        $gone = $this->createRole($this->owner, 'venue', ['name' => 'Gone', 'address1' => '4 Old Ln']);
        DB::table('roles')->where('id', $gone->id)->update(['is_deleted' => true]);
        $this->createRole($this->owner, 'curator', ['name' => 'Curator', 'address1' => '5 New Sq']);

        $this->assertContains('Hall', $this->names($this->create($act, ['venue_name' => 'Hall', 'venue_address1' => '1 Side St'])->assertCreated()->json('data.id')));
        $id = $this->create($act, ['venue_name' => 'Annex', 'venue_address1' => '2 Back Rd'])->assertCreated()->json('data.id');
        $this->assertContains('Annex', $this->names($id));

        foreach ([['Hall', '9 Nowhere'], ['Nowhere', '1 Side St'], ['Stranger', '3 Far Ave'], ['Gone', '4 Old Ln'], ['Curator', '5 New Sq']] as [$name, $address]) {
            $this->create($act, ['venue_name' => $name, 'venue_address1' => $address])->assertStatus(422)->assertExactJson(['error' => 'Venue not found: '.$name]);
        }

        $this->change(Event::find(UrlUtils::decodeId($id)), ['venue_name' => 'Hall', 'venue_address1' => '1 Side St'])->assertOk();
        $this->assertContains('Hall', $this->names($id));
        $this->assertNotContains('Annex', $this->names($id));

        // A venue schedule is its own venue, whatever is named.
        $this->assertSame(['Hall'], $this->names($this->create($mine, ['venue_name' => 'Annex', 'venue_address1' => '2 Back Rd'])->assertCreated()->json('data.id')));
    }

    public function test_a_performer_is_named_by_name_or_email_among_the_callers(): void
    {
        $hall = $this->createRole($this->owner, 'venue', ['name' => 'Hall']);
        $this->createRole($this->owner, 'talent', ['name' => 'Trio', 'email' => 'trio@gmail.com']);
        $followed = $this->createRole($this->createOwner(), 'talent', ['name' => 'Duo', 'email' => 'duo@gmail.com']);
        $followed->users()->attach($this->owner->id, ['level' => 'follower']);
        $this->createRole($this->createOwner(), 'talent', ['name' => 'Stranger', 'email' => 'stranger@gmail.com']);
        $gone = $this->createRole($this->owner, 'talent', ['name' => 'Gone', 'email' => 'gone@gmail.com']);
        DB::table('roles')->where('id', $gone->id)->update(['is_deleted' => true]);

        $id = $this->create($hall, ['members' => [['name' => 'Trio'], ['email' => 'duo@gmail.com']]])->assertCreated()->json('data.id');
        $this->assertEqualsCanonicalizing(['Hall', 'Trio', 'Duo'], $this->names($id));

        foreach ([['name' => 'Stranger'], ['email' => 'stranger@gmail.com'], ['name' => 'Gone'], ['name' => 'Hall']] as $member) {
            $this->create($hall, ['members' => [$member]])->assertStatus(422)->assertExactJson(['error' => 'Participant not found: '.current($member)]);
        }
        $this->create($hall, ['members' => [['name' => 'Trio', 'email' => 'duo@gmail.com']]])->assertStatus(422)->assertExactJson(['error' => 'Participant not found: Trio']);

        // An update, through the venue: an event with one of the caller's own acts on it may be saved
        // through the act instead, which is its own performer.
        $id = $this->create($hall, [])->assertCreated()->json('data.id');
        $this->change(Event::find(UrlUtils::decodeId($id)), ['members' => [['name' => 'Duo']]])->assertOk();
        $this->assertContains('Duo', $this->names($id));
        $this->change(Event::find(UrlUtils::decodeId($id)), ['members' => [['name' => 'Stranger']]])->assertStatus(422)->assertExactJson(['error' => 'Participant not found: Stranger']);
    }

    public function test_the_days_of_a_series_are_the_ones_it_was_sent(): void
    {
        $hall = $this->createRole($this->owner, 'venue', ['name' => 'Hall']);

        $id = $this->create($hall, ['schedule_type' => 'recurring', 'recurring_frequency' => 'weekly', 'days_of_week' => '0100010'])->assertCreated()->json('data.id');
        $event = Event::find(UrlUtils::decodeId($id));
        $this->assertSame(['0100010', 'weekly'], [$event->days_of_week, $event->recurring_frequency]);

        $this->change($event, ['name' => 'Renamed'])->assertOk();
        $this->assertSame('0100010', $event->fresh()->days_of_week);
        $this->change($event, ['schedule_type' => 'recurring', 'recurring_frequency' => 'weekly', 'days_of_week' => '0000001'])->assertOk();
        $this->assertSame('0000001', $event->fresh()->days_of_week);
    }

    public function test_a_curators_event_is_on_the_curator(): void
    {
        $curator = $this->createRole($this->owner, 'curator', ['name' => 'Curator']);

        $this->assertSame(['Curator'], $this->names($this->create($curator, [])->assertCreated()->json('data.id')));
    }
}
