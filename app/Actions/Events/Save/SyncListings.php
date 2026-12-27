<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Queries\Schedules\ListingTargets;
use App\Services\Outbound\ScheduleWebhooks;
use App\Services\Schedules\CuratorSourceService;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Ticketing\TicketPresets;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The schedules an event is on after a save: the venue and the performers the save resolved,
 * "Also list on" (authoritative for what the saver can see, never for the event's own venue and
 * performers), the creator schedule always, the accept loop, the sub-schedules each is filed
 * under, and the curators that pull from those schedules (a step of App\Actions\Events\SaveEvent).
 * Moved from SaveEvent, where the code read the request: it reads a ListingChoice now, which answers
 * the same questions for its keys.
 */
final class SyncListings
{
    /**
     * @param  list<int>  $keptNotNamed  the schedules the door's keeps carried rather than named (Save\KeepUnsent), whose answer the accept loop leaves alone
     */
    public function handle(ListingChoice $choice, Event $event, $currentRole, $user, ?Role $venue, array $roles, array $roleIds, array $reusedMemberIds, array $keptNotNamed = []): array
    {
        if ($venue) {
            $roles[] = $venue;
            $roleIds[] = $venue->id;
        }

        $selectedCurators = $choice->input('curators', []);
        $selectedCurators = array_map(function ($id) {
            return UrlUtils::decodeId($id);
        }, $selectedCurators);

        // What the user ACTUALLY ticked, before the preservation loop below starts appending
        // attached-but-invisible schedules to $selectedCurators. syncCuratorSources() reads this
        // to decide whether a curator's earlier removal has been undone, and re-ticking is the
        // only way to undo one - so it has to be the submitted tab, not the post-preservation
        // array. Reading the mutated array meant a curator the saving user cannot even see (the
        // normal case for a cross-user source) counted as "just re-ticked", the tombstone was
        // skipped and the accept loop had already flipped the row back to accepted: the event
        // reappeared on the curator's public page against their explicit removal, for good.
        $tickedCurators = $selectedCurators;

        $existingAttachedIds = $event->exists
            ? $event->roles()->pluck('roles.id')->toArray()
            : [];

        $availableSchedules = (new ListingTargets($user))->availableEventSchedules();
        $userVisibleIds = $availableSchedules->pluck('id')->toArray();

        [$selectedCurators, $previousVenueIds, $previousTalentIds] = $this->overrideStalePrechecks($choice, $event, $venue, $reusedMemberIds, $selectedCurators);

        // Only the interactive event form submits these flags; the API and importers never do, so
        // they fall through to the preservation below and never wipe attachments they did not
        // manage. When the form's participants section / venue field IS submitted, a previously-
        // attached talent/venue that is absent from this request was removed there on purpose.
        $membersSubmitted = $choice->boolean('members_submitted');
        $venueSubmitted = $choice->boolean('venue_submitted');

        // Preserve attachments the user has no visibility into. Anything visible
        // in the schedules tab is fully managed by this submission.
        foreach ($existingAttachedIds as $attachedId) {
            if (in_array($attachedId, $userVisibleIds)) {
                continue;
            }
            if (in_array($attachedId, $roleIds)) {
                continue;
            }
            if (in_array($attachedId, $selectedCurators)) {
                continue;
            }
            // Talents/venue the user removed in their dedicated form section (only when that
            // section was actually submitted) must not be resurrected here; otherwise preserve
            // them so programmatic callers that omit the section never lose attachments they did
            // not manage.
            if ($membersSubmitted && in_array($attachedId, $previousTalentIds)) {
                continue;
            }
            if ($venueSubmitted && in_array($attachedId, $previousVenueIds)) {
                continue;
            }
            $selectedCurators[] = $attachedId;
        }

        // A curator the saver only follows that lists the event through its own sources is left
        // off the form (AlsoListOn), so it is kept here as the form used to post it ticked: sync()
        // then leaves its row whole (its sub-schedule, its translations), where dropping and
        // relinking it put the source's sub-schedule back.
        $selectedCurators = array_merge($selectedCurators, $this->followedAndListedAutomatically($event, $availableSchedules));

        // One query for all of them, in the order they were named.
        $selectedCurators = array_values(array_unique(array_filter(array_map('intval', $selectedCurators))));
        $curators = Role::whereIn('id', $selectedCurators)->get()->keyBy('id');
        foreach ($selectedCurators as $curatorId) {
            if ($curator = $curators->get($curatorId)) {
                $roles[] = $curator;
                $roleIds[] = $curator->id;
            }
        }

        // "Also list on" is authoritative for the schedules it lists: one that was attached before
        // this save, is visible to the user and is not in curators[] is detached.
        //
        // But not the event's own venue or participants. Those are decided by the venue field and
        // the participants section, and the list no longer offers them: it used to, as ticked
        // boxes, and to win - unticking the venue there took it off the event while the Event tab
        // still showed it picked. So what those two sections posted on THIS request is exempt:
        // the venue only when its field was submitted, as everywhere else in this method; a
        // performer whenever the save names it, section on the page or not (owner decision,
        // 2026-11-30; until then one named without members_submitted or a tick was taken off).
        $ownVenueIds = ($venueSubmitted && $venue) ? [$venue->id] : [];
        $ownMemberIds = [];
        foreach ((array) ($choice->members ?? []) as $memberId => $member) {
            if ($memberId && strpos($memberId, 'new_') !== 0) {
                $ownMemberIds[] = UrlUtils::decodeId($memberId);
            }
        }
        $ownMemberIds = array_merge($ownMemberIds, $reusedMemberIds);

        if ($currentRole && ! empty($existingAttachedIds)) {
            foreach ($availableSchedules as $schedule) {
                if ($schedule->subdomain === $currentRole->subdomain) {
                    continue;
                }
                if (! in_array($schedule->id, $existingAttachedIds)) {
                    continue;
                }
                if (in_array($schedule->id, $selectedCurators)) {
                    continue;
                }
                if (in_array($schedule->id, $ownVenueIds) || in_array($schedule->id, $ownMemberIds)) {
                    continue;
                }
                $key = array_search($schedule->id, $roleIds);
                if ($key !== false) {
                    unset($roleIds[$key]);
                    $roles = array_values(array_filter($roles, fn ($r) => $r->id !== $schedule->id));
                }
            }
            $roleIds = array_values(array_unique($roleIds));
        }

        $roleIds = $this->keepCreatorRow($event, $roleIds);

        [$autoSourcedBefore, $pivotBefore, $declinedBefore] = $this->pivotsBefore($event);

        $attached = $event->roles()->sync($roleIds)['attached'];

        $this->answerEachSchedule($choice, $event, $currentRole, $user, $roles, $keptNotNamed, $declinedBefore);

        // A box can only remove what the saver RUNS: a curator they merely follow lists the event
        // through its own sources, and only its own team takes it off (Uncurate).
        $runIds = $availableSchedules->filter(fn ($schedule) => ($schedule->pivot->level ?? null) !== 'follower')->pluck('id')->all();

        $this->syncCuratorSources($event, $choice, $currentRole, $runIds, $tickedCurators, $autoSourcedBefore, $existingAttachedIds);

        $this->restoreAutoSourcedPivots($event, $pivotBefore);

        $this->tellWhoIsAsked($event, $roles, $attached, $currentRole);

        return $roles;
    }

    /**
     * The webhook of each schedule this save has put the event on, which sends only for one that
     * is left waiting (ScheduleWebhooks::requested()). Not the schedule the save runs through:
     * where a guest is sending it an event, the form they used tells it, once it is complete.
     *
     * @param  list<int|string>  $attached  the schedules this save added
     */
    private function tellWhoIsAsked(Event $event, array $roles, array $attached, $currentRole): void
    {
        $told = [];

        foreach ($roles as $role) {
            if ($role && in_array((int) $role->id, array_map('intval', $attached), true)
                && $role->id !== $currentRole?->id && ! isset($told[$role->id])) {
                $told[$role->id] = true;
                ScheduleWebhooks::requested($role, $event);
            }
        }
    }

    /** The curators the saver only follows that list this event through their sources, accepted. */
    private function followedAndListedAutomatically(Event $event, $availableSchedules): array
    {
        $followed = $availableSchedules->filter(fn ($schedule) => ($schedule->pivot->level ?? null) === 'follower')->pluck('id')->all();

        if (! $event->exists || ! $followed) {
            return [];
        }

        return DB::table('event_role')
            ->where('event_id', $event->id)
            ->whereIn('role_id', $followed)
            ->where('is_auto_sourced', true)
            ->where('is_accepted', true)
            ->pluck('role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The venues and performers the event was on before this save, and the ticked schedules
     * without the ones the venue field and the participants section have since replaced.
     *
     * @return array{0: array, 1: array, 2: array}
     */
    private function overrideStalePrechecks(ListingChoice $choice, Event $event, ?Role $venue, array $reusedMemberIds, array $selectedCurators): array
    {
        // Roles owned by the dedicated venue field / members section. Empty for a brand-new
        // event; populated from the existing attachments just below.
        $previousVenueIds = [];
        $previousTalentIds = [];

        // The schedules tab pre-checks every attached schedule (including the
        // venue/talent on the event), but the dedicated venue field and members
        // section may have been changed by the user without touching the tab.
        // Treat those stale pre-checks as overridden by the dedicated sections.
        if ($event->exists) {
            $previousVenueIds = $event->roles()
                ->where('roles.type', 'venue')
                ->pluck('roles.id')
                ->toArray();
            foreach ($previousVenueIds as $oldVenueId) {
                if ($venue && $venue->id === $oldVenueId) {
                    continue;
                }
                $selectedCurators = array_values(array_diff($selectedCurators, [$oldVenueId]));
            }

            $submittedMemberRoleIds = [];
            foreach ((array) ($choice->members ?? []) as $memberId => $member) {
                if (! $memberId || strpos($memberId, 'new_') === 0) {
                    continue;
                }
                $submittedMemberRoleIds[] = UrlUtils::decodeId($memberId);
            }
            $submittedMemberRoleIds = array_merge($submittedMemberRoleIds, $reusedMemberIds);
            $previousTalentIds = $event->roles()
                ->where('roles.type', 'talent')
                ->pluck('roles.id')
                ->toArray();
            foreach ($previousTalentIds as $oldTalentId) {
                if (in_array($oldTalentId, $submittedMemberRoleIds)) {
                    continue;
                }
                $selectedCurators = array_values(array_diff($selectedCurators, [$oldTalentId]));
            }
        }

        return [$selectedCurators, $previousVenueIds, $previousTalentIds];
    }

    private function keepCreatorRow(Event $event, array $roleIds): array
    {
        // The creator schedule's own pivot row is not optional. $roleIds is assembled from the
        // form - talent members[], the venue field, curators[] - and none of those sections
        // necessarily names the schedule that CREATED the event, so sync() below would delete its
        // event_role row while events.creator_role_id, written once at insert (see
        // SaveEvent::newEvent()), keeps pointing at it.
        //
        // That divergence is invisible to the owner, who reads sales through events.user_id, and
        // total for a team member, whose only route is the event_role EXISTS in
        // Event::scopeManagedThrough() - no is_accepted value and no plan can rescue a row that is
        // not there. Api\ApiEventController::update() reaches it on every call: it picks
        // $currentRole from an unordered $event->roles loop and its request whitelist never
        // carries the creator.
        //
        // The loop above already protects $currentRole unconditionally for the same reason; the
        // creator simply was never considered. Restored to $roleIds only, deliberately not to
        // $roles: that would re-run autoAcceptsEventFrom() and could flip a deliberate decline
        // back to accepted, and arm 1 of the scope ignores is_accepted for the creator anyway.
        if ($event->creator_role_id && ! in_array($event->creator_role_id, $roleIds)) {
            $creatorRole = Role::find($event->creator_role_id);

            if ($creatorRole && ! $creatorRole->is_deleted) {
                $roleIds[] = $creatorRole->id;
            }
        }

        return $roleIds;
    }

    /**
     * The accept loop: each schedule the save is handed answers the event (unless it turned it
     * down, or the door carried it over without naming it), and a curator and the schedule being
     * edited file it under the sub-schedule the form chose.
     */
    private function answerEachSchedule(ListingChoice $choice, Event $event, $currentRole, $user, array $roles, array $keptNotNamed, array $declinedBefore): void
    {
        $curatorGroups = $choice->input('curator_groups', []);

        // Only an actually-authenticated user counts as the submitter: $user falls back to
        // $currentRole->user above for guest posts, and treating that owner as the submitter
        // would auto-accept every guest submission onto the schedule it was sent to.
        $actingUser = auth()->user() ? $user : null;

        // Schedules the caller carried over rather than named. Api\ApiEventController::update()
        // keeps everything an event is already on (Save\KeepUnsent), so that an update which
        // mentions none of it does not detach it, and this loop would then ANSWER for each one: a
        // venue or a performer that had turned the event down was accepted again by a rename. The
        // keeps hand their list over themselves; nothing the door sends can name one.
        $acceptanceKeptFor = array_map('intval', $keptNotNamed);

        // An event a member made on ANOTHER schedule, which sells tickets or takes sign-ups, waits as
        // a request on a schedule whose ticket preset switch binds that member: accepted at once,
        // it was their prices on the owner's calendar, which is what the switch exists to stop.
        $sellsOrSignsUp = $event->tickets_enabled || $event->rsvp_enabled || filled($event->registration_url);

        foreach ($roles as $role) {
            // Only the schedule's own people may take back its no, by saving the event themselves.
            $keepsItsNo = in_array((int) $role->id, $declinedBefore, true)
                && ! ($actingUser && $actingUser->isMember($role->subdomain));

            if (! $keepsItsNo && ! in_array((int) $role->id, $acceptanceKeptFor, true) && (new ScheduleAccess($role))->autoAcceptsEventFrom($actingUser, $currentRole)
                && ! ($actingUser && $sellsOrSignsUp && (int) $role->id !== (int) $event->creator_role_id
                    && TicketPresets::lockedFor($actingUser, $role))) {
                $event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);
            }

            // If this is a curator and curator_groups is provided, add it to the pivot.
            // The group has to belong to the schedule it is being filed under - both sibling
            // writers check (EventController's guest request, RoleController::saveEventSources) -
            // or a hand-crafted save writes another schedule's groups.id onto this pivot.
            if ($role && $role->isCurator()) {
                $curatorEncodedId = UrlUtils::encodeId($role->id);
                if (isset($curatorGroups[$curatorEncodedId]) && $curatorGroups[$curatorEncodedId]) {
                    $groupId = UrlUtils::decodeId($curatorGroups[$curatorEncodedId]);
                    if ($this->groupBelongsToRole($groupId, $role->id)) {
                        $event->roles()->updateExistingPivot($role->id, ['group_id' => $groupId]);
                    }
                }
            }

            // current_role_group_id names a sub-schedule of whichever attached role OWNS it, and
            // that is not always the subdomain being edited: event/edit.blade.php renders the
            // options from $effectiveRole->groups (the event's creator role) and reads the value
            // back with getGroupIdForSubdomain($effectiveRole->subdomain). Matching on
            // $currentRole meant that whenever the two differed - an event created under a talent
            // and opened from a venue the user also administers - the ownership check failed and
            // the user's choice was silently discarded. Groups are per-role, so at most one
            // attached role can own the posted id, and writing it there is what the form reads.
            if ($role && $choice->has('current_role_group_id') && $choice->current_role_group_id) {
                $groupId = UrlUtils::decodeId($choice->current_role_group_id);
                if ($this->groupBelongsToRole($groupId, $role->id)) {
                    $event->roles()->updateExistingPivot($role->id, ['group_id' => $groupId]);
                }
            }
        }
    }

    /**
     * What the event's pivot rows say before sync() rewrites them: the auto-sourced rows'
     * is_accepted and whole rows (put back after the relink), and the schedules that turned
     * the event down.
     *
     * @return array{0: Collection, 1: Collection, 2: array<int, int>}
     */
    private function pivotsBefore(Event $event): array
    {
        // sync() in handle() detaches any curator that is visible to the saving user but absent from
        // curators[], which for a co-owned curator happens on every programmatic save. The rows
        // it drops are rebuilt by CuratorSourceService further down, so snapshot their
        // is_accepted first: a false there is a removal the curator made on purpose (Uncurate,
        // or unticking this box on an earlier save) and re-linking must not undo it.
        $autoSourcedBefore = $event->exists
            ? DB::table('event_role')
                ->where('event_id', $event->id)
                ->where('is_auto_sourced', true)
                ->pluck('is_accepted', 'role_id')
            : collect();

        // is_accepted is not the only thing worth keeping. linkMissing() rebuilds a dropped row
        // from five columns, so everything else on the pivot is silently reset: the curator's
        // hand-filed sub-schedule reverts to the source's default, the paid-for translations are
        // discarded and re-bought, and the CalDAV dedup keys are lost. Snapshot them and put them
        // back after the relink.
        $pivotBefore = $event->exists
            ? DB::table('event_role')
                ->where('event_id', $event->id)
                ->where('is_auto_sourced', true)
                ->get()
                ->keyBy('role_id')
            : collect();

        // A schedule that turned the event down (is_accepted = 0; a request still waiting is NULL)
        // keeps its answer. handle()'s accept loop answers again for every schedule the save is handed,
        // and the form and an API read-modify-write both hand back the venue the event is still
        // on: a venue that takes requests without approval was accepted again by a rename.
        $declinedBefore = $event->exists
            ? DB::table('event_role')
                ->where('event_id', $event->id)
                ->where('is_accepted', false)
                ->pluck('role_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        return [$autoSourcedBefore, $pivotBefore, $declinedBefore];
    }

    /**
     * Relink this event onto the curators that pull from its schedules, and preserve any
     * removal the curator made by hand.
     *
     * This is the one hook CuratorSourceService needs. Everything else it covers on its own
     * from app:sync-curator-sources; here it also repairs the rows roles()->sync() just
     * detached, which is why it has to run after that and after the accept loop.
     *
     * @param  Collection  $autoSourcedBefore  role_id => is_accepted, as of before sync()
     */
    /**
     * Put back the pivot columns a detach-and-relink cycle would otherwise have reset.
     *
     * CuratorSourceService::linkMissing() rebuilds a dropped auto-sourced row from
     * (event_id, role_id, is_accepted, is_auto_sourced, group_id) only, so a row that was
     * detached by sync() and re-added comes back stripped of everything else on the pivot.
     * Only rows that came back are touched, and only columns that are now empty, so a value the
     * relink DID carry (group_id, taken from the source's configured sub-schedule) still wins.
     *
     * @param  Collection  $pivotBefore  keyed by role_id
     */
    protected function restoreAutoSourcedPivots(Event $event, $pivotBefore): void
    {
        if ($pivotBefore->isEmpty()) {
            return;
        }

        $columns = [
            // group_id first, because it is the one a user actually chose. linkMissing() rebuilds
            // the row with rs.group_id - the SOURCE's configured sub-schedule, usually null - so
            // without this the curator's per-event filing silently reverts on any save that does
            // not carry curators[]. The null-check below is what keeps a genuinely configured
            // rs.group_id winning over a stale snapshot.
            'group_id',
            'name_translated',
            'description_translated',
            'description_html_translated',
            'short_description_translated',
            'google_event_id',
            'caldav_event_uid',
            'caldav_event_etag',
        ];

        $rows = DB::table('event_role')
            ->where('event_id', $event->id)
            ->whereIn('role_id', $pivotBefore->keys()->all())
            // Only the auto-sourced rows. A row that came back HAND-CURATED (ticked in the
            // schedules tab, so sync() re-attached it with is_auto_sourced = 0) is a different
            // row conceptually, and grafting the old auto-sourced values onto it is not what
            // this method is for.
            ->where('is_auto_sourced', true)
            ->get();

        foreach ($rows as $row) {
            $before = $pivotBefore->get($row->role_id);

            if (! $before) {
                continue;
            }

            $restore = [];

            foreach ($columns as $column) {
                if (property_exists($before, $column) && $before->{$column} !== null && $row->{$column} === null) {
                    $restore[$column] = $before->{$column};
                }
            }

            if ($restore) {
                DB::table('event_role')->where('id', $row->id)->update($restore);
            }
        }
    }

    /** A sub-schedule may only be used by the schedule that owns it. */
    protected function groupBelongsToRole($groupId, int $roleId): bool
    {
        return $groupId && Group::where('id', $groupId)->where('role_id', $roleId)->exists();
    }

    protected function syncCuratorSources(Event $event, ListingChoice $choice, ?Role $currentRole, array $userVisibleIds, array $tickedCurators, $autoSourcedBefore, array $attachedBefore = []): void
    {
        app(CuratorSourceService::class)->syncEvent($event);

        $tombstoned = [];

        // A removal made on an earlier request. Restore it however this one arrived: without
        // this a plain API update - which sends no curators[] at all - detaches the curator,
        // syncEvent() relinks it accepted, and a removal from days ago quietly reverses.
        //
        // Unless the user has just ticked that curator back on, which is the only way to undo a
        // removal. Read from the submitted tab, so a request that never rendered it (the API,
        // importers, calendar sync) cannot clear a removal by omission.
        $reTicked = $choice->boolean('curators_submitted') ? $tickedCurators : [];

        foreach ($autoSourcedBefore as $roleId => $wasAccepted) {
            if ($wasAccepted !== null && ! $wasAccepted && ! in_array((int) $roleId, $reTicked)) {
                $tombstoned[] = (int) $roleId;
            }
        }

        // A removal made on this request. The schedules tab is only authoritative when it was
        // actually rendered, so without the marker (the API, importers, calendar sync) an absent
        // curators[] means "not managed here" rather than "unticked". Read the relinked rows back
        // rather than the pre-save snapshot, so a hand-curated row the source has now adopted is
        // caught too.
        if ($choice->boolean('curators_submitted')) {
            $shownTicked = array_map(fn ($id) => (int) UrlUtils::decodeId($id), array_filter((array) $choice->input('curators_shown_ticked', []), 'is_string'));

            // The schedule being edited is deliberately left out of that tab
            // (event/edit.blade.php filters it from $schedules), so it is absent from
            // curators[] on every save and must never be read as an untick - otherwise
            // saving a sourced event from the curator's own form drops it off that
            // curator. Same guard the detach loop above uses.
            //
            // And only a box the user saw ticked: a curator the event was ALREADY on, or one the
            // form drew ticked (curators_shown_ticked: a copy ticks the source's curators). A box
            // the user never saw ticked was not unticked. A curator that follows the saver's venue
            // (a source) and that the saver follows (so it is in the tab) sat unticked on every
            // NEW event and every copy, and each save turned off the listing its source had just
            // made: one curator lost 28 of 40 coming events that way (2026-12). $userVisibleIds
            // here is the curators the saver RUNS (handle()): one they only follow is not theirs to
            // take an event off.
            $unticked = array_values(array_intersect(array_diff(
                $userVisibleIds,
                $tickedCurators,
                array_filter([$currentRole?->id])
            ), array_map('intval', array_merge($attachedBefore, $shownTicked))));

            if ($unticked) {
                $tombstoned = array_merge($tombstoned, DB::table('event_role')
                    ->where('event_id', $event->id)
                    ->whereIn('role_id', $unticked)
                    ->where('is_auto_sourced', true)
                    ->pluck('role_id')
                    ->map(fn ($id) => (int) $id)
                    ->all());
            }
        }

        $tombstoned = array_unique($tombstoned);

        if (! $tombstoned) {
            return;
        }

        DB::table('event_role')
            ->where('event_id', $event->id)
            ->whereIn('role_id', $tombstoned)
            ->where('is_auto_sourced', true)
            ->update(['is_accepted' => false]);
    }
}
