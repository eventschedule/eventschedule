<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedItem;
use App\Models\EventRole;
use App\Models\Role;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Events\EventProvenance;
use App\Services\Events\LinkRights;
use App\Services\Events\ScheduleForEvent;
use App\Services\Schedules\ScheduleCategories;
use App\View\Events\EventCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The last small groups on App\Models\Event, called directly, where the planted breaks of the nets
 * for moving them out of the model found nothing holding them (REFACTOR_PLAN.md P-B, lane 6c):
 * where an event came from (a feed, a calendar sync, a schedule), which of its schedules answers
 * for it (mail, a visitor's view), its category's name and colour, and which schedule's custom
 * field answers a visitor may read. The feed, calendar, discovery, mail and custom field tests
 * hold the rest.
 */
class EventSmallGroupsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    // -- Where an event came from ----------------------------------------------------------------

    private function feedItem(Role $role, Event $event, string $state): EventFeedItem
    {
        $url = 'https://calendar.example.org/'.uniqid().'.ics';
        $feed = EventFeed::create([
            'role_id' => $role->id,
            'name' => 'Town calendar',
            'url' => $url,
            'url_hash' => EventFeed::hashOf($url),
            'host' => 'calendar.example.org',
            'kind' => EventFeed::KIND_CALENDAR,
            'source_timezone' => 'UTC',
        ]);

        return EventFeedItem::create([
            'event_feed_id' => $feed->id,
            'external_key' => EventFeedItem::keyFor('x'.uniqid()),
            'external_id' => 'x',
            'state' => $state,
            'event_id' => $event->id,
        ]);
    }

    public function test_a_feed_keeps_an_event_while_its_item_is_imported_or_waiting_on_a_decision(): void
    {
        $role = $this->createRole($this->createOwner());
        $made = fn () => tap($this->createEvent($role), fn (Event $e) => DB::table('events')->where('id', $e->id)->update(['import_source' => Event::IMPORT_FEED]))->fresh();

        $imported = $made();
        $item = $this->feedItem($role, $imported, EventFeedItem::STATE_IMPORTED);
        $this->assertTrue((new EventProvenance($imported))->isFromFeed());
        $this->assertSame($item->event_feed_id, (new EventProvenance($imported))->keptByFeed()?->id);

        $deciding = $made();
        $this->feedItem($role, $deciding, EventFeedItem::STATE_DECIDE);
        $this->assertTrue((new EventProvenance($deciding))->isFromFeed());
        $this->assertNotNull((new EventProvenance($deciding))->keptByFeed());

        $dismissed = $made();
        $this->feedItem($role, $dismissed, EventFeedItem::STATE_DISMISSED);
        $this->assertFalse((new EventProvenance($dismissed))->isFromFeed(), 'dismissed from its feed: an event like any other');
        $this->assertNull((new EventProvenance($dismissed))->keptByFeed());

        $handMade = $this->createEvent($role);
        $this->feedItem($role, $handMade, EventFeedItem::STATE_IMPORTED);
        $this->assertFalse((new EventProvenance($handMade->fresh()))->isFromFeed(), 'import_source says no');
        $this->assertNull((new EventProvenance($handMade->fresh()))->keptByFeed());

        $this->assertNull((new EventProvenance((new Event)))->keptByFeed(), 'an event not saved yet');

        // An item whose event was deleted keeps its state with no event_id; an event not saved yet
        // has no id either, and must not be taken for that item's.
        $gone = $this->createEvent($role);
        $this->feedItem($role, $gone, EventFeedItem::STATE_IMPORTED);
        DB::table('event_feed_items')->where('event_id', $gone->id)->update(['event_id' => null]);
        $unsaved = new Event;
        $unsaved->import_source = Event::IMPORT_FEED;
        $this->assertNull((new EventProvenance($unsaved))->keptByFeed(), 'an unsaved event is kept by no feed');
    }

    public function test_a_calendar_sync_copy_is_one_with_a_sync_source_and_no_batch(): void
    {
        $event = new Event;
        $event->creator_role_id = 5;
        $role = new Role;
        $role->id = 5;
        $other = new Role;
        $other->id = 6;

        foreach ([Event::IMPORT_GOOGLE, Event::IMPORT_MICROSOFT, Event::IMPORT_CALDAV] as $source) {
            $event->import_source = $source;
            $event->import_batch = null;
            $this->assertTrue((new EventProvenance($event))->cameFromCalendarSync(), $source);
            $this->assertTrue((new EventProvenance($event))->cameFromCalendarSync($source, $role), $source);
            $this->assertFalse((new EventProvenance($event))->cameFromCalendarSync($source, $other), $source.': another schedule');
            $this->assertFalse((new EventProvenance($event))->cameFromCalendarSync($source === Event::IMPORT_GOOGLE ? Event::IMPORT_CALDAV : Event::IMPORT_GOOGLE), $source.': another provider');

            $event->import_batch = 'batch-1';
            $this->assertFalse((new EventProvenance($event))->cameFromCalendarSync(), $source.': a one-time import');
        }

        $event->import_source = Event::IMPORT_FEED;
        $event->import_batch = null;
        $this->assertFalse((new EventProvenance($event))->cameFromCalendarSync());
        $event->import_source = null;
        $this->assertFalse((new EventProvenance($event))->cameFromCalendarSync());
    }

    private function link(int $id, string $type, ?int $pivotId, $accepted): Role
    {
        $role = new Role;
        $role->id = $id;
        $role->type = $type;
        $role->setRelation('pivot', (object) ['id' => $pivotId, 'is_accepted' => $accepted]);

        return $role;
    }

    public function test_an_event_is_from_its_owner_its_first_schedule_or_an_accepted_venue_or_performer(): void
    {
        $owner = $this->link(1, 'curator', 10, true);
        $event = new Event;
        $event->creator_role_id = 1;
        $event->setRelation('roles', collect([$owner]));
        $this->assertTrue((new EventProvenance($event))->isFromSchedule($owner), 'the owning schedule');

        $first = $this->link(2, 'curator', 20, true);
        $later = $this->link(3, 'curator', 30, true);
        $legacy = new Event;
        $legacy->setRelation('roles', collect([$later, $first]));
        $this->assertTrue((new EventProvenance($legacy))->isFromSchedule($first), 'no owner recorded: the first schedule it was put on');
        $this->assertFalse((new EventProvenance($legacy))->isFromSchedule($later), 'a curator that only lists it');

        $venue = $this->link(4, 'venue', 40, true);
        $talent = $this->link(5, 'talent', 50, null);
        $declined = $this->link(6, 'venue', 60, false);
        $stranger = $this->link(7, 'venue', 70, true);
        $event->setRelation('roles', collect([$owner, $venue, $talent, $declined]));
        $this->assertTrue((new EventProvenance($event))->isFromSchedule($venue), 'an accepted venue');
        $this->assertTrue((new EventProvenance($event))->isFromSchedule($talent), 'a performer not asked yet');
        $this->assertFalse((new EventProvenance($event))->isFromSchedule($declined), 'a venue that declined');
        $this->assertFalse((new EventProvenance($event))->isFromSchedule($stranger), 'not on the event');

        $event->creator_role_id = 99;
        $this->assertFalse((new EventProvenance($event))->isFromSchedule($owner), 'a curator that is not the owner, though first');
    }

    // -- Which of its schedules answers for it ---------------------------------------------------

    private function schedule(string $type, bool $mail, bool $claimed = false): Role
    {
        $role = new class extends Role
        {
            public bool $mail = false;

            public bool $claimed = false;

            public function hasEmailSettings(): bool
            {
                return $this->mail;
            }

            public function isClaimed()
            {
                return $this->claimed;
            }
        };
        $role->type = $type;
        $role->mail = $mail;
        $role->claimed = $claimed;

        return $role;
    }

    private function on(Role ...$roles): Event
    {
        $event = new Event;
        $event->setRelation('roles', collect($roles));

        return $event;
    }

    /** The same schedule on the event, with what its link says. */
    private function linked(int $id, Role $role, mixed $accepted = true, int $rights = LinkRights::RUN_THEN): Role
    {
        $role->id = $id;

        return $role->setRelation('pivot', (new EventRole)->forceFill(['is_accepted' => $accepted, 'gives_rights' => $rights]));
    }

    public function test_mail_goes_through_a_venue_then_its_own_then_any_that_answers_with_settings(): void
    {
        $ownBy = fn (int $id, Role ...$roles) => tap($this->on(...$roles), fn (Event $event) => $event->creator_role_id = $id);

        $talent = $this->linked(1, $this->schedule('talent', true));
        $venue = $this->linked(2, $this->schedule('venue', true));
        $this->assertSame($venue, $ownBy(1, $talent, $venue)->getRoleWithEmailSettings(), 'the venue first');

        $plainVenue = $this->linked(3, $this->schedule('venue', false));
        $this->assertSame($talent, $ownBy(1, $talent, $plainVenue)->getRoleWithEmailSettings(), 'then its own schedule');

        $plain = $this->linked(4, $this->schedule('talent', false));
        $this->assertSame($talent, $ownBy(4, $plain, $plainVenue, $talent)->getRoleWithEmailSettings(), 'then any that answers for it');

        $curator = $this->linked(5, $this->schedule('curator', true));
        $this->assertSame($plain, $ownBy(4, $curator, $plain)->getRoleWithEmailSettings(), 'never a curator that lists it');
        $this->assertSame($curator, $ownBy(5, $plain, $curator)->getRoleWithEmailSettings(), 'a curator\'s own event is its own');

        $this->assertSame($plainVenue, $ownBy(4, $plain, $plainVenue)->getRoleWithEmailSettings(), 'none has settings: the venue');
        $this->assertSame($plain, $ownBy(4, $plain)->getRoleWithEmailSettings(), 'no venue: its own schedule');
        $this->assertNull($this->on()->getRoleWithEmailSettings());
    }

    public function test_a_visitor_sees_it_under_a_claimed_schedule_then_its_claimed_owner_then_the_first(): void
    {
        $unclaimed = $this->schedule('talent', false);
        $claimed = $this->schedule('venue', false, true);
        $this->assertSame($claimed, (new ScheduleForEvent($this->on($unclaimed, $claimed)))->getViewableRole(), 'a claimed schedule first');

        $owner = $this->schedule('curator', false, true);
        $event = $this->on($unclaimed);
        $event->setRelation('creatorRole', $owner);
        $this->assertSame($owner, (new ScheduleForEvent($event))->getViewableRole(), 'then its owner, when claimed');

        $unclaimedOwner = $this->schedule('curator', false);
        $event->setRelation('creatorRole', $unclaimedOwner);
        $this->assertSame($unclaimed, (new ScheduleForEvent($event))->getViewableRole(), 'an owner nobody claimed: the first schedule');

        $none = $this->on();
        $none->setRelation('creatorRole', null);
        $this->assertNull((new ScheduleForEvent($none))->getViewableRole());
    }

    // -- Its category ----------------------------------------------------------------------------

    public function test_a_category_is_named_by_its_owner_then_its_snapshot_then_the_default(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', [
            'event_categories' => [['id' => 100, 'name' => 'Open mic', 'color' => '#112233']],
        ]);
        $event = new Event;
        $event->creator_role_id = $role->id;
        $event->category_id = 100;
        $event->category_name = 'Old name';

        $this->assertSame('Open mic', (new EventCategory($event))->resolveCategoryName(), 'the owner\'s list, read by id');
        $this->assertSame('#112233', (new EventCategory($event))->resolveCategoryColor());

        $loaded = $role->replicate();
        $loaded->id = $role->id;
        $loaded->event_categories = [['id' => 100, 'name' => 'As loaded', 'color' => '#445566']];
        $event->setRelation('creatorRole', $loaded);
        $this->assertSame('As loaded', (new EventCategory($event))->resolveCategoryName(), 'the loaded owner, not a fresh read');
        $this->assertSame('#445566', (new EventCategory($event))->resolveCategoryColor());
        $event->setRelation('creatorRole', $role);

        // An entry with no id reads as id 0, which an event with no category must not pick up.
        $noId = $role->replicate();
        $noId->event_categories = [['name' => 'No id', 'color' => '#778899']];
        $uncategorised = new Event;
        $uncategorised->creator_role_id = $role->id;
        $uncategorised->setRelation('creatorRole', $noId);
        $this->assertNull((new EventCategory($uncategorised))->resolveCategoryColor(), 'no category id: no colour');
        $this->assertNull((new EventCategory($uncategorised))->resolveCategoryName());

        $event->category_id = 101;
        $this->assertSame('Old name', (new EventCategory($event))->resolveCategoryName(), 'not on the owner\'s list: the snapshot');
        $this->assertNull((new EventCategory($event))->resolveCategoryColor());

        $orphan = new Event;
        $orphan->category_id = 1;
        $this->assertSame(config('app.event_categories')[1], (new EventCategory($orphan))->resolveCategoryName(), 'no owner, no snapshot: the default');
        $this->assertNull((new EventCategory($orphan))->resolveCategoryColor());

        $orphan->category_id = 102;
        $this->assertNull((new EventCategory($orphan))->resolveCategoryName());

        $none = new Event;
        $none->category_name = 'Stale';
        $none->creator_role_id = $role->id;
        $this->assertNull((new EventCategory($none))->resolveCategoryName(), 'no category id: no name');
        $this->assertNull((new EventCategory($none))->resolveCategoryColor());
    }

    public function test_a_default_category_is_named_in_the_language_asked_for(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = new Event;
        $event->creator_role_id = $role->id;
        $event->category_id = 1;

        $this->assertNotSame((new EventCategory($event))->resolveCategoryName('en'), (new EventCategory($event))->resolveCategoryName('de'));
        $this->assertSame((new ScheduleCategories($role))->getCategoryName(1, 'de'), (new EventCategory($event))->resolveCategoryName('de'));
    }

    // -- Whose custom field answers a visitor may read -------------------------------------------

    public function test_answers_belong_to_the_schedule_that_wrote_them_else_the_owner(): void
    {
        $writer = new Role;
        $writer->id = 7;
        $owner = new Role;
        $owner->id = 8;
        $event = new Event;
        $event->creator_role_id = 8;

        $this->assertTrue(CustomFieldDisplay::customFieldValuesBelongTo($event, $owner), 'nobody recorded as writer: the owner');
        $this->assertFalse(CustomFieldDisplay::customFieldValuesBelongTo($event, $writer));

        $event->custom_field_values_role_id = 7;
        $this->assertTrue(CustomFieldDisplay::customFieldValuesBelongTo($event, $writer));
        $this->assertFalse(CustomFieldDisplay::customFieldValuesBelongTo($event, $owner), 'the writer wins over the owner');

        $this->assertFalse(CustomFieldDisplay::customFieldValuesBelongTo($event, null));

        $unknown = new Event;
        $this->assertFalse(CustomFieldDisplay::customFieldValuesBelongTo($unknown, $owner), 'nobody recorded: fails closed');
        $this->assertTrue(CustomFieldDisplay::customFieldValuesBelongTo($unknown, $owner, unknownCounts: true), 'unless asked to count it');
        $this->assertFalse(CustomFieldDisplay::customFieldValuesBelongTo($unknown, null, unknownCounts: true));
    }

    public function test_a_visitor_reads_only_the_writers_public_answers_on_pro(): void
    {
        $role = new class extends Role
        {
            public bool $pro = true;

            public function isPro()
            {
                return $this->pro;
            }
        };
        $role->id = 3;
        $role->event_custom_fields = ['room' => ['name' => 'Room'], 'secret' => ['name' => 'Secret', 'private' => true]];

        $event = new Event;
        $event->creator_role_id = 3;
        $event->custom_field_values_role_id = null;
        $event->custom_field_values = ['room' => 'A', 'secret' => 'B'];

        $this->assertSame(['room' => 'A'], CustomFieldDisplay::publicCustomFieldValuesFor($event, $role), 'private answers left out');
        $this->assertSame([], CustomFieldDisplay::publicCustomFieldValuesFor($event, null));

        $role->pro = false;
        $this->assertSame([], CustomFieldDisplay::publicCustomFieldValuesFor($event, $role), 'custom fields are Pro');
        $role->pro = true;

        $event->custom_field_values_role_id = 4;
        $this->assertSame([], CustomFieldDisplay::publicCustomFieldValuesFor($event, $role), 'another schedule wrote them');
        $event->custom_field_values_role_id = null;

        $narrowed = new Event;
        $narrowed->setRawAttributes(['creator_role_id' => 3, 'custom_field_values' => json_encode(['room' => 'A'])]);
        $this->assertSame([], CustomFieldDisplay::publicCustomFieldValuesFor($narrowed, $role), 'a select without the writer column');
        $narrowed->setRawAttributes(['custom_field_values_role_id' => 3, 'custom_field_values' => json_encode(['room' => 'A'])]);
        $this->assertSame([], CustomFieldDisplay::publicCustomFieldValuesFor($narrowed, $role), 'a select without the owner column');
        $narrowed->setRawAttributes(['creator_role_id' => 3, 'custom_field_values_role_id' => null, 'custom_field_values' => json_encode(['room' => 'A'])]);
        $this->assertSame(['room' => 'A'], CustomFieldDisplay::publicCustomFieldValuesFor($narrowed, $role), 'both columns there');

        $empty = new Event;
        $empty->creator_role_id = 3;
        $empty->custom_field_values_role_id = null;
        $empty->custom_field_values = [];
        $this->assertSame([], CustomFieldDisplay::publicCustomFieldValuesFor($empty, $role));
    }
}
