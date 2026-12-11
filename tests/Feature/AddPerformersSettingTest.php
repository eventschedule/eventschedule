<?php

namespace Tests\Feature;

use App\Actions\Events\Save\LimitPerformers;
use App\Actions\Events\Save\ParticipantsChoice;
use App\Models\Event;
use App\Models\NewEventSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\PerformerAdding;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Add performers to events" (Settings > New events, new_event_settings.add_performers). A curator
 * that makes most of its events by Duplicate or by AI import ended up with the wrong performers on
 * them. Off, the events the schedule owns are given no new performers by any door (SaveEvent's
 * LimitPerformers step), the event form offers them only to be removed, Duplicate copies none and
 * the AI import links none. On for every schedule until its owner turns it off.
 */
class AddPerformersSettingTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private User $owner;

    private Role $curator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createOwner();
        $this->curator = $this->createCurator($this->owner, ['name' => 'The Curator']);
    }

    private function saveSchedule(User $user, Role $role, array $fields = [])
    {
        return $this->actingAs($user)
            ->from(route('role.edit', ['subdomain' => $role->subdomain]))
            ->put(route('role.update', ['subdomain' => $role->subdomain]), array_merge([
                'name' => $role->name,
                'email' => $role->email,
                'timezone' => $role->timezone,
                'new_subdomain' => $role->subdomain,
            ], $fields));
    }

    private function turnOff(Role $role): void
    {
        NewEventSetting::store($role, ['add_performers' => false]);
    }

    private function member(Role $talent): array
    {
        return [UrlUtils::encodeId($talent->id) => ['name' => $talent->name, 'email' => '']];
    }

    private function performersOf(Event $event): array
    {
        return $event->roles()->where('roles.type', 'talent')->pluck('roles.id')->sort()->values()->all();
    }

    /** An event of the curator's with these performers on it, saved while adding them was on. */
    private function curatorEventWith(Role ...$acts): Event
    {
        $members = [];
        foreach ($acts as $act) {
            $members += $this->member($act);
        }
        $this->postCreateEvent($this->owner, $this->curator, ['members' => $members, 'members_submitted' => 1])->assertRedirect();

        return $this->latestEvent();
    }

    public function test_it_is_on_for_every_schedule_until_turned_off(): void
    {
        $this->assertFalse(PerformerAdding::isOffFor($this->curator));
        $this->assertSame(0, NewEventSetting::count(), 'no row is made to say it is on');

        $html = $this->actingAs($this->owner)->get(route('role.edit', ['subdomain' => $this->curator->subdomain]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input type="checkbox" id="add_performers" name="add_performers" value="1"\s+checked/', $html);
        $newEvents = substr($html, strpos($html, 'id="settings-tab-events"'));
        $newEvents = substr($newEvents, 0, strpos($newEvents, '<!-- End Tab Content: New events -->'));
        $this->assertStringContainsString('name="add_performers"', $newEvents, 'the switch is in Settings > New events');
        $this->assertStringContainsString(e(__('messages.add_performers_to_events_help')), $newEvents);
    }

    public function test_the_schedule_form_saves_it_off_and_on_again(): void
    {
        $this->saveSchedule($this->owner, $this->curator, ['add_performers' => '0'])->assertRedirect();
        $this->assertTrue(PerformerAdding::isOffFor($this->curator->fresh()));

        $html = $this->actingAs($this->owner)->get(route('role.edit', ['subdomain' => $this->curator->subdomain]))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<input type="checkbox" id="add_performers" name="add_performers" value="1"\s+checked/', $html);

        $this->saveSchedule($this->owner, $this->curator, ['add_performers' => '1'])->assertRedirect();
        $this->assertFalse(PerformerAdding::isOffFor($this->curator->fresh()));
    }

    public function test_a_save_that_does_not_carry_the_switch_leaves_it_alone(): void
    {
        $this->turnOff($this->curator);

        $this->saveSchedule($this->owner, $this->curator, ['name' => 'Renamed'])->assertRedirect();

        $this->assertSame('Renamed', $this->curator->fresh()->name);
        $this->assertTrue(PerformerAdding::isOffFor($this->curator->fresh()), 'absent is not on');
    }

    public function test_an_admin_member_may_set_it(): void
    {
        $admin = $this->createOwner();
        $this->curator->users()->attach($admin->id, ['level' => 'admin']);

        $this->saveSchedule($admin->fresh(), $this->curator, ['add_performers' => '0'])->assertRedirect();

        $this->assertTrue(PerformerAdding::isOffFor($this->curator->fresh()));
    }

    public function test_off_a_form_save_drops_a_new_performer_and_keeps_or_removes_the_ones_on_the_event(): void
    {
        $actA = $this->createRole($this->owner, 'talent', ['name' => 'Act A']);
        $actB = $this->createRole($this->owner, 'talent', ['name' => 'Act B']);
        $actC = $this->createRole($this->owner, 'talent', ['name' => 'Act C']);
        $event = $this->curatorEventWith($actA, $actB);
        $this->assertSame([$actA->id, $actB->id], $this->performersOf($event), 'sanity check: both were added while it was on');

        $this->turnOff($this->curator);
        $rolesBefore = Role::count();

        // Act A kept, Act B removed, Act C picked and a "Someone new" typed: neither is added.
        $this->putUpdateEvent($this->owner, $this->curator, $event, [
            'members' => $this->member($actA) + $this->member($actC) + ['new_1' => ['name' => 'Somebody New', 'email' => '']],
            'members_submitted' => 1,
        ])->assertRedirect();

        $this->assertSame([$actA->id], $this->performersOf($event->fresh()));
        $this->assertSame($rolesBefore, Role::count(), 'no placeholder schedule was made for the new name');
    }

    public function test_off_a_new_event_is_given_no_performers(): void
    {
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Act']);
        $this->turnOff($this->curator);

        $this->postCreateEvent($this->owner, $this->curator, [
            'members' => $this->member($act) + ['new_1' => ['name' => 'Somebody New', 'email' => '']],
            'members_submitted' => 1,
        ])->assertRedirect();

        $event = $this->latestEvent();
        $this->assertSame([], $this->performersOf($event));
        $this->assertTrue($event->roles()->where('roles.id', $this->curator->id)->exists(), 'the event is still the curator\'s');
    }

    public function test_off_a_save_that_names_no_members_leaves_the_performers_alone(): void
    {
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Act']);
        $event = $this->curatorEventWith($act);
        $this->turnOff($this->curator);

        // An API update that names no members (ApiEventController carries the lineup over).
        config(['app.hosted' => true]);
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $this->owner->api_key_hash = Hash::make($raw);
        $this->owner->save();
        $this->putJson('/api/events/'.UrlUtils::encodeId($event->id), ['name' => 'Renamed'], ['X-API-Key' => $raw])->assertOk();

        $this->assertSame('Renamed', $event->fresh()->name);
        $this->assertSame([$act->id], $this->performersOf($event->fresh()));
    }

    public function test_off_a_duplicate_carries_no_performers(): void
    {
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Fortune']);
        $source = $this->curatorEventWith($act);
        $this->turnOff($this->curator);

        $this->actingAs($this->owner)
            ->get(route('event.clone', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($source->id)]))
            ->assertRedirect(route('event.create', ['subdomain' => $this->curator->subdomain]));
        $html = $this->actingAs($this->owner)->get(route('event.create', ['subdomain' => $this->curator->subdomain]))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/^\s*selectedMembers: (.*),\s*$/m', $html, $seed));
        $this->assertSame([], json_decode($seed[1], true), 'the copy starts with no performers');
        $this->assertSame(1, preg_match('/^\s*copiedLineup: (.*),\s*$/m', $html, $copied));
        $this->assertNull(json_decode($copied[1], true), 'and says nothing about a copied lineup');
        $this->assertStringNotContainsString('data-section="section-participants"', $html, 'the Participants tab is not offered');
        $this->assertStringNotContainsString('id="section-participants"', $html);

        // Posted all the same (an old tab), the save adds none.
        $this->postCreateEvent($this->owner, $this->curator, ['name' => 'The copy', 'members' => $this->member($act), 'members_submitted' => 1])->assertRedirect();
        $this->assertSame([], $this->performersOf($this->latestEvent()));
    }

    public function test_on_a_duplicate_still_carries_its_performers(): void
    {
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Fortune']);
        $source = $this->curatorEventWith($act);

        $this->actingAs($this->owner)->get(route('event.clone', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($source->id)]));
        $html = $this->actingAs($this->owner)->get(route('event.create', ['subdomain' => $this->curator->subdomain]))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/^\s*selectedMembers: (.*),\s*$/m', $html, $seed));
        $this->assertSame([UrlUtils::encodeId($act->id)], array_column(json_decode($seed[1], true), 'id'));
        $this->assertStringContainsString('data-section="section-participants"', $html);
        $this->assertStringNotContainsString('id="performers-adding-off"', $html);
        $this->assertFalse($this->lineupSetup($html)['addingOff']);
    }

    public function test_off_an_event_with_performers_offers_them_to_be_removed_only(): void
    {
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Leftover Act']);
        $event = $this->curatorEventWith($act);
        $this->turnOff($this->curator);

        $html = $this->actingAs($this->owner)
            ->get(route('event.edit', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="section-participants"', $html);
        $this->assertStringContainsString('name="members_submitted"', $html, 'a removal is still saved');
        $this->assertStringContainsString('id="performers-adding-off"', $html);
        $this->assertStringContainsString(e(__('messages.performers_adding_off')), $html);
        // The Lineup (EventLineup.vue) is told so, and draws its rows' Remove and nothing that adds one.
        $this->assertTrue($this->lineupSetup($html)['addingOff'], 'nothing adds one');
        $lineup = file_get_contents(resource_path('js/pages/event-edit/EventLineup.vue'));
        $this->assertStringContainsString('<button v-if="! setup.addingOff && !member.user_id" @click="editMember(member)"', $lineup);
        $this->assertStringContainsString('<div v-if="! setup.addingOff && !showMemberTypeRadio" class="mt-3">', $lineup);
        $this->assertStringContainsString('<fieldset v-if="! setup.addingOff"', $lineup);
        $this->assertStringContainsString('<button v-if="!(roleIsTalent && member.id === roleEncodedId)" @click="removeMember(member)"', $lineup);
    }

    /** The Lineup's settings as the page's data island hands them to EventLineup.vue. */
    private function lineupSetup(string $html): array
    {
        $this->assertSame(1, preg_match('/^\s*lineupSetup: (.*),\s*$/m', $html, $seed));

        return json_decode($seed[1], true);
    }

    public function test_off_a_new_event_has_no_participants_tab(): void
    {
        $this->turnOff($this->curator);

        $html = $this->actingAs($this->owner)->get(route('event.create', ['subdomain' => $this->curator->subdomain]))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-section="section-participants"', $html);
        $this->assertStringNotContainsString('name="members_submitted"', $html);
    }

    public function test_off_an_import_save_links_no_performer_and_makes_no_placeholder(): void
    {
        $known = $this->createRole($this->owner, 'talent', ['name' => 'Known Act']);
        $this->turnOff($this->curator);
        $rolesBefore = Role::count();

        $this->actingAs($this->owner)->postJson(route('event.import', ['subdomain' => $this->curator->subdomain]), [
            'name' => 'Imported Event',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
            // What the import page posts: a matched schedule by id, and a name it read.
            'members' => $this->member($known) + ['new_talent_1' => ['name' => 'Known Act', 'email' => ''], 'new_talent_2' => ['name' => 'Read Off A Flyer', 'email' => '']],
        ])->assertOk();

        $this->assertSame([], $this->performersOf($this->latestEvent()));
        $this->assertSame($rolesBefore, Role::count(), 'no placeholder schedule was made');
    }

    public function test_an_import_preview_carries_no_performers_when_off(): void
    {
        $rows = [
            ['event_name' => 'One', 'performers' => [['name' => 'A', 'talent_id' => 'x']], 'talent_id' => 'y'],
            ['event_name' => 'Two', 'performer_name' => 'B'],
        ];

        $this->assertSame([['event_name' => 'One'], ['event_name' => 'Two']], PerformerAdding::withoutPerformers($rows));
        $this->assertSame(['parsed' => [['event_name' => 'One']], 'meta' => ['found' => 1]], PerformerAdding::withoutPerformers(['parsed' => [$rows[0]], 'meta' => ['found' => 1]]));
    }

    public function test_an_event_another_schedule_owns_is_unaffected(): void
    {
        $venue = $this->createVenueWithAddress($this->owner, ['name' => 'The Venue']);
        $act = $this->createRole($this->owner, 'talent', ['name' => 'Act']);
        $this->turnOff($this->curator);

        // The venue's own event, which the curator lists.
        $this->postCreateEvent($this->owner, $venue, [
            'venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => 1,
            'curators' => [UrlUtils::encodeId($this->curator->id)], 'curators_submitted' => 1,
        ])->assertRedirect();
        $event = $this->latestEvent();
        $this->assertTrue($event->roles()->where('roles.id', $this->curator->id)->exists(), 'sanity check: the curator lists it');

        $this->putUpdateEvent($this->owner, $venue, $event, [
            'venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => 1,
            'curators' => [UrlUtils::encodeId($this->curator->id)], 'curators_submitted' => 1,
            'members' => $this->member($act), 'members_submitted' => 1,
        ])->assertRedirect();

        $this->assertSame([$act->id], $this->performersOf($event->fresh()), 'the venue decides its own lineup');

        // And the rule itself asks the event's owner, whichever schedule the save runs through.
        $choice = new ParticipantsChoice($this->member($act), null, null, null);
        $this->assertSame($choice->members, app(LimitPerformers::class)->handle($choice, $event->fresh(), $this->curator)->members);
    }
}
