<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * One merge of a schedule into another, through the Merge button (`role.merge`), with a row in
 * every table the merge writes, held before the merge leaves RoleController (REFACTOR_PLAN.md
 * S2.6). The other merge tests each hold one table through the duplicate-venue pages; this holds
 * them all at once, on the door the schedule form uses: vendor-map occupants, event_role (moved,
 * and folded where both are on one event), venue-map marks, participant bookings, both calendar
 * sync ledgers, event feeds, events (owner and external id), the gallery, the team, the schedule
 * rows themselves, subscribers and the suppression list, carpool offers, users' landing schedule
 * and curator sources.
 */
class RoleMergeCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function stranger(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    public function test_a_merge_carries_every_table_onto_the_survivor(): void
    {
        $owner = $this->createOwner();
        $target = $this->createRole($owner, 'venue', ['name' => 'The Anchor']);
        // Unclaimed (no verified contact): the only kind a merge may retire.
        $source = $this->createRole($owner, 'venue', ['name' => 'Anchor Bar', 'email_verified_at' => null]);
        $market = $this->createRole($this->createOwner(), 'curator', ['name' => 'Night Market']);
        $curator = $this->createRole($this->createOwner(), 'curator', ['name' => 'Town Calendar']);
        $otherCurator = $this->createRole($this->createOwner(), 'curator', ['name' => 'City Guide']);

        // event_role: A is on the source alone; B on both, with what only the source knows.
        $eventA = $this->createEvent($source, ['name' => 'Only Here']);
        $eventB = $this->createEvent($target, ['name' => 'Both Here']);
        DB::table('event_role')->where('event_id', $eventB->id)->where('role_id', $target->id)->update(['is_accepted' => false]);
        $eventB->roles()->attach($source->id, ['is_accepted' => true, 'google_event_id' => 'g-src']);

        // events: the source owns C, whose external id the target's D already uses.
        $eventC = $this->createEvent($source, ['name' => 'Imported Here', 'creator_role_id' => $source->id, 'external_id' => 'ext-1']);
        $eventD = $this->createEvent($target, ['name' => 'Imported There', 'creator_role_id' => $target->id, 'external_id' => 'ext-1']);

        // vendor_map_occupants: the source stands on a market's map.
        $mapId = DB::table('vendor_maps')->insertGetId(['role_id' => $market->id, 'created_at' => now(), 'updated_at' => now()]);
        $spotId = DB::table('vendor_map_spots')->insertGetId(['vendor_map_id' => $mapId, 'label' => 'A1', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10]);
        $occupantId = DB::table('vendor_map_occupants')->insertGetId([
            'vendor_map_id' => $mapId, 'spot_id' => $spotId, 'event_date' => now()->addDays(3)->format('Y-m-d'),
            'vendor_role_id' => $source->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // venue_map_marks: one curator marked only the source, the other marked both.
        $movedMark = DB::table('venue_map_marks')->insertGetId(['role_id' => $curator->id, 'venue_id' => $source->id, 'hidden' => true]);
        $droppedMark = DB::table('venue_map_marks')->insertGetId(['role_id' => $otherCurator->id, 'venue_id' => $source->id, 'hidden' => true]);
        $keptMark = DB::table('venue_map_marks')->insertGetId(['role_id' => $otherCurator->id, 'venue_id' => $target->id, 'hidden' => false]);

        // participant_bookings: a curator's booking about the source.
        $bookingId = DB::table('participant_bookings')->insertGetId(['role_id' => $curator->id, 'participant_id' => $source->id, 'name' => 'Anchor Bar']);

        // calendar_syncs and microsoft_calendar_syncs: one row moves, one collides and is dropped.
        $syncUser = $this->stranger();
        foreach (['calendar_syncs', 'microsoft_calendar_syncs'] as $table) {
            DB::table($table)->insert([
                ['user_id' => $syncUser->id, 'event_id' => $eventA->id, 'role_id' => $source->id],
                ['user_id' => $syncUser->id, 'event_id' => $eventB->id, 'role_id' => $source->id],
                ['user_id' => $syncUser->id, 'event_id' => $eventB->id, 'role_id' => $target->id],
            ]);
        }

        // event_feeds: one address only the source reads, one both read.
        $group = $this->createGroup($source, ['name' => 'Upstairs']);
        $feed = fn (Role $role, string $hash, ?int $groupId = null) => DB::table('event_feeds')->insertGetId([
            'role_id' => $role->id, 'name' => 'Feed '.$hash, 'url' => 'https://example.org/'.$hash.'.ics',
            'url_hash' => str_pad($hash, 64, '0'), 'host' => 'example.org', 'kind' => 'ics',
            'source_timezone' => 'UTC', 'group_id' => $groupId,
        ]);
        $movedFeed = $feed($source, 'a1', $group->id);
        $droppedFeed = $feed($source, 'b2');
        $keptFeed = $feed($target, 'b2');

        // gallery_images: an event photo, and the source's own gallery after the target's.
        $photo = fn (Role $role, ?int $eventId, int $order) => DB::table('gallery_images')->insertGetId([
            'role_id' => $role->id, 'event_id' => $eventId, 'filename' => Str::random(8).'.jpg', 'sort_order' => $order,
        ]);
        $eventPhoto = $photo($source, $eventA->id, 0);
        $ownFirst = $photo($source, null, 0);
        $ownSecond = $photo($source, null, 1);
        $photo($target, null, 4);

        // role_user: a follower of the source alone, and an admin of the source who only follows
        // the target.
        $follower = $this->stranger();
        $this->followRole($follower, $source);
        $admin = $this->stranger();
        $this->followRole($admin, $source, 'admin');
        $this->followRole($admin, $target);

        // role_subscribers and newsletter_unsubscribes: a collision on each, and one that moves.
        $subscriber = fn (Role $role, string $email, $confirmedAt) => DB::table('role_subscribers')->insertGetId([
            'role_id' => $role->id, 'email' => $email, 'token' => Str::random(64), 'confirmed_at' => $confirmedAt,
        ]);
        $subscriber($source, 'both@gmail.com', now()->subDay());
        $targetBoth = $subscriber($target, 'both@gmail.com', null);
        $movedSubscriber = $subscriber($source, 'only@gmail.com', null);
        DB::table('newsletter_unsubscribes')->insert([
            ['role_id' => $source->id, 'email' => 'gone@gmail.com', 'unsubscribed_at' => now()],
            ['role_id' => $target->id, 'email' => 'gone@gmail.com', 'unsubscribed_at' => now()],
            ['role_id' => $source->id, 'email' => 'quiet@gmail.com', 'unsubscribed_at' => now()],
        ]);

        // carpool_offers, users.default_role_id, role_sources.
        $offer = DB::table('carpool_offers')->insertGetId([
            'event_id' => $eventA->id, 'user_id' => $follower->id, 'role_id' => $source->id, 'city' => 'Haifa', 'total_spots' => 3,
        ]);
        $follower->forceFill(['default_role_id' => $source->id])->save();
        $movedSource = DB::table('role_sources')->insertGetId(['role_id' => $curator->id, 'source_role_id' => $source->id]);
        $droppedSource = DB::table('role_sources')->insertGetId(['role_id' => $otherCurator->id, 'source_role_id' => $source->id]);
        DB::table('role_sources')->insert(['role_id' => $otherCurator->id, 'source_role_id' => $target->id]);

        // The preview the dialog shows first counts every link of the source and the overlap.
        $this->actingAs($owner)
            ->get(route('role.merge_preview', ['subdomain' => $source->subdomain, 'target_subdomain' => $target->subdomain]))
            ->assertOk()
            ->assertExactJson([
                'source_name' => 'Anchor Bar',
                'target_name' => 'The Anchor',
                'event_count' => 3,
                'overlap_count' => 1,
            ]);

        $this->actingAs($owner)
            ->post(route('role.merge', ['subdomain' => $source->subdomain]), ['target_subdomain' => $target->subdomain])
            ->assertRedirect(route('following'))
            ->assertSessionHas('message', str_replace([':count', ':target'], [2, 'The Anchor'], __('messages.merged_into_count')));

        // roles: the source is retired, the target keeps its owner.
        $this->assertTrue((bool) $source->fresh()->is_deleted);
        $this->assertFalse((bool) $target->fresh()->is_deleted);
        $this->assertSame($owner->id, $target->fresh()->user_id);

        // vendor_map_occupants
        $this->assertSame($target->id, (int) DB::table('vendor_map_occupants')->where('id', $occupantId)->value('vendor_role_id'));

        // event_role
        $this->assertSame(0, DB::table('event_role')->where('role_id', $source->id)->count());
        $this->assertSame([$eventA->id, $eventB->id, $eventC->id, $eventD->id], DB::table('event_role')->where('role_id', $target->id)->orderBy('event_id')->pluck('event_id')->all());
        $folded = DB::table('event_role')->where('role_id', $target->id)->where('event_id', $eventB->id)->first();
        $this->assertSame(1, (int) $folded->is_accepted);
        $this->assertSame('g-src', $folded->google_event_id);

        // venue_map_marks
        $this->assertSame($target->id, (int) DB::table('venue_map_marks')->where('id', $movedMark)->value('venue_id'));
        $this->assertNull(DB::table('venue_map_marks')->find($droppedMark));
        $this->assertSame(0, (int) DB::table('venue_map_marks')->where('id', $keptMark)->value('hidden'));

        // participant_bookings
        $this->assertSame($target->id, (int) DB::table('participant_bookings')->where('id', $bookingId)->value('participant_id'));

        // calendar_syncs and microsoft_calendar_syncs
        foreach (['calendar_syncs', 'microsoft_calendar_syncs'] as $table) {
            $this->assertSame(0, DB::table($table)->where('role_id', $source->id)->count(), $table);
            $this->assertSame([$eventA->id, $eventB->id], DB::table($table)->where('role_id', $target->id)->orderBy('event_id')->pluck('event_id')->all(), $table);
        }

        // event_feeds: moved off the source's sub-schedule, and the address the target reads is dropped.
        $moved = DB::table('event_feeds')->find($movedFeed);
        $this->assertSame($target->id, (int) $moved->role_id);
        $this->assertNull($moved->group_id);
        $this->assertNull(DB::table('event_feeds')->find($droppedFeed));
        $this->assertNotNull(DB::table('event_feeds')->find($keptFeed));

        // events: the owner moves, and the id both used stays with the target's event.
        $this->assertSame(0, DB::table('events')->where('creator_role_id', $source->id)->count());
        $this->assertSame($target->id, (int) DB::table('events')->where('id', $eventC->id)->value('creator_role_id'));
        $this->assertNull(DB::table('events')->where('id', $eventC->id)->value('external_id'));
        $this->assertSame('ext-1', DB::table('events')->where('id', $eventD->id)->value('external_id'));

        // gallery_images: the event photo moves as it was, the source's own after the target's.
        $this->assertSame([$target->id, 0], [(int) DB::table('gallery_images')->where('id', $eventPhoto)->value('role_id'), (int) DB::table('gallery_images')->where('id', $eventPhoto)->value('sort_order')]);
        $this->assertSame([$target->id, 5], [(int) DB::table('gallery_images')->where('id', $ownFirst)->value('role_id'), (int) DB::table('gallery_images')->where('id', $ownFirst)->value('sort_order')]);
        $this->assertSame(6, (int) DB::table('gallery_images')->where('id', $ownSecond)->value('sort_order'));

        // role_user: the follower moves, the stronger level wins, nothing is left on the source.
        $this->assertSame(0, DB::table('role_user')->where('role_id', $source->id)->count());
        $levels = DB::table('role_user')->where('role_id', $target->id)->pluck('level', 'user_id')->all();
        $this->assertSame(['owner', 'follower', 'admin'], [$levels[$owner->id], $levels[$follower->id], $levels[$admin->id]]);
        $this->assertCount(3, $levels);

        // role_subscribers: the confirmation carries onto the target's row, the source's row goes.
        $this->assertSame(0, DB::table('role_subscribers')->where('role_id', $source->id)->count());
        $this->assertNotNull(DB::table('role_subscribers')->where('id', $targetBoth)->value('confirmed_at'));
        $this->assertSame($target->id, (int) DB::table('role_subscribers')->where('id', $movedSubscriber)->value('role_id'));
        $this->assertSame(['gone@gmail.com', 'quiet@gmail.com'], DB::table('newsletter_unsubscribes')->where('role_id', $target->id)->orderBy('email')->pluck('email')->all());
        $this->assertSame(0, DB::table('newsletter_unsubscribes')->where('role_id', $source->id)->count());

        // carpool_offers, users, role_sources
        $this->assertSame($target->id, (int) DB::table('carpool_offers')->where('id', $offer)->value('role_id'));
        $this->assertSame($target->id, (int) $follower->fresh()->default_role_id);
        $this->assertSame($target->id, (int) DB::table('role_sources')->where('id', $movedSource)->value('source_role_id'));
        $this->assertNull(DB::table('role_sources')->find($droppedSource));
        $this->assertSame(0, DB::table('role_sources')->where('source_role_id', $source->id)->count());
    }

    public function test_an_ownerless_target_takes_the_owner_of_the_schedule_merged_into_it(): void
    {
        $owner = $this->createOwner();
        $source = $this->createRole($owner, 'venue', ['name' => 'Anchor Bar', 'email_verified_at' => null]);

        // A placeholder nobody runs, which the owner follows (and so may edit).
        $target = new Role;
        $target->subdomain = 'stub'.strtolower(Str::random(10));
        $target->type = 'venue';
        $target->name = 'The Anchor';
        $target->save();
        $this->followRole($owner, $target);

        $this->actingAs($owner)
            ->post(route('role.merge', ['subdomain' => $source->subdomain]), ['target_subdomain' => $target->subdomain])
            ->assertRedirect(route('following'));

        $this->assertSame($owner->id, $target->fresh()->user_id);
        $this->assertSame('owner', DB::table('role_user')->where('role_id', $target->id)->where('user_id', $owner->id)->value('level'));
    }

    public function test_a_claimed_source_is_refused_and_nothing_moves(): void
    {
        $owner = $this->createOwner();
        $target = $this->createRole($owner, 'venue', ['name' => 'The Anchor']);
        $source = $this->createRole($owner, 'venue', ['name' => 'Anchor Bar']);
        $event = $this->createEvent($source);

        $this->actingAs($owner)
            ->from(route('following'))
            ->post(route('role.merge', ['subdomain' => $source->subdomain]), ['target_subdomain' => $target->subdomain])
            ->assertRedirect(route('following'))
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertFalse((bool) $source->fresh()->is_deleted);
        $this->assertSame($source->id, (int) DB::table('event_role')->where('event_id', $event->id)->value('role_id'));

        $this->getJson(route('role.merge_preview', ['subdomain' => $source->subdomain, 'target_subdomain' => $target->subdomain]))
            ->assertStatus(403);
    }
}
