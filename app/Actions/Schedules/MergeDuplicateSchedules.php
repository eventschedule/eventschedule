<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A set of duplicate schedules merged into one (RoleMergeController: a curator's duplicate venues,
 * and a person's own duplicate venues or participants), in one transaction: each source by
 * MergeSchedule, the target brought back if it was deleted, and, for a curator's merge into a venue
 * the curator shares an owner or admin with, the curator's acceptance carried onto that venue. The
 * doors decide which sources may go.
 */
final class MergeDuplicateSchedules
{
    /**
     * @param  Collection<int, Role>  $validated  the sources, each already allowed
     * @param  ?Role  $curator  the curator whose duplicates these are, when a curator merges them
     * @return int the events moved
     */
    public function handle(Collection $validated, Role $target, ?Role $curator = null): int
    {
        $eventCount = 0;
        DB::transaction(function () use ($curator, $validated, $target, &$eventCount) {
            foreach ($validated as $source) {
                $eventCount += app(MergeSchedule::class)->handle($source, $target);
            }

            // Auto-revive the target if it was soft-deleted.
            if ($target->is_deleted) {
                $target->is_deleted = false;
                $target->save();
            }

            // When the curator and the target venue are owned by the same user, the merge
            // is a self-consolidation: the events are already accepted on the curator, so
            // accept them on the venue too. Otherwise the venue's own page keeps hiding them
            // (its is_accepted stays false/null from the importer). Gate on co-ownership so a
            // merge into a venue claimed by someone else never force-accepts onto their page.
            if ($curator && self::rolesShareOwner($curator, $target)) {
                // Events sitting on the target venue but not yet accepted there...
                $pendingEventIds = DB::table('event_role')
                    ->where('role_id', $target->id)
                    ->where(fn ($q) => $q->whereNull('is_accepted')->orWhere('is_accepted', false))
                    ->pluck('event_id');

                // ...that the curator has already accepted. Materialised (no event_role subquery inside
                // the UPDATE) to avoid MySQL error 1093 (can't update a table referenced by a subquery
                // in its own WHERE).
                $acceptedEventIds = DB::table('event_role')
                    ->where('role_id', $curator->id)
                    ->where('is_accepted', true)
                    ->whereIn('event_id', $pendingEventIds)
                    ->pluck('event_id');

                if ($acceptedEventIds->isNotEmpty()) {
                    DB::table('event_role')
                        ->where('role_id', $target->id)
                        ->whereIn('event_id', $acceptedEventIds)
                        ->update(['is_accepted' => true]);
                }
            }
        });

        return $eventCount;
    }

    /**
     * True when both roles share at least one owner/admin user, i.e. they are managed by
     * the same person. Used to decide whether a curator's acceptance should carry onto a
     * co-owned venue/talent.
     */
    private static function rolesShareOwner(Role $a, Role $b): bool
    {
        return DB::table('role_user as a')
            ->join('role_user as b', 'a.user_id', '=', 'b.user_id')
            ->where('a.role_id', $a->id)
            ->where('b.role_id', $b->id)
            ->whereIn('a.level', ['owner', 'admin'])
            ->whereIn('b.level', ['owner', 'admin'])
            ->exists();
    }
}
