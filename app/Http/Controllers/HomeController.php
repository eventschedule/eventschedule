<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\FollowSchedule;
use App\Models\BlogPost;
use App\Models\BoostCampaign;
use App\Models\DismissedNextStep;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Models\Newsletter;
use App\Models\Role;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\Dashboard\NextSteps;
use App\Services\Dashboard\PendingActions;
use App\Services\Events\EventUrls;
use App\Services\FederationService;
use App\Services\HomeDashboard;
use App\Services\Links\YouTubeLinks;
use App\Services\ScheduleRealtime;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Storage\StoredFiles;
use App\Services\VendorMaps\VendorMapKinds;
use App\Support\HomeSchedule;
use App\Utils\DateUtils;
use App\Utils\LegacyRedirects;
use App\Utils\MoneyUtils;
use App\Utils\SetupGuide;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HomeController extends Controller
{
    use Traits\CalendarDataTrait;

    /**
     * The catch-all at the bottom of routes/web.php, for single-segment paths nothing else claims.
     *
     * It used to end in redirect(route('home')) for every miss. /dashboard needs auth, so a
     * signed-out visitor - or Googlebot - was forwarded to /login, which robots.txt disallows.
     * Nothing ever returned 404, and errors/404.blade.php was unreachable for one-segment paths.
     * Two whole classes of still-ranking URL were dead-ending there: all 187 posts in
     * sitemap-blog-1.xml (the blog moved to blog.{domain} and the apex URLs were never
     * redirected) and the old WordPress marketing pages in LegacyRedirects.
     *
     * A bare hit with no slug is NOT a miss - app.{domain}/ relies on it to reach the dashboard -
     * so only a slug that matches nothing 404s.
     */
    public function landing($slug = null)
    {
        if ($slug && $role = Role::whereSubdomain($slug)->first()) {
            return redirect()->route('role.view_guest', ['subdomain' => $role->subdomain]);
        }

        // The blog and the old WordPress URLs are eventschedule.com's, so only the nexus redirects
        // them. A selfhosted SaaS reaches this catch-all too, and has no blog host to send a post
        // slug to (it would 301 onto a 404) and no business sending visitors to eventschedule.com.
        if ($slug && config('app.is_nexus')) {
            // Matched against the same published() scope the sitemap uses, so the set that
            // redirects is exactly the set that is advertised.
            if (BlogPost::published()->where('slug', $slug)->exists()) {
                return redirect(blog_url('/'.$slug), 301);
            }

            if (trim($slug, '/') === 'blog') {
                return redirect(blog_url(), 301);
            }

            if ($target = LegacyRedirects::targetFor($slug)) {
                return redirect(marketing_url($target), 301);
            }
        }

        if ($slug) {
            abort(404);
        }

        return redirect(route('home'));
    }

    /**
     * Focused post-signup onboarding step: pick a schedule type without the
     * dashboard chrome. Users who already belong to a schedule or hold tickets
     * have a real dashboard, so bounce them home (this also guards against
     * redirect loops: home() only forwards users this page will render for).
     */
    public function gettingStarted(Request $request)
    {
        $user = $request->user();

        if (is_demo_mode() || $user->member()->exists() || $user->holdsTickets()) {
            return redirect()->route('home');
        }

        // The onboarding email's button for someone who had already picked a type. It comes here
        // rather than straight to /new/{type} so the bounce above still applies: a days-old email
        // opened after they set up a schedule lands on the dashboard, not on a second new-schedule
        // form.
        // The chooser's own Continue lands here too (partials/schedule-type-cards is a GET form
        // to this address), carrying the market switch it shows under Venue. The switch means
        // something only beside a venue: one left on and then another type chosen is dropped.
        $type = $request->query('type');
        if (in_array($type, ['talent', 'venue', 'curator'], true)) {
            $params = ['type' => $type];
            if ($type === 'venue' && in_array($request->query('vendor_map'), VendorMapKinds::KINDS, true)) {
                $params['vendor_map'] = $request->query('vendor_map');
            }

            return redirect()->route('new', $params);
        }

        return view('getting-started');
    }

    public function home(Request $request)
    {
        if ($pending = session()->pull('pending_fan_content')) {
            $returnUrl = $this->processPendingFanContent($pending);
            if ($returnUrl) {
                return redirect($returnUrl);
            }
        }

        // A recipient sent to sign in from the public handover page comes back here first.
        // Same shape as pending_follow below, and it has to run BEFORE the new-user bounce
        // to /getting-started further down, or someone whose only tie to the app is the
        // schedule they were offered never reaches the offer.
        if ($pendingTransfer = session()->pull('pending_transfer')) {
            return redirect()->route('role.transfer.show', ['token' => $pendingTransfer]);
        }

        // Somebody who followed "Claim this page" from a schedule the app created for them. Beside
        // the handover above and for the same reason: their only tie to the app is the page they
        // were offered, so the new-user bounce to /getting-started further down would strand them.
        // Sending them back to the claim page settles it either way - the address matched and
        // registration already handed the schedule over, or it did not and the page is where the
        // masked hint saying which address does is rendered.
        if ($pendingClaim = session()->pull('pending_claim')) {
            return redirect()->route('role.claim.start', ['subdomain' => $pendingClaim]);
        }

        // A vendor back from "Continue with Google" on a vendor map's link. The stall they asked
        // for was held in the session by the POST that sent them to Google; it is asked for here,
        // and the browser is sent back to the link, which shows what happened. Beside the claim
        // above for the same reason: their only tie to the app may be the page made for them.
        if (session()->has('pending_vendor_claim')) {
            return app(VendorSpotController::class)->completePending($request);
        }

        $subdomain = session('pending_follow');

        if (! $subdomain) {
            $subdomain = session('pending_request');
        }

        if ($subdomain) {
            $role = Role::whereSubdomain($subdomain)->firstOrFail();

            // Done here, not by sending the browser to the follow address: that address no longer
            // follows when it is merely opened.
            return app(RoleFollowController::class)->follow($request, $subdomain, app(FollowSchedule::class));
        }

        $user = $request->user();

        if ($request->boolean('skip_onboarding')) {
            session(['onboarding_skipped' => true]);
        }

        // Pull (and thereby clean up) any marketing-page type choice.
        $signupType = session()->pull('signup_role_type');

        // Focused onboarding: brand-new organizer-intent users go to the type
        // chooser (or straight to the create form when they already picked a
        // type on the marketing site) instead of an empty dashboard. Attendee
        // signups (follow/ticket/etc.) keep their dashboard.
        //
        // roles() (any pivot level), not member(): a user who only follows a schedule
        // has a real dashboard and must not be bounced to the "create your first
        // schedule" chooser. Matches post_signup_redirect_url(), and stays loop-safe
        // because member() is a subset of roles(), so gettingStarted()'s member() guard
        // never bounces a user this forwards.
        // The incoming-handover check is last because it is the only extra query, and the
        // cheaper conditions in front of it already exclude almost everybody. Someone who
        // has been offered a schedule must not be pushed into "create your first
        // schedule": they are about to receive one, and the dashboard is where the offer
        // is waiting for them.
        if (! is_demo_mode()
            && ! session('onboarding_skipped')
            && in_array($user->signup_intent, [null, 'organizer'], true)
            && ! $user->roles()->exists()
            && ! $user->holdsTickets()
            && PendingActions::incomingTransfers($user)->isEmpty()) {
            if (in_array($signupType, ['talent', 'venue', 'curator'], true)) {
                return redirect()->route('new', ['type' => $signupType]);
            }

            return redirect()->route('getting-started');
        }

        $events = [];
        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);
        $startOfMonth = '';

        $timezone = $user->timezone ?? 'UTC';

        // Calculate month boundaries in user's timezone, then convert to UTC for database query
        $startOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();

        // Convert to UTC for database query
        $startOfMonthUtc = $startOfMonth->copy()->setTimezone('UTC');
        // Upper-bound the query to the visible grid window so a user with many future events
        // doesn't hydrate their entire event table (matches buildCalendarResponse's default grid).
        $endOfGridUtc = $startOfMonth->copy()->endOfMonth()->endOfWeek(6)->addDays(2)->setTimezone('UTC');

        $roleIds = $user->editor()->pluck('roles.id');

        // Events will be loaded via Ajax in the calendar partial
        if (request()->graphic) {
            $events = Event::with('roles')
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
        } else {
            $events = collect();
        }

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

        // The month calendar. An organizer may switch it off. Anyone else gets it only when it
        // would have something on it: it lists the events of schedules a person EDITS and events
        // they submitted to somebody else's, so for someone who may only view a schedule, or
        // who runs nothing, it is otherwise an empty grid under what they came for.
        $showCalendar = $dashboard['state'] === 'organizer'
            ? in_array('calendar', $visiblePanels)
            : Event::where('user_id', $user->id)->exists();

        $canCreateSchedule = ! config('app.hosted') || $user->owner()->count() < 50;

        $allRoles = app('userRoles');
        $schedules = $allRoles->where('type', 'talent')->whereIn('pivot.level', ['owner', 'admin', 'viewer']);
        $venues = $allRoles->where('type', 'venue')->whereIn('pivot.level', ['owner', 'admin', 'viewer']);
        $curators = $allRoles->where('type', 'curator')->whereIn('pivot.level', ['owner', 'admin', 'viewer']);

        // Default currency for empty-state revenue display (no sales yet): use the first
        // role's country to guess. Falls back to USD if no roles have a country set.
        $defaultCurrency = MoneyUtils::getCurrencyForCountry(
            $allRoles->firstWhere(fn ($r) => ! empty($r->country_code))->country_code ?? null
        );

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

        // The invitation to put this install's events on eventschedule.com: a modal, now and then
        // (FederationService::shouldInvite()), and never over owed work. The dashboard no longer
        // shows the banner: the modal replaces it. Counted here, after every redirect above, by a
        // conditional UPDATE that only one tab can win, so closing it needs no request.
        $federation = app(FederationService::class);
        $federationInvite = null;
        if ($pendingActionItems->isEmpty()
            && $federation->shouldInvite($user)
            && $federation->recordInvite($user)) {
            // The picture is a nicety: an event that cannot be drawn costs the picture, never the
            // dashboard (the ask is already counted, and the invitation still shows).
            try {
                $poster = $federation->invitePoster($user);
            } catch (\Throwable $e) {
                report($e);
                $poster = null;
            }
            $federationInvite = ['poster' => $poster];
        }

        // The first approved sync with events on the network, told once to each admin.
        $federationLiveCount = $federationInvite ? null : $federation->takeLiveCard($user);

        // Once the install HAS joined: offer the owner their undecided schedules. Never both
        // prompts at once - one asks the operator to join, the other assumes they have.
        $federationListingSchedules = $federationInvite
            ? collect()
            : $federation->listingPromptSchedules($user);

        // A selfhost install with one schedule can show it at the site's own address.
        $homeSchedulePrompt = $federationInvite ? null : HomeSchedule::promptFor($user);

        // One ask per visit: while the invitation is open, the suggestions wait for the next one.
        if ($federationInvite) {
            $nextStepItems = collect();
        }

        return view('home', compact(
            'events',
            'month',
            'year',
            'startOfMonth',
            'roleIds',
            'dashboard',
            'showCalendar',
            'viewsInPeriod',
            'viewsChange',
            'viewsChangeLabel',
            'dashboardConfig',
            'panelSettings',
            'topEvents',
            'latestNewsletters',
            'boostCampaigns',
            'trafficSources',
            'canCreateSchedule',
            'schedules',
            'venues',
            'curators',
            'defaultCurrency',
            'pendingActionItems', 'nextStepItems', 'nextStepsDismissedBefore', 'federationListingSchedules', 'homeSchedulePrompt',
            'federationInvite', 'federationLiveCount',
        ));
    }

    public function calendarEvents(Request $request): JsonResponse
    {
        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);

        $user = $request->user();
        $timezone = $user->timezone ?? 'UTC';

        $startOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();

        // From the grid's first day, not the 1st: the month's first week shows the last days
        // of the month before, and they were always empty here while a schedule's own month
        // (RoleCalendarController::adminCalendarEvents()) showed the same events on them.
        // A day of slack, as the end has: the bound is the VIEWER's midnight and an event is
        // placed on its schedule's day, so a morning in Berlin fell before a midnight in Los
        // Angeles and the grid's first cell was empty. Only grid days are placed (buildEventsMap()).
        $startOfGridUtc = $startOfMonth->copy()->startOfWeek(0)->subDay()->setTimezone('UTC');
        $endOfGridUtc = $startOfMonth->copy()->endOfMonth()->endOfWeek(6)->addDays(2)->setTimezone('UTC');

        $roleIds = $user->editor()->pluck('roles.id');

        // creatorRole: every row is placed and timed on its own schedule's clock.
        $events = Event::with('roles', 'parts', 'tickets', 'creatorRole')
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
            ->inMonth($startOfGridUtc, $endOfGridUtc)
            ->orderBy('starts_at')
            ->get();

        return $this->buildCalendarResponse($events, collect(), false, null, null, (int) $month, (int) $year, 0);
    }

    public function saveDashboardConfig(Request $request): JsonResponse
    {
        $request->validate([
            'panels' => 'required|array|max:11',
            'panels.*.id' => 'required|string|in:upcoming_count,views,followers,upcoming_events,recent_activity,revenue,top_events,newsletters,boosts,traffic_sources,calendar',
            'panels.*.visible' => 'required|boolean',
            'panels.*.size' => 'sometimes|integer|in:1,2',
            'panels.*.period' => 'sometimes|integer|in:7,14,30',
            'panels.*.count' => 'sometimes|integer|in:3,5,10',
        ]);

        $panels = collect($request->input('panels'))->map(function ($panel) {
            $item = [
                'id' => $panel['id'],
                'visible' => (bool) $panel['visible'],
            ];
            if (isset($panel['size'])) {
                $item['size'] = (int) $panel['size'];
            }
            if (isset($panel['period'])) {
                $item['period'] = (int) $panel['period'];
            }
            if (isset($panel['count'])) {
                $item['count'] = (int) $panel['count'];
            }

            return $item;
        })->values()->toArray();

        $user = $request->user();
        $user->dashboard_config = ['panels' => $panels];
        $user->save();

        return response()->json([
            'success' => true,
            'message' => __('messages.dashboard_config_saved'),
        ]);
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

    private function processPendingFanContent(array $pending): ?string
    {
        $eventId = UrlUtils::decodeId($pending['event_hash'] ?? '');
        if (! $eventId) {
            return null;
        }

        $event = Event::with(['parts', 'roles'])->find($eventId);
        if (! $event) {
            return null;
        }

        $role = Role::where('subdomain', $pending['subdomain'] ?? '')->first();

        $eventPartId = $pending['event_part_id'] ?? null;
        if ($eventPartId) {
            $eventPartId = UrlUtils::decodeId($eventPartId);
            $part = $event->parts->firstWhere('id', $eventPartId);
            if (! $part) {
                $eventPartId = null;
            }
        }

        $eventDate = $event->days_of_week ? ($pending['event_date'] ?? null) : null;
        $returnUrl = $pending['return_url'] ?? null;
        if ($returnUrl) {
            $parsedUrl = parse_url($returnUrl);
            $appHost = parse_url(config('app.url'), PHP_URL_HOST);
            if (isset($parsedUrl['host']) && $parsedUrl['host'] !== $appHost && ! str_ends_with($parsedUrl['host'], '.'.$appHost)) {
                // Allow return URLs on valid custom domains
                $isCustomDomain = Role::where('custom_domain_host', $parsedUrl['host'])
                    ->where('custom_domain_mode', 'direct')
                    ->where('custom_domain_status', 'active')
                    ->exists();
                if (! $isCustomDomain) {
                    $returnUrl = null;
                }
            }
            $lowerUrl = strtolower(trim($returnUrl ?? ''));
            if (str_starts_with($lowerUrl, 'javascript:') || str_starts_with($lowerUrl, 'data:')) {
                $returnUrl = null;
            }
        }

        if ($pending['type'] === 'video') {
            $youtubeUrl = $pending['youtube_url'] ?? '';
            $embedUrl = YouTubeLinks::getYouTubeEmbed($youtubeUrl);
            if (! $embedUrl) {
                return $returnUrl;
            }

            // Store only the canonical watch URL so no guest-controlled query string is persisted
            $youtubeUrl = YouTubeLinks::getCanonicalYouTubeUrl($youtubeUrl);

            // Check for duplicate
            $submittedVideoId = basename(parse_url($embedUrl, PHP_URL_PATH));
            $query = EventVideo::where('event_id', $event->id);
            if ($eventPartId) {
                $query->where('event_part_id', $eventPartId);
            } else {
                $query->whereNull('event_part_id');
            }
            if ($eventDate) {
                $query->where('event_date', $eventDate);
            }
            $exists = $query->get()->contains(function ($video) use ($submittedVideoId) {
                $existingEmbed = YouTubeLinks::getYouTubeEmbed($video->youtube_url);

                return $existingEmbed && basename(parse_url($existingEmbed, PHP_URL_PATH)) === $submittedVideoId;
            });

            if (! $exists) {
                $video = EventVideo::create([
                    'event_id' => $event->id,
                    'event_part_id' => $eventPartId ?: null,
                    'event_date' => $eventDate,
                    'user_id' => auth()->id(),
                    'youtube_url' => $youtubeUrl,
                    'is_approved' => false,
                ]);
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
                session()->flash('scroll_to', 'pending-video-'.$video->id);
            }

            session()->flash('message', __('messages.video_submitted'));
        } elseif ($pending['type'] === 'comment') {
            $commentText = $pending['comment'] ?? '';
            if (! $commentText) {
                return $returnUrl;
            }

            $comment = EventComment::create([
                'event_id' => $event->id,
                'event_part_id' => $eventPartId ?: null,
                'event_date' => $eventDate,
                'user_id' => auth()->id(),
                'comment' => $commentText,
                'is_approved' => false,
            ]);
            $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
            session()->flash('scroll_to', 'pending-comment-'.$comment->id);

            session()->flash('message', __('messages.comment_submitted'));
        } elseif ($pending['type'] === 'photo') {
            if ($role && ! (new ScheduleLimits($role))->canUploadPhoto()) {
                $tempFilename = $pending['temp_filename'] ?? '';
                if ($tempFilename) {
                    Storage::delete('temp/'.$tempFilename);
                }
                session()->flash('error', __('messages.photo_limit_reached'));

                return $returnUrl;
            }

            $tempFilename = $pending['temp_filename'] ?? '';
            $extension = $pending['extension'] ?? '';
            if (! $tempFilename || ! $extension) {
                if ($tempFilename) {
                    Storage::delete('temp/'.$tempFilename);
                }

                return $returnUrl;
            }

            if (! Storage::exists('temp/'.$tempFilename)) {
                return $returnUrl;
            }

            $filename = 'photo_'.Str::random(32).'.'.$extension;
            Storage::move('temp/'.$tempFilename, StoredFiles::path($filename));

            $photo = EventPhoto::create([
                'event_id' => $event->id,
                'event_part_id' => $eventPartId ?: null,
                'event_date' => $eventDate,
                'user_id' => auth()->id(),
                'photo_url' => $filename,
                'is_approved' => false,
            ]);

            if (($pending['return_to'] ?? null) === 'gallery') {
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate, gallery: true);
            } else {
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
                session()->flash('scroll_to', 'pending-photo-'.$photo->id);
            }

            session()->flash('message', __('messages.photo_submitted'));
        }

        return $returnUrl;
    }

    /**
     * Turn down the dashboard banner suggesting the install's one schedule be shown at the site's
     * address. Recorded against the schedule the banner named, so a different schedule later (the
     * first one deleted, another made) is suggested afresh.
     */
    public function dismissHomeSchedulePrompt(Request $request): RedirectResponse
    {
        if (is_demo_mode()) {
            return redirect()->back();
        }

        $role = HomeSchedule::promptFor($request->user());

        if ($role) {
            DB::table('dismissed_next_steps')->insertOrIgnore([
                'user_id' => $request->user()->id,
                'role_id' => $role->id,
                'step_type' => DismissedNextStep::HOME_SCHEDULE,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return redirect()->back();
    }

    /**
     * The schedule page banner's "Not now": one of the invitation's three asks, on the same clock as
     * the dashboard's modal (FederationService::recordInvite()), so the banner goes for thirty days.
     * The modal's own Not now needs no request: the dashboard counted it when it showed it.
     */
    public function laterFederationPrompt(Request $request, FederationService $federation): RedirectResponse
    {
        if (! is_demo_mode() && $federation->shouldInvite($request->user())) {
            $federation->recordInvite($request->user());
        }

        return redirect()->back();
    }

    /**
     * "Don't ask again": the invitation to join the network ends for this user.
     *
     * redirect()->back() rather than a fixed route: the dashboard's invitation posts it, and an
     * older page's banner may still.
     */
    public function dismissFederationPrompt(Request $request): RedirectResponse
    {
        if (is_demo_mode()) {
            return redirect()->back();
        }

        $user = $request->user();
        $user->federation_prompt_dismissed = true;
        // saveQuietly: dismissing a banner should not bump users.updated_at.
        $user->saveQuietly();

        return redirect()->back();
    }

    /**
     * List schedules on the Event Schedule network, from the "List on the network" prompt.
     *
     * Only the schedules posted, each of which must be undecided and editable by this user.
     * The prompt names every schedule it would list, and a hash that does not resolve is an
     * error rather than a quiet "all of them": decodeId() returns null for a malformed one.
     *
     * redirect()->back(), like the dismissals: the prompt is on the dashboard and on the
     * schedule page, and one action serves both.
     */
    public function listOnFederation(Request $request, FederationService $federation): RedirectResponse
    {
        if (is_demo_mode() || ! $federation->listingAvailable()) {
            return redirect()->back();
        }

        // Every box unticked: say so, rather than bouncing off validation with nothing on screen.
        if (empty($request->input('schedules'))) {
            return redirect()->back()->with('warning', __('messages.federation_listing_none_ticked'));
        }

        $roleIds = $this->federationScheduleIds($request);

        if ($roleIds === null) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $listed = $federation->listSchedulesFor($request->user(), $roleIds);

        // A double click, or a form left open while the schedule was answered somewhere else,
        // lists nothing and says nothing: there is no success to report, and no failure either.
        if ($listed->isEmpty()) {
            return redirect()->back();
        }

        $count = $listed->count();
        $replace = ['count' => $count, 'name' => $listed->first()->name];
        $heldBack = $federation->heldBack($listed);

        if ($heldBack->isNotEmpty()) {
            $heldCount = $heldBack->count();

            return redirect()->back()->with('warning', trans_choice(
                'messages.federation_listed_held_back',
                $heldCount,
                ['count' => $heldCount, 'name' => $heldBack->first()->name]
            ));
        }

        $key = $federation->status() === 'approved'
            ? 'messages.federation_listed_approved'
            : 'messages.federation_listed_pending';

        return redirect()->back()->with('message', trans_choice($key, $count, $replace));
    }

    /**
     * "Not now" on the listing prompt: one dismissal row per schedule shown, so a schedule
     * created later is still asked. The schedules stay undecided - an explicit "Not listed"
     * would veto co-listed events, which a dismissed banner must not do.
     */
    public function dismissFederationListing(Request $request, FederationService $federation): RedirectResponse
    {
        if (is_demo_mode()) {
            return redirect()->back();
        }

        $roleIds = $this->federationScheduleIds($request);

        if ($roleIds === null) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // One statement, and a second submit of the same form is a no-op rather than a
        // unique-index error.
        DB::table('dismissed_next_steps')->insertOrIgnore(array_map(fn ($roleId) => [
            'user_id' => $request->user()->id,
            'role_id' => $roleId,
            'step_type' => DismissedNextStep::FEDERATION_LISTING,
            'created_at' => now(),
            'updated_at' => now(),
        ], $roleIds));

        return redirect()->back();
    }

    /**
     * The schedule ids a listing form posted, or null when any of them is not a schedule this
     * user can edit. All or nothing: a form is never half-applied.
     *
     * Editable, not "editable and still undecided": a schedule answered a moment ago - a double
     * click, a second tab - is still one this user may act on. listSchedulesFor() skips it
     * quietly, which is the right answer to a repeat, where an authorization error is not.
     */
    private function federationScheduleIds(Request $request): ?array
    {
        $validated = $request->validate([
            'schedules' => ['required', 'array', 'min:1', 'max:500'],
            'schedules.*' => ['required', 'string'],
        ]);

        // editor() is owner and admin; roles() already leaves out deleted schedules.
        $allowed = $request->user()->editor()
            ->pluck('roles.id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $roleIds = [];

        foreach ($validated['schedules'] as $hash) {
            $roleId = (int) UrlUtils::decodeId($hash);

            if (! $roleId || ! isset($allowed[$roleId])) {
                return null;
            }

            $roleIds[$roleId] = $roleId;
        }

        return array_values($roleIds);
    }

    /**
     * Turn down one suggestion on the Next steps panel, permanently.
     *
     * No saveQuietly() question here, unlike the federation prompt above: this writes a row in
     * its own table rather than mutating users, so nothing touches users.updated_at or the
     * updating hook in UserObserver.
     */
    public function dismissNextStep(Request $request): JsonResponse|RedirectResponse
    {
        if (is_demo_mode()) {
            return $this->nextStepsAnswer($request);
        }

        $validated = $request->validate([
            'schedule' => ['required', 'string'],
            // Not decoration: without it the discriminator column accepts any string, and a
            // value that later collided with a real step type would silently suppress both a
            // panel row and an email.
            'type' => ['required', Rule::in(DismissedNextStep::STEP_TYPES)],
        ]);

        $user = $request->user();
        $roleId = UrlUtils::decodeId($validated['schedule']);

        // The same set the panel is built from: editor() is owner and admin only, and roles()
        // already filters is_deleted. A viewer can act on none of these steps and never sees a
        // row. decodeId() returns null on a malformed hash, which would otherwise fall through
        // to an unkeyed write.
        if (! $roleId || ! $user->editor()->where('roles.id', $roleId)->exists()) {
            return $request->expectsJson()
                ? response()->json(['ok' => false], 403)
                : redirect()->back()->with('error', __('messages.not_authorized'));
        }

        DismissedNextStep::firstOrCreate([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'step_type' => $validated['type'],
        ]);

        return $this->nextStepsAnswer($request);
    }

    /**
     * JSON to the dashboard's card, which folds the row in place; a redirect to the plain form
     * its still version posts. Without the JSON branch a fetch follows the redirect into a full
     * dashboard render to learn that one row was written.
     */
    private function nextStepsAnswer(Request $request, array $rows = []): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['ok' => true, 'rows' => $rows])
            : redirect()->back();
    }

    /** The posted shape of a list of suggestions: what "Dismiss all" was looking at, and what Undo takes back. */
    private function nextStepRowRules(bool $required): array
    {
        return [
            // 200 is far above the owner with 37 schedules on this install, and a bound at all.
            'rows' => [$required ? 'required' : 'sometimes', 'array', 'max:200'],
            'rows.*.schedule' => ['required', 'string'],
            'rows.*.type' => ['required', Rule::in(DismissedNextStep::STEP_TYPES)],
        ];
    }

    /**
     * Turn down every suggestion currently in the list.
     *
     * Still one row per suggestion rather than a flag on the user, so this clears what is listed
     * today without silencing a schedule created tomorrow. (The flag exists too, and is its own
     * control: setSuggestions().)
     *
     * WHAT IT WRITES. The dashboard's card posts the rows its list holds, and this writes those
     * of them that are in the offer: withoutCoveredSteps(NextSteps::items()), the same set
     * home() renders. So what goes is what was on screen. The line inside an open guide is not
     * in the list and is not written; the quiet guide's own row is in it and is; and a finished
     * guide dismissed a moment ago cannot have its schedule's row dismissed unseen, which a
     * plain recompute would do, because that guide no longer holds anything back.
     *
     * The intersection is also the authorization: NextSteps::items() is only ever fed
     * $user->editor(), so the offer cannot name a schedule this user does not edit, and a posted
     * pair that is not in it writes nothing.
     *
     * It branches on whether `rows` was posted AT ALL: an empty list writes nothing rather than
     * falling back. Only the still panel's form posts none, and it alone gets the recompute -
     * needed there because that panel folds everything past the eighth row behind "show more" -
     * minus any row about a schedule whose guide is showing, which belongs to the guide and is
     * not in that panel either (partials/setup-guide).
     */
    public function dismissAllNextSteps(Request $request): JsonResponse|RedirectResponse
    {
        if (is_demo_mode()) {
            return $this->nextStepsAnswer($request);
        }

        $validated = $request->validate($this->nextStepRowRules(false));
        $user = $request->user();

        $offer = SetupGuide::withoutCoveredSteps((new NextSteps)->items($user->editor()->pluck('roles.id')))
            // Every branch sets dismiss_schedule today. This is so that one added later without
            // it skips the row, rather than writing a null into a NOT NULL role_id - which is an
            // unhandled 500 on this action, not a missing dismissal.
            ->filter(fn ($item) => ! empty($item['dismiss_schedule']));

        if ($request->has('rows')) {
            $listed = collect($validated['rows'] ?? [])
                ->map(fn ($row) => $row['schedule'].':'.$row['type'])
                ->flip();

            $offer = $offer->filter(fn ($item) => isset($listed[$item['dismiss_schedule'].':'.$item['type']]));
        } elseif (($state = SetupGuide::state()) && empty($state['hidden'])) {
            $own = UrlUtils::encodeId($state['role_id']);

            $offer = $offer->reject(fn ($item) => $item['dismiss_schedule'] === $own);
        }

        // A dismissed tickets row hands its schedule's slot to the social accounts row
        // (NextSteps::items()), so "Dismiss all" answers that one too: otherwise every schedule
        // that does not sell came back on the next load with a row it was never shown, which
        // reads as the button not working. Written and undone with the rest.
        // Only where that row would really come (no account, not already answered): an Undo
        // must never take back an older answer, and a schedule with an account must not be kept
        // from being asked if it ever loses it.
        $offer = $offer->concat(
            $offer->where('type', 'next_step_tickets')->filter(fn ($item) => ! empty($item['social_behind']))
                ->map(fn ($item) => ['type' => 'next_step_social', 'dismiss_schedule' => $item['dismiss_schedule']])
        )->unique(fn ($item) => $item['dismiss_schedule'].':'.$item['type'])->values();

        $rows = $offer->map(fn ($item) => [
            'user_id' => $user->id,
            'role_id' => UrlUtils::decodeId($item['dismiss_schedule']),
            'step_type' => $item['type'],
            'created_at' => now(),
            'updated_at' => now(),
        ])->values()->all();

        if ($rows) {
            // One statement, not one per schedule: an owner on this install has 37 of them.
            // insertOrIgnore against dns_user_role_step_unique makes a double submit a no-op,
            // the same way SendActivationNudges claims a nudge. It bypasses the model, hence
            // the explicit timestamps above.
            DB::table('dismissed_next_steps')->insertOrIgnore($rows);
        }

        // What it wrote, so the card's Undo can take back exactly that.
        return $this->nextStepsAnswer($request, $offer
            ->map(fn ($item) => ['schedule' => $item['dismiss_schedule'], 'type' => $item['type']])
            ->values()->all());
    }

    /**
     * Undo: take back dismissals this person has just made.
     *
     * Their OWN rows, which is the whole authorization: a dismissal is per user, so the user_id
     * in the query is what stops one editor undoing another's answer about a schedule they
     * share. Whether the caller still edits the schedule is deliberately not asked - it would
     * be a second query that changes no outcome, since the most this can do is show somebody a
     * suggestion they turned down themselves. Only this panel's step types: the "List on the
     * network" prompt shares the table and is not in STEP_TYPES, so this cannot touch it.
     */
    public function restoreNextSteps(Request $request): JsonResponse|RedirectResponse
    {
        if (is_demo_mode()) {
            return $this->nextStepsAnswer($request);
        }

        $validated = $request->validate($this->nextStepRowRules(true));
        $user = $request->user();

        foreach ($validated['rows'] as $row) {
            if ($roleId = UrlUtils::decodeId($row['schedule'])) {
                DismissedNextStep::where('user_id', $user->id)
                    ->where('role_id', $roleId)
                    ->where('step_type', $row['type'])
                    ->delete();
            }
        }

        return $this->nextStepsAnswer($request);
    }

    /**
     * "Turn off suggestions", and back on: the dashboard's card. The same switch is a toggle
     * in Account settings (ProfileController::update()); SetupGuide::suggest() is the one
     * writer behind both.
     */
    public function setSuggestions(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(['on' => ['required', 'boolean']]);

        if (! is_demo_mode()) {
            SetupGuide::suggest($request->user(), (bool) $validated['on']);
        }

        return $this->nextStepsAnswer($request);
    }
}
