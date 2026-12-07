<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A curator listing an event by hand and taking it off again (EventListingController::curate() and
 * ::uncurate()), pinned before both become doors over Actions (docs/REFACTOR_PLAN.md, lane 13):
 * every answer in both shapes (JSON for the page's script, a flash otherwise), which answer comes
 * first when several apply, the link each writes, and the decline uncurate() writes instead of a
 * detach. Who may reach a hidden event is CurateHiddenEventTest's.
 */
class EventCurateDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private function publicEvent(): Event
    {
        return $this->createEvent($this->createRole($this->createOwner(), 'venue'));
    }

    private function curateUrl(Role $role, Event $event): string
    {
        return '/'.$role->subdomain.'/curate-event/'.UrlUtils::encodeId($event->id);
    }

    private function uncurateUrl(Role $role, Event $event): string
    {
        return '/'.$role->subdomain.'/uncurate-event/'.UrlUtils::encodeId($event->id);
    }

    private function pivot(Event $event, Role $role): mixed
    {
        return DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->first();
    }

    public function test_an_editor_listing_by_script_gets_the_events_address_and_an_accepted_link(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $event = $this->publicEvent();

        $this->actingAs($owner)->post($this->curateUrl($curator, $event), [], self::AJAX)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => __('messages.event_added_to_schedule'),
                'event_url' => $event->getGuestUrl($curator->subdomain),
            ]);

        $this->assertSame(1, (int) $this->pivot($event, $curator)->is_accepted);
    }

    public function test_a_page_request_is_sent_back_with_the_message(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $event = $this->publicEvent();

        $this->actingAs($owner)->from('/came-from')->post($this->curateUrl($curator, $event))
            ->assertRedirect('/came-from')
            ->assertSessionHas('message', __('messages.event_added_to_schedule'));
    }

    public function test_listing_on_an_ownerless_curator_is_accepted_for_a_caller_who_is_no_editor(): void
    {
        $curator = $this->createCurator($this->createOwner());
        DB::table('roles')->where('id', $curator->id)->update(['user_id' => null]);
        // A viewer may see a schedule nobody owns, and is not an editor of it.
        $viewer = $this->createOwner();
        $curator->users()->attach($viewer->id, ['level' => 'viewer']);
        $event = $this->publicEvent();

        $this->actingAs($viewer)->post($this->curateUrl($curator, $event), [], self::AJAX)->assertOk();

        $this->assertSame(1, (int) $this->pivot($event, $curator)->is_accepted);
    }

    public function test_a_stranger_on_a_curator_taking_requests_leaves_it_waiting(): void
    {
        $curator = $this->createCurator($this->createOwner());
        $stranger = $this->createOwner();
        $event = $this->publicEvent();

        $this->actingAs($stranger)->post($this->curateUrl($curator, $event), [], self::AJAX)->assertOk();

        $this->assertNull($this->pivot($event, $curator)->is_accepted);
    }

    public function test_a_second_listing_is_refused_in_both_shapes_and_changes_nothing(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $event = $this->publicEvent();
        $event->roles()->attach($curator->id, ['is_accepted' => false]);

        $this->actingAs($owner)->post($this->curateUrl($curator, $event), [], self::AJAX)
            ->assertStatus(400)
            ->assertExactJson(['success' => false, 'message' => __('messages.event_already_curated')]);

        $this->actingAs($owner)->from('/came-from')->post($this->curateUrl($curator, $event))
            ->assertRedirect('/came-from')
            ->assertSessionHas('error', __('messages.event_already_curated'));

        $this->assertSame(0, (int) $this->pivot($event, $curator)->is_accepted);
        $this->assertSame(1, DB::table('event_role')->where('event_id', $event->id)->where('role_id', $curator->id)->count());
    }

    public function test_a_venue_or_an_event_schedule_cannot_list_somebody_elses_event_even_its_own_team(): void
    {
        foreach (['venue', 'talent'] as $type) {
            $owner = $this->createOwner();
            $role = $this->createRole($owner, $type);
            $event = $this->publicEvent();

            $this->actingAs($owner)->post($this->curateUrl($role, $event), [], self::AJAX)
                ->assertStatus(403)
                ->assertExactJson(['success' => false, 'message' => __('messages.not_authorized')]);

            $this->actingAs($owner)->from('/came-from')->post($this->curateUrl($role, $event))
                ->assertRedirect('/came-from')
                ->assertSessionHas('error', __('messages.not_authorized'));

            $this->assertNull($this->pivot($event, $role), $type);
        }
    }

    public function test_a_venue_already_on_the_event_is_answered_as_not_authorized_not_as_listed(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($venue);

        $this->actingAs($owner)->post($this->curateUrl($venue, $event), [], self::AJAX)
            ->assertStatus(403)
            ->assertExactJson(['success' => false, 'message' => __('messages.not_authorized')]);
    }

    public function test_a_stranger_on_a_curator_closed_to_requests_is_refused_before_the_listed_check(): void
    {
        $curator = $this->createCurator($this->createOwner(), ['accept_requests' => false]);
        $stranger = $this->createOwner();
        $event = $this->publicEvent();
        $event->roles()->attach($curator->id, ['is_accepted' => true]);
        $other = $this->publicEvent();

        foreach ([$event, $other] as $target) {
            $this->actingAs($stranger)->post($this->curateUrl($curator, $target), [], self::AJAX)
                ->assertStatus(403)
                ->assertExactJson(['success' => false, 'message' => __('messages.not_authorized')]);

            $this->actingAs($stranger)->from('/came-from')->post($this->curateUrl($curator, $target))
                ->assertRedirect('/came-from')
                ->assertSessionHas('error', __('messages.not_authorized'));
        }

        $this->assertNull($this->pivot($other, $curator));
    }

    public function test_a_deleted_curator_answers_as_an_unknown_schedule_even_to_its_owner(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        DB::table('roles')->where('id', $curator->id)->update(['is_deleted' => true]);
        $event = $this->publicEvent();

        $this->actingAs($owner)->post($this->curateUrl($curator, $event), [], self::AJAX)->assertNotFound();

        $this->assertNull($this->pivot($event, $curator));
    }

    public function test_a_platform_admin_may_list_somebody_elses_draft(): void
    {
        $admin = $this->createOwner(true);
        $curator = $this->createCurator($admin);
        $draft = $this->createEvent($this->createRole($this->createOwner(), 'venue'), ['is_draft' => true]);

        $this->actingAs($admin)->post($this->curateUrl($curator, $draft), [], self::AJAX)->assertOk();

        $this->assertSame(1, (int) $this->pivot($draft, $curator)->is_accepted);
    }

    public function test_an_unlisted_event_is_listed_only_by_its_own_people_and_only_where_it_already_is(): void
    {
        $member = $this->createOwner();
        $home = $this->createCurator($member);
        $unlisted = $this->createEvent($home, ['is_private' => true]);
        $elsewhere = $this->createCurator($member);
        $stranger = $this->createOwner();
        $strangersCurator = $this->createCurator($stranger);

        // A stranger: as an unknown event.
        $this->actingAs($stranger)->post($this->curateUrl($strangersCurator, $unlisted), [], self::AJAX)->assertNotFound();
        // Its own people, onto another schedule they run: the same.
        $this->actingAs($member)->post($this->curateUrl($elsewhere, $unlisted), [], self::AJAX)->assertNotFound();
        // Its own people, where it already is: past the check, to the listed answer.
        $this->actingAs($member)->post($this->curateUrl($home, $unlisted), [], self::AJAX)
            ->assertStatus(400)
            ->assertExactJson(['success' => false, 'message' => __('messages.event_already_curated')]);

        $this->assertNull($this->pivot($unlisted, $strangersCurator));
        $this->assertNull($this->pivot($unlisted, $elsewhere));
    }

    public function test_uncurate_detaches_a_plain_listing(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $event = $this->publicEvent();
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $this->actingAs($owner)->from('/came-from')->delete($this->uncurateUrl($curator, $event))
            ->assertRedirect('/came-from')
            ->assertSessionHas('message', __('messages.uncurate_event'));

        $this->assertNull($this->pivot($event, $curator));
    }

    public function test_uncurate_declines_an_auto_sourced_listing_and_the_schedules_own_event(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $sourced = $this->publicEvent();
        $sourced->roles()->attach($curator->id, ['is_accepted' => true, 'is_auto_sourced' => true]);
        $own = $this->createEvent($curator, ['creator_role_id' => $curator->id]);

        foreach ([$sourced, $own] as $event) {
            $this->actingAs($owner)->delete($this->uncurateUrl($curator, $event))
                ->assertSessionHas('message', __('messages.uncurate_event'));

            $row = $this->pivot($event, $curator);
            $this->assertNotNull($row);
            $this->assertSame(0, (int) $row->is_accepted);
        }
    }

    public function test_uncurate_by_somebody_who_may_not_edit_is_sent_back_and_an_unknown_event_is_404(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $event = $this->publicEvent();
        $event->roles()->attach($curator->id, ['is_accepted' => true]);
        $viewer = $this->createOwner();
        $curator->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->actingAs($viewer)->from('/came-from')->delete($this->uncurateUrl($curator, $event))
            ->assertRedirect('/came-from')
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertSame(1, (int) $this->pivot($event, $curator)->is_accepted);

        $this->actingAs($owner)
            ->delete('/'.$curator->subdomain.'/uncurate-event/'.UrlUtils::encodeId(999999))
            ->assertNotFound();
    }
}
