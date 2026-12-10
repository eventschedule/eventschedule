<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what the two doors that merge a set of duplicate venues do once the sources are allowed
 * (RoleMergeController::mergeVenuesGroup() for a curator, ::mergeMyDuplicatesGroup() for a person's
 * own), ahead of the merge going down to one Action: every source merged, the events moved counted
 * across all of them, a deleted target brought back, all of it in one transaction, and for a
 * curator that shares an owner or admin with the target, the curator's acceptance carried onto the
 * target for the events still waiting there.
 */
class MergeDuplicatesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function stubVenue(string $name, array $attrs = []): Role
    {
        $venue = new Role;
        $venue->subdomain = 'stub'.strtolower(Str::random(10));
        $venue->type = 'venue';
        $venue->name = $name;
        $venue->address1 = $name;
        $venue->email = null;
        $venue->phone = null;
        foreach ($attrs as $key => $value) {
            $venue->{$key} = $value;
        }
        $venue->save();

        return $venue->fresh();
    }

    private function pivot(Event $event, Role $role): mixed
    {
        return DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->value('is_accepted');
    }

    /**
     * A curator, a target venue and two placeholder duplicates, each source on $perSource of the
     * curator's coming events. $targetLevel puts the curator's owner on the target at that level.
     *
     * @return array{0: User, 1: Role, 2: Role, 3: Role, 4: Role}
     */
    private function curatorSet(?string $targetLevel, int $perSource = 1): array
    {
        $caller = $this->createOwner();
        $curator = $this->createCurator($caller, ['country_code' => 'us']);
        $target = $this->createRole($this->createOwner(), 'venue', ['name' => 'Harbour Hall', 'country_code' => 'us']);
        if ($targetLevel) {
            $target->users()->attach($caller->id, ['level' => $targetLevel]);
        }
        $sources = [];
        foreach ([1, 2] as $i) {
            $sources[] = $this->stubVenue('Harbour Hall', ['country_code' => 'us']);
        }
        foreach (array_merge([$target], $sources) as $n => $venue) {
            foreach (range(1, $n === 0 ? 1 : $perSource) as $ignored) {
                $event = $this->createEvent($curator, ['creator_role_id' => $curator->id, 'user_id' => $caller->id]);
                $event->roles()->attach($venue->id, ['is_accepted' => true]);
            }
        }

        return [$caller, $curator, $target->fresh(), $sources[0], $sources[1]];
    }

    private function curatorMerge(User $caller, Role $curator, Role $target, array $sources)
    {
        return $this->actingAs($caller)->post(route('role.merge_venues_group', ['subdomain' => $curator->subdomain]), [
            'target_id' => UrlUtils::encodeId($target->id),
            'source_ids' => array_map(fn ($s) => UrlUtils::encodeId($s->id), $sources),
        ]);
    }

    public function test_a_curator_merges_every_source_and_counts_every_event_moved(): void
    {
        [$caller, $curator, $target, $a, $b] = $this->curatorSet(null, 2);

        $this->curatorMerge($caller, $curator, $target, [$a, $b])
            ->assertSessionHas('message', str_replace([':count', ':target'], [4, $target->getDisplayName(false)], __('messages.merged_into_count')));

        $this->assertTrue((bool) $a->fresh()->is_deleted);
        $this->assertTrue((bool) $b->fresh()->is_deleted);
        $this->assertSame(5, DB::table('event_role')->where('role_id', $target->id)->count());
    }

    public function test_a_deleted_target_nobody_runs_is_brought_back(): void
    {
        [$caller, $curator, $target, $a] = $this->curatorSet(null);
        DB::table('role_user')->where('role_id', $target->id)->delete();
        Role::where('id', $target->id)->update(['is_deleted' => true, 'user_id' => null, 'email_verified_at' => null]);

        $this->curatorMerge($caller, $curator, $target, [$a])->assertSessionHas('message');

        $this->assertFalse((bool) $target->fresh()->is_deleted);
        $this->assertTrue((bool) $a->fresh()->is_deleted);
    }

    /** @return array<string, array{0: ?string, 1: bool}> */
    public static function sharedOwners(): array
    {
        return [
            'owner of the target' => ['owner', true],
            'admin of the target' => ['admin', true],
            'a follower of the target' => ['follower', false],
            'nobody in common' => [null, false],
        ];
    }

    #[DataProvider('sharedOwners')]
    public function test_the_curators_acceptance_is_carried_onto_a_target_it_shares_an_owner_with(?string $level, bool $carried): void
    {
        [$caller, $curator, $target, $a] = $this->curatorSet($level);

        // On the target and accepted by the curator: waiting (null), declined (false), accepted.
        $waiting = $this->createEvent($curator, ['creator_role_id' => $curator->id]);
        $waiting->roles()->attach($target->id, ['is_accepted' => null]);
        $declined = $this->createEvent($curator, ['creator_role_id' => $curator->id]);
        $declined->roles()->attach($target->id, ['is_accepted' => false]);
        // Waiting on the target, but the curator has not accepted it either.
        $notOnCurator = $this->createEvent($target, ['creator_role_id' => $target->id]);
        DB::table('event_role')->where('event_id', $notOnCurator->id)->update(['is_accepted' => null]);
        $notOnCurator->roles()->attach($curator->id, ['is_accepted' => false]);
        // Accepted by the curator and not on the target at all.
        $elsewhere = $this->createEvent($curator, ['creator_role_id' => $curator->id]);

        $this->curatorMerge($caller, $curator, $target, [$a])->assertSessionHas('message');

        $this->assertSame($carried ? 1 : null, $this->pivot($waiting, $target) === null ? null : (int) $this->pivot($waiting, $target));
        $this->assertSame($carried ? 1 : 0, (int) $this->pivot($declined, $target));
        $this->assertNull($this->pivot($notOnCurator, $target));
        $this->assertSame(0, (int) $this->pivot($notOnCurator, $curator), 'the curator row is never written');
        $this->assertNull($this->pivot($elsewhere, $target), 'nothing is added to the target');
        $this->assertSame(1, (int) $this->pivot($waiting, $curator));
    }

    public function test_the_targets_owner_following_the_curator_is_not_an_owner_in_common(): void
    {
        [$caller, $curator, $target, $a] = $this->curatorSet(null);
        $curator->users()->attach($target->user_id, ['level' => 'follower']);
        $waiting = $this->createEvent($curator, ['creator_role_id' => $curator->id]);
        $waiting->roles()->attach($target->id, ['is_accepted' => null]);

        $this->curatorMerge($caller, $curator, $target, [$a])->assertSessionHas('message');

        $this->assertNull($this->pivot($waiting, $target));
    }

    public function test_a_curators_merge_that_fails_leaves_everything_as_it_was(): void
    {
        [$caller, $curator, $target, $a, $b] = $this->curatorSet('owner');
        $waiting = $this->createEvent($curator, ['creator_role_id' => $curator->id]);
        $waiting->roles()->attach($target->id, ['is_accepted' => null]);
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'update `event_role` set `is_accepted`')) {
                throw new \RuntimeException('the disk is full');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->curatorMerge($caller, $curator, $target, [$a, $b]);
            $this->fail('the failure reaches the door');
        } catch (\RuntimeException $e) {
            $this->assertSame('the disk is full', $e->getMessage());
        }

        $this->assertFalse((bool) $a->fresh()->is_deleted);
        $this->assertFalse((bool) $b->fresh()->is_deleted);
        $this->assertSame(2, DB::table('event_role')->where('role_id', $target->id)->count());
    }

    /** @return array{0: User, 1: Role, 2: Role, 3: Role} */
    private function mySet(): array
    {
        $owner = $this->createOwner();
        $real = $this->createRole($owner, 'venue', ['name' => 'Ozen Bar', 'city' => 'Tel Aviv', 'country_code' => 'il']);
        $talent = $this->createRole($owner, 'talent');
        $orphans = [];
        foreach ([2, 3] as $events) {
            $orphan = $this->stubVenue('Ozen Bar', ['city' => 'Tel Aviv', 'country_code' => 'il']);
            $this->followRole($owner, $orphan);
            foreach (range(1, $events) as $ignored) {
                $this->createEvent($talent)->roles()->attach($orphan->id, ['is_accepted' => true]);
            }
            $orphans[] = $orphan;
        }

        return [$owner, $real, $orphans[0], $orphans[1]];
    }

    private function myMerge(User $owner, Role $target, array $sources)
    {
        return $this->actingAs($owner)->post(route('following.merge_venues_group'), [
            'target_id' => UrlUtils::encodeId($target->id),
            'source_ids' => array_map(fn ($s) => UrlUtils::encodeId($s->id), $sources),
        ]);
    }

    public function test_my_own_merge_counts_every_event_moved_and_brings_a_deleted_target_back(): void
    {
        [$owner, $real, $a, $b] = $this->mySet();
        Role::where('id', $real->id)->update(['is_deleted' => true]);

        $this->myMerge($owner, $real, [$a, $b])
            ->assertSessionHas('message', str_replace([':count', ':target'], [5, $real->fresh()->getDisplayName(false)], __('messages.merged_into_count')));

        $this->assertFalse((bool) $real->fresh()->is_deleted);
        $this->assertTrue((bool) $a->fresh()->is_deleted);
        $this->assertTrue((bool) $b->fresh()->is_deleted);
    }

    public function test_my_own_merge_that_fails_leaves_everything_as_it_was(): void
    {
        [$owner, $real, $a, $b] = $this->mySet();
        Role::where('id', $real->id)->update(['is_deleted' => true]);
        DB::listen(function ($query) use ($real) {
            if (str_starts_with($query->sql, 'update `roles` set `is_deleted`') && in_array($real->id, $query->bindings)) {
                throw new \RuntimeException('the disk is full');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->myMerge($owner, $real, [$a, $b]);
            $this->fail('the failure reaches the door');
        } catch (\RuntimeException $e) {
            $this->assertSame('the disk is full', $e->getMessage());
        }

        $this->assertFalse((bool) $a->fresh()->is_deleted);
        $this->assertFalse((bool) $b->fresh()->is_deleted);
        $this->assertTrue((bool) $real->fresh()->is_deleted);
    }
}
