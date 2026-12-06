<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketingController;
use App\Models\Event;
use App\Models\Role;
use App\Services\Events\ScheduleForEvent;
use App\Services\Marketing\DiscoveryUtils;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * One schedule cannot own a platform discovery list.
 *
 * The bug: the homepage Discover rail opened with four consecutive cards from one festival,
 * showing the same flyer four times, because that schedule had published a per-day event twice,
 * once per language. Every discovery surface ordered by date and took the first N rows, so a
 * cluster of same-day events from one schedule sat at the top of all of them.
 *
 * Two halves. The collection walk is tested directly, because the inputs that matter (an event
 * with no resolvable schedule, a deliberately scrambled sort order) cannot be produced through
 * the discovery queries, which require an accepted pivot on a listed schedule. The wiring is
 * tested over HTTP, one test per surface, because the thing most likely to break there is a
 * caller handing the view the candidate POOL instead of its display limit.
 *
 * The invariant to protect on /search and /for-talent: the cap DEMOTES, it never drops.
 * /for-talent hides its whole section below 4, and a search that one schedule answers wants
 * every one of its dates. The homepage and /browse are the other rule since 2026-10: ONE event
 * for each schedule and no more, so a list shorter than its places is their honest state (the
 * homepage wall fills the rest with its demo flyers). See BrowseWallTest for /browse.
 *
 * The second bug, 2026-10: nine of the 25 posters above the fold on the homepage were one
 * schedule's profile photo. The walk was doing what it says, over a pool it was never going to
 * win with: the 100 soonest rows, 74 of them one schedule's synced work calendar, so thirteen
 * schedules reached it and the places they could not fill went back to the busiest. The pool is
 * now drawn a few per schedule (candidates()) and the walk shares what is left over in turns.
 *
 * The third, the same month: the homepage took one from each schedule and then went round
 * again, so sixteen schedules filled its 25 places and one of them was there five times. It
 * now takes one from each and stops (onePerSchedule()).
 */
class DiscoveryPerScheduleCapTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    // ------------------------------------------------------------- the walk

    public function test_one_schedule_gets_two_slots_and_the_rest_are_demoted_not_dropped(): void
    {
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'a.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 1, 'image' => 'b.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => 1, 'image' => 'c.png', 'at' => '2026-10-03 19:00:00'],
            ['schedule' => 1, 'image' => 'd.png', 'at' => '2026-10-04 19:00:00'],
            ['schedule' => 2, 'image' => 'e.png', 'at' => '2026-10-05 19:00:00'],
        ]);

        $spread = DiscoveryUtils::spread($events, 5);

        $this->assertSame([1, 1, 2, 1, 1], $this->schedules($spread));
        $this->assertCount(5, $spread, 'The demoted events must still be in the list, further down');
    }

    public function test_a_list_is_never_shortened_by_the_cap(): void
    {
        $events = $this->fakeEvents(array_map(fn ($i) => [
            'schedule' => 1,
            'image' => "flyer{$i}.png",
            'at' => '2026-10-0'.$i.' 19:00:00',
        ], range(1, 6)));

        $this->assertCount(6, DiscoveryUtils::spread($events, 25));
    }

    public function test_what_the_first_turn_leaves_is_shared_out_too(): void
    {
        // Head-then-tail used to hand every place the quota could not fill to whoever came next
        // by date, which is the schedule with the most events: [1, 1, 2, 2, 3, 1, 1, 1, 2, 2].
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'a.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 1, 'image' => 'b.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => 1, 'image' => 'c.png', 'at' => '2026-10-03 19:00:00'],
            ['schedule' => 1, 'image' => 'd.png', 'at' => '2026-10-04 19:00:00'],
            ['schedule' => 1, 'image' => 'e.png', 'at' => '2026-10-05 19:00:00'],
            ['schedule' => 2, 'image' => 'f.png', 'at' => '2026-10-06 19:00:00'],
            ['schedule' => 2, 'image' => 'g.png', 'at' => '2026-10-07 19:00:00'],
            ['schedule' => 2, 'image' => 'h.png', 'at' => '2026-10-08 19:00:00'],
            ['schedule' => 2, 'image' => 'i.png', 'at' => '2026-10-09 19:00:00'],
            ['schedule' => 3, 'image' => 'j.png', 'at' => '2026-10-10 19:00:00'],
        ]);

        $this->assertSame(
            [1, 1, 2, 2, 3, 1, 1, 2, 2, 1],
            $this->schedules(DiscoveryUtils::spread($events, 10))
        );
    }

    public function test_one_per_schedule_puts_every_schedule_before_anybodys_second(): void
    {
        // A quota of one still takes turns. The busy schedule is first by date three times over.
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'a.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 1, 'image' => 'b.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => 1, 'image' => 'c.png', 'at' => '2026-10-03 19:00:00'],
            ['schedule' => 2, 'image' => 'd.png', 'at' => '2026-10-04 19:00:00'],
            ['schedule' => 2, 'image' => 'e.png', 'at' => '2026-10-05 19:00:00'],
            ['schedule' => 3, 'image' => 'f.png', 'at' => '2026-10-06 19:00:00'],
        ]);

        $this->assertSame(
            [1, 2, 3, 1, 2, 1],
            $this->schedules(DiscoveryUtils::spread($events, 6, 1))
        );
    }

    public function test_one_event_for_each_schedule_and_no_more(): void
    {
        // What the homepage asks for. Nothing is moved down the list: a schedule's second event
        // is not on it, so six events from three schedules are three, and the list is short.
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'a.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 1, 'image' => 'b.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => 2, 'image' => 'c.png', 'at' => '2026-10-03 19:00:00'],
            ['schedule' => 1, 'image' => 'd.png', 'at' => '2026-10-04 19:00:00'],
            ['schedule' => 2, 'image' => 'e.png', 'at' => '2026-10-05 19:00:00'],
            ['schedule' => 3, 'image' => 'f.png', 'at' => '2026-10-06 19:00:00'],
        ]);

        $picked = DiscoveryUtils::onePerSchedule($events, 25);

        $this->assertInstanceOf(EloquentCollection::class, $picked);
        $this->assertSame([1, 2, 3], $this->schedules($picked));
        $this->assertSame(['a.png', 'c.png', 'f.png'], $this->flyerNames($picked), 'Each schedule gives its first, in the order handed in');

        $this->assertSame([1, 2], $this->schedules(DiscoveryUtils::onePerSchedule($events, 2)), 'The limit counts schedules');
    }

    public function test_events_with_no_schedule_are_each_their_own_when_one_is_taken_from_each(): void
    {
        // A null key would make every schedule-less event ONE schedule, and all but the first
        // would be dropped.
        $events = $this->fakeEvents([
            ['schedule' => null, 'image' => 'a.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => null, 'image' => 'b.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => null, 'image' => 'c.png', 'at' => '2026-10-03 19:00:00'],
        ]);

        $this->assertCount(3, DiscoveryUtils::onePerSchedule($events, 25));
    }

    public function test_a_repeat_waits_for_everything_that_is_not_one(): void
    {
        // The second copy of a poster is the least useful card a schedule has, so it follows
        // the schedule's other events rather than taking the first place the quota frees.
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'same.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 1, 'image' => 'same.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => 1, 'image' => 'b.png', 'at' => '2026-10-03 19:00:00'],
            ['schedule' => 1, 'image' => 'c.png', 'at' => '2026-10-04 19:00:00'],
            ['schedule' => 1, 'image' => 'd.png', 'at' => '2026-10-05 19:00:00'],
        ]);

        $this->assertSame(
            ['same.png', 'b.png', 'c.png', 'd.png', 'same.png'],
            $this->flyerNames(DiscoveryUtils::spread($events, 5))
        );
    }

    public function test_the_same_flyer_twice_on_one_schedule_is_demoted(): void
    {
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'same.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 1, 'image' => 'same.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => 1, 'image' => 'other.png', 'at' => '2026-10-03 19:00:00'],
        ]);

        $spread = DiscoveryUtils::spread($events, 3);

        $this->assertSame(
            ['same.png', 'other.png', 'same.png'],
            $this->flyerNames($spread),
            'The repeat of one picture yields its slot to a different one'
        );
    }

    public function test_one_schedule_publishing_the_same_slot_twice_is_demoted_even_with_different_files(): void
    {
        // The case that prompted this. A cloned or re-uploaded flyer lands under a fresh random
        // filename, so the two language copies of one session carry different image URLs and
        // one identical start. Without the start-time signal the rail shows both.
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'day1_th.png', 'at' => '2026-09-23 09:30:00'],
            ['schedule' => 1, 'image' => 'day1_en.png', 'at' => '2026-09-23 09:30:00'],
            ['schedule' => 1, 'image' => 'day2_th.png', 'at' => '2026-09-24 09:30:00'],
            ['schedule' => 1, 'image' => 'day2_en.png', 'at' => '2026-09-24 09:30:00'],
        ]);

        $spread = DiscoveryUtils::spread($events, 4);

        $this->assertSame(
            ['day1_th.png', 'day2_th.png', 'day1_en.png', 'day2_en.png'],
            $this->flyerNames($spread)
        );
    }

    public function test_two_different_schedules_sharing_a_picture_both_keep_it(): void
    {
        // Scoped per schedule on purpose: two schedules are not each other's duplicates, and
        // one of them would otherwise lose its only card to the other's stock photo.
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'stock.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 2, 'image' => 'stock.png', 'at' => '2026-10-02 19:00:00'],
        ]);

        $this->assertSame([1, 2], $this->schedules(DiscoveryUtils::spread($events, 2)));
    }

    public function test_events_with_no_resolvable_schedule_do_not_share_one_bucket(): void
    {
        // Unreachable through the discovery queries, which all require an accepted pivot on a
        // listed schedule. It matters anyway: a single null key would put every such event in
        // one bucket and demote all but two of them.
        $events = $this->fakeEvents([
            ['schedule' => null, 'image' => 'a.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => null, 'image' => 'b.png', 'at' => '2026-10-02 19:00:00'],
            ['schedule' => null, 'image' => 'c.png', 'at' => '2026-10-03 19:00:00'],
            ['schedule' => null, 'image' => 'd.png', 'at' => '2026-10-04 19:00:00'],
        ]);

        $spread = DiscoveryUtils::spread($events, 4);

        $this->assertSame(
            ['a.png', 'b.png', 'c.png', 'd.png'],
            $this->flyerNames($spread)
        );
    }

    public function test_a_list_with_nothing_to_demote_comes_back_untouched(): void
    {
        // The no-op proof, and the guard against someone "restoring" a date sort at the end.
        // The input order here is the SQL order, which puts a recurring series whose anchor has
        // passed after the upcoming one-offs, and undated rows after that. Any re-sort on
        // starts_at would reorder these three, and would put the null FIRST.
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'soon.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 2, 'image' => 'series.png', 'at' => '2025-01-04 19:00:00'],
            ['schedule' => 3, 'image' => 'undated.png', 'at' => null],
        ]);

        $spread = DiscoveryUtils::spread($events, 25);

        $this->assertSame(
            ['soon.png', 'series.png', 'undated.png'],
            $this->flyerNames($spread)
        );
    }

    public function test_a_quota_below_one_disables_the_spread(): void
    {
        $events = $this->fakeEvents([
            ['schedule' => 1, 'image' => 'a.png', 'at' => '2026-10-01 19:00:00'],
            ['schedule' => 1, 'image' => 'a.png', 'at' => '2026-10-02 19:00:00'],
        ]);

        $this->assertSame(
            ['a.png', 'a.png'],
            $this->flyerNames(DiscoveryUtils::spread($events, 25, 0))
        );
    }

    public function test_the_pool_is_wider_than_any_surface_asks_to_display(): void
    {
        // /browse renders its whole collection, so reordering 24 rows would leave the same 24
        // events on the page. The benefit comes entirely from looking past them.
        $this->assertGreaterThan(24, DiscoveryUtils::poolLimit(24));
        $this->assertSame(DiscoveryUtils::poolLimit(8), DiscoveryUtils::poolLimit(24));
        $this->assertSame(200, DiscoveryUtils::poolLimit(200), 'A limit past the pool wins');
    }

    // ---------------------------------------------------------- the surfaces

    public function test_the_homepage_shows_one_event_for_each_schedule(): void
    {
        $owner = $this->createOwner();
        $loud = $this->createRole($owner, 'talent', ['name' => 'Loud Festival']);

        foreach (range(1, 4) as $i) {
            $this->createEvent($loud, [
                'name' => 'Loud Day '.$i,
                'flyer_image_url' => 'loud'.$i.'.png',
                'starts_at' => now()->addDays($i)->setTime(9, 30)->format('Y-m-d H:i:s'),
            ]);
        }

        $quiet = $this->createRole($this->createOwner(), 'venue', ['name' => 'Quiet Room']);
        $this->createEvent($quiet, [
            'name' => 'Quiet Night',
            'flyer_image_url' => 'quiet.png',
            // Latest of all five, so the festival's other days are all ahead of it by date.
            'starts_at' => now()->addDays(9)->setTime(9, 30)->format('Y-m-d H:i:s'),
        ]);

        $response = $this->get('/')->assertOk();

        $this->assertSame(
            ['loud1.png', 'quiet.png'],
            $this->flyers($response, 'discoverEvents'),
            'One from each schedule, its soonest, and the rest of the festival is not there'
        );

        // The wall, the phone strip, the rail and the structured list all read that one list:
        // no other day of the festival is anywhere on the page.
        $response->assertSee('Loud Day 1')->assertSee('Quiet Night');

        foreach (range(2, 4) as $i) {
            $response->assertDontSee('Loud Day '.$i)->assertDontSee('loud'.$i.'.png');
        }
    }

    public function test_an_event_counts_against_every_schedule_on_it(): void
    {
        // Production, 2026-10: a venue's "Sip & Paint" night listed the painting schedule as its
        // act, the painting schedule had its own event for the same night, and the two cards sat
        // side by side at the end of the homepage rail. Each card names one schedule, and the
        // two names differed, so one-per-schedule kept both.
        $painting = $this->createRole($this->createOwner(), 'venue', ['name' => 'Painting Club']);
        $room = $this->createRole($this->createOwner(), 'venue', ['name' => 'Panic Room']);
        $at = now()->addDays(3)->setTime(13, 0)->format('Y-m-d H:i:s');

        $roomNight = $this->createEvent($room, [
            'name' => 'Room Paint Night',
            'creator_role_id' => $room->id,
            'flyer_image_url' => 'room.png',
            'starts_at' => $at,
        ]);
        $roomNight->roles()->attach($painting->id, ['is_accepted' => true]);

        $this->createEvent($painting, [
            'name' => 'Club Paint Night',
            'creator_role_id' => $painting->id,
            'flyer_image_url' => 'club.png',
            'starts_at' => now()->addDays(4)->setTime(13, 0)->format('Y-m-d H:i:s'),
        ]);

        // A curator that only LISTS events does not count: it lists other schedules' events,
        // and one of them must not stand for all.
        $curator = $this->createRole($this->createOwner(), 'curator', ['name' => 'City Picks']);
        $roomNight->roles()->attach($curator->id, ['is_accepted' => true]);

        $other = $this->createRole($this->createOwner(), 'talent', ['name' => 'Other Act']);
        $otherNight = $this->createEvent($other, [
            'name' => 'Other Night',
            'creator_role_id' => $other->id,
            'flyer_image_url' => 'other.png',
            'starts_at' => now()->addDays(5)->setTime(13, 0)->format('Y-m-d H:i:s'),
        ]);
        $otherNight->roles()->attach($curator->id, ['is_accepted' => true]);

        $this->assertSame(['room.png', 'other.png'], $this->flyers($this->get('/')->assertOk(), 'discoverEvents'));
        $this->assertSame(
            ['Room Paint Night', 'Other Night'],
            $this->get('/browse')->assertOk()->viewData('events')->map(fn ($e) => $e->name)->all()
        );
    }

    public function test_a_busy_schedule_does_not_keep_the_others_out_of_the_pool(): void
    {
        // The pool used to be the 100 soonest rows. One schedule with more upcoming events than
        // that (a synced calendar: a meeting every morning) WAS the pool, and no ordering of a
        // pool can show a schedule that is not in it. Built the way production builds them:
        // every way of creating an event sets the schedule that owns it.
        $busy = $this->createRole($this->createOwner(), 'talent', [
            'name' => 'Busy Calendar',
            'profile_image_url' => 'busy.png',
        ]);

        foreach (range(1, DiscoveryUtils::CANDIDATE_POOL + 5) as $i) {
            $this->createEvent($busy, [
                'name' => 'Morning Call '.$i,
                'creator_role_id' => $busy->id,
                'starts_at' => now()->addDays($i)->setTime(7, 30)->format('Y-m-d H:i:s'),
            ]);
        }

        $quiet = $this->createRole($this->createOwner(), 'venue', ['name' => 'Quiet Room']);
        $this->createEvent($quiet, [
            'name' => 'Quiet Night',
            'creator_role_id' => $quiet->id,
            'flyer_image_url' => 'quiet.png',
            // After every one of the calls, so it is past the hundredth row by date.
            'starts_at' => now()->addDays(DiscoveryUtils::CANDIDATE_POOL + 50)->setTime(20, 0)->format('Y-m-d H:i:s'),
        ]);

        // The homepage keeps one event for each schedule, so the busy calendar is there once
        // and the quiet room, a hundred and fifty days out, is still reached.
        $this->assertSame(
            ['Morning Call 1', 'Quiet Night'],
            $this->get('/')->assertOk()->viewData('discoverEvents')->map(fn ($e) => $e->name)->all()
        );

        // /browse draws its dated events through the same pool and keeps one poster for each
        // schedule too (BrowseWall).
        $this->assertSame(
            ['Morning Call 1', 'Quiet Night'],
            $this->get('/browse')->assertOk()->viewData('events')->map(fn ($e) => $e->name)->all()
        );
    }

    public function test_an_event_with_no_owning_schedule_is_counted_against_its_author(): void
    {
        // creator_role_id is nullable and old rows lack it. Each of them in a bucket of its own
        // would bring the crowding back for exactly those rows.
        $busy = $this->createRole($this->createOwner(), 'talent', [
            'name' => 'Busy Calendar',
            'profile_image_url' => 'busy.png',
        ]);

        foreach (range(1, DiscoveryUtils::CANDIDATE_POOL + 5) as $i) {
            $this->createEvent($busy, [
                'name' => 'Morning Call '.$i,
                'starts_at' => now()->addDays($i)->setTime(7, 30)->format('Y-m-d H:i:s'),
            ]);
        }

        $quiet = $this->createRole($this->createOwner(), 'venue', ['name' => 'Quiet Room']);
        $this->createEvent($quiet, [
            'name' => 'Quiet Night',
            'flyer_image_url' => 'quiet.png',
            'starts_at' => now()->addDays(DiscoveryUtils::CANDIDATE_POOL + 50)->setTime(20, 0)->format('Y-m-d H:i:s'),
        ]);

        $this->assertContains(
            'Quiet Night',
            $this->get('/browse')->assertOk()->viewData('events')->map(fn ($e) => $e->name)->all()
        );
    }

    public function test_the_homepage_caches_the_chosen_list_not_the_raw_pool(): void
    {
        // Choosing after Cache::remember would re-run the walk on every request for nothing,
        // and would put the whole candidate pool in the cache instead of the 25 the wall wants.
        //
        // This asserts on the CACHED VALUE, with a schedule that has three events in the pool,
        // so the pool and the list chosen from it are different lists.
        config(['marketing.wall_cache_seconds' => 60]);

        $loud = $this->createRole($this->createOwner(), 'talent', ['name' => 'Loud Festival']);

        foreach (range(1, 3) as $i) {
            $this->createEvent($loud, [
                'name' => 'Loud Day '.$i,
                'flyer_image_url' => 'loud'.$i.'.png',
                'starts_at' => now()->addDays($i)->setTime(9, 30)->format('Y-m-d H:i:s'),
            ]);
        }

        $quiet = $this->createRole($this->createOwner(), 'venue', ['name' => 'Quiet Room']);
        $this->createEvent($quiet, [
            'name' => 'Quiet Night',
            'flyer_image_url' => 'quiet.png',
            // Last by date, behind the festival's second and third nights in the pool.
            'starts_at' => now()->addDays(9)->setTime(9, 30)->format('Y-m-d H:i:s'),
        ]);

        $this->get('/')->assertOk();

        $cached = Cache::get(MarketingController::wallCacheKey());

        $this->assertNotNull($cached, 'The homepage wall must be cached');
        $this->assertSame(
            ['loud1.png', 'quiet.png'],
            $this->flyerNames($cached),
            'The cached collection must already be one per schedule, not the raw candidate pool'
        );
    }

    public function test_two_events_wearing_the_same_profile_photo_both_stay(): void
    {
        // The card image falls back to the schedule's profile photo, and the wall, /browse and
        // /for-talent all admit events on the strength of that photo. Fingerprinting the RESOLVED
        // image would therefore hand every schedule without per-event flyers a quota of one,
        // silently and only for them. Two cards wearing a venue's photo still carry their own
        // name and date; two cards wearing the same flyer are the same poster twice.
        $room = $this->createRole($this->createOwner(), 'venue', [
            'name' => 'Quiet Room',
            'profile_image_url' => 'room.png',
        ]);

        foreach (['Quiet One', 'Quiet Two'] as $i => $name) {
            $this->createEvent($room, [
                'name' => $name,
                'starts_at' => now()->addDays($i + 1)->setTime(20, 0)->format('Y-m-d H:i:s'),
            ]);
        }

        // A second schedule, later than both. With the room's two cards read as one poster,
        // the second would wait behind it.
        $other = $this->createRole($this->createOwner(), 'venue', ['name' => 'Other Room', 'profile_image_url' => 'other.png']);
        $this->createEvent($other, [
            'name' => 'Other Night',
            'starts_at' => now()->addDays(5)->setTime(20, 0)->format('Y-m-d H:i:s'),
        ]);

        // Asked of the walk, on rows read the way the surfaces read them: the homepage and
        // /browse show one event for each schedule whatever it wears.
        $events = Event::with(['roles' => fn ($q) => $q->orderBy('event_role.id'), 'creatorRole'])
            ->orderBy('starts_at')
            ->get();

        $this->assertStringContainsString('room.png', (string) $events[0]->getImageUrl(), 'The fixture needs a card that wears the room\'s photo');
        $this->assertSame($events[0]->getImageUrl(), $events[1]->getImageUrl(), 'The fixture needs both cards to wear the room\'s photo');
        $this->assertSame(
            ['Quiet One', 'Quiet Two', 'Other Night'],
            DiscoveryUtils::spread($events, 3)->map(fn ($e) => $e->name)->all()
        );
    }

    public function test_a_card_credits_the_schedule_attached_first_not_the_oldest(): void
    {
        // Nothing else in the suite pins this, which is how an eager-load `orderBy('roles.id')`
        // slipped through green while changing what production serves. The order decides the
        // name on the card (getViewableRole) AND its href, because getGuestUrlData() reads the
        // first talent. Built so the two candidate orderings DISAGREE: the older schedule is
        // attached second, so a roles.id sort would credit it and an event_role.id sort will not.
        $owner = $this->createOwner();
        $older = $this->createRole($owner, 'talent', ['name' => 'Older Schedule']);
        $attachedFirst = $this->createRole($owner, 'talent', ['name' => 'Attached First']);

        $this->assertLessThan($attachedFirst->id, $older->id, 'The fixture needs the older id first');

        $event = $this->createEvent($attachedFirst, [
            'name' => 'Double Billed',
            'flyer_image_url' => 'double.png',
            'starts_at' => now()->addDays(3)->setTime(20, 0)->format('Y-m-d H:i:s'),
        ]);
        $event->roles()->attach($older->id, ['is_accepted' => true]);

        $shown = $this->get('/browse')->assertOk()->viewData('events')->first();

        $this->assertSame('Attached First', (new ScheduleForEvent($shown))->getViewableRole()->name);
        $this->assertStringContainsString($attachedFirst->subdomain, $shown->getGuestUrl());
    }

    public function test_browse_shows_one_poster_per_schedule_up_to_its_limit(): void
    {
        // Since 2026-10 /browse does not top a short list up, and neither does the homepage:
        // thirty nights from one festival are one poster. tests/Feature/BrowseWallTest.php holds the
        // rest of that rule; this is the wiring, that the view gets the wall and not the pool.
        $festival = $this->createRole($this->createOwner(), 'talent', ['name' => 'Loud Festival']);

        foreach (range(1, 30) as $i) {
            $this->createEvent($festival, [
                'name' => 'Loud Night '.$i,
                'creator_role_id' => $festival->id,
                'flyer_image_url' => 'loud'.$i.'.png',
                'starts_at' => now()->addDays($i)->setTime(20, 0)->format('Y-m-d H:i:s'),
            ]);
        }

        $this->assertSame(
            ['Loud Night 1'],
            $this->get('/browse')->assertOk()->viewData('events')->map(fn ($e) => $e->name)->all()
        );

        foreach (range(1, 30) as $i) {
            $room = $this->createRole($this->createOwner(), 'venue', ['name' => 'Room '.$i]);
            $this->createEvent($room, [
                'name' => 'Room Night '.$i,
                'creator_role_id' => $room->id,
                'flyer_image_url' => 'room'.$i.'.png',
                'starts_at' => now()->addDays($i)->setTime(21, 0)->format('Y-m-d H:i:s'),
            ]);
        }

        $this->assertCount(24, $this->get('/browse')->assertOk()->viewData('events'));
    }

    public function test_search_still_returns_every_match_for_one_schedule(): void
    {
        // Search is intent-driven: someone typing a festival's name wants its dates. The spread
        // reorders them, it must never hide one.
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'Mekong Festival']);

        foreach (range(1, 5) as $i) {
            $this->createEvent($role, [
                'name' => 'Mekong Session '.$i,
                'flyer_image_url' => 'mekong'.$i.'.png',
                'starts_at' => now()->addDays($i)->setTime(9, 30)->format('Y-m-d H:i:s'),
            ]);
        }

        $found = $this->get('/search?q=Mekong')->assertOk()->viewData('events')
            ->map(fn ($e) => $e->name)->sort()->values()->all();

        $this->assertSame([
            'Mekong Session 1', 'Mekong Session 2', 'Mekong Session 3',
            'Mekong Session 4', 'Mekong Session 5',
        ], $found);
    }

    public function test_for_talent_still_fills_its_rail(): void
    {
        // The view renders 8, else 4, else nothing. A cap that dropped rows could push a page
        // with nine real shows down to a hidden section.
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'Loud Festival']);

        foreach (range(1, 9) as $i) {
            $this->createEvent($role, [
                'name' => 'Loud Show '.$i,
                'flyer_image_url' => 'loud'.$i.'.png',
                'starts_at' => now()->addDays($i)->setTime(20, 0)->format('Y-m-d H:i:s'),
            ]);
        }

        $this->assertCount(8, $this->get('/for-talent')->assertOk()->viewData('talentEvents'));
    }

    // ------------------------------------------------------------- fixtures

    /**
     * Unsaved events, so the walk can be handed shapes the discovery queries cannot produce.
     *
     * Each one carries a real CLAIMED role on its `roles` relation, so the walk keys on
     * getViewableRole() - the schedule the card credits - exactly as it does for a real row.
     *
     * creator_role_id is deliberately a DECOY, unique per event and never equal to the attached
     * schedule. It is the fallback key, so pointing it somewhere else is what makes these tests
     * able to tell the two branches apart: drop getViewableRole() from scheduleKey() and every
     * event lands in its own bucket, no quota is ever reached, and the assertions below fail.
     * Setting it to the real schedule id (the obvious thing) silently tests nothing.
     *
     * A null schedule attaches nothing and carries no decoy, which is the shape that reaches the
     * last-resort per-event key.
     */
    private function fakeEvents(array $rows): EloquentCollection
    {
        $schedules = [];

        return new EloquentCollection(array_map(function ($row, $i) use (&$schedules) {
            $event = new Event;
            $event->id = $i + 1;
            $event->name = 'Event '.($i + 1);
            $event->creator_role_id = $row['schedule'] === null ? null : 900 + $i;
            $event->flyer_image_url = $row['image'];
            $event->starts_at = $row['at'];

            $attached = new EloquentCollection;

            if ($row['schedule'] !== null) {
                $schedules[$row['schedule']] ??= tap(new Role, function ($role) use ($row) {
                    $role->id = $row['schedule'];
                    $role->name = 'Schedule '.$row['schedule'];
                    $role->type = 'talent';
                    // isClaimed(): a verified contact plus an owner.
                    $role->user_id = 1;
                    $role->email_verified_at = now();
                });

                $attached->push($schedules[$row['schedule']]);
            }

            $event->setRelation('roles', $attached);
            $event->setRelation('creatorRole', null);

            return $event;
        }, $rows, array_keys($rows)));
    }

    /**
     * The flyer filenames a rendered surface put in front of the visitor, in order.
     *
     * Read off the view data rather than the markup: the order is the whole assertion, and it
     * is also where the likeliest wiring mistake shows up, which is handing the view the wide
     * candidate pool instead of the number the surface means to display.
     */
    private function flyers(TestResponse $response, string $key): array
    {
        return $this->flyerNames($response->viewData($key));
    }

    /**
     * The id of the schedule each card credits, in order - the key the quota is spent against.
     * Read through getViewableRole() rather than creator_role_id, which the fixture points
     * elsewhere on purpose.
     */
    private function schedules(iterable $events): array
    {
        return collect($events)->map(fn ($e) => (new ScheduleForEvent($e))->getViewableRole()?->id)->all();
    }

    /**
     * Flyer filenames, in order. Compared by basename because the flyer_image_url accessor
     * resolves a bare filename to a full storage URL, which varies by host and disk.
     */
    private function flyerNames(iterable $events): array
    {
        return collect($events)->map(fn ($e) => basename((string) $e->flyer_image_url))->all();
    }
}
