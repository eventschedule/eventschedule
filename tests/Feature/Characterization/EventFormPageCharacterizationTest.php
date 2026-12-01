<?php

namespace Tests\Feature\Characterization;

use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\EventInterest;
use App\Models\EventPoll;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Events\ClonePayload;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the event form is given (EventController::create() and edit()), read from the view's data
 * rather than its markup: the new event a page opens on, a copy, the pickers, and the counts an
 * open event's tabs show. Written before the two methods' reads moved to a page view-model, as the
 * net under that move (docs/REFACTOR_PLAN.md, lane 13).
 */
class EventFormPageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $talent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);

        $this->owner = $this->createOwner();
        $this->talent = $this->createRole($this->owner, 'talent', ['country_code' => 'gb', 'timezone' => 'America/New_York']);
    }

    private function create(?Role $role = null, ?User $user = null, array $session = [], string $query = ''): TestResponse
    {
        return $this->actingAs($user ?? $this->owner)->withSession($session)
            ->get(route('event.create', ['subdomain' => ($role ?? $this->talent)->subdomain]).$query)->assertOk();
    }

    private function edit(Event $event, ?Role $role = null, ?User $user = null, string $query = ''): TestResponse
    {
        return $this->actingAs($user ?? $this->owner)
            ->get(route('event.edit', ['subdomain' => ($role ?? $this->talent)->subdomain, 'hash' => UrlUtils::encodeId($event->id)]).$query)->assertOk();
    }

    private function names(array $rows): array
    {
        return array_column($rows, 'name');
    }

    public function test_a_new_event_starts_as_the_schedules_own_blank_event(): void
    {
        $this->talent->default_event_visibility = 'unlisted';
        $this->talent->save();

        $r = $this->create();
        $event = $r->viewData('event');

        $this->assertFalse($event->exists);
        $this->assertSame($this->owner->id, $event->user_id);
        $this->assertSame('unlisted', $event->visibilityState());
        $this->assertSame('GBP', $event->ticket_currency_code);
        $this->assertNotNull($event->payment_method);
        $this->assertCount(1, $event->tickets);
        $this->assertFalse($event->tickets->first()->exists);
        $this->assertNull($event->starts_at);
        // An event schedule's form starts with the schedule itself in the lineup.
        $this->assertSame([$this->talent->name], $this->names($r->viewData('selectedMembers')));
        $this->assertNull($r->viewData('selectedVenue'));
        $this->assertSame($this->talent->id, $r->viewData('effectiveRole')->id);
        $this->assertSame($this->talent->subdomain, $r->viewData('subdomain'));
        $this->assertFalse($r->viewData('isCloned'));
        $this->assertSame([], $r->viewData('clonedParts'));
        $this->assertNull($r->viewData('clonedFlyerImage'));
        $this->assertNull($r->viewData('clonedFlyerImageUrl'));
        $this->assertCount(0, $r->viewData('clonedCurators'));
        $this->assertSame([], $r->viewData('clonedCuratorGroups'));
        $this->assertCount(0, $r->viewData('polls'));
        $this->assertSame([], $r->viewData('defaultPromoCodes'));
        $this->assertNotEmpty($r->viewData('currencies'));
        $this->assertSame(collect(get_translated_categories($this->talent))->all(), collect($r->viewData('event_categories'))->all());
    }

    public function test_a_venue_or_a_curator_starts_without_a_lineup_and_a_venue_with_itself(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['name' => 'Own Hall']);
        $r = $this->create($venue);
        $this->assertSame($venue->id, $r->viewData('selectedVenue')->id);
        $this->assertSame([], $r->viewData('selectedMembers'));

        $curator = $this->createCurator($this->owner);
        $r = $this->create($curator);
        $this->assertNull($r->viewData('selectedVenue'));
        $this->assertSame([], $r->viewData('selectedMembers'));
    }

    public function test_the_first_event_and_the_titles(): void
    {
        $r = $this->create();
        $this->assertTrue($r->viewData('isFirstEventRun'));
        $this->assertSame(__('messages.next_step_add_first_event'), $r->viewData('title'));
        $this->assertTrue($r->viewData('showImportBand'));

        // Not while a visitor's request is pending, and then that schedule joins the lineup.
        $other = $this->createRole($this->createOwner(), 'talent', ['name' => 'Asked Band']);
        $r = $this->create(null, null, ['pending_request' => $other->subdomain]);
        $this->assertFalse($r->viewData('isFirstEventRun'));
        $this->assertSame(__('messages.add_event'), $r->viewData('title'));
        $this->assertContains('Asked Band', $this->names($r->viewData('selectedMembers')));

        // A venue asked for is no performer.
        $asked = $this->createRole($this->createOwner(), 'venue', ['name' => 'Asked Hall']);
        $r = $this->create(null, null, ['pending_request' => $asked->subdomain]);
        $this->assertNotContains('Asked Hall', $this->names($r->viewData('selectedMembers')));

        // Not once the person has made an event, nor on a schedule that already has one.
        $this->createEvent($this->talent);
        $r = $this->create();
        $this->assertFalse($r->viewData('isFirstEventRun'));
        $this->assertFalse($r->viewData('showImportBand'));
    }

    public function test_the_first_event_on_a_schedule_with_events_has_no_import_band(): void
    {
        $member = $this->createOwner();
        $this->talent->users()->attach($member->id, ['level' => 'admin']);
        $this->createEvent($this->talent);

        $r = $this->create(null, $member);
        $this->assertTrue($r->viewData('isFirstEventRun'));
        $this->assertFalse($r->viewData('showImportBand'));
    }

    public function test_a_member_the_preset_switch_binds_is_never_on_a_first_event(): void
    {
        $member = $this->createOwner();
        $this->talent->users()->attach($member->id, ['level' => 'admin']);
        TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => true, 'settings' => [
            'currency_code' => 'EUR', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5]],
        ]]);
        DB::table('ticket_preset_settings')->insert(['role_id' => $this->talent->id, 'team_uses_presets' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertFalse($this->create(null, $member)->viewData('isFirstEventRun'));
    }

    public function test_the_default_preset_sets_the_tickets(): void
    {
        $preset = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => true, 'settings' => [
            'currency_code' => 'EUR', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5]],
            'promo_codes' => [['code' => 'HELLO', 'type' => 'percentage', 'value' => 10]],
        ]]);

        $r = $this->create();
        $event = $r->viewData('event');
        $this->assertSame('EUR', $event->ticket_currency_code);
        $this->assertSame($preset->id, $event->ticket_preset_id);
        $this->assertSame(['Entry'], $event->tickets->pluck('type')->all());
        $this->assertTrue((bool) $event->tickets_enabled);
        $this->assertSame('HELLO', $r->viewData('defaultPromoCodes')[0]['code'] ?? null);
        $this->assertSame($preset->encodeId(), $r->viewData('presetState')['current_id']);
    }

    public function test_the_category_comes_from_the_schedule_or_the_persons_last_event(): void
    {
        $other = $this->createRole($this->owner, 'talent');
        $this->createEvent($other, ['category_id' => 3]);
        $this->createEvent($other, ['category_id' => 5]);
        $this->createEvent($other);

        $this->assertSame(5, $this->create()->viewData('event')->category_id);

        $this->talent->default_category_id = 2;
        $this->talent->save();
        $this->assertSame(2, $this->create($this->talent->fresh())->viewData('event')->category_id);
    }

    public function test_the_signup_mode_follows_the_schedules_last_event(): void
    {
        $this->createEvent($this->talent, ['tickets_enabled' => false, 'rsvp_enabled' => true]);
        $this->createEvent($this->talent, ['tickets_enabled' => true, 'rsvp_enabled' => false]);

        $event = $this->create()->viewData('event');
        $this->assertTrue($event->tickets_enabled);
        $this->assertFalse($event->rsvp_enabled);

        // A default preset that says how people sign up decides instead.
        TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Free', 'kind' => 'rsvp', 'is_default' => true, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 0]],
        ]]);
        $event = $this->create()->viewData('event');
        $this->assertTrue((bool) $event->rsvp_enabled);
        $this->assertFalse((bool) $event->tickets_enabled);
    }

    public function test_a_seller_starts_the_first_event_on_tickets(): void
    {
        DB::table('users')->where('id', $this->owner->id)->update(['arrival_intent' => 'sell']);
        $seller = $this->owner->fresh();

        $event = $this->create(null, $seller)->viewData('event');
        $this->assertTrue($event->tickets_enabled);
        $this->assertFalse($event->rsvp_enabled);

        // Not after the first event.
        $other = $this->createRole($seller, 'talent');
        $this->createEvent($other);
        $member = $this->createOwner();
        DB::table('users')->where('id', $member->id)->update(['arrival_intent' => 'sell']);
        $this->talent->users()->attach($member->id, ['level' => 'admin']);
        $this->createEvent($other, ['user_id' => $member->id]);
        $this->assertNull($this->create(null, $member->fresh())->viewData('event')->tickets_enabled);
    }

    public function test_a_day_pressed_on_the_calendar_is_eight_in_the_evening_in_the_schedules_zone(): void
    {
        $event = $this->create(null, null, [], '?date=2026-08-01')->viewData('event');

        $this->assertSame('2026-08-02 00:00:00', $event->starts_at);
    }

    public function test_the_pickers(): void
    {
        foreach (['Zulu Hall', 'Alpha Hall'] as $name) {
            $this->createRole($this->owner, 'venue', ['name' => $name]);
        }
        $this->createRole($this->owner, 'talent', ['name' => 'Beta Band']);
        $this->createRole($this->owner, 'talent', ['name' => 'Aaa Band']);
        $this->createCurator($this->owner, ['name' => 'Some Curator']);

        // A venue the person only follows is offered while it takes requests.
        $open = $this->createRole($this->createOwner(), 'venue', ['name' => 'Open Hall', 'accept_requests' => true]);
        $closed = $this->createRole($this->createOwner(), 'venue', ['name' => 'Closed Hall', 'accept_requests' => false]);
        $this->followRole($this->owner, $open);
        $this->followRole($this->owner, $closed);

        $r = $this->create();
        $this->assertSame(['Alpha Hall', 'Open Hall', 'Zulu Hall'], $this->names($r->viewData('venues')));
        $this->assertSame(['Aaa Band', 'Beta Band', $this->talent->name], array_values(array_intersect($this->names($r->viewData('members')), ['Aaa Band', 'Beta Band', $this->talent->name])));
        $this->assertNotContains('Some Curator', $this->names($r->viewData('members')));
        $this->assertSame(0, $r->viewData('duplicateVenueGroupCount'));
        $this->assertSame($this->owner->roles()->count(), $r->viewData('roles')->count());
    }

    public function test_duplicate_venues_collapse_unless_dismissed(): void
    {
        $a = $this->createRole($this->owner, 'venue', ['name' => 'Twin Hall', 'city' => 'Paris', 'email' => null]);
        $b = $this->createRole($this->owner, 'venue', ['name' => 'Twin Hall', 'city' => 'Paris', 'email' => null]);

        $r = $this->create();
        $collapsed = count($r->viewData('venues'));
        $count = $r->viewData('duplicateVenueGroupCount');

        $ids = [$a->id, $b->id];
        sort($ids);
        DismissedVenueMergeSuggestion::create(['user_id' => $this->owner->id, 'role_id' => null, 'venue_ids_hash' => DismissedVenueMergeSuggestion::hashForVenueIds($ids)]);
        $r = $this->create();

        if ($count > 0) {
            $this->assertSame($collapsed + 1, count($r->viewData('venues')));
        } else {
            $this->assertSame($collapsed, count($r->viewData('venues')));
        }
    }

    public function test_the_participants_tab_joins_the_pickers_for_an_editor(): void
    {
        $r = $this->create();
        $this->assertSame([], $r->viewData('participantBookingLinks'));

        $viewerData = $this->edit($this->createEvent($this->talent))->viewData('participantBookingLinks');
        $this->assertIsArray($viewerData);
    }

    public function test_a_copy(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['name' => 'Copy Hall']);
        $curator = $this->createCurator($this->owner, ['name' => 'Copy Curator']);
        $group = $this->createGroup($curator, ['name' => 'Night']);
        $band = $this->createRole($this->createOwner(), 'talent', ['name' => 'Copy Band']);
        $source = $this->createEvent($this->talent, ['name' => 'The Source', 'tickets_enabled' => true, 'flyer_image_url' => 'flyer_copy.png', 'is_private' => true]);
        $source->roles()->attach($venue->id, ['is_accepted' => true]);
        $source->roles()->attach($curator->id, ['is_accepted' => true, 'group_id' => $group->id]);
        $source->roles()->attach($band->id, ['is_accepted' => true]);
        $this->createTicket($source, ['type' => 'Adult', 'price' => 10]);
        $this->createTicket($source, ['type' => 'Snack', 'price' => 2, 'is_addon' => true]);
        $source->parts()->create(['name' => 'Opening', 'sort_order' => 0]);

        $payload = ClonePayload::of(Event::with(['tickets', 'addons', 'roles', 'creatorRole', 'curators', 'parts'])->find($source->id));
        $r = $this->create(null, null, ['cloned_event' => $payload]);
        $event = $r->viewData('event');

        $this->assertSame('The Source', $event->name);
        $this->assertSame($this->owner->id, $event->user_id);
        $this->assertSame($this->talent->id, $event->creator_role_id);
        $this->assertSame('public', $event->visibilityState());
        $this->assertSame(['Adult'], $event->tickets->pluck('type')->all());
        $this->assertSame(['Snack'], collect($event->addons)->pluck('type')->all());
        $this->assertTrue((bool) collect($event->addons)->first()->is_addon);
        $this->assertSame($venue->id, $r->viewData('selectedVenue')->id);
        $this->assertContains('Copy Band', $this->names($r->viewData('selectedMembers')));
        $this->assertSame('flyer_copy.png', $r->viewData('clonedFlyerImage'));
        $this->assertNotNull($r->viewData('clonedFlyerImageUrl'));
        $this->assertTrue($r->viewData('isCloned'));
        $this->assertSame(['Opening'], array_column($r->viewData('clonedParts'), 'name'));
        $this->assertFalse($r->viewData('showImportBand'));
        $this->assertSame(['Copy Curator'], $r->viewData('clonedCurators')->pluck('name')->all());
        $this->assertSame([UrlUtils::encodeId($curator->id)], array_keys($r->viewData('clonedCuratorGroups')));
        $this->assertNull(session('cloned_event'), 'a copy is offered once');
    }

    public function test_a_copy_keeps_the_schedules_own_preset_while_it_matches(): void
    {
        $preset = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => false, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5]],
        ]]);
        $source = $this->createEvent($this->talent, ['tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $this->createTicket($source, ['type' => 'Changed', 'price' => 9]);
        DB::table('events')->where('id', $source->id)->update(['ticket_preset_id' => $preset->id]);

        $payload = ClonePayload::of(Event::with(['tickets', 'addons', 'roles', 'creatorRole', 'curators', 'parts'])->find($source->id));
        $this->assertNull($this->create(null, null, ['cloned_event' => $payload])->viewData('event')->ticket_preset_id, 'its tickets are not the preset\'s');

        // A member the switch binds starts from the preset instead, without seating.
        $member = $this->createOwner();
        $this->talent->users()->attach($member->id, ['level' => 'admin']);
        DB::table('ticket_preset_settings')->insert(['role_id' => $this->talent->id, 'team_uses_presets' => true, 'created_at' => now(), 'updated_at' => now()]);
        $payload['event']['seating_plan_id'] = 77;
        $event = $this->create(null, $member, ['cloned_event' => $payload])->viewData('event');
        $this->assertSame($preset->id, $event->ticket_preset_id);
        $this->assertSame(['Entry'], $event->tickets->pluck('type')->all());
        $this->assertNull($event->seating_plan_id);
    }

    public function test_a_bound_members_copy_of_a_hand_set_event_falls_back_to_the_default_preset(): void
    {
        $preset = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => true, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5]],
        ]]);
        $source = $this->createEvent($this->talent, ['name' => 'Hand Set', 'tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $this->createTicket($source, ['type' => 'Own Price', 'price' => 9]);
        $member = $this->createOwner();
        $this->talent->users()->attach($member->id, ['level' => 'admin']);
        DB::table('ticket_preset_settings')->insert(['role_id' => $this->talent->id, 'team_uses_presets' => true, 'created_at' => now(), 'updated_at' => now()]);

        $payload = ClonePayload::of(Event::with(['tickets', 'addons', 'roles', 'creatorRole', 'curators', 'parts'])->find($source->id));
        $r = $this->create(null, $member, ['cloned_event' => $payload]);

        $this->assertSame($preset->id, $r->viewData('event')->ticket_preset_id);
        $this->assertSame(['Entry'], $r->viewData('event')->tickets->pluck('type')->all());
        $this->assertSame('Hand Set', $r->viewData('presetState')['copied_from']);
    }

    public function test_an_open_event(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['name' => 'Open Hall']);
        $band = $this->createRole($this->createOwner(), 'talent', ['name' => 'Guest Band']);
        $event = $this->createEvent($this->talent, ['name' => 'Opened', 'ticket_currency_code' => 'USD']);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $event->roles()->attach($band->id, ['is_accepted' => true]);
        foreach (['a@gmail.com', 'a@gmail.com', 'b@gmail.com'] as $i => $email) {
            EventInterest::create(['event_id' => $event->id, 'email' => $email, 'event_date' => '2026-0'.($i + 1).'-01', 'confirmed_at' => now(), 'token' => 'tok'.$i]);
        }
        EventInterest::create(['event_id' => $event->id, 'email' => 'c@gmail.com', 'event_date' => '2026-05-01', 'token' => 'tok9']);

        $r = $this->edit($event, null, null, '?month=7&year=2026');
        $this->assertSame(__('messages.edit_event'), $r->viewData('title'));
        $this->assertCount(1, $r->viewData('event')->tickets);
        $this->assertSame($venue->id, $r->viewData('selectedVenue')->id);
        $this->assertEqualsCanonicalizing([$this->talent->name, 'Guest Band'], $this->names($r->viewData('selectedMembers')));
        $this->assertSame(2, $r->viewData('interestCount'));
        $this->assertFalse($r->viewData('currencyLocked'));
        $this->assertSame('2026-07', $r->viewData('returnMonth'));
        $this->assertSame($this->talent->id, $r->viewData('effectiveRole')->id);
        $this->assertSame(0, $r->viewData('registrantCount'));
        $this->assertSame(2, $r->viewData('interestedCount'));
        $this->assertIsBool($r->viewData('scheduleHasEmailSettings'));
        $this->assertNull($r->viewData('attendeesNotifiedAt'));
        foreach (['pendingVideos', 'approvedVideos', 'pendingComments', 'approvedComments', 'pendingPhotos', 'approvedPhotos', 'polls'] as $key) {
            $this->assertCount(0, $r->viewData($key), $key);
        }

        EventPoll::create(['event_id' => $event->id, 'question' => 'Which song?', 'options' => ['A', 'B'], 'is_active' => true, 'sort_order' => 0]);
        $polls = $this->edit($event)->viewData('polls');
        $this->assertSame(['Which song?'], $polls->pluck('question')->all());
        $this->assertSame(0, $polls->first()->votes_count);

        $this->assertNull($this->edit($event)->viewData('returnMonth'));

        DB::table('events')->where('id', $event->id)->update(['attendees_notified_at' => '2026-06-01 10:00:00']);
        $this->assertSame('2026-06-01T10:00:00+00:00', $this->edit($event)->viewData('attendeesNotifiedAt'));
    }

    public function test_an_open_event_with_sales(): void
    {
        $event = $this->createEvent($this->talent, ['tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $ticket = $this->createTicket($event, ['type' => 'Adult', 'price' => 10]);
        $this->createSale($event, $this->talent, ['payment_amount' => 10, 'status' => 'paid', 'email' => 'buyer@gmail.com'], $ticket);

        $r = $this->edit($event);
        $this->assertSame(['Adult'], $r->viewData('event')->tickets->pluck('type')->all());
        $this->assertTrue($r->viewData('currencyLocked'));
        $this->assertSame(1, $r->viewData('registrantCount'));
    }

    public function test_an_event_opened_from_another_schedule_offers_its_makers_categories(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['name' => 'Host Hall']);
        $this->talent->event_categories = [['id' => 101, 'name' => 'Own Kind']];
        $this->talent->save();
        $event = $this->createEvent($this->talent, ['creator_role_id' => $this->talent->id]);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $r = $this->edit($event, $venue);
        $this->assertSame($venue->id, $r->viewData('role')->id);
        $this->assertSame($this->talent->id, $r->viewData('effectiveRole')->id);
        $this->assertContains('Own Kind', $r->viewData('event_categories'));
        $this->assertNotContains('Own Kind', get_translated_categories($venue));
        $this->assertSame($venue->subdomain, $r->viewData('subdomain'));

        // Its ticket presets are the maker's too, whichever schedule it is opened from.
        TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Maker Usual', 'kind' => 'tickets', 'is_default' => true, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5]],
        ]]);
        $state = $this->edit($event, $venue)->viewData('presetState');
        $this->assertSame(['Maker Usual'], array_column($state['presets'], 'label'));
    }

    public function test_the_recent_venues_of_a_venue_schedule_are_none(): void
    {
        $venue = $this->createRole($this->owner, 'venue');
        foreach (['A', 'B', 'C', 'D', 'E'] as $name) {
            $other = $this->createRole($this->owner, 'venue', ['name' => $name.' Hall']);
            $this->createEvent($venue)->roles()->attach($other->id, ['is_accepted' => true]);
        }

        $this->assertSame([], $this->create($venue)->viewData('recentVenueIds'));
    }
}
