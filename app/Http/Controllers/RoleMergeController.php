<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\MergeSchedule;
use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Merging schedules: one into another, a curator's duplicate venues, and the duplicates among the
 * schedules a person follows. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleMergeController extends Controller
{
    use Traits\FindsDuplicateSchedules;

    public function mergePreview(Request $request, $subdomain)
    {
        $source = Role::subdomain($subdomain)->where('is_deleted', false)->firstOrFail();
        $targetSubdomain = $request->input('target_subdomain');

        if (! $targetSubdomain) {
            return response()->json(['error' => __('messages.not_authorized')], 422);
        }

        $target = Role::subdomain($targetSubdomain)->where('is_deleted', false)->firstOrFail();
        $user = auth()->user();

        if (! $this->canMergeRoles($source, $target, $user)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if ($source->hasLiveBilling()) {
            return response()->json(['error' => __('messages.merge_source_has_subscription')], 422);
        }

        $totalEvents = DB::table('event_role')->where('role_id', $source->id)->count();
        $targetEventIds = DB::table('event_role')->where('role_id', $target->id)->pluck('event_id');
        $overlapCount = $targetEventIds->isEmpty()
            ? 0
            : DB::table('event_role')
                ->where('role_id', $source->id)
                ->whereIn('event_id', $targetEventIds)
                ->count();

        return response()->json([
            'source_name' => $source->getDisplayName(false),
            'target_name' => $target->getDisplayName(false),
            'event_count' => $totalEvents,
            'overlap_count' => $overlapCount,
        ]);
    }

    public function mergeInto(Request $request, $subdomain)
    {
        $source = Role::subdomain($subdomain)->where('is_deleted', false)->firstOrFail();
        $targetSubdomain = $request->input('target_subdomain');

        if (! $targetSubdomain) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $target = Role::subdomain($targetSubdomain)->where('is_deleted', false)->firstOrFail();
        $user = auth()->user();

        if (! $this->canMergeRoles($source, $target, $user)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // A merge soft-deletes the source, and a deleted schedule must not go on being billed.
        // Refused rather than cancelled on the owner's behalf: ending a paid plan should be a
        // decision they make on the Plan tab, not a side effect of tidying up duplicates. After
        // the authorization check, so it tells nobody else that the schedule has a paid plan.
        if ($source->hasLiveBilling()) {
            return redirect()->back()->with('error', __('messages.merge_source_has_subscription'));
        }

        $eventCount = 0;
        DB::transaction(function () use ($source, $target, &$eventCount) {
            $eventCount = app(MergeSchedule::class)->handle($source, $target);
        });

        $message = str_replace(
            [':count', ':target'],
            [$eventCount, $target->getDisplayName(false)],
            __('messages.merged_into_count')
        );

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'event_count' => $eventCount, 'message' => $message]);
        }

        return redirect(route('following'))->with('message', $message);
    }

    private function canMergeRoles(Role $source, Role $target, $user, bool $allowDeletedSource = false, bool $allowDeletedTarget = false): bool
    {
        if (! $user) {
            return false;
        }

        if ($source->id === $target->id) {
            return false;
        }

        if ($source->type !== $target->type) {
            return false;
        }

        if ($allowDeletedSource && $source->is_deleted) {
            // User::roles() filters is_deleted=false, so isEditableBy returns false
            // for any soft-deleted role. Check role_user directly so the original
            // owner can still merge a venue they (or another session) soft-deleted.
            // Mirror isEditableBy: followers can edit unclaimed venues, so allow them
            // to merge unclaimed soft-deleted ones too.
            $allowedLevels = $source->isClaimed() || $source->hasRealOwner()
                ? ['owner', 'admin']
                : ['owner', 'admin', 'follower'];

            $hasDirectEditor = DB::table('role_user')
                ->where('role_id', $source->id)
                ->where('user_id', $user->id)
                ->whereIn('level', $allowedLevels)
                ->exists();

            if (! $hasDirectEditor) {
                return false;
            }
        } elseif (! (new ScheduleAccess($source))->isEditableBy($user)) {
            return false;
        }

        // Mirror isEditableBy(): owner/admin always, plus follower on an unclaimed
        // target. An unclaimed venue has no verified operator to protect from a
        // curator consolidating their own duplicates.
        if ($allowDeletedTarget && $target->is_deleted) {
            $allowedLevels = $target->isClaimed() || $target->hasRealOwner()
                ? ['owner', 'admin']
                : ['owner', 'admin', 'follower'];

            $hasDirectTargetEditor = DB::table('role_user')
                ->where('role_id', $target->id)
                ->where('user_id', $user->id)
                ->whereIn('level', $allowedLevels)
                ->exists();

            if (! $hasDirectTargetEditor) {
                return false;
            }
        } elseif (! (new ScheduleAccess($target))->isEditableBy($user)) {
            return false;
        }

        // Source must be unclaimed to prevent destroying someone else's verified record.
        if ($source->isClaimed()) {
            return false;
        }

        return true;
    }

    /**
     * True when both roles share at least one owner/admin user, i.e. they are managed by
     * the same person. Used to decide whether a curator's acceptance should carry onto a
     * co-owned venue/talent.
     */
    private function rolesShareOwner(Role $a, Role $b): bool
    {
        return DB::table('role_user as a')
            ->join('role_user as b', 'a.user_id', '=', 'b.user_id')
            ->where('a.role_id', $a->id)
            ->where('b.role_id', $b->id)
            ->whereIn('a.level', ['owner', 'admin'])
            ->whereIn('b.level', ['owner', 'admin'])
            ->exists();
    }

    public function mergeVenues($subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('home')->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $groups = $this->venueDuplicateGroups($role, auth()->user()->id);

        return view('role/merge_venues', [
            'groups' => $groups,
            'backUrl' => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']),
            'mergeUrl' => route('role.merge_venues_group', ['subdomain' => $role->subdomain]),
            'previewUrl' => route('role.merge_venues_preview', ['subdomain' => $role->subdomain]),
            'dismissUrl' => route('role.merge_venues_dismiss', ['subdomain' => $role->subdomain]),
            'introKey' => 'merge_venues_intro',
            'emptyStateKey' => 'merge_venues_empty_state',
            'eventCountKey' => 'merge_venues_future_events_count',
        ]);
    }

    /**
     * True iff every id in $ids comes from a single duplicate group. Prevents
     * crafted requests from mixing venues that happen to each be in some
     * duplicate group but not the same one.
     */
    /**
     * The account-wide group (mergeableGroups()) whose WHOLE set holds every one of $ids, or null.
     *
     * @return array<int, Role>|null
     */
    private function fullGroupOf(array $groups, array $ids): ?array
    {
        foreach ($groups as $group) {
            if (! array_diff($ids, $group[0]->full_ids ?? [])) {
                return $group;
            }
        }

        return null;
    }

    private function idsBelongToSingleGroup(array $groups, array $ids): bool
    {
        foreach ($groups as $group) {
            $groupIds = array_map(fn ($v) => $v->id, $group);
            if (! array_diff($ids, $groupIds)) {
                return true;
            }
        }

        return false;
    }

    public function mergeVenuesGroupPreview(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return response()->json(['error' => __('messages.not_authorized')], 422);
        }

        $allIds = array_merge([$targetId], $sourceIds);
        $groups = $this->venueDuplicateGroups($role, auth()->user()->id);
        if (! $this->idsBelongToSingleGroup($groups, $allIds)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $target = Role::where('id', $targetId)->where('type', 'venue')->firstOrFail();

        // Scope counts to this curator's future, accepted events so the dialog
        // matches the per-venue totals shown on the page. The merge itself still
        // re-points every event_role row (past + future); this only changes what
        // the preview reports to the user.
        $curatorEventIds = DB::table('event_role')
            ->where('role_id', $role->id)
            ->where('is_accepted', true)
            ->pluck('event_id');

        $futureCuratorEventIds = Event::whereIn('id', $curatorEventIds)
            ->upcomingOrOngoing()
            ->pluck('id');

        $sourceEventIds = DB::table('event_role')
            ->whereIn('role_id', $sourceIds)
            ->whereIn('event_id', $futureCuratorEventIds)
            ->pluck('event_id')
            ->unique();
        $totalEvents = $sourceEventIds->count();

        $targetEventIds = DB::table('event_role')
            ->where('role_id', $target->id)
            ->whereIn('event_id', $futureCuratorEventIds)
            ->pluck('event_id')
            ->unique();
        $overlapEvents = $sourceEventIds->intersect($targetEventIds)->count();

        return response()->json([
            'source_count' => count($sourceIds),
            'total_events' => $totalEvents,
            'overlap_events' => $overlapEvents,
            'target_name' => $target->getDisplayName(false),
            'target_is_deleted' => (bool) $target->is_deleted,
        ]);
    }

    public function mergeVenuesGroup(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $user = auth()->user();
        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $allIds = array_merge([$targetId], $sourceIds);
        $groups = $this->venueDuplicateGroups($role, $user->id);
        if (! $this->idsBelongToSingleGroup($groups, $allIds)) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.not_authorized'));
        }

        $target = Role::where('id', $targetId)->where('type', 'venue')->firstOrFail();
        $sources = Role::whereIn('id', $sourceIds)->where('type', 'venue')->get();

        // Curator-driven merge: the screen guard above requires the user to be
        // an editor of the curator schedule, and idsBelongToSingleGroup() above
        // proves every venue in this request is part of this curator's duplicate
        // set. Venue-level access (canMergeRoles -> isEditableBy) is the wrong
        // gate here because curator-imported venues frequently have no role_user
        // row for the curator's editors - EventRepo::saveEvent's followNewRoles
        // flag is false for Eventbrite, WhatsApp, and guest-submission paths.
        // Structural checks only; partition so a single bad row (e.g. someone
        // claimed a venue between page render and submit) doesn't abort the batch.
        //
        // Two things the group test does not prove, because a group is only "same name, same
        // country, on one of this curator's coming events": that a source is nobody's, and that
        // the caller has any say over the target.
        $callerRunsTarget = DB::table('role_user')
            ->where('role_id', $target->id)
            ->where('user_id', $user->id)
            ->whereIn('level', ['owner', 'admin'])
            ->exists();

        // A venue its owner deleted is not brought back by somebody else's tidying.
        if ($target->is_deleted && $target->hasRealOwner() && ! $callerRunsTarget) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        [$validated, $skipped] = $sources->partition(function ($source) use ($target, $user, $callerRunsTarget) {
            if ($source->id === $target->id) {
                return false;
            }
            if ($source->type !== $target->type) {
                return false;
            }

            // Never destroy a claimed venue's verified record.
            if ($source->isClaimed()) {
                return false;
            }

            // Nor a venue somebody runs, unless the caller is one of the people who run it. An
            // owned venue with no verified contact is not a placeholder.
            if ($source->hasRealOwner() && ! $user->isEditor($source->subdomain)) {
                return false;
            }

            // A source's team comes over with it (MergeSchedule keeps each person's level). Onto
            // a venue the caller does not run, that put the caller's own owner row on somebody
            // else's venue.
            if (! $callerRunsTarget && DB::table('role_user')->where('role_id', $source->id)->where('level', '!=', 'follower')->exists()) {
                return false;
            }

            // Nor one that is still paying for a plan - see mergeInto().
            if ($source->hasLiveBilling()) {
                return false;
            }

            return true;
        });

        if ($validated->isEmpty()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $eventCount = 0;
        DB::transaction(function () use ($role, $validated, $target, &$eventCount) {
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
            if ($this->rolesShareOwner($role, $target)) {
                // Events sitting on the target venue but not yet accepted there...
                $pendingEventIds = DB::table('event_role')
                    ->where('role_id', $target->id)
                    ->where(fn ($q) => $q->whereNull('is_accepted')->orWhere('is_accepted', false))
                    ->pluck('event_id');

                // ...that the curator has already accepted. Materialised (no event_role subquery inside
                // the UPDATE) to avoid MySQL error 1093 (can't update a table referenced by a subquery
                // in its own WHERE).
                $acceptedEventIds = DB::table('event_role')
                    ->where('role_id', $role->id)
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

        if ($skipped->isNotEmpty()) {
            $message = str_replace(
                [':done', ':total', ':skipped', ':target'],
                [$validated->count(), $sources->count(), $skipped->count(), $target->getDisplayName(false)],
                __('messages.merge_venues_partial_result')
            );
        } else {
            $message = str_replace(
                [':count', ':target'],
                [$eventCount, $target->getDisplayName(false)],
                __('messages.merged_into_count')
            );
        }

        $remaining = count($this->venueDuplicateGroups($role, $user->id));
        $next = $remaining > 0
            ? route('role.merge_venues', ['subdomain' => $subdomain])
            : route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);

        return redirect($next)->with('message', $message);
    }

    public function dismissVenueMergeSuggestion(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $venueIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('venue_ids', [])));
        if (count($venueIds) < 2) {
            return redirect()->back();
        }

        $groups = $this->venueDuplicateGroups($role, auth()->user()->id);
        if (! $this->idsBelongToSingleGroup($groups, $venueIds)) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.not_authorized'));
        }

        $hash = DismissedVenueMergeSuggestion::hashForVenueIds($venueIds);

        DismissedVenueMergeSuggestion::firstOrCreate([
            'user_id' => auth()->user()->id,
            'role_id' => $role->id,
            'venue_ids_hash' => $hash,
        ]);

        return redirect()->route('role.merge_venues', ['subdomain' => $subdomain]);
    }

    /**
     * Duplicate-venue groups across everything the user is connected to, rather than across one
     * schedule's upcoming events.
     *
     * The per-schedule version keys off event_role, so it can only ever see venues that carry
     * events. The venues that actually pile up are the opposite: stubs invented by an import or
     * a calendar sync that were never attached to anything, which is exactly what clutters the
     * venue picker and the Following list. Soft-deleted venues are included on purpose - they
     * still hold event_role rows, so a "deleted" duplicate is precisely what needs merging.
     *
     * Each venue is decorated with $venue->future_event_count (its TOTAL event count here) and
     * $venue->ids_hash, which the shared merge view and the dismissal check both read.
     *
     * $type 'talent' gives the same page for participant schedules: a curator who types a team
     * under "Someone new" for every game ends up with one stub per game, all followed by them.
     * Those are grouped on their WHOLE name and country (sameNameGroups()), never on the leading
     * comma segment the venue key uses, because an act is routinely called "Earth, Wind & Fire".
     *
     * @return array<int, array<int, Role>>
     */
    private function userVenueDuplicateGroups(User $user, string $type = 'venue'): array
    {
        return $this->userDuplicateGroupsByType($user, [$type])[$type];
    }

    public function mergeMyVenues()
    {
        return $this->mergeMyDuplicates('venue');
    }

    public function mergeMyParticipants()
    {
        return $this->mergeMyDuplicates('talent');
    }

    public function mergeMyVenuesPreview(Request $request)
    {
        return $this->mergeMyDuplicatesPreview($request, 'venue');
    }

    public function mergeMyParticipantsPreview(Request $request)
    {
        return $this->mergeMyDuplicatesPreview($request, 'talent');
    }

    public function mergeMyVenuesGroup(Request $request)
    {
        return $this->mergeMyDuplicatesGroup($request, 'venue');
    }

    public function mergeMyParticipantsGroup(Request $request)
    {
        return $this->mergeMyDuplicatesGroup($request, 'talent');
    }

    public function dismissMyVenueMergeSuggestion(Request $request)
    {
        return $this->dismissMyMergeSuggestion($request, 'venue');
    }

    public function dismissMyParticipantMergeSuggestion(Request $request)
    {
        return $this->dismissMyMergeSuggestion($request, 'talent');
    }

    /** The route names of the account-wide merge page for one type of schedule. */
    private static function myMergeRoute(string $type, string $action = ''): string
    {
        return ($type === 'venue' ? 'following.merge_venues' : 'following.merge_participants').$action;
    }

    private function mergeMyDuplicates(string $type)
    {
        if (is_demo_mode()) {
            return redirect()->route('home')->with('error', __('messages.demo_mode_restriction'));
        }

        return view('role/merge_venues', $this->myVenueMergeViewData(
            $this->userVenueDuplicateGroups(auth()->user(), $type),
            $type
        ));
    }

    /** Shared view payload so one merge view serves both the curator page and this one. */
    private function myVenueMergeViewData(array $groups, string $type = 'venue'): array
    {
        $data = [
            'groups' => $groups,
            'backUrl' => route('following'),
            'mergeUrl' => route(self::myMergeRoute($type, '_group')),
            'previewUrl' => route(self::myMergeRoute($type, '_preview')),
            'dismissUrl' => route(self::myMergeRoute($type, '_dismiss')),
            'introKey' => 'merge_venues_intro_all',
            'emptyStateKey' => 'merge_venues_empty_state_all',
            'eventCountKey' => 'merge_venues_events_count',
        ];

        if ($type === 'talent') {
            $data['titleKey'] = 'merge_participants_title';
            $data['introKey'] = 'merge_participants_intro_all';
            $data['emptyStateKey'] = 'merge_participants_empty_state_all';
            $data['summaryKey'] = 'merge_participants_summary_counts';
            $data['previewSummaryKey'] = 'merge_participants_preview_summary';
        }

        return $data;
    }

    private function mergeMyDuplicatesPreview(Request $request, string $type)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return response()->json(['error' => __('messages.not_authorized')], 422);
        }

        $groups = $this->userVenueDuplicateGroups(auth()->user(), $type);
        if (! $this->fullGroupOf($groups, array_merge([$targetId], $sourceIds))) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $target = Role::where('id', $targetId)->where('type', $type)->firstOrFail();

        // Every event, not just the upcoming ones: this page is not scoped to a schedule, so
        // there is no "on this schedule" window to match.
        $sourceEventIds = DB::table('event_role')
            ->whereIn('role_id', $sourceIds)
            ->pluck('event_id')
            ->unique();

        $targetEventIds = DB::table('event_role')
            ->where('role_id', $target->id)
            ->pluck('event_id')
            ->unique();

        return response()->json([
            'source_count' => count($sourceIds),
            'total_events' => $sourceEventIds->count(),
            'overlap_events' => $sourceEventIds->intersect($targetEventIds)->count(),
            'target_name' => $target->getDisplayName(false),
            'target_is_deleted' => (bool) $target->is_deleted,
        ]);
    }

    private function mergeMyDuplicatesGroup(Request $request, string $type)
    {
        if (is_demo_mode()) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $user = auth()->user();
        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $groups = $this->userVenueDuplicateGroups($user, $type);
        if (! $this->fullGroupOf($groups, array_merge([$targetId], $sourceIds))) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.not_authorized'));
        }

        $target = Role::where('id', $targetId)->where('type', $type)->firstOrFail();
        $sources = Role::whereIn('id', $sourceIds)->where('type', $type)->get();

        // Partition rather than reject the batch, matching the curator flow: one venue someone
        // claimed between render and submit should not cost the user the other four merges.
        // allowDeleted* on both sides because soft-deleted duplicates are the point of the page,
        // and isEditableBy() goes through User::roles(), which filters them out.
        [$validated, $skipped] = $sources->partition(
            // Still billing counts as skipped, like a claimed venue - see mergeInto().
            fn (Role $source) => $this->canMergeRoles($source, $target, $user, true, true) && ! $source->hasLiveBilling()
        );

        if ($validated->isEmpty()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $eventCount = 0;
        DB::transaction(function () use ($validated, $target, &$eventCount) {
            foreach ($validated as $source) {
                $eventCount += app(MergeSchedule::class)->handle($source, $target);
            }

            if ($target->is_deleted) {
                $target->is_deleted = false;
                $target->save();
            }
        });

        if ($skipped->isNotEmpty()) {
            $message = str_replace(
                [':done', ':total', ':skipped', ':target'],
                [$validated->count(), $sources->count(), $skipped->count(), $target->getDisplayName(false)],
                __($type === 'venue' ? 'messages.merge_venues_partial_result' : 'messages.merge_participants_partial_result')
            );
        } else {
            $message = str_replace(
                [':count', ':target'],
                [$eventCount, $target->getDisplayName(false)],
                __('messages.merged_into_count')
            );
        }

        $next = count($this->userVenueDuplicateGroups($user, $type)) > 0
            ? route(self::myMergeRoute($type))
            : route('following');

        return redirect($next)->with('message', $message);
    }

    private function dismissMyMergeSuggestion(Request $request, string $type)
    {
        if (is_demo_mode()) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $venueIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('venue_ids', [])));
        if (count($venueIds) < 2) {
            return redirect()->back();
        }

        $groups = $this->userVenueDuplicateGroups(auth()->user(), $type);
        $group = $this->fullGroupOf($groups, $venueIds);
        if (! $group) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.not_authorized'));
        }

        // The whole group's hash (mergeableGroups()), not the posted ids': the page shows only
        // what can be merged, and "Not duplicates" is about every schedule of that name.
        DismissedVenueMergeSuggestion::firstOrCreate([
            'user_id' => auth()->user()->id,
            'role_id' => null,
            'venue_ids_hash' => $group[0]->dismiss_hash,
        ]);

        return redirect()->route(self::myMergeRoute($type));
    }
}
