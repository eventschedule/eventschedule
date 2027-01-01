<?php

namespace App\Http\Controllers;

use App\Actions\Events\FilePendingFanContent;
use App\Actions\Schedules\FollowSchedule;
use App\Http\Sessions\WaitingHandoff;
use App\Models\DismissedNextStep;
use App\Models\Event;
use App\Models\Role;
use App\Services\Dashboard\DashboardPrompts;
use App\Services\Dashboard\NextSteps;
use App\Services\Dashboard\PendingActions;
use App\Services\Dashboard\SetupGuide;
use App\Services\Events\ToolHandoff;
use App\Services\Federation\FederationService;
use App\Services\Install\YourSite;
use App\Services\Marketing\LegacyRedirects;
use App\Services\VendorMaps\VendorMapKinds;
use App\Support\CurrentSetupGuide;
use App\Support\HomeSchedule;
use App\Utils\DateUtils;
use App\Utils\UrlUtils;
use App\View\Dashboard\DashboardPage;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        // The www host sends the same words on through LegacyRedirects::urlFor() too.
        if ($slug && config('app.is_nexus') && ($url = LegacyRedirects::urlFor($slug))) {
            return redirect($url, 301);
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
        if ($handOff = $this->handOff($request)) {
            return $handOff;
        }

        $user = $request->user();

        if ($request->boolean('skip_onboarding')) {
            session(['onboarding_skipped' => true]);
        }

        // Pull (and thereby clean up) any marketing-page type choice.
        $signupType = session()->pull('signup_role_type');

        if ($this->needsOnboarding($user)) {
            if (in_array($signupType, ['talent', 'venue', 'curator'], true)) {
                return redirect()->route('new', ['type' => $signupType]);
            }

            return redirect()->route('getting-started');
        }

        // A picture of the month is a schedule's (role/partials/calendar reads the address for it),
        // and the dashboard has no schedule to draw.
        $request->query->remove('graphic');

        $page = (new DashboardPage)->load($user, $request->month, $request->year, CurrentSetupGuide::of($request));
        $asks = app(DashboardPrompts::class)->take($user, $page['pendingActionItems'], $page['nextStepItems'], CurrentSetupGuide::of($request));

        return view('home', array_merge($page, $asks, [
            'yourSite' => app(YourSite::class)->{session('your_site_hidden') ? 'justHidden' : 'card'}($user, $request->getSchemeAndHttpHost(), [
                (string) $request->headers->get('X-Forwarded-Host'), (string) $request->headers->get('X-Forwarded-Proto'),
            ]),
        ]));
    }

    /**
     * What a sign-in came back here to finish, before the dashboard: a post that waited for an
     * account, a handover, a claim, a vendor's stall, a follow or a booking request. Null when
     * there is none.
     */
    private function handOff(Request $request)
    {
        if ($pending = session()->pull('pending_fan_content')) {
            $filed = app(FilePendingFanContent::class)->handle($pending, $request->user());
            foreach ($filed->flash as $key => $value) {
                session()->flash($key, $value);
            }
            if ($filed->url) {
                return redirect($filed->url);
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

        // An agenda or a flyer from a free tool's "Publish as a live event" (ToolHandoff), for
        // somebody who signed in on the way rather than signing up: on to the event form of one of
        // their schedules. Somebody who runs none keeps it for the schedule they make first
        // (RoleController::nextPage()).
        if (WaitingHandoff::exists() && ($handoffSchedule = ToolHandoff::scheduleFor($request->user()))) {
            return redirect()->route('event.create', ['subdomain' => $handoffSchedule->subdomain] + ToolHandoff::formParams(WaitingHandoff::pull()));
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

        return null;
    }

    /**
     * Focused onboarding: brand-new organizer-intent users go to the type
     * chooser (or straight to the create form when they already picked a
     * type on the marketing site) instead of an empty dashboard. Attendee
     * signups (follow/ticket/etc.) keep their dashboard.
     *
     * roles() (any pivot level), not member(): a user who only follows a schedule
     * has a real dashboard and must not be bounced to the "create your first
     * schedule" chooser. Matches post_signup_redirect_url(), and stays loop-safe
     * because member() is a subset of roles(), so gettingStarted()'s member() guard
     * never bounces a user this forwards.
     * The incoming-handover check is last because it is the only extra query, and the
     * cheaper conditions in front of it already exclude almost everybody. Someone who
     * has been offered a schedule must not be pushed into "create your first
     * schedule": they are about to receive one, and the dashboard is where the offer
     * is waiting for them.
     */
    private function needsOnboarding($user): bool
    {
        return ! is_demo_mode()
            && ! session('onboarding_skipped')
            && in_array($user->signup_intent, [null, 'organizer'], true)
            && ! $user->roles()->exists()
            && ! $user->holdsTickets()
            && PendingActions::incomingTransfers($user)->isEmpty();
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
                })->orWhere(function ($query) use ($user, $roleIds) {
                    $query->where('user_id', $user->id)
                        // A booking or a request sent to a schedule is stored as its owner's own
                        // event while it waits, and keeps its link once declined. Neither is on:
                        // the schedule's own month and "Coming up" beside this one leave both out.
                        ->whereNotExists(fn ($query) => $query->from('event_role')
                            ->whereColumn('event_role.event_id', 'events.id')
                            ->whereColumn('event_role.role_id', 'events.creator_role_id')
                            ->whereIn('event_role.role_id', $roleIds)
                            ->where(fn ($query) => $query->whereNull('is_accepted')->orWhere('is_accepted', false)));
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
        if (! is_demo_mode() && $federation->shouldInvite($request->user(), CurrentSetupGuide::of($request))) {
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

        $offer = CurrentSetupGuide::of($request)->withoutCoveredSteps((new NextSteps)->items($user->editor()->pluck('roles.id')))
            // Every branch sets dismiss_schedule today. This is so that one added later without
            // it skips the row, rather than writing a null into a NOT NULL role_id - which is an
            // unhandled 500 on this action, not a missing dismissal.
            ->filter(fn ($item) => ! empty($item['dismiss_schedule']));

        if ($request->has('rows')) {
            $listed = collect($validated['rows'] ?? [])
                ->map(fn ($row) => $row['schedule'].':'.$row['type'])
                ->flip();

            $offer = $offer->filter(fn ($item) => isset($listed[$item['dismiss_schedule'].':'.$item['type']]));
        } elseif (($state = CurrentSetupGuide::of($request)->state()) && empty($state['hidden'])) {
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
            SetupGuide::suggest($request->user(), (bool) $validated['on'], CurrentSetupGuide::visit($request));
        }

        return $this->nextStepsAnswer($request);
    }
}
