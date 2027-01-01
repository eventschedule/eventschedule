<?php

namespace App\Actions\Schedules;

use App\Models\EventFeed;
use App\Models\Role;
use App\Models\VendorMapOccupant;
use App\Services\Events\LinkRights;
use App\Services\Participants\ParticipantBookings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Merging one schedule into another: everything that pointed at the source (its events, its team
 * and audience, its calendars, feeds, pictures, map marks and bookings) is moved onto the target,
 * and the source is soft-deleted. Was RoleMergeController::performMerge() (lane 14). Its doors in
 * RoleMergeController decide who may merge what (canMergeRoles() and the duplicate-venue guards)
 * and hold the transaction this runs in.
 */
final class MergeSchedule
{
    /**
     * Merge source role into target. Caller must wrap in a DB::transaction.
     * Returns the number of event_role rows moved (excludes overlap-only events).
     */
    public function handle(Role $source, Role $target): int
    {
        $this->moveVendorSpots($source, $target);

        // Each link keeps what it says about rights over its event as it moves. A schedule nobody
        // runs has nobody to hand any on from.
        LinkRights::withdrawIfNobodyRuns($source);
        LinkRights::withdrawIfNobodyRuns($target);

        $eventCount = $this->moveEventLinks($source, $target);

        $this->moveVenueMapMarks($source, $target);

        // Booking details follow the merge on both sides: what a schedule kept ABOUT the source
        // is now about the target, and what the source kept about the people on its events is
        // the target's. Where the target already has that pair the two are folded into one.
        ParticipantBookings::mergeSchedules($source->id, $target->id);

        $this->moveCalendarSyncs($source, $target);

        $this->moveFeeds($source, $target);

        $this->moveEvents($source, $target);

        $this->moveGallery($source, $target);

        $this->moveTeam($source, $target);

        $this->moveAudience($source, $target);

        // Re-point carpool_offers.role_id so offers attached to the source venue
        // continue to surface against the merged-into venue. Source is only
        // soft-deleted, so the FK's nullOnDelete wouldn't fire on its own.
        DB::table('carpool_offers')
            ->where('role_id', $source->id)
            ->update(['role_id' => $target->id]);

        // Re-point users whose landing schedule was the source. Every read site re-filters
        // is_deleted, so leaving it would not error - it would silently drop them to "no
        // default schedule" instead of following the venue they merged into.
        DB::table('users')
            ->where('default_role_id', $source->id)
            ->update(['default_role_id' => $target->id]);

        $this->repointRoleSources($source, $target);

        // Soft-delete the source.
        $source->is_deleted = true;
        $source->save();

        // Deliberately no eager reconcile here. Re-pointing role_sources above is what makes the
        // data correct: the curator's own is_auto_sourced rows are untouched by a venue merge,
        // and the events they point at have just been moved onto the target, which the
        // eligibility rule reads - so there is no window in which the curator is missing events.
        // Running CuratorSourceService::reconcile() as well would put an insert and a delete of
        // up to curator_source_batch rows EACH, per source, inside the caller's transaction and
        // hold row locks on event_role for the length of an HTTP request. The five-minute pass
        // picks up anything genuinely outstanding.
        return $eventCount;
    }

    /** The source's places on a market's vendor map, one at a time. */
    private function moveVendorSpots(Role $source, Role $target): void
    {
        // A vendor page that stood on a market's map stands there as the page it is merged into.
        // One at a time: the same stall on the same day for both would break the one-vendor rule,
        // and that row is left with the source (which the merge then retires).
        foreach (VendorMapOccupant::where('vendor_role_id', $source->id)->get() as $vendorRow) {
            try {
                $vendorRow->forceFill(['vendor_role_id' => $target->id])->save();
            } catch (QueryException $e) {
                // A duplicate approved spot for that day: keep the target's. Anything else (a
                // deadlock, a lock timeout) has rolled the merge back and must not pass silently.
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
            }
        }
    }

    /**
     * The source's event links: moved to the target, or folded into the target's own link to the
     * same event. Returns how many were moved.
     */
    private function moveEventLinks(Role $source, Role $target): int
    {
        // (Re-)read existing target event ids inside the helper so when this
        // is called repeatedly in a loop (group merge), each call sees the
        // state left by the previous call and respects the (event_id, role_id)
        // unique on event_role.
        $existingEventIds = DB::table('event_role')
            ->where('role_id', $target->id)
            ->pluck('event_id')
            ->all();

        $movedQuery = DB::table('event_role')->where('role_id', $source->id);

        if (! empty($existingEventIds)) {
            $movedQuery->whereNotIn('event_id', $existingEventIds);
        }

        $eventCount = $movedQuery->update(['role_id' => $target->id]);

        // For overlapping (event_id) rows on source and target, backfill
        // non-empty source pivot fields onto the target row when the
        // target's field is empty. Prevents silent data loss on merge.
        if (! empty($existingEventIds)) {
            $overlappingSourceRows = DB::table('event_role')
                ->where('role_id', $source->id)
                ->whereIn('event_id', $existingEventIds)
                ->get();

            $marked = LinkRights::ready();

            $pivotFields = [
                'name_translated',
                'description_translated',
                'description_html_translated',
                'is_accepted',
                'group_id',
                'google_event_id',
                'caldav_event_uid',
                'caldav_event_etag',
            ];

            foreach ($overlappingSourceRows as $sourceRow) {
                $targetRow = DB::table('event_role')
                    ->where('role_id', $target->id)
                    ->where('event_id', $sourceRow->event_id)
                    ->first();

                if (! $targetRow) {
                    continue;
                }

                $updates = [];
                foreach ($pivotFields as $field) {
                    if ($field === 'is_accepted') {
                        // Tri-state: null=pending, true=accepted, false=declined.
                        // Promote to accepted if either side was accepted; never
                        // silently demote a target that was accepted. Nor let a yes that nobody
                        // gave (a source nobody ran) answer for the people of a target that is
                        // still asked, or said no: the event waits for them.
                        $answered = $sourceRow->is_accepted && (! $marked || $sourceRow->gives_rights || ! $targetRow->gives_rights);
                        $merged = $targetRow->is_accepted || $answered;
                        if ((bool) $merged !== (bool) $targetRow->is_accepted) {
                            $updates['is_accepted'] = (bool) $merged;
                        }

                        continue;
                    }
                    if (empty($targetRow->{$field}) && ! empty($sourceRow->{$field})) {
                        $updates[$field] = $sourceRow->{$field};
                    }
                }

                // The source's people keep the say they had over an event they accepted, where the
                // target's link gives none. Never the other way round, and never more than that:
                // AGREED does not make an old event the schedule's own.
                if ($marked && $sourceRow->is_accepted && $sourceRow->gives_rights && ! $targetRow->gives_rights) {
                    $updates['gives_rights'] = LinkRights::AGREED;
                }

                if (! empty($updates)) {
                    DB::table('event_role')
                        ->where('role_id', $target->id)
                        ->where('event_id', $sourceRow->event_id)
                        ->update($updates);
                }
            }
        }

        // Drop the now-merged source pivot rows for overlapping events.
        DB::table('event_role')->where('role_id', $source->id)->delete();

        return $eventCount;
    }

    private function moveVenueMapMarks(Role $source, Role $target): void
    {
        // What a schedule's owner decided about the merged-away venue on THEIR venue map (off it,
        // or a pin placed by hand) now belongs to the venue it became. Where the target already
        // has that owner's decision, the target's stands and the source's row is dropped.
        $markedFor = DB::table('venue_map_marks')->where('venue_id', $target->id)->pluck('role_id');
        DB::table('venue_map_marks')->where('venue_id', $source->id)->whereNotIn('role_id', $markedFor)->update(['venue_id' => $target->id]);
        DB::table('venue_map_marks')->where('venue_id', $source->id)->delete();
    }

    private function moveCalendarSyncs(Role $source, Role $target): void
    {
        // Re-point calendar_syncs.role_id from source to target so future
        // Google/CalDAV sync doesn't lose state or PATCH/DELETE the wrong
        // calendar event. Drop source rows that would collide with an existing
        // (user_id, event_id, target_id) row first.
        $collisionIds = DB::table('calendar_syncs as src')
            ->join('calendar_syncs as tgt', function ($j) {
                $j->on('src.user_id', '=', 'tgt.user_id')
                    ->on('src.event_id', '=', 'tgt.event_id');
            })
            ->where('src.role_id', $source->id)
            ->where('tgt.role_id', $target->id)
            ->pluck('src.id');

        if ($collisionIds->isNotEmpty()) {
            DB::table('calendar_syncs')->whereIn('id', $collisionIds)->delete();
        }

        DB::table('calendar_syncs')
            ->where('role_id', $source->id)
            ->update(['role_id' => $target->id]);

        // Same treatment for Outlook. microsoft_calendar_syncs has its own
        // (user_id, event_id, role_id) unique, and its cascadeOnDelete never fires because the
        // source is only soft-deleted - so without this the rows dangle on a dead schedule and
        // the next Graph sync loses its event ids.
        $microsoftCollisionIds = DB::table('microsoft_calendar_syncs as src')
            ->join('microsoft_calendar_syncs as tgt', function ($j) {
                $j->on('src.user_id', '=', 'tgt.user_id')
                    ->on('src.event_id', '=', 'tgt.event_id');
            })
            ->where('src.role_id', $source->id)
            ->where('tgt.role_id', $target->id)
            ->pluck('src.id');

        if ($microsoftCollisionIds->isNotEmpty()) {
            DB::table('microsoft_calendar_syncs')->whereIn('id', $microsoftCollisionIds)->delete();
        }

        DB::table('microsoft_calendar_syncs')
            ->where('role_id', $source->id)
            ->update(['role_id' => $target->id]);
    }

    private function moveFeeds(Role $source, Role $target): void
    {
        // The merged-away schedule's feeds go on reading into the one it became: their events
        // are re-pointed below, and a feed left on a deleted schedule would never be read again
        // while its events lived on with nothing keeping them up to date. A feed of an address
        // the target already reads is dropped (one address is one feed per schedule), and its
        // items go with it: the target's own feed finds the same events by its own ledger.
        if (EventFeed::tablesReady()) {
            $read = DB::table('event_feeds')->where('role_id', $target->id)->pluck('url_hash');
            DB::table('event_feeds')->where('role_id', $source->id)->whereIn('url_hash', $read)->delete();
            DB::table('event_feeds')->where('role_id', $source->id)->update(['role_id' => $target->id, 'group_id' => null]);
        }
    }

    private function moveEvents(Role $source, Role $target): void
    {
        // events.external_id is unique for the schedule that owns the event, so an id both
        // schedules use would stop the re-point below with a duplicate key, inside this
        // transaction. The target's event keeps the id and the merged-away schedule's loses it.
        $takenExternalIds = DB::table('events')
            ->where('creator_role_id', $target->id)
            ->whereNotNull('external_id')
            ->pluck('external_id');
        if ($takenExternalIds->isNotEmpty()) {
            DB::table('events')
                ->where('creator_role_id', $source->id)
                ->whereIn('external_id', $takenExternalIds)
                ->update(['external_id' => null]);
        }

        // Re-point events.creator_role_id so CheckData doesn't later "auto-fix"
        // by picking an arbitrary role on the event.
        DB::table('events')
            ->where('creator_role_id', $source->id)
            ->update(['creator_role_id' => $target->id]);
    }

    private function moveGallery(Role $source, Role $target): void
    {
        // Gallery rows follow: an event's photos belong to its (now re-pointed) owner, and the
        // source schedule's own gallery is appended after the target's, which would otherwise
        // take them with it when the source row is deleted below (role_id cascades).
        DB::table('gallery_images')
            ->where('role_id', $source->id)
            ->whereNotNull('event_id')
            ->update(['role_id' => $target->id]);

        $targetGallerySize = (int) DB::table('gallery_images')
            ->where('role_id', $target->id)
            ->whereNull('event_id')
            ->max('sort_order');

        DB::table('gallery_images')
            ->where('role_id', $source->id)
            ->whereNull('event_id')
            ->update([
                'role_id' => $target->id,
                'sort_order' => DB::raw('sort_order + '.($targetGallerySize + 1)),
            ]);
    }

    /** The source's team and followers, each at the stronger of their two levels, and its owner. */
    private function moveTeam(Role $source, Role $target): void
    {
        // Whether the source's nominal owner actually runs it, decided BEFORE the pivots move.
        // canMergeRoles only requires the source to be UNCLAIMED, and an unclaimed role can still
        // carry someone else's user_id - ConvertsLocationToVenue stamps user_id on every venue it
        // invents while attaching that user only as a follower. Without this test, merging a venue
        // you happen to follow could hand its stranger owner your survivor.
        $sourceHasRealOwner = $source->user_id && DB::table('role_user')
            ->where('role_id', $source->id)
            ->where('user_id', $source->user_id)
            ->whereIn('level', ['owner', 'admin'])
            ->exists();

        // Move role_user (followers/owners) that don't already exist on target.
        $targetLevels = DB::table('role_user')
            ->where('role_id', $target->id)
            ->pluck('level', 'user_id');

        $targetUserIds = $targetLevels->keys()->all();

        // A user on BOTH schedules keeps the stronger of the two levels. Without this the
        // target's level always won, so merging a venue you own into one you merely follow
        // demoted you to follower on the survivor and took away your own edit rights.
        if (! empty($targetUserIds)) {
            $sourceOverlap = DB::table('role_user')
                ->where('role_id', $source->id)
                ->whereIn('user_id', $targetUserIds)
                ->get(['user_id', 'level']);

            foreach ($sourceOverlap as $row) {
                $targetLevel = $targetLevels[$row->user_id] ?? null;
                if ($this->isStrongerLevel($row->level, $targetLevel)) {
                    DB::table('role_user')
                        ->where('role_id', $target->id)
                        ->where('user_id', $row->user_id)
                        ->update(['level' => $row->level]);
                }
            }
        }

        DB::table('role_user')
            ->where('role_id', $source->id)
            ->when(! empty($targetUserIds), function ($q) use ($targetUserIds) {
                $q->whereNotIn('user_id', $targetUserIds);
            })
            ->update(['role_id' => $target->id]);

        DB::table('role_user')->where('role_id', $source->id)->delete();

        // An unclaimed target absorbing a genuinely owned source keeps the owner. Otherwise the
        // survivor stays ownerless forever: isClaimed() never turns true, and the AI import's
        // is_claimable flag (keyed on user_id) would offer someone else's venue to anyone.
        if (! $target->user_id && $sourceHasRealOwner) {
            $target->user_id = $source->user_id;
            $target->save();
        }
    }

    /** The source's subscribers and its suppression list. */
    private function moveAudience(Role $source, Role $target): void
    {
        // Re-point role_subscribers and its suppression list onto the survivor.
        //
        // Both are unique on (role_id, email), so a bare update() throws 1062 the moment one
        // address exists on both schedules - and this runs inside the merge's transaction.
        //
        // Delete-the-collisions-then-update, via a self-join, rather than plucking the target's
        // emails into a whereNotIn: a venue with tens of thousands of subscribers would build a
        // query with that many bind parameters and hit MySQL's placeholder limit mid-merge. The
        // join keeps it to one bounded statement, and it sidesteps 1093 (which forbids a subquery
        // on the table being written) because a multi-table DELETE is allowed to read its own
        // target.
        // Carry the stronger confirmation across before the collision rows are dropped. The delete
        // below keeps the TARGET's row, so a confirmed source colliding with a pending target would
        // demote somebody who has already proved their mailbox - while their follower pivot moves
        // across regardless, leaving them mailed through all_followers with the audience tab
        // rendering "Awaiting confirmation, so they are not emailed" beside their name.
        DB::table('role_subscribers as dst')
            ->join('role_subscribers as src', function ($join) use ($source) {
                $join->on('src.email', '=', 'dst.email')
                    ->where('src.role_id', '=', $source->id);
            })
            ->where('dst.role_id', $target->id)
            ->whereNull('dst.confirmed_at')
            ->whereNotNull('src.confirmed_at')
            // A confirmation outranks a sign-up held for review (issue #144) on the target too.
            ->update(['dst.confirmed_at' => DB::raw('src.confirmed_at'), 'dst.held_at' => null]);

        foreach (['role_subscribers', 'newsletter_unsubscribes'] as $table) {
            DB::table($table.' as src')
                ->join($table.' as dst', function ($join) use ($target) {
                    $join->on('dst.email', '=', 'src.email')
                        ->where('dst.role_id', '=', $target->id);
                })
                ->where('src.role_id', $source->id)
                ->delete();

            DB::table($table)->where('role_id', $source->id)->update(['role_id' => $target->id]);
        }
    }

    /**
     * Carry role_sources across a merge, in both directions.
     *
     * A curator may list a VENUE as an event source (saveEventSources accepts talent and venue),
     * so a merged-away venue can be somebody's source. The FK is onDelete('cascade'), but the
     * source is only soft-deleted here, so nothing fires - the same reason carpool_offers above
     * needs an explicit re-point. Left alone, CuratorSourceService::applyEligibility() stops
     * matching the row (it requires source_role.is_deleted = false), and the next
     * app:sync-curator-sources pass DELETES every is_auto_sourced event_role row that source was
     * feeding while linkMissing() adds nothing back, because the survivor is not in role_sources.
     * The curator's calendar silently empties for that venue.
     *
     * Two curators can be merged as well, hence the second pass over role_id.
     */
    private function repointRoleSources(Role $source, Role $target): void
    {

        // The source as somebody's SOURCE.
        $asSource = DB::table('role_sources')->where('source_role_id', $source->id)->get();
        $curatorsAlreadyOnTarget = DB::table('role_sources')
            ->where('source_role_id', $target->id)
            ->pluck('role_id')
            ->all();

        foreach ($asSource as $row) {
            // Self-referential (the target's own curator row), or a duplicate of a row the
            // curator already holds - the unique is (role_id, source_role_id), so these have to
            // be dropped rather than updated.
            if ((int) $row->role_id === (int) $target->id
                || in_array($row->role_id, $curatorsAlreadyOnTarget)) {
                DB::table('role_sources')->where('id', $row->id)->delete();

                continue;
            }

            DB::table('role_sources')->where('id', $row->id)->update(['source_role_id' => $target->id]);
            $curatorsAlreadyOnTarget[] = $row->role_id;
        }

        // The source as a CURATOR in its own right.
        $asCurator = DB::table('role_sources')->where('role_id', $source->id)->get();
        $sourcesAlreadyOnTarget = DB::table('role_sources')
            ->where('role_id', $target->id)
            ->pluck('source_role_id')
            ->all();

        foreach ($asCurator as $row) {
            if ((int) $row->source_role_id === (int) $target->id
                || in_array($row->source_role_id, $sourcesAlreadyOnTarget)) {
                DB::table('role_sources')->where('id', $row->id)->delete();

                continue;
            }

            DB::table('role_sources')->where('id', $row->id)->update(['role_id' => $target->id]);
            $sourcesAlreadyOnTarget[] = $row->source_role_id;
        }
    }

    /**
     * True when $level grants strictly more than $against. Unknown/missing levels rank lowest.
     *
     * viewer and follower rank EQUAL on purpose - neither is strictly better than the other here.
     * A viewer is on the team but read-only, while a follower gets edit rights on an UNCLAIMED
     * role (Role::isEditableBy) and is the only level that appears on the Following page
     * (User::following). Ranking viewer above follower would have a merge quietly relabel a
     * followed venue as viewer, dropping it off Following and, when it is unclaimed, taking away
     * the edit rights this promotion exists to protect. Equal means the target keeps its own
     * level, which is the pre-existing behaviour, and only a genuine owner/admin promotion wins.
     */
    private function isStrongerLevel(?string $level, ?string $against): bool
    {
        $rank = ['follower' => 1, 'viewer' => 1, 'admin' => 2, 'owner' => 3];

        return ($rank[$level] ?? 0) > ($rank[$against] ?? 0);
    }
}
