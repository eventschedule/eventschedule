<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\GalleryImage;
use App\Models\ParticipantBooking;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Services\Media\ImageUtils;
use App\Services\Participants\ParticipantBookings;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the event form's two doors (EventController::store() and update()) save beside the event
 * itself, after SaveEvent: the polls typed on the form, the agenda's AI prompt and the schedule's
 * default for it, and what each door answers. Written before those steps leave the doors
 * (docs/REFACTOR_PLAN.md, lane 14i), against the code as it was.
 *
 * The two doors are not copies of each other, and the differences are pinned as they are: a new
 * event's polls are numbered from 0 and never looked up by hash; an update's are matched by hash
 * (a hash that is not this event's poll is dropped, not created) and new ones are numbered after
 * the highest; a new event keeps an agenda prompt only when it is filled, an update writes
 * whatever was sent, an empty one included.
 *
 * A question is trimmed and then cut to 500 characters with Str::limit(), which appends "..." and
 * so makes 503, one more than the column holds: a hand-built post of a longer question fails the
 * save with a 500 after the event is stored (the form's field has maxlength="500", so the form
 * itself cannot send one). Left for the owner; pinned here only up to 500.
 */
class EventFormDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);
    }

    private function poll(string $question, array $options, array $extra = []): array
    {
        return $extra + ['question' => $question, 'options' => json_encode($options)];
    }

    /** @return array<int, array<string, mixed>> */
    private function pollsOf(Event $event): array
    {
        return EventPoll::where('event_id', $event->id)->orderBy('id')->get()
            ->map(fn (EventPoll $p) => [$p->question, $p->options, $p->sort_order, $p->allow_user_options, $p->require_option_approval])
            ->all();
    }

    public function test_a_new_event_keeps_the_first_five_polls_that_have_a_question_and_two_options(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->postCreateEvent($owner, $role, ['polls' => [
            $this->poll('  First?  ', [' a ', '', 'b', '  '], ['allow_user_options' => '1', 'require_option_approval' => '0']),
            $this->poll('', ['a', 'b']),
            $this->poll('One option', ['a']),
            $this->poll('  '.str_repeat('q', 500).'  ', range(1, 12), ['allow_user_options' => '0', 'require_option_approval' => 'yes']),
            $this->poll('Fifth', ['x', 'y']),
            $this->poll('Sixth', ['x', 'y']),
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $polls = $this->pollsOf($this->latestEvent());

        $this->assertSame([
            ['First?', ['a', 'b'], 0, true, false],
            [str_repeat('q', 500), array_map('strval', range(1, 10)), 1, false, true],
            ['Fifth', ['x', 'y'], 2, false, false],
        ], $polls, 'five looked at, the unusable ones skipped, numbered from 0 among those kept');
    }

    public function test_a_new_event_on_a_free_schedule_keeps_no_poll(): void
    {
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner, 'talent');
        $this->assertFalse($free->fresh()->isPro());

        $this->postCreateEvent($owner, $free, ['polls' => [$this->poll('Q', ['a', 'b'])]])->assertRedirect();

        $this->assertSame([], $this->pollsOf($this->latestEvent()));
    }

    public function test_a_new_event_never_looks_a_poll_up_by_hash(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $other = $this->createEvent($role);
        $theirs = EventPoll::create(['event_id' => $other->id, 'question' => 'Theirs', 'options' => ['a', 'b'], 'sort_order' => 3]);

        $this->postCreateEvent($owner, $role, ['polls' => [
            $this->poll('Mine', ['a', 'b'], ['hash' => UrlUtils::encodeId($theirs->id)]),
        ]])->assertRedirect();

        $this->assertSame([['Mine', ['a', 'b'], 0, false, false]], $this->pollsOf($this->latestEvent()));
        $this->assertSame('Theirs', $theirs->fresh()->question);
    }

    public function test_an_update_edits_its_own_polls_by_hash_and_numbers_new_ones_after_the_highest(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $open = EventPoll::create(['event_id' => $event->id, 'question' => 'Open', 'options' => ['a', 'b'], 'sort_order' => 4]);
        $voted = EventPoll::create(['event_id' => $event->id, 'question' => 'Voted', 'options' => ['a', 'b'], 'sort_order' => 7]);
        EventPollVote::create(['event_poll_id' => $voted->id, 'user_id' => $owner->id, 'option_index' => 0, 'event_date' => '']);
        $foreign = EventPoll::create(['event_id' => $this->createEvent($role)->id, 'question' => 'Foreign', 'options' => ['a', 'b'], 'sort_order' => 1]);

        $this->putUpdateEvent($owner, $role, $event, ['polls' => [
            $this->poll(' Open now ', ['c', 'd', 'e'], ['hash' => UrlUtils::encodeId($open->id), 'allow_user_options' => '1', 'require_option_approval' => '1']),
            $this->poll('Voted now', ['x', 'y'], ['hash' => UrlUtils::encodeId($voted->id)]),
            $this->poll('Not mine', ['x', 'y'], ['hash' => UrlUtils::encodeId($foreign->id)]),
            $this->poll('New one', [' x ', '', 'y'], ['allow_user_options' => '1', 'require_option_approval' => '1']),
            $this->poll('Too few', ['x'], ['hash' => UrlUtils::encodeId($open->id)]),
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([
            ['Open now', ['c', 'd', 'e'], 4, true, true],
            ['Voted now', ['a', 'b'], 7, false, false],
            ['New one', ['x', 'y'], 8, true, true],
        ], $this->pollsOf($event), 'a poll with votes keeps its options; a hash that is not this event\'s is neither edited nor created');

        $this->putUpdateEvent($owner, $role, $event, ['polls' => [
            $this->poll('Open again', range(1, 12), ['hash' => UrlUtils::encodeId($open->id), 'allow_user_options' => '0', 'require_option_approval' => '0']),
            $this->poll('', ['p', 'q'], ['hash' => UrlUtils::encodeId($voted->id)]),
        ]])->assertRedirect();

        $this->assertSame(['Open again', array_map('strval', range(1, 10)), 4, false, false], $this->pollsOf($event)[0], 'ten options at most; "0" is off');
        $this->assertSame('Voted now', $voted->fresh()->question, 'no question: skipped');
        $this->assertSame('Foreign', $foreign->fresh()->question);
    }

    /**
     * A question longer than its column was cut to 500 characters with "..." after them, which the
     * column refused: a 500, after the event had been saved.
     */
    public function test_a_question_is_cut_to_the_500_characters_it_is_kept_in(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $long = str_repeat('שאלה?', 120);

        $this->postCreateEvent($owner, $role, ['polls' => [$this->poll($long, ['a', 'b'])]])->assertRedirect()->assertSessionHasNoErrors();
        $event = $this->latestEvent();
        $this->assertSame(mb_substr($long, 0, 500), $this->pollsOf($event)[0][0]);

        $poll = EventPoll::where('event_id', $event->id)->sole();
        $this->putUpdateEvent($owner, $role, $event, ['polls' => [
            $this->poll(str_repeat('q', 600), ['a', 'b'], ['hash' => UrlUtils::encodeId($poll->id)]),
            $this->poll(str_repeat('n', 600), ['a', 'b']),
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([str_repeat('q', 500), str_repeat('n', 500)], array_column($this->pollsOf($event), 0));
    }

    /** Five polls on one event, as the page's own poll button allows, however many saves add them. */
    public function test_an_update_adds_polls_up_to_five_in_all(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        foreach (range(1, 4) as $n) {
            EventPoll::create(['event_id' => $event->id, 'question' => "Stored $n", 'options' => ['a', 'b'], 'sort_order' => $n]);
        }
        $first = EventPoll::where('event_id', $event->id)->orderBy('id')->first();

        $save = fn () => $this->putUpdateEvent($owner, $role, $event, ['polls' => [
            $this->poll('New 1', ['a', 'b']),
            $this->poll('New 2', ['a', 'b']),
            $this->poll('Stored 1, edited', ['a', 'b'], ['hash' => UrlUtils::encodeId($first->id)]),
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $save();
        $this->assertSame(['Stored 1, edited', 'Stored 2', 'Stored 3', 'Stored 4', 'New 1'], array_column($this->pollsOf($event), 0), 'one was free, and an edit needs none');

        $save();
        $this->assertCount(5, $this->pollsOf($event));
    }

    public function test_an_update_numbers_the_first_poll_of_an_event_with_none_from_one(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $this->putUpdateEvent($owner, $role, $event, ['polls' => [
            $this->poll('A', ['x', 'y']), $this->poll('B', ['x', 'y']),
        ]])->assertRedirect();

        $this->assertSame([['A', ['x', 'y'], 1, false, false], ['B', ['x', 'y'], 2, false, false]], $this->pollsOf($event));
    }

    public function test_an_update_looks_at_five_polls_at_most_and_none_on_a_free_schedule(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $this->putUpdateEvent($owner, $role, $event, ['polls' => array_map(fn ($n) => $this->poll("P$n", ['x', 'y']), range(1, 6))])->assertRedirect();
        $this->assertSame(['P1', 'P2', 'P3', 'P4', 'P5'], array_column($this->pollsOf($event), 0));

        $free = $this->createFreeRole($owner, 'talent');
        $freeEvent = $this->createEvent($free, ['creator_role_id' => $free->id]);
        $this->putUpdateEvent($owner, $free, $freeEvent, ['polls' => [$this->poll('Q', ['a', 'b'])]])->assertRedirect();
        $this->assertSame([], $this->pollsOf($freeEvent));
    }

    public function test_a_new_event_keeps_an_agenda_prompt_only_when_one_is_filled(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['agenda_ai_prompt' => 'Schedule default']);

        $this->postCreateEvent($owner, $role, ['name' => 'With', 'agenda_ai_prompt' => 'Read the set list'])->assertRedirect();
        $this->assertSame('Read the set list', Event::where('name', 'With')->value('agenda_ai_prompt'));

        $this->postCreateEvent($owner, $role, ['name' => 'Blank', 'agenda_ai_prompt' => ''])->assertRedirect();
        $this->assertNull(Event::where('name', 'Blank')->value('agenda_ai_prompt'));

        $this->assertSame('Schedule default', DB::table('roles')->where('id', $role->id)->value('agenda_ai_prompt'), 'no default asked for');
    }

    public function test_an_update_writes_the_agenda_prompt_it_was_sent_even_an_empty_one(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'agenda_ai_prompt' => 'Old prompt']);

        $this->putUpdateEvent($owner, $role, $event)->assertRedirect();
        $this->assertSame('Old prompt', $event->fresh()->agenda_ai_prompt, 'not sent: kept');

        $this->putUpdateEvent($owner, $role, $event, ['agenda_ai_prompt' => 'New prompt'])->assertRedirect();
        $this->assertSame('New prompt', $event->fresh()->agenda_ai_prompt);

        $this->putUpdateEvent($owner, $role, $event, ['agenda_ai_prompt' => ''])->assertRedirect();
        $this->assertNull($event->fresh()->agenda_ai_prompt, 'sent empty: cleared');
    }

    public function test_either_door_makes_the_prompt_the_schedules_default_when_asked(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['agenda_ai_prompt' => 'Before']);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $this->postCreateEvent($owner, $role, ['agenda_ai_prompt' => 'From a new event', 'save_ai_prompt_default' => '1'])->assertRedirect();
        $this->assertSame('From a new event', DB::table('roles')->where('id', $role->id)->value('agenda_ai_prompt'));

        $this->putUpdateEvent($owner, $role, $event, ['agenda_ai_prompt' => 'From an update', 'save_ai_prompt_default' => '1'])->assertRedirect();
        $this->assertSame('From an update', DB::table('roles')->where('id', $role->id)->value('agenda_ai_prompt'));

        $this->putUpdateEvent($owner, $role, $event, ['agenda_ai_prompt' => 'Not the default', 'save_ai_prompt_default' => '0'])->assertRedirect();
        $this->assertSame('From an update', DB::table('roles')->where('id', $role->id)->value('agenda_ai_prompt'));
    }

    public function test_an_update_answers_with_the_month_of_the_event_and_the_saved_message(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $this->putUpdateEvent($owner, $role, $event, ['starts_at' => '2027-03-10 20:00:00'])
            ->assertRedirect($this->adminCalendarUrl($role, 3, 2027))
            ->assertSessionHas('message', __('messages.event_updated'));

        $this->putUpdateEvent($owner, $role, $event, ['starts_at' => '2027-03-10 20:00:00', 'notify_attendees' => '1'])
            ->assertSessionHas('message', __('messages.saved_without_notifying'));
    }

    public function test_a_new_event_answers_with_its_month_the_created_message_and_a_line_with_its_link(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $this->createEvent($role, ['user_id' => $owner->id]);

        $response = $this->postCreateEvent($owner, $role, ['name' => 'Second night', 'starts_at' => '2027-05-02 20:00:00'])
            ->assertRedirect($this->adminCalendarUrl($role, 5, 2027))
            ->assertSessionHas('message', __('messages.event_created'))
            ->assertSessionMissing('first_event_created');

        $event = $this->latestEvent();
        $created = $response->getSession()->get('event_created');
        $this->assertSame('Second night', $created['name']);
        $this->assertFalse($created['is_draft']);
        $this->assertNotNull($created['url']);
        $this->assertStringEndsWith('/'.UrlUtils::encodeId($event->id), parse_url($created['edit_url'], PHP_URL_PATH) ?? '');
        $this->assertFalse($created['has_location']);
        $this->assertFalse($created['has_tickets']);
    }

    public function test_a_new_internal_event_gets_no_panel_and_a_draft_one_no_link(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $this->createEvent($role, ['user_id' => $owner->id]);

        $this->postCreateEvent($owner, $role, ['name' => 'Staff only', 'is_internal' => '1'])
            ->assertSessionMissing('event_created')->assertSessionMissing('first_event_created');

        $draft = $this->postCreateEvent($owner, $role, ['name' => 'Not yet', 'is_draft' => '1'])->getSession()->get('event_created');
        $this->assertTrue($draft['is_draft']);
        $this->assertNull($draft['url']);
    }

    public function test_a_first_event_gets_the_first_event_panel(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $first = $this->postCreateEvent($owner, $role, ['name' => 'Opening', 'is_draft' => '1', 'event_url' => 'https://meet.example.org/x'])
            ->assertSessionMissing('event_created')
            ->getSession()->get('first_event_created');

        $event = $this->latestEvent();
        $this->assertSame('Opening', $first['name']);
        $this->assertTrue($first['has_location'], 'an online event has a place');
        $this->assertTrue($first['is_draft']);
        $this->assertNull($first['url']);
        $this->assertSame(route('event.publish', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), $first['publish_url']);
    }

    public function test_a_first_event_that_is_internal_gets_no_panel(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->postCreateEvent($owner, $role, ['name' => 'Staff only', 'is_internal' => '1'])
            ->assertSessionMissing('first_event_created')
            ->assertSessionMissing('event_created');
    }

    public function test_a_new_event_goes_onto_the_picked_curators_as_the_person_saving_and_an_update_does_not(): void
    {
        $owner = $this->createOwner();
        $mine = $this->createCurator($owner, ['accept_requests' => true, 'require_approval' => true]);
        $role = $this->createRole($owner, 'talent', ['default_curator_ids' => [$mine->id]]);

        $this->postCreateEvent($owner, $role, ['name' => 'Pushed'])->assertRedirect();
        $pivot = DB::table('event_role')->where('event_id', $this->latestEvent()->id)->where('role_id', $mine->id)->first();
        $this->assertSame(1, (int) $pivot?->is_accepted, 'accepted: the person saving runs the curator');

        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $this->putUpdateEvent($owner, $role, $event)->assertRedirect();
        $this->assertFalse(DB::table('event_role')->where('event_id', $event->id)->where('role_id', $mine->id)->exists());
    }

    public function test_a_new_event_clears_the_pending_request_and_an_update_leaves_it(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $pending = ['pending_request' => 'curator', 'pending_request_allow_guest' => true, 'pending_request_form' => 'booking'];

        $this->withSession($pending)->putUpdateEvent($owner, $role, $event)
            ->assertSessionHas('pending_request', 'curator')
            ->assertSessionHas('pending_request_allow_guest', true)
            ->assertSessionHas('pending_request_form', 'booking');

        $this->withSession($pending)->postCreateEvent($owner, $role)
            ->assertSessionMissing('pending_request')
            ->assertSessionMissing('pending_request_allow_guest')
            ->assertSessionMissing('pending_request_form');
    }

    /** A talent schedule nobody runs, as the Participants tab links by name. */
    private function placeholder(string $name): Role
    {
        $role = new Role;
        $role->subdomain = 'act'.strtolower(Str::random(10));
        $role->type = 'talent';
        $role->name = $name;
        $role->timezone = 'America/New_York';
        $role->save();

        return $role->fresh();
    }

    public function test_an_update_links_a_booking_by_name_only_to_a_participant_new_to_the_event(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id]);
        $old = $this->placeholder('Old Act');
        $event->roles()->attach($old->id, ['is_accepted' => true]);
        $oldBooking = ParticipantBookings::createByName($venue, 'Old Act');

        $this->putUpdateEvent($owner, $venue, $event, [
            'members' => [UrlUtils::encodeId($old->id) => ['name' => 'Old Act']],
            'members_submitted' => '1',
        ])->assertRedirect();

        $this->assertTrue($event->roles()->where('roles.id', $old->id)->exists(), 'still on the event');
        $this->assertNull($oldBooking->fresh()->participant_id, 'on the event before the save: not linked by name');
    }

    public function test_a_picked_booking_the_participant_already_has_details_for_stays_and_is_said(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id]);
        $act = $this->placeholder('The Band');
        $event->roles()->attach($act->id, ['is_accepted' => null]);
        $this->followRole($owner, $act);
        ParticipantBookings::forParticipant($venue, $act);
        ParticipantBookings::createByName($venue, 'The Band');
        $picked = ParticipantBookings::createByName($venue, 'The Band');

        $this->putUpdateEvent($owner, $venue, $event, [
            'members' => [ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($picked->id) => ['name' => 'The Band']],
            'members_submitted' => '1',
        ])->assertRedirect()
            ->assertSessionHas('warning', __('messages.participant_booking_kept_unlinked', ['name' => 'The Band']));

        $this->assertNull($picked->fresh()->participant_id);
        $this->assertSame(1, ParticipantBooking::where('participant_id', $act->id)->count());
    }

    private function galleryImage(Role $role, $user, array $attrs): GalleryImage
    {
        $filename = 'gallery_'.strtolower(Str::random(32)).'.jpg';
        Storage::put(ImageUtils::storagePathFor($filename), 'bytes');

        return GalleryImage::create($attrs + [
            'role_id' => $role->id,
            'user_id' => $user->id,
            'filename' => $filename,
            'width' => 1200,
            'height' => 800,
        ]);
    }

    public function test_an_update_keeps_a_gallery_photo_its_form_was_never_shown(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $shown = $this->galleryImage($role, $owner, ['event_id' => $event->id, 'sort_order' => 0]);
        $addedSince = $this->galleryImage($role, $owner, ['event_id' => $event->id, 'sort_order' => 1]);

        $this->putUpdateEvent($owner, $role, $event, [
            'gallery_images' => json_encode([['id' => UrlUtils::encodeId($shown->id)]]),
            'gallery_known_ids' => json_encode([UrlUtils::encodeId($shown->id)]),
        ])->assertRedirect();

        $this->assertNotNull($addedSince->fresh(), 'a photo the form did not know of is not removed as unlisted');
    }

    public function test_the_gallery_is_saved_against_the_plan_of_the_schedule_that_owns_the_event(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner, 'talent');
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($free, ['creator_role_id' => $free->id]);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $draft = $this->galleryImage($free, $owner, ['draft_token' => 'abcdefabcdefabcdefabcdefabcdef12']);

        $this->putUpdateEvent($owner, $venue, $event, [
            'gallery_images' => json_encode([['id' => UrlUtils::encodeId($draft->id)]]),
            'gallery_draft_token' => 'abcdefabcdefabcdefabcdefabcdef12',
        ])->assertRedirect();

        $this->assertNotSame($event->id, $draft->fresh()?->event_id, 'a Free owner adds no photo, from whichever schedule it is saved');
    }

    public function test_a_new_event_at_a_venue_or_with_sign_ups_says_so_in_its_line(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $this->createEvent($venue, ['user_id' => $owner->id]);

        $atVenue = $this->postCreateEvent($owner, $venue, ['name' => 'Here'])->getSession()->get('event_created');
        $this->assertTrue($atVenue['has_location'], 'an event made on a venue is at it');

        $role = $this->createRole($owner, 'talent');
        $rsvp = $this->postCreateEvent($owner, $role, ['name' => 'Sign up', 'rsvp_enabled' => '1'])->getSession()->get('event_created');
        $this->assertTrue($rsvp['has_tickets'], 'sign-ups count as tickets');

        $elsewhere = $this->postCreateEvent($owner, $role, ['name' => 'Elsewhere', 'registration_url' => 'https://tickets.example.org/x'])->getSession()->get('event_created');
        $this->assertTrue($elsewhere['has_tickets'], 'tickets elsewhere count too');
    }

    public function test_a_new_event_saves_its_tickets_as_a_preset_of_its_schedule_when_asked(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $this->postCreateEvent($owner, $role, [
            'ticket_panel' => 'full', 'tickets_enabled' => 1, 'ticket_currency_code' => 'EUR', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Entry', 'price' => 7]],
            'save_ticket_preset' => 1, 'ticket_preset_name' => 'Door price', 'ticket_preset_default' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $preset = TicketPreset::where('role_id', $role->id)->sole();
        $this->assertSame('Door price', $preset->name);
        $this->assertTrue((bool) $preset->is_default);
        $this->assertSame('Entry', $preset->settings['tickets'][0]['type'] ?? null, 'the tickets the save stored');
    }

    public function test_a_new_event_links_a_booking_by_name_to_a_participant_it_brought(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $booking = ParticipantBookings::createByName($venue, 'Fresh Act');

        $this->postCreateEvent($owner, $venue, [
            'members' => ['new_1' => ['name' => 'Fresh Act']],
            'members_submitted' => '1',
        ])->assertRedirect();

        $act = Role::where('type', 'talent')->where('name', 'Fresh Act')->sole();
        $this->assertSame($act->id, $booking->fresh()->participant_id);
    }

    public function test_a_new_events_gallery_is_published_with_its_panel_or_refused_with_its_message(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $this->createEvent($role, ['user_id' => $owner->id]);
        $draft = $this->galleryImage($role, $owner, ['draft_token' => 'abcdefabcdefabcdefabcdefabcdef12']);

        $this->postCreateEvent($owner, $role, [
            'name' => 'Pictured',
            'gallery_images' => json_encode([['id' => UrlUtils::encodeId($draft->id)]]),
            'gallery_draft_token' => 'abcdefabcdefabcdefabcdefabcdef12',
        ])->assertRedirect()->assertSessionHas('gallery_published', fn ($flash) => $flash['count'] === 1);

        $this->postCreateEvent($owner, $role, [
            'name' => 'Pruned',
            'gallery_images' => json_encode([['id' => UrlUtils::encodeId(999999)]]),
            'gallery_draft_token' => 'abcdefabcdefabcdefabcdefabcdef12',
        ])->assertRedirect()->assertSessionHas('error')->assertSessionMissing('message');
    }
}
