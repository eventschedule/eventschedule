<?php

namespace App\Http\Controllers\Traits;

use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\NameMatch;
use App\Services\Venues\VenueUtils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which schedules look like duplicates: a curator's venues on its coming events, and the schedules
 * a person is connected to, shared by the merge pages, the Following page and the schedule's admin
 * notices since docs/REFACTOR_PLAN.md S2.6 split RoleController. Moved verbatim.
 */
trait FindsDuplicateSchedules
{
    /**
     * Return duplicate-venue groups across a curator schedule's future, accepted
     * events. Each group is an array of Role models sharing a normalized
     * name|city|country key, with $venue->future_event_count and
     * $venue->ids_hash populated. Soft-deleted venues are included (the whole
     * point of the tool). Groups dismissed by $userId are filtered out.
     */
    private function venueDuplicateGroups(Role $schedule, ?int $userId = null): array
    {
        $eventIds = DB::table('event_role')
            ->where('role_id', $schedule->id)
            ->where('is_accepted', true)
            ->pluck('event_id');

        if ($eventIds->isEmpty()) {
            return [];
        }

        $futureEventIds = Event::whereIn('id', $eventIds)
            ->upcomingOrOngoing()
            ->pluck('id');

        if ($futureEventIds->isEmpty()) {
            return [];
        }

        // Per-venue future-event count on this schedule. Use DISTINCT event_id
        // because event_role has one row per (event, venue, group), so an event
        // associated with multiple sub-schedules would otherwise be counted twice.
        $countsByVenue = DB::table('event_role')
            ->whereIn('event_id', $futureEventIds)
            ->select('role_id', DB::raw('COUNT(DISTINCT event_id) as future_event_count'))
            ->groupBy('role_id')
            ->pluck('future_event_count', 'role_id');

        $venueIds = $countsByVenue->keys()->all();

        if (empty($venueIds)) {
            return [];
        }

        $venues = Role::whereIn('id', $venueIds)
            ->where('type', 'venue')
            ->get(['id', 'subdomain', 'name', 'city', 'country_code', 'email_verified_at', 'phone_verified_at', 'user_id', 'is_deleted']);

        foreach ($venues as $venue) {
            $venue->future_event_count = (int) ($countsByVenue[$venue->id] ?? 0); // @phpstan-ignore property.notFound (set on the row for the page, not a column)
        }

        $grouped = VenueUtils::groupDuplicates($venues);

        $dismissedHashes = [];
        if ($userId) {
            $dismissedHashes = DismissedVenueMergeSuggestion::where('user_id', $userId)
                ->where('role_id', $schedule->id)
                ->pluck('venue_ids_hash')
                ->all();
        }

        $groups = [];
        foreach ($grouped as $group) {
            if (count($group) < 2) {
                continue;
            }
            $ids = array_map(fn ($v) => $v->id, $group);
            $hash = DismissedVenueMergeSuggestion::hashForVenueIds($ids);
            if (in_array($hash, $dismissedHashes, true)) {
                continue;
            }
            foreach ($group as $venue) {
                $venue->ids_hash = $hash; // @phpstan-ignore property.notFound (set on the row for the page, not a column)
            }
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * userVenueDuplicateGroups() for several types in one pass, keyed by type: /following
     * counts venues and participants on every load, and two scans were four more queries there.
     *
     * @param  array<int, string>  $types
     * @return array<string, array<int, array<int, Role>>>
     */
    private function userDuplicateGroupsByType(User $user, array $types): array
    {
        $result = array_fill_keys($types, []);

        // The two facts canMergeRoles() would re-query per venue, fetched once. This method runs
        // on every /following load, so a per-member isEditor()/isFollowing() pair would be N+1
        // against exactly the users who have the most duplicates.
        $levelsByRoleId = DB::table('role_user')
            ->where('user_id', $user->id)
            ->pluck('level', 'role_id');

        if ($levelsByRoleId->isEmpty()) {
            return $result;
        }

        // Not $user->roles(): that filters is_deleted, and soft-deleted duplicates are half the
        // point of this page. No column list either - withCount() has already set the query's
        // columns, so Builder::onceWithColumns() would ignore one, and the whole row is needed
        // by the view anyway.
        // COUNT(DISTINCT event_id), not withCount's count(*): event_role holds one row per
        // (event, role, sub-schedule), so a plain count double-counts an event filed under two
        // sub-schedules. Matches what venueDuplicateGroups() does on the curator page.
        $allRoles = Role::whereIn('id', $levelsByRoleId->keys())
            ->whereIn('type', $types)
            ->withCount(['events' => fn ($q) => $q->select(DB::raw('count(distinct events.id)'))])
            ->get();

        foreach ($allRoles as $venue) {
            $venue->future_event_count = (int) $venue->events_count; // @phpstan-ignore property.notFound (set on the row for the page, not a column)
        }

        // Dismissals share the venue table: a hash is of role ids, which are unique across types.
        $dismissedHashes = DismissedVenueMergeSuggestion::where('user_id', $user->id)
            ->whereNull('role_id')
            ->pluck('venue_ids_hash')
            ->all();

        $runIds = VenueUtils::runIds($allRoles->pluck('id')->all());

        foreach ($types as $type) {
            $venues = $allRoles->where('type', $type)->values();
            $result[$type] = $this->mergeableGroups(
                $type === 'venue' ? VenueUtils::duplicateGroups($venues) : self::sameNameGroups($venues),
                $dismissedHashes,
                $levelsByRoleId,
                $runIds
            );
        }

        return $result;
    }

    /**
     * The candidate groups that are worth offering: not dismissed, and with a legal target.
     *
     * @param  array<int, array<int, Role>>  $candidateGroups
     * @param  array<int, string>  $dismissedHashes
     * @return array<int, array<int, Role>>
     */
    /**
     * @param  array<int, int>  $runIds  the candidates somebody runs (VenueUtils::runIds()):
     *                                   "nobody runs it" is that, never ! isClaimed() alone, which
     *                                   reads an owned schedule whose address is unverified as a
     *                                   placeholder (canMergeRoles() would then refuse every merge
     *                                   the page offered, and the notice would never clear).
     */
    private function mergeableGroups(array $candidateGroups, array $dismissedHashes, Collection $levelsByRoleId, array $runIds): array
    {
        // Mirrors isEditableBy() in memory: owner or admin always, a follower only where nobody
        // runs it. Deciding what to DISPLAY is all this does - mergeMyDuplicatesGroup() still
        // runs the real canMergeRoles() per pair on re-fetched rows.
        $editable = fn (Role $role) => in_array($levelsByRoleId[$role->id] ?? null, ['owner', 'admin'], true)
            || (($levelsByRoleId[$role->id] ?? null) === 'follower' && ! $role->isClaimed() && ! in_array($role->id, $runIds));

        $groups = [];

        foreach ($candidateGroups as $group) {
            // A dismissal is stored against the WHOLE group, as it always was, so one made before
            // the page narrowed its groups still holds, and a save can find it from the name
            // alone (EventRepo::existingParticipantNamed()).
            $fullHash = DismissedVenueMergeSuggestion::hashForVenueIds(array_map(fn ($v) => $v->id, $group));

            if (in_array($fullHash, $dismissedHashes, true)) {
                continue;
            }

            // Only what can be merged is offered: the target among the schedules this person may
            // edit, and every one of those nobody has claimed. Someone else's real page that they
            // follow stays off the group rather than taking the group down with it - picked as
            // the target (it wins pickBest()), it used to hide the copies the page is for.
            $offerable = array_values(array_filter($group, $editable));

            if (count($offerable) < 2) {
                continue;
            }

            $target = VenueUtils::pickBest($offerable);
            $shown = array_values(array_filter($offerable, fn (Role $role) => $role->id === $target->id || ! $role->isClaimed()));

            if (count($shown) < 2) {
                continue;
            }

            // Copies that are all deleted are cleaned up already: they are on no list, and a merge
            // would bring one of them back. The deleted copies of one that is still there stay in,
            // because their events belong on it.
            if (collect($shown)->every(fn (Role $role) => (bool) $role->is_deleted)) {
                continue;
            }

            $shownHash = DismissedVenueMergeSuggestion::hashForVenueIds(array_map(fn ($v) => $v->id, $shown));

            if (in_array($shownHash, $dismissedHashes, true)) {
                continue;
            }

            // The whole group rides along: a merge or a dismissal is checked against it, not
            // against what was shown, so a source claimed between render and submit is skipped
            // by canMergeRoles() (the partial-result message) rather than refusing the batch.
            $fullIds = array_map(fn ($v) => $v->id, $group);
            foreach ($shown as $role) {
                $role->ids_hash = $shownHash;
                $role->dismiss_hash = $fullHash;
                $role->full_ids = $fullIds;
            }

            $groups[] = $shown;
        }

        return $groups;
    }

    /**
     * Schedules of one type that share a name and a country, in groups of two or more. The
     * account-wide participant merge page and EventRepo::existingParticipantNamed() use the same
     * key (roles.name_normalized and the country), so what a save reuses and what this page
     * offers to merge never disagree.
     *
     * @return array<int, array<int, Role>>
     */
    private static function sameNameGroups(iterable $roles): array
    {
        $grouped = [];

        foreach ($roles as $role) {
            $name = NameMatch::normalizeForMatch($role->name);

            if ($name === '') {
                continue;
            }

            $grouped[$name.'|'.strtolower((string) $role->country_code)][] = $role;
        }

        return array_values(array_filter($grouped, fn ($group) => count($group) > 1));
    }
}
