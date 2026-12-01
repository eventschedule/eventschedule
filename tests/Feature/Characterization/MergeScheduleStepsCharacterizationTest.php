<?php

namespace Tests\Feature\Characterization;

use App\Http\Controllers\RoleMergeController;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Merging a schedule into another (RoleMergeController::performMerge()), the cases
 * RoleMergeCharacterizationTest does not reach, pinned before the merge moves into an Action of
 * named steps (docs/REFACTOR_PLAN.md, lane 14): each field of an event link the two schedules
 * share, filled from the source only where the target's is empty; the accept state, which only
 * ever moves to accepted; the owner an ownerless target takes; a subscriber's confirmation.
 *
 * 47 breaks were planted in the method: 36 caught by the merge tests before this file
 * (RoleMergeCharacterizationTest first), nine more by it. Not held, because no request can tell
 * the planted code from the real one:
 * - rethrowing a vendor spot's error other than a duplicate key: only a deadlock or a lock timeout
 *   reaches it, which one test connection cannot make;
 * - `$source->user_id &&` before the real-owner query: with no user_id the query asks for
 *   `user_id is null`, which no team row has.
 */
class MergeScheduleStepsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const FIELDS = [
        'name_translated', 'description_translated', 'description_html_translated',
        'google_event_id', 'caldav_event_uid', 'caldav_event_etag',
    ];

    private function merge(Role $source, Role $target, $owner): void
    {
        $this->actingAs($owner)
            ->post(route('role.merge', ['subdomain' => $source->subdomain]), ['target_subdomain' => $target->subdomain])
            ->assertRedirect(route('following'));
    }

    /** The merge itself, with no door in front: the doors' guards are ScheduleMergeGuardsTest's. */
    private function mergeDirectly(Role $source, Role $target): int
    {
        return DB::transaction(fn () => (fn ($source, $target) => $this->performMerge($source, $target))->call(app(RoleMergeController::class), $source, $target));
    }

    /**
     * An owned target keeps its owner, whoever ran the source; an ownerless one takes the source's
     * owner only when that person really runs it (owner or admin), not when the source merely
     * carries their id beside a follow.
     */
    public function test_the_target_takes_an_owner_only_when_it_has_none_and_the_source_had_one(): void
    {
        $runs = $this->createOwner();
        $follows = $this->createOwner();
        $keeper = $this->createOwner();

        $owned = $this->createRole($keeper, 'venue', ['name' => 'Owned']);
        $ran = $this->createRole($runs, 'venue', ['name' => 'Ran']);
        $this->mergeDirectly($ran, $owned);

        $ownerless = $this->createRole($keeper, 'venue', ['name' => 'Ownerless']);
        $ownerless->forceFill(['user_id' => null])->save();
        $stamped = $this->createRole($runs, 'venue', ['name' => 'Stamped']);
        DB::table('role_user')->where('role_id', $stamped->id)->delete();
        $stamped->forceFill(['user_id' => $follows->id])->save();
        $this->followRole($follows, $stamped);
        $this->mergeDirectly($stamped, $ownerless);

        $this->assertSame([$keeper->id, null], [$owned->fresh()->user_id, $ownerless->fresh()->user_id]);
    }

    /** A subscriber on both keeps the target's confirmation when it has one, and takes the source's when it has none. */
    public function test_a_subscriber_on_both_keeps_the_targets_confirmation(): void
    {
        $owner = $this->createOwner();
        $target = $this->createRole($owner, 'venue', ['name' => 'The Anchor']);
        $source = $this->createRole($owner, 'venue', ['name' => 'Anchor Bar']);
        $row = fn (Role $role, string $email, ?string $at) => DB::table('role_subscribers')->insertGetId([
            'role_id' => $role->id, 'email' => $email, 'token' => bin2hex(random_bytes(32)), 'confirmed_at' => $at,
        ]);
        $row($source, 'both@gmail.com', '2026-01-02 10:00:00');
        $confirmed = $row($target, 'both@gmail.com', '2026-03-04 10:00:00');
        $row($source, 'late@gmail.com', '2026-01-02 10:00:00');
        $pending = $row($target, 'late@gmail.com', null);

        $this->mergeDirectly($source, $target);

        $this->assertSame(
            ['2026-03-04 10:00:00', '2026-01-02 10:00:00'],
            [DB::table('role_subscribers')->where('id', $confirmed)->value('confirmed_at'), DB::table('role_subscribers')->where('id', $pending)->value('confirmed_at')]
        );
    }

    /** Written after the attach: attaching a schedule starts its translations empty. */
    private function fillLink(int $eventId, Role $role, array $values): void
    {
        DB::table('event_role')->where('event_id', $eventId)->where('role_id', $role->id)->update($values);
    }

    private function link(int $eventId, Role $role): array
    {
        return (array) DB::table('event_role')->where('event_id', $eventId)->where('role_id', $role->id)
            ->first(['is_accepted', 'group_id', ...self::FIELDS]);
    }

    public function test_a_shared_event_link_takes_only_what_the_target_left_empty(): void
    {
        $owner = $this->createOwner();
        $target = $this->createRole($owner, 'venue', ['name' => 'The Anchor']);
        $source = $this->createRole($owner, 'venue', ['name' => 'Anchor Bar', 'email_verified_at' => null]);
        $sourceGroup = $this->createGroup($source, ['name' => 'Upstairs']);
        $targetGroup = $this->createGroup($target, ['name' => 'Downstairs']);

        $filled = array_combine(self::FIELDS, array_map(fn ($f) => 'source '.$f, self::FIELDS));
        $kept = array_combine(self::FIELDS, array_map(fn ($f) => 'target '.$f, self::FIELDS));

        // Empty on the target: every field and the sub-schedule come from the source.
        $empty = $this->createEvent($target, ['name' => 'Empty There']);
        $empty->roles()->attach($source->id, ['is_accepted' => true, 'group_id' => $sourceGroup->id]);
        $this->fillLink($empty->id, $source, $filled);

        // Filled on the target: nothing is taken; an accepted target stays accepted.
        $full = $this->createEvent($target, ['name' => 'Full There']);
        DB::table('event_role')->where('event_id', $full->id)->where('role_id', $target->id)
            ->update(['group_id' => $targetGroup->id] + $kept);
        $full->roles()->attach($source->id, ['is_accepted' => false, 'group_id' => $sourceGroup->id]);
        $this->fillLink($full->id, $source, $filled);

        // Pending on the target and pending on the source: still pending.
        $pending = $this->createEvent($target, ['name' => 'Pending There']);
        DB::table('event_role')->where('event_id', $pending->id)->where('role_id', $target->id)->update(['is_accepted' => null]);
        $pending->roles()->attach($source->id, ['is_accepted' => null]);

        $this->merge($source, $target, $owner);

        $this->assertSame(['is_accepted' => 1, 'group_id' => $sourceGroup->id] + $filled, $this->link($empty->id, $target));
        $this->assertSame(['is_accepted' => 1, 'group_id' => $targetGroup->id] + $kept, $this->link($full->id, $target));
        $this->assertNull($this->link($pending->id, $target)['is_accepted']);
        $this->assertSame(0, DB::table('event_role')->where('role_id', $source->id)->count());
    }
}
