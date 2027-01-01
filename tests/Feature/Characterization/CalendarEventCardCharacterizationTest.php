<?php

namespace Tests\Feature\Characterization;

use App\Http\Controllers\Traits\CalendarDataTrait;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPart;
use App\Models\EventPhoto;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\EventVideo;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins three parts of CalendarDataTrait::calendarEventToVueArray(), the card every calendar and
 * list draws an event from, ahead of their becoming steps of their own (the size baseline,
 * docs/REFACTOR_PLAN.md A9): who is offered Edit Event (worked out in memory from the schedules the
 * person runs, or asked of the user), the card's polls, and what a password-protected event's card
 * leaves out.
 */
class CalendarEventCardCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function card(Event $event, ?Role $role, ?array $adminRoleIds = null, bool $guestView = false): array
    {
        $cards = new class
        {
            use CalendarDataTrait;

            public function card(...$arguments): array
            {
                return $this->calendarEventToVueArray(...$arguments);
            }
        };

        return $cards->card($event->fresh(['roles', 'parts', 'polls', 'approvedVideos', 'approvedComments', 'approvedPhotos']), $role, $role?->subdomain, $adminRoleIds, $guestView);
    }

    private function attach(Event $event, Role $role, ?bool $accepted): void
    {
        // As the app writes it where somebody runs the schedule (App\Services\Events\LinkRights).
        DB::table('event_role')->insert(['event_id' => $event->id, 'role_id' => $role->id, 'is_accepted' => $accepted, 'gives_rights' => 1]);
    }

    public function test_who_is_offered_edit_from_the_schedules_they_run(): void
    {
        $me = $this->createOwner();
        $owning = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($owning, ['creator_role_id' => $owning->id, 'user_id' => $me->id]);
        $this->actingAs($me);

        // Made by me on a schedule I do not run, and on none of mine: nothing to open.
        $this->assertFalse($this->card($event, $owning, [])['can_edit']);
        $this->assertNull($this->card($event, $owning, [])['edit_url']);

        $mine = $this->createRole($me, 'talent');
        $this->attach($event, $mine, true);
        $this->assertTrue($this->card($event, $mine, [$mine->id])['can_edit'], 'accepted onto a schedule I run');
        $this->assertSame(app_url(route('event.edit', ['subdomain' => $mine->subdomain, 'hash' => UrlUtils::encodeId($event->id)], false)), $this->card($event, $mine, [$mine->id])['edit_url']);
        $this->assertSame(app_url(route('event.edit_admin', ['hash' => UrlUtils::encodeId($event->id)], false)), $this->card($event, null, [$mine->id])['edit_url']);

        DB::table('event_role')->where('role_id', $mine->id)->update(['is_accepted' => null]);
        $this->assertTrue($this->card($event, $mine, [$mine->id])['can_edit'], 'not yet answered');

        DB::table('event_role')->where('role_id', $mine->id)->update(['is_accepted' => false]);
        $this->assertFalse($this->card($event, $mine, [$mine->id])['can_edit'], 'declined');

        $curator = $this->createCurator($me);
        $this->attach($event, $curator, true);
        $this->assertFalse($this->card($event, $curator, [$curator->id])['can_edit'], 'a curator that only lists it');
        $this->assertFalse($this->card($event, $curator, [$mine->id])['can_edit'], 'a schedule I run that is not on the card is not mine here');
    }

    public function test_the_maker_who_runs_the_owning_schedule_but_not_its_page(): void
    {
        $me = $this->createOwner();
        $owning = $this->createRole($me, 'venue');
        $event = $this->createEvent($owning, ['creator_role_id' => $owning->id, 'user_id' => $me->id]);
        DB::table('event_role')->where('event_id', $event->id)->delete();
        $this->actingAs($me);

        $this->assertTrue($this->card($event, $owning, [$owning->id])['can_edit'], 'I made it and run its schedule');
        $this->assertFalse($this->card($event, null, [$owning->id])['can_edit'], 'the dashboard needs a schedule it is on');

        $other = $this->createOwner();
        $event->forceFill(['user_id' => $other->id])->save();
        $this->assertFalse($this->card($event, $owning, [$owning->id])['can_edit'], 'somebody else made it');
    }

    public function test_a_curator_that_owns_the_event_edits_it(): void
    {
        $me = $this->createOwner();
        $curator = $this->createCurator($me);
        $event = $this->createEvent($curator, ['creator_role_id' => $curator->id, 'user_id' => $this->createOwner()->id]);
        $this->actingAs($me);

        $this->assertTrue($this->card($event, $curator, [$curator->id])['can_edit']);
        $this->assertTrue($this->card($event, null, [$curator->id])['can_edit']);
    }

    public function test_without_the_schedules_in_hand_the_user_is_asked(): void
    {
        $me = $this->createOwner();
        $mine = $this->createRole($me, 'venue');
        $event = $this->createEvent($mine, ['creator_role_id' => $mine->id]);

        $this->assertFalse($this->card($event, $mine)['can_edit'], 'nobody signed in');

        $this->actingAs($me);
        $this->assertTrue($this->card($event, $mine)['can_edit']);

        $this->actingAs($this->createOwner());
        $this->assertFalse($this->card($event, $mine)['can_edit']);
    }

    public function test_the_polls_with_their_results_and_my_vote(): void
    {
        $me = $this->createOwner();
        $role = $this->createRole($me, 'venue');
        $event = $this->createEvent($role);
        $first = EventPoll::create(['event_id' => $event->id, 'question' => 'Which song?', 'options' => ['A', 'B', 'C'], 'is_active' => true, 'sort_order' => 1]);
        $second = EventPoll::create(['event_id' => $event->id, 'question' => 'Encore?', 'options' => ['Yes', 'No'], 'is_active' => false, 'sort_order' => 2]);
        foreach ([[$me, 1], [$this->createOwner(), 1], [$this->createOwner(), 2]] as [$voter, $option]) {
            EventPollVote::create(['event_poll_id' => $first->id, 'user_id' => $voter->id, 'option_index' => $option]);
        }
        $this->actingAs($me);

        $this->assertSame([
            ['id' => UrlUtils::encodeId($first->id), 'question' => 'Which song?', 'options' => ['A', 'B', 'C'], 'total_votes' => 3, 'results' => [1 => 2, 2 => 1], 'user_vote' => 1, 'is_active' => true],
            ['id' => UrlUtils::encodeId($second->id), 'question' => 'Encore?', 'options' => ['Yes', 'No'], 'total_votes' => 0, 'results' => [], 'user_vote' => null, 'is_active' => false],
        ], $this->card($event, $role, null, true)['polls']);

        auth()->logout();
        $this->assertSame([null, null], array_column($this->card($event, $role, null, true)['polls'], 'user_vote'));
    }

    public function test_a_password_protected_card_leaves_out_what_the_page_hides(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['event_custom_fields' => ['field_room' => ['name' => 'Room', 'type' => 'string', 'index' => 1]]]);
        $talent = $this->createRole($this->createOwner(), 'talent', ['name' => 'The Act']);
        $event = $this->createEvent($role, [
            'short_description' => 'A secret night',
            'ticket_price' => 20,
            'registration_url' => 'https://tickets.example.org/night',
            'coupon_code' => 'SAVE10',
            'event_password' => 'open sesame',
            'flyer_image_url' => 'flyer_abc.png',
            'creator_role_id' => $role->id,
            'custom_field_values' => ['field_room' => 'Hall B'],
        ]);
        $this->attach($event, $talent, true);
        $venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'Elsewhere Hall']);
        $this->attach($event, $venue, true);
        EventPoll::create(['event_id' => $event->id, 'question' => 'Q?', 'options' => ['A'], 'is_active' => true]);
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'start_time' => '19:00', 'sort_order' => 1]);
        EventVideo::create(['event_id' => $event->id, 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'is_approved' => true]);
        EventComment::create(['event_id' => $event->id, 'guest_name' => 'Gus', 'comment' => 'Great night', 'is_approved' => true]);
        EventPhoto::create(['event_id' => $event->id, 'guest_name' => 'Gus', 'photo_url' => 'photo_abc.jpg', 'is_approved' => true]);

        $card = $this->card($event, $role, null, true);
        Event::where('id', $event->id)->update(['event_password' => null]);
        $open = $this->card($event, $role, null, true);
        Event::where('id', $event->id)->update(['event_password' => 'open sesame']);

        $this->assertTrue($card['is_password_protected']);
        foreach (['short_description', 'venue_name', 'venue_dir', 'venue_guest_url', 'ticket_price', 'registration_url', 'coupon_code', 'coupon_discount_label', 'wording'] as $key) {
            $this->assertNull($card[$key], $key);
        }
        foreach (['talent', 'videos', 'recent_comments', 'photos', 'polls', 'parts', 'custom_field_values'] as $key) {
            $this->assertSame([], $card[$key], $key);
        }
        foreach (array_keys($open) as $key) {
            if (str_contains($key, 'image') || str_contains($key, 'flyer')) {
                $this->assertNull($card[$key], $key);
            }
        }
        $this->assertSame($open['name'], $card['name'], 'the name is still shown');
        foreach (['talent', 'videos', 'recent_comments', 'photos', 'polls', 'parts', 'custom_field_values'] as $key) {
            $this->assertNotEmpty($open[$key], "{$key}: the open card has it, so the locked one leaving it out means something");
        }
        $this->assertNotNull($open['venue_guest_url'], 'the open card links the venue');
    }

    public function test_an_open_card_keeps_what_a_locked_one_leaves_out(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $event = $this->createEvent($role, ['short_description' => 'An open night', 'ticket_price' => 20, 'registration_url' => 'https://tickets.example.org/night']);
        $this->attach($event, $this->createRole($this->createOwner(), 'talent', ['name' => 'The Act']), true);
        EventPoll::create(['event_id' => $event->id, 'question' => 'Q?', 'options' => ['A'], 'is_active' => true]);

        $card = $this->card($event, $role, null, true);

        $this->assertFalse($card['is_password_protected']);
        $this->assertSame('An open night', $card['short_description']);
        $this->assertNotEmpty($card['talent']);
        $this->assertNotEmpty($card['polls']);
    }
}
