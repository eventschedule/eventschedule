<?php

namespace App\View\Dashboard;

use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Newsletter;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\AppUpdateService;
use App\Services\Dashboard\NextSteps;
use App\Services\Dashboard\PendingActions;
use App\Services\HomeDashboard;
use App\Services\ScheduleRealtime;
use App\Utils\DateUtils;
use App\Utils\MoneyUtils;
use App\Utils\SetupGuide;
use Carbon\Carbon;

/**
 * The dashboard's page (home): a page view-model for HomeController::home(), which keeps the door (the
 * hand-offs a sign-in comes back to finish, the onboarding bounce) and the asks it counts as it shows
 * them (App\Services\Dashboard\DashboardPrompts), and hands the view what this returns with them.
 */
final class DashboardPage
{
    /**
     * @param  mixed  $month  the address's `month`, normalized here
     * @param  mixed  $year  the address's `year`, normalized here
     * @param  mixed  $graphic  the address's `graphic`: the month drawn as a picture (calendarEvents())
     */
    public function load(User $user, $month, $year, $graphic): array
    {
        $month = DateUtils::normalizeMonth($month);
        $year = DateUtils::normalizeYear($year);

        $timezone = $user->timezone ?? 'UTC';

        // Calculate month boundaries in user's timezone, then convert to UTC for database query
        $startOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();

        $roleIds = $user->editor()->pluck('roles.id');

        // Events will be loaded via Ajax in the calendar partial
        $events = $graphic ? $this->calendarEvents($user, $roleIds, $startOfMonth) : collect();

        // Dashboard config
        $dashboardConfig = $this->getDashboardConfig($user);
        $visiblePanels = collect($dashboardConfig['panels'])->where('visible', true)->pluck('id')->toArray();
        $panelSettings = collect($dashboardConfig['panels'])->keyBy('id')->toArray();

        // One period for the page, kept where it has always been stored: on the Views panel.
        $period = $this->resolvePanelPeriod($panelSettings['views']['period'] ?? 30);

        // Everything above the calendar (App\Services\HomeDashboard): the tiles, the schedules,
        // what is coming up and what just happened, or the page of someone who runs nothing. The
        // live figures come from the owner's Realtime, and are null wherever there is none.
        $dashboard = app(HomeDashboard::class)->build($user, $period, ScheduleRealtime::summary($user));

        // Read by tests that pin the comparison's window (DashboardViewsComparisonTest).
        $viewsInPeriod = $dashboard['views']['total'] ?? 0;
        $viewsChange = $dashboard['views']['change'] ?? 0;
        $viewsChangeLabel = 'vs_previous_'.$period.'_days';

        [$topEvents, $latestNewsletters, $boostCampaigns, $trafficSources]
            = $this->optionalCards($user, $dashboard, $visiblePanels, $panelSettings, $period, $roleIds);

        // The month calendar. An organizer may switch it off. Anyone else gets it only when it
        // would have something on it: it lists the events of schedules a person EDITS and events
        // they submitted to somebody else's, so for someone who may only view a schedule, or
        // who runs nothing, it is otherwise an empty grid under what they came for.
        $showCalendar = $dashboard['state'] === 'organizer'
            ? in_array('calendar', $visiblePanels)
            : Event::where('user_id', $user->id)->exists();

        $canCreateSchedule = ! config('app.hosted') || $user->owner()->count() < 50;

        $defaultCurrency = $this->defaultCurrency();

        // Pending items the user needs to act on, aggregated across every schedule
        // they can edit. Rendered as a "Needs attention" to-do list at the top of the
        // dashboard, and only shown when something is pending.
        $pendingActionItems = PendingActions::items($roleIds);

        // Suggestions, kept OUT of the list above. PendingActions::items() is deliberately
        // reactive - "a to-do list is for things that need doing" - and mixing growth
        // suggestions into it would make a real queue impossible to trust. Same component,
        // different heading, the way AdminAlertService reuses it.
        //
        // Minus the rows a new organizer's setup guide is already asking for itself, so the
        // dashboard does not say "add your first event" twice (SetupGuide::withoutCoveredSteps()).
        $nextStepItems = SetupGuide::withoutCoveredSteps(($nextSteps = new NextSteps)->items($roleIds));
        $nextStepsDismissedBefore = $nextSteps->nextStepsDismissedBefore;

        $appUpdate = $this->appUpdate($user);

        // The schedule lists (schedules, venues, curators) are the 'home' view composer's
        // (AppServiceProvider::registerPortalComposers()), which writes them for this view.
        return compact(
            'events', 'month', 'year', 'startOfMonth', 'roleIds', 'dashboard', 'showCalendar', 'viewsInPeriod',
            'viewsChange', 'viewsChangeLabel', 'dashboardConfig', 'panelSettings', 'topEvents', 'latestNewsletters',
            'boostCampaigns', 'trafficSources', 'canCreateSchedule', 'defaultCurrency',
            'pendingActionItems', 'nextStepItems', 'nextStepsDismissedBefore', 'appUpdate',
        );
    }

    /**
     * The month's events for ?graphic=1, which draws the month as a picture (role/partials/calendar-graphic):
     * accepted on a schedule the person edits, or submitted by them anywhere, in the grid's window. The
     * picture partial reads a schedule the dashboard does not have, so today this page fails before it
     * draws them (DashboardPageCharacterizationTest).
     */
    private function calendarEvents(User $user, $roleIds, Carbon $startOfMonth)
    {
        // Convert to UTC for database query
        $startOfMonthUtc = $startOfMonth->copy()->setTimezone('UTC');
        // Upper-bound the query to the visible grid window so a user with many future events
        // doesn't hydrate their entire event table (matches buildCalendarResponse's default grid).
        $endOfGridUtc = $startOfMonth->copy()->endOfMonth()->endOfWeek(6)->addDays(2)->setTimezone('UTC');

        return Event::with('roles')
            ->where(function ($query) use ($roleIds, $user) {
                $query->where(function ($query) use ($roleIds) {
                    $query->whereIn('id', function ($query) use ($roleIds) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->whereIn('role_id', $roleIds)
                            ->where('is_accepted', true);
                    });
                })->orWhere(function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                });
            })
            ->inMonth($startOfMonthUtc, $endOfGridUtc)
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * The cards someone switched on in Customize: Top events, Newsletters, Boosts, Traffic sources.
     */
    private function optionalCards(User $user, array $dashboard, array $visiblePanels, array $panelSettings, int $period, $roleIds): array
    {
        // The cards someone switched on in Customize. Skipped while they are off, and for anyone
        // who is not an organizer with something to count: nothing renders them then.
        $topEvents = collect();
        $latestNewsletters = collect();
        $boostCampaigns = collect();
        $trafficSources = collect();

        if (($dashboard['state'] ?? null) === 'organizer' && empty($dashboard['fresh'])) {
            $analyticsService = app(AnalyticsService::class);
            $now = now()->endOfDay();
            $periodStart = now()->subDays($period - 1)->startOfDay();

            if (in_array('top_events', $visiblePanels)) {
                $topEvents = $analyticsService->getTopEvents($user, $panelSettings['top_events']['count'] ?? 3, $periodStart, $now);
            }
            if (in_array('newsletters', $visiblePanels)) {
                $latestNewsletters = Newsletter::whereIn('role_id', $roleIds)
                    ->where('status', 'sent')
                    ->orderByDesc('sent_at')
                    ->limit($panelSettings['newsletters']['count'] ?? 3)
                    ->get();
            }
            if (in_array('boosts', $visiblePanels)) {
                $boostCampaigns = BoostCampaign::whereIn('role_id', $roleIds)
                    ->whereIn('status', ['active', 'paused'])
                    ->latest()
                    ->limit($panelSettings['boosts']['count'] ?? 3)
                    ->get();
            }
            if (in_array('traffic_sources', $visiblePanels)) {
                $trafficSources = $analyticsService->getTopReferrerDomains($user, $panelSettings['traffic_sources']['count'] ?? 5, $periodStart, $now);
            }
        }

        return [$topEvents, $latestNewsletters, $boostCampaigns, $trafficSources];
    }

    private function defaultCurrency()
    {
        $allRoles = app('userRoles');

        // Default currency for empty-state revenue display (no sales yet): use the first
        // role's country to guess. Falls back to USD if no roles have a country set.
        return MoneyUtils::getCurrencyForCountry(
            $allRoles->firstWhere(fn ($r) => ! empty($r->country_code))->country_code ?? null
        );
    }

    /**
     * A release waiting for this selfhost install, for whoever may install it (can_self_update():
     * an admin, or anybody signed in on an old install with no admin), or null. The admin used to
     * hear of it only inside /admin, behind the password re-check, and on a Settings tab: the
     * dashboard, where they land, said nothing. From cache only (isUpdateAvailable()), so no page
     * load waits on GitHub; never on the nexus; and not for somebody who hid it for this version
     * (AppUpdateService::hideCardFor(): it comes back for the next one).
     *
     * @return array{version: string, installed: string, notes: string, url: string}|null
     */
    private function appUpdate(User $user): ?array
    {
        if (config('app.is_nexus')) {
            return null;
        }

        $updates = app(AppUpdateService::class);

        if (! $updates->isUpdateAvailable() || ! can_self_update($user)) {
            return null;
        }

        $version = (string) $updates->cachedVersionAvailable();

        if ($updates->cardHiddenFor($user, $version)) {
            return null;
        }

        return [
            'version' => $version,
            'installed' => $updates->versionInstalled(),
            'notes' => $updates->releaseNotesUrl($version),
            // The admin page is the operator's copy (it can check again); Settings for an install
            // whose accounts may update without being admins.
            'url' => $user->isAdmin() ? route('admin.app_update') : route('profile.edit').'#section-app',
        ];
    }

    /**
     * Panel periods are validated on write (saveDashboardConfig's in:7,14,30) but only int-cast on
     * read (getDashboardConfig), so a row persisted under a different rule set reaches the view
     * unchecked. Clamp to the set that has both a messages.last_N_days and a
     * messages.vs_previous_N_days translation: without one a tile's caption renders the raw key.
     * The comparison itself is HomeDashboard::views(), which takes any whole number of days.
     */
    private function resolvePanelPeriod($period): int
    {
        $period = (int) $period;

        return in_array($period, [7, 14, 30], true) ? $period : 30;
    }

    private function getDashboardConfig($user): array
    {
        $defaults = [
            ['id' => 'upcoming_count', 'visible' => true, 'size' => 1],
            ['id' => 'views', 'visible' => true, 'size' => 1, 'period' => 30],
            ['id' => 'followers', 'visible' => true, 'size' => 1],
            ['id' => 'revenue', 'visible' => true, 'size' => 1, 'period' => 30],
            ['id' => 'upcoming_events', 'visible' => true, 'size' => 2, 'count' => 3],
            ['id' => 'recent_activity', 'visible' => true, 'size' => 2, 'count' => 5],
            ['id' => 'top_events', 'visible' => false, 'size' => 2, 'count' => 3, 'period' => 30],
            ['id' => 'newsletters', 'visible' => false, 'size' => 2, 'count' => 3],
            ['id' => 'boosts', 'visible' => false, 'size' => 2, 'count' => 3],
            ['id' => 'traffic_sources', 'visible' => false, 'size' => 2, 'count' => 5, 'period' => 30],
            // The month calendar under the cards. Not in a config saved before it could be
            // switched off, so it is appended as visible by the "missing panels" pass below.
            ['id' => 'calendar', 'visible' => true],
        ];

        $defaultsMap = collect($defaults)->keyBy('id')->toArray();

        $config = $user->dashboard_config;

        if (! $config || ! isset($config['panels'])) {
            return ['panels' => $defaults, 'defaultPanels' => $defaults];
        }

        $validIds = array_keys($defaultsMap);
        $configuredIds = [];

        // Keep only valid panels from config, merging missing keys from defaults
        $panels = [];
        foreach ($config['panels'] as $panel) {
            if (! isset($panel['id']) || ! in_array($panel['id'], $validIds)) {
                continue;
            }
            if (in_array($panel['id'], $configuredIds)) {
                continue;
            }
            $configuredIds[] = $panel['id'];
            $merged = array_merge($defaultsMap[$panel['id']], [
                'id' => $panel['id'],
                'visible' => (bool) ($panel['visible'] ?? true),
            ]);
            if (isset($panel['size'])) {
                $merged['size'] = (int) $panel['size'];
            }
            if (isset($panel['period']) && isset($defaultsMap[$panel['id']]['period'])) {
                $merged['period'] = (int) $panel['period'];
            }
            if (isset($panel['count']) && isset($defaultsMap[$panel['id']]['count'])) {
                $merged['count'] = (int) $panel['count'];
            }
            $panels[] = $merged;
        }

        // Add any missing panels at the end (future-proofing)
        foreach ($defaults as $default) {
            if (! in_array($default['id'], $configuredIds)) {
                $panels[] = $default;
            }
        }

        return ['panels' => $panels, 'defaultPanels' => $defaults];
    }
}
