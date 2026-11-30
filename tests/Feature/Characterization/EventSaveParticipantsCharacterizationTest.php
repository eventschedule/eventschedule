<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Jobs\SendQueuedEmail;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Repos\EventRepo;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The participants section of EventRepo::saveEvent() beyond EventSaveMembersCharacterizationTest
 * (REFACTOR_PLAN.md S2.7): what a "Someone new" row is made with, which schedule each posted row
 * became (memberKeyMap(), read by EventController to link a booking), a row typed again as new on
 * an edit, and one schedule named by two rows of one save.
 */
class EventSaveParticipantsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private function placeholder(string $name, array $attrs = []): Role
    {
        $role = new Role;
        $role->subdomain = 'p'.strtolower(Str::random(12));
        $role->type = 'talent';
        $role->name = $name;
        $role->timezone = 'America/New_York';
        foreach ($attrs as $key => $value) {
            $role->{$key} = $value;
        }
        $role->save();

        return $role->fresh();
    }

    private function save(User $owner, Role $schedule, array $fields, ?Event $event = null): Event
    {
        $this->actingAs($owner);

        $request = new Request($this->eventPayload($fields));
        $request->setUserResolver(fn () => $owner);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'))->event;
    }

    public function test_a_new_row_takes_the_posted_type_language_country_and_video(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue', ['language_code' => 'en', 'country_code' => 'us']);

        $this->save($owner, $schedule, [
            'role_type' => 'curator',
            'language_code' => 'de',
            'country_code' => 'DE',
            'members' => ['new_1' => ['name' => 'Neue Gruppe', 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']],
        ]);

        $made = Role::where('name', 'Neue Gruppe')->firstOrFail();
        $this->assertSame('curator', $made->type);
        $this->assertSame('de', $made->language_code);
        $this->assertSame('de', $made->country_code);
        $links = json_decode($made->youtube_links, true);
        $this->assertCount(1, $links);
        $this->assertStringContainsString('dQw4w9WgXcQ', json_encode($links));
    }

    public function test_the_member_key_map_names_the_schedule_each_posted_row_became(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $known = $this->placeholder('Known Act');
        $this->actingAs($owner);
        $request = new Request($this->eventPayload([
            'members' => [
                UrlUtils::encodeId($known->id) => ['name' => 'Known Act'],
                'new_b42' => ['name' => 'Fresh Act'],
            ],
        ]));
        $request->setUserResolver(fn () => $owner);
        $outcome = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, null, true, 'America/New_York'));

        $fresh = Role::where('name', 'Fresh Act')->firstOrFail();
        $this->assertSame([
            UrlUtils::encodeId($known->id) => $known->id,
            'new_b42' => $fresh->id,
        ], $outcome->memberKeyMap);
    }

    public function test_an_attached_act_typed_again_as_someone_new_stays_on_the_event(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $act = $this->placeholder('Same Name Act');
        $this->followRole($owner, $act);
        $event = $this->createEvent($schedule);
        $event->roles()->attach($act->id, ['is_accepted' => true]);

        // The form's participants section was on the page, and lists the act only as a new row.
        $this->save($owner, $schedule, [
            'members_submitted' => '1',
            'members' => ['new_1' => ['name' => 'Same Name Act']],
            'curators' => [UrlUtils::encodeId($act->id)],
        ], $event);

        $this->assertSame(1, Role::where('name', 'Same Name Act')->count());
        $this->assertDatabaseHas('event_role', ['event_id' => $event->id, 'role_id' => $act->id]);
    }

    public function test_an_attached_act_typed_again_as_new_stays_without_a_curators_tick(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $act = $this->placeholder('Same Name Act');
        $this->followRole($owner, $act);
        $event = $this->createEvent($schedule);
        $event->roles()->attach($act->id, ['is_accepted' => true]);

        $this->save($owner, $schedule, [
            'members' => ['new_1' => ['name' => 'Same Name Act']],
        ], $event);

        $this->assertSame(1, Role::where('name', 'Same Name Act')->count());
        $this->assertDatabaseHas('event_role', ['event_id' => $event->id, 'role_id' => $act->id]);
    }

    public function test_one_schedule_named_by_two_rows_is_invited_once(): void
    {
        config(['app.hosted' => true]);
        Bus::fake([SendQueuedEmail::class]);

        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $act = $this->placeholder('Twice Named', ['email' => 'twice@gmail.com']);
        $this->followRole($owner, $act);

        $this->save($owner, $schedule, [
            'members' => [
                UrlUtils::encodeId($act->id) => ['name' => 'Twice Named', 'email' => 'twice@gmail.com'],
                'new_1' => ['name' => 'Twice Named'],
            ],
            'send_email_to_members' => ['twice@gmail.com' => '1'],
        ]);

        $this->assertSame(1, Role::where('name', 'Twice Named')->count());
        Bus::assertDispatchedTimes(SendQueuedEmail::class, 1);
    }

    public function test_a_new_row_whose_phone_a_verified_user_holds_becomes_theirs(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $holder = User::factory()->create(['phone' => '+14155550177', 'phone_verified_at' => now(), 'default_role_id' => null]);

        $this->save($owner, $schedule, [
            'members' => ['new_1' => ['name' => 'Phone Act', 'phone' => '+14155550177']],
        ]);

        $act = Role::where('name', 'Phone Act')->firstOrFail();
        $this->assertSame($holder->id, $act->user_id);
        $this->assertNotNull($act->phone_verified_at);
        $this->assertDatabaseHas('role_user', ['role_id' => $act->id, 'user_id' => $holder->id, 'level' => 'owner']);
    }

    public function test_an_unclaimed_acts_video_is_replaced_by_the_posted_one(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $act = $this->placeholder('Video Act', ['youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v=oldoldold00']])]);

        $this->save($owner, $schedule, [
            'members' => [UrlUtils::encodeId($act->id) => ['name' => 'Video Act', 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']],
        ]);

        $links = json_decode($act->fresh()->youtube_links, true);
        $this->assertCount(1, $links);
        $this->assertStringContainsString('dQw4w9WgXcQ', json_encode($links));
        $this->assertStringNotContainsString('oldoldold00', json_encode($links));
    }

    public function test_a_venue_or_act_replaced_on_its_own_tab_goes_even_while_also_list_on_still_ticks_it(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $venueA = $this->createRole($owner, 'venue', ['name' => 'Venue A']);
        $venueB = $this->createRole($owner, 'venue', ['name' => 'Venue B']);
        $oldAct = $this->createRole($owner, 'talent', ['name' => 'Old Act']);
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id]);
        $event->roles()->attach($venueA->id, ['is_accepted' => true]);
        $event->roles()->attach($oldAct->id, ['is_accepted' => true]);

        // The schedules tab still pre-ticks both, but the venue field and the participants
        // section were changed without touching it.
        $this->save($owner, $schedule, [
            'venue_id' => UrlUtils::encodeId($venueB->id),
            'members' => ['new_1' => ['name' => 'New Act']],
            'curators' => [UrlUtils::encodeId($venueA->id), UrlUtils::encodeId($oldAct->id)],
        ], $event);

        $this->assertDatabaseMissing('event_role', ['event_id' => $event->id, 'role_id' => $venueA->id]);
        $this->assertDatabaseMissing('event_role', ['event_id' => $event->id, 'role_id' => $oldAct->id]);
        $this->assertDatabaseHas('event_role', ['event_id' => $event->id, 'role_id' => $venueB->id]);
    }

    public function test_an_own_act_retyped_as_new_and_still_ticked_stays_without_the_participants_marker(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $act = $this->createRole($owner, 'talent', ['name' => 'Own Act', 'country_code' => null]);
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id]);
        $event->roles()->attach($act->id, ['is_accepted' => true]);

        $this->save($owner, $schedule, [
            'members' => ['new_1' => ['name' => 'Own Act']],
            'curators' => [UrlUtils::encodeId($act->id)],
        ], $event);

        $this->assertSame(1, Role::where('name', 'Own Act')->count());
        $this->assertDatabaseHas('event_role', ['event_id' => $event->id, 'role_id' => $act->id]);
    }

    public function test_an_own_act_named_in_members_stays_without_the_marker_or_a_tick(): void
    {
        // Owner decision (2026-11-30, the SaveEvent input proposal): naming a performer keeps it.
        // Until then this pinned the opposite: without members_submitted the participants
        // section's own posting did not exempt it, and "Also list on" took it off.
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $act = $this->createRole($owner, 'talent', ['name' => 'Named Act']);
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id]);
        $event->roles()->attach($act->id, ['is_accepted' => true]);

        $this->save($owner, $schedule, [
            'members' => [UrlUtils::encodeId($act->id) => ['name' => 'Named Act']],
            'curators' => [],
        ], $event);

        $this->assertDatabaseHas('event_role', ['event_id' => $event->id, 'role_id' => $act->id]);
    }

    public function test_an_act_the_saver_cannot_see_is_removed_when_the_participants_section_drops_it(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $hidden = $this->createRole($this->createOwner(), 'talent', ['name' => 'Hidden Act']);
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id]);
        $event->roles()->attach($hidden->id, ['is_accepted' => true]);

        $this->save($owner, $schedule, ['members_submitted' => '1', 'members' => []], $event);
        $this->assertDatabaseMissing('event_role', ['event_id' => $event->id, 'role_id' => $hidden->id]);

        // Without the marker the same save keeps it: nothing said it was managed here.
        $event->roles()->attach($hidden->id, ['is_accepted' => true]);
        $this->save($owner, $schedule, ['members' => []], $event->fresh());
        $this->assertDatabaseHas('event_role', ['event_id' => $event->id, 'role_id' => $hidden->id]);
    }
}
