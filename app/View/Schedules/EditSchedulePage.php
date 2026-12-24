<?php

namespace App\View\Schedules;

use App\Models\AnalyticsSocialClicksDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Queries\Schedules\ListingTargets;
use App\Queries\Schedules\ScheduleConnections;
use App\Services\Media\ImageUtils;
use App\Services\Schedules\NameMatch;
use App\Services\Schedules\NotificationEmails;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A schedule's settings page (role/edit): what its sections read besides the schedule itself. A
 * page view-model of RoleController::edit(), which checks that the person may edit the schedule
 * and looks it up, its sub-schedules loaded, before it asks for this.
 */
final class EditSchedulePage
{
    public function load(User $user, Role $role): array
    {
        $approvedSubdomainNames = [];
        if ($role->approved_subdomains) {
            $approvedSubdomainNames = Role::whereIn('subdomain', $role->approved_subdomains)
                ->pluck('name', 'subdomain')
                ->toArray();
        }

        $availableCurators = collect();
        if (! $role->isCurator()) {
            $availableCurators = (new ListingTargets($user))->allCurators();
        }

        [$sourceSchedules, $suggestedSources, $sourceEventCounts] = $this->sources($role);

        // Role::users() loads no microsoft_calendar_id, and without it the Outlook select opened
        // on "Select a calendar" for a schedule that syncs with a chosen one.
        $pivot = $role->users()->withPivot('microsoft_calendar_id')->where('user_id', $user->id)->first()?->pivot;
        $notificationSettings = array_merge(
            ['new_sale' => false, 'new_request' => true, 'new_fan_content' => false, 'new_feedback' => false, 'new_poll_option' => false, 'installment_due' => true, 'weekly_digest' => true, 'feed' => true],
            json_decode($pivot->notification_settings ?? '{}', true)
        );

        $eventCategoryCounts = $role->events()
            ->select('category_id', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->pluck('cnt', 'category_id')
            ->all();

        [$mergeCandidates, $mergeSuggestion] = $this->mergeCandidates($user, $role);

        return [
            'user' => $user,
            'role' => $role,
            'title' => __('messages.edit_schedule'),
            ...StyleChoices::all(),
            'approvedSubdomainNames' => $approvedSubdomainNames,
            'availableCurators' => $availableCurators,
            'sourceSchedules' => $sourceSchedules,
            'suggestedSources' => $suggestedSources,
            'sourceEventCounts' => $sourceEventCounts,
            'notificationSettings' => $notificationSettings,
            'notificationEmailSettings' => (new NotificationEmails($role))->notificationEmailSettings(),
            'userCalendarId' => $pivot?->google_calendar_id,
            'userMicrosoftCalendarId' => $pivot?->microsoft_calendar_id,
            'event_category_counts' => $eventCategoryCounts,
            'mergeCandidates' => $mergeCandidates,
            'mergeSuggestion' => $mergeSuggestion,
            'socialClickTotals' => $this->socialClickTotals($role),
            'linksRole' => TypedLinks::on($role),
            'listAnimationPreviewEvents' => $this->listAnimationPreviewEvents($role),
        ];
    }

    /**
     * A curator's event sources (the talent and venue schedules it pulls events from), how many of
     * each one's events it shows, and the schedules it might add.
     *
     * @return array{0: Collection, 1: Collection, 2: array<string, int>}
     */
    private function sources(Role $role): array
    {
        // Event sources: the talent/venue schedules this curator pulls events from.
        $sourceSchedules = collect();
        $suggestedSources = collect();
        $sourceEventCounts = [];
        if ($role->exists && $role->isCurator()) {
            $sourceSchedules = $role->sources()
                ->with('sourceRole')
                ->get()
                ->filter(fn ($source) => $source->sourceRole !== null)
                ->sortBy(fn ($source) => $source->sourceRole->name)
                ->values();

            // How many of each source's events are on this curator's calendar right now.
            //
            // Coverage, not provenance: filtering on is_auto_sourced here would read zero for a
            // venue that already fans its events across through default_curator_ids and is ALSO
            // listed as a source, because linkMissing() never overwrites the row the push side
            // wrote first, so no auto-sourced row is ever created. A working source reporting
            // "none" is worse than showing no number at all.
            //
            // er.is_accepted drops an event the curator removed by hand - that leaves an
            // is_accepted = false tombstone which unlinkStale() deliberately keeps - and
            // src.is_accepted stops a source that has not accepted the event onto its own
            // schedule from taking credit for it.
            //
            // event_role records no provenance, so an event covered by two sources counts under
            // both and these do not sum to the curator's event total.
            if ($sourceSchedules->isNotEmpty()) {
                $landed = DB::table('event_role as src')
                    ->join('event_role as er', function ($join) use ($role) {
                        $join->on('er.event_id', '=', 'src.event_id')
                            ->where('er.role_id', '=', $role->id)
                            ->where('er.is_accepted', '=', true);
                    })
                    ->whereIn('src.role_id', $sourceSchedules->pluck('source_role_id')->all())
                    ->where('src.is_accepted', true)
                    ->groupBy('src.role_id')
                    ->select('src.role_id', DB::raw('COUNT(DISTINCT src.event_id) as event_count'))
                    ->pluck('event_count', 'src.role_id');

                // Keyed by subdomain: that is all the view's row list carries, since it can be
                // rebuilt from old() input after a failed save.
                $sourceEventCounts = $sourceSchedules
                    ->mapWithKeys(fn ($source) => [
                        $source->sourceRole->subdomain => (int) ($landed[$source->source_role_id] ?? 0),
                    ])
                    ->all();
            }

            // Schedules this curator has already shared events with, minus the ones it
            // already pulls from. Same event_role self-join the AI import venue list uses.
            $alreadySourced = $sourceSchedules->pluck('source_role_id')->all();
            $connectedIds = (new ScheduleConnections($role))->connectedRoleIds('venue')
                ->merge((new ScheduleConnections($role))->connectedRoleIds('talent'))
                ->reject(fn ($id) => in_array($id, $alreadySourced));

            // The twelve it shares the most events with, and never one with no name: ordered by
            // name, the nameless placeholders a calendar import leaves (a random subdomain and a
            // null name) sorted first and filled every slot with an empty "+" (a curator with 410
            // connected schedules, 19 of them nameless, 2026-11-22). Those are named after their
            // address now, and withOwnName() still leaves them out.
            if ($connectedIds->isNotEmpty()) {
                $shared = DB::table('event_role as mine')
                    ->join('event_role as theirs', 'theirs.event_id', '=', 'mine.event_id')
                    ->where('mine.role_id', $role->id)
                    ->whereIn('theirs.role_id', $connectedIds)
                    ->groupBy('theirs.role_id')
                    ->selectRaw('theirs.role_id, COUNT(DISTINCT mine.event_id) AS n')
                    ->pluck('n', 'theirs.role_id');

                $suggestedSources = Role::whereIn('id', $connectedIds)
                    ->withOwnName()
                    ->get(['id', 'subdomain', 'name'])
                    ->sortBy([fn ($a, $b) => ($shared[$b->id] ?? 0) <=> ($shared[$a->id] ?? 0), fn ($a, $b) => strcmp($a->name, $b->name)])
                    ->take(12)
                    ->values();
            }
        }

        return [$sourceSchedules, $suggestedSources, $sourceEventCounts];
    }

    /**
     * The venues an unclaimed venue could be merged into, and the one that looks like it.
     *
     * @return array{0: Collection, 1: Role|null}
     */
    private function mergeCandidates(User $user, Role $role): array
    {
        // Merge candidates: other venues the user is an editor of, surfaced
        // when the source venue is mergeable (unclaimed). canMergeRoles also
        // accepts follower-of-unclaimed targets, but the venue-settings picker
        // stays editor-only to keep the list focused on venues the user owns.
        $mergeCandidates = collect();
        $mergeSuggestion = null;
        if ($role->isVenue() && ! $role->isClaimed()) {
            $candidateIds = $user
                ->editor()
                ->where('roles.id', '!=', $role->id)
                ->where('roles.type', 'venue')
                ->where('roles.is_deleted', false)
                ->pluck('roles.id');

            $mergeCandidates = Role::whereIn('id', $candidateIds)
                ->orderBy('name')
                ->get(['id', 'subdomain', 'name', 'city', 'country_code']);

            $normName = NameMatch::normalizeForMatch($role->name);
            $normCity = NameMatch::normalizeForMatch($role->city);
            $roleCountry = $role->country_code ? strtolower($role->country_code) : null;

            if ($normName !== '') {
                $mergeSuggestion = $mergeCandidates->first(function ($candidate) use ($normName, $normCity, $roleCountry) {
                    if (NameMatch::normalizeForMatch($candidate->name) !== $normName) {
                        return false;
                    }
                    if ($normCity !== '' && NameMatch::normalizeForMatch($candidate->city) !== $normCity) {
                        return false;
                    }
                    if ($roleCountry && $candidate->country_code && strtolower($candidate->country_code) !== $roleCountry) {
                        return false;
                    }

                    return true;
                });
            }
        }

        return [$mergeCandidates, $mergeSuggestion];
    }

    /**
     * Up to four of the schedule's own events for the event-animation preview on the edit page,
     * so an owner watches THEIR lineup arrive rather than grey bars: the next upcoming ones,
     * topped up with the most recent past ones for a schedule with little ahead of it. Drafts are
     * left out, so the preview shows what guests see.
     *
     * getStartDateTime(null, true), not the bare call: without $locale it returns UTC, and an
     * evening show in the Americas lands on the next day. creatorRole is what resolves the
     * schedule's zone, and roles feeds the image fallback, so both are eager loaded.
     *
     * @return array<int, array{name: string, image: string|null, month: string, day: string, weekday: string, time: string, date: string}>
     */
    private function listAnimationPreviewEvents(Role $role): array
    {
        $query = fn () => $role->events()
            ->wherePivot('is_accepted', true)
            ->where('is_draft', false)
            ->with(['creatorRole', 'roles']);

        $upcoming = $query()
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(4)
            ->get();

        $events = $upcoming->count() < 4
            ? $upcoming->concat($query()
                ->where('starts_at', '<', now())
                ->orderByDesc('starts_at')
                ->limit(4 - $upcoming->count())
                ->get())
            : $upcoming;

        return $events->map(function (Event $event) use ($role) {
            $start = $event->getStartDateTime(null, true);

            return [
                'name' => (string) $event->name,
                'image' => $event->getImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
                'month' => $start->locale(app()->getLocale())->translatedFormat('M'),
                'day' => $start->format('j'),
                // The weekday over the day, as the public list's date tile has it.
                'weekday' => $start->locale(app()->getLocale())->translatedFormat('D'),
                // The clock time, where the preview's cards used to draw grey bars.
                'time' => $start->format($role->use_24_hour_time ? 'G:i' : 'g:i A'),
                // The day itself, for the Style tab's preview, which draws the month an event is in.
                'date' => $start->format('Y-m-d'),
            ];
        })->values()->all();
    }

    /**
     * All-time click totals per analytics key, for the short-link rows in the AP.
     *
     * Keyed the same way recordSocialClick() writes them, so a link carrying both /facebook and a
     * custom /fb reports one combined figure rather than a split one. Answers "is this link
     * used", which is why there is no date window.
     *
     * @return array<string, int>
     */
    private function socialClickTotals(Role $role): array
    {
        return AnalyticsSocialClicksDaily::forRoles([$role->id])
            ->selectRaw('platform, SUM(clicks) as clicks')
            ->groupBy('platform')
            ->pluck('clicks', 'platform')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
