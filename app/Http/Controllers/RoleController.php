<?php

namespace App\Http\Controllers;

use App\Actions\Media\RemovePicture;
use App\Actions\Schedules\CreateSchedule;
use App\Actions\Schedules\CreateScheduleRefused;
use App\Actions\Schedules\DeleteSchedule;
use App\Actions\Schedules\DeleteScheduleInput;
use App\Actions\Schedules\UpdateSchedule;
use App\Actions\Schedules\UpdateScheduleRefused;
use App\Http\Requests\RoleCreateRequest;
use App\Http\Requests\RoleUpdateRequest;
use App\Models\AnalyticsSocialClicksDaily;
use App\Models\AuroraSetting;
use App\Models\Event;
use App\Models\Role;
use App\Queries\Schedules\ListingTargets;
use App\Queries\Schedules\ScheduleConnections;
use App\Services\GeocodingService;
use App\Services\Links\ShortLinks;
use App\Services\Links\SocialPlatforms;
use App\Services\Links\WebAddresses;
use App\Services\Outbound\LinkPreview;
use App\Services\Outbound\SafeFetch;
use App\Services\Schedules\NameMatch;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleAddress;
use App\Services\Schedules\ScheduleCategories;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Services\VendorMaps\VendorMapKinds;
use App\Utils\Aurora;
use App\Utils\ColorUtils;
use App\Utils\ImageUtils;
use App\Utils\SlugPatternUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\BufferedOutput;

class RoleController extends Controller
{
    /** The pictures deleteImage() removes, by the name the edit page gives them, in the order it asks. */
    private const PICTURES = [
        'profile' => 'profile_image_url',
        'background' => 'background_image_url',
        'header' => 'header_image_url',
    ];

    public function deleteImage(Request $request, $subdomain, RemovePicture $removePicture)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('update', $role);

        // The first picture whose name the request gives, compared loosely as the elseif ladder
        // this replaces did; nothing is removed for any other.
        foreach (self::PICTURES as $type => $column) {
            if ($request->image_type == $type) {
                $removePicture->handle($role, $column);

                break;
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('messages.deleted_image')]);
        }

        return redirect(route('role.edit', ['subdomain' => $subdomain]))
            ->with('message', __('messages.deleted_image'));
    }

    public function delete(Request $request, $subdomain, DeleteSchedule $deleteSchedule)
    {
        $user = $request->user();
        $role = Role::subdomain($subdomain)->firstOrFail();
        $type = $role->type;

        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.demo_mode_settings_disabled'));
        }

        if ($user->id != $role->user_id) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $refused = $deleteSchedule->handle(new DeleteScheduleInput(
            role: $role,
            user: $user,
        ));

        if ($refused) {
            return redirect()->back()->with('error', __('messages.delete_subscription_cancel_failed'));
        }

        return redirect(route('home'))
            ->with('message', __('messages.deleted_schedule'));
    }

    public function create($type)
    {
        restore_pending_action();

        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (config('app.hosted') && auth()->user()->owner()->count() >= 50) {
            return redirect()->route('home')->with('error', __('messages.schedule_limit'));
        }

        // Onboarding funnel stage 4 ("reached the new-schedule step"). First-touch stamp.
        // Base query builder + whereNull writes at most once and does not bump users.updated_at
        // (which the admin active-users metric keys off).
        DB::table('users')
            ->where('id', auth()->id())
            ->whereNull('schedule_form_viewed_at')
            ->update(['schedule_form_viewed_at' => now()]);

        $firstSchedule = ! auth()->user()->owner()->exists();

        // The schedule they are setting up, kept on the account so the onboarding email can send
        // them back to this form rather than to the type chooser, and so the claimed name survives
        // /login (which clears the session copy). The latest pick wins; a name is never replaced
        // by an absent one. Same base-query write as above, for the same updated_at reason.
        if ($firstSchedule) {
            DB::table('users')
                ->where('id', auth()->id())
                ->update(array_filter([
                    'pending_schedule_type' => $type,
                    'pending_schedule_name' => pending_schedule_from_session()['pending_schedule_name'],
                ]));
        }

        $role = new Role;
        $role->type = $type;
        $role->require_account = $type === 'curator';
        // Match the roles.event_layout column default. Without this the form's radio falls back to
        // eventLayout()'s null default of 'calendar' and store()'s fill() persists that, so no
        // schedule created through the UI ever got the list layout the column default asks for.
        // Set here rather than in eventLayout(), whose fallback also serves existing rows.
        $role->event_layout = 'list';
        // Match the roles.announce_new_events column default, for exactly the reason above.
        // The Notifications tab is not gated on $role->exists, so its <x-toggle> renders on this
        // page too - and a toggle reading a null attribute paints OFF while still submitting its
        // companion hidden input at 0. store()'s fill() then persists that over the column's
        // default(true), so no schedule created through the UI would ever announce a new event,
        // silently breaking the promise the subscribe panel makes to every guest who signs up.
        $role->announce_new_events = true;
        // Same again for roles.show_subscribe_panel (Engagement > Mailing list, also rendered here), or
        // every schedule made through the UI would start with its sign-up panel hidden. Its
        // sibling show_event_interest defaults to false, which is what a missing attribute paints.
        $role->show_subscribe_panel = true;
        // And for roles.show_sponsors: its switch is drawn only once a sponsor exists, but a model
        // that reads as off would hide the first sponsor a new schedule adds.
        $role->show_sponsors = true;
        $role->font_family = 'Roboto';
        $role->font_color = '#ffffff';
        // A new schedule's page is an Aurora, on a random palette whose accent the buttons take,
        // so the two match (Aurora::randomStart()). The gradient and the built-in picture are
        // still chosen, so switching the type later lands on something. role/partials/create-form
        // carries all of these, the accent included, as hidden fields.
        $auroraStart = Aurora::randomStart();
        $role->accent_color = $auroraStart['accent'];
        $role->background = 'aurora';
        $role->setRelation('auroraSetting', new AuroraSetting(['palette' => $auroraStart['palette'], 'colors' => null, 'seed' => $auroraStart['seed'], 'motion' => true]));
        $role->background_color = '#888888';
        $role->background_colors = ColorUtils::randomGradient();
        $role->background_image = ColorUtils::randomBackgroundImage();
        $role->background_rotation = rand(0, 359);
        $role->timezone = auth()->user()->timezone;
        $role->language_code = auth()->user()->language_code;
        $role->use_24_hour_time = auth()->user()->use_24_hour_time;

        if (config('app.is_testing')) {
            $role->plan_type = 'enterprise';
            $role->plan_expires = '2099-01-01';
        }

        if (auth()->user()->phone && auth()->user()->hasVerifiedPhone()) {
            $role->phone = auth()->user()->phone;
        }

        if ($role->type == 'talent') {
            $role->name = auth()->user()->name;
        }

        // The name typed into the homepage's "your-name.eventschedule.com" box, carried through
        // sign-up by RegisteredUserController::create(): "blue-room" is shown as "Blue Room", and
        // store() turns it back into the blue-room subdomain while the name is left as is. Read,
        // not pulled, so going back to the type chooser keeps it; only a FIRST schedule gets it,
        // and the first visit here after one exists discards it.
        //
        // When the session copy is gone (they logged in again, or came back from an onboarding
        // email in another browser), the one kept on the account stands in for it.
        if (session()->has('signup_schedule_name')) {
            if (! $firstSchedule) {
                session()->forget('signup_schedule_name');
            } else {
                $role->name = Str::headline(session('signup_schedule_name'));
            }
        } elseif ($firstSchedule && auth()->user()->pending_schedule_name) {
            $role->name = Str::headline(auth()->user()->pending_schedule_name);
        }

        // Header images
        $headers = file_get_contents(base_path('storage/headers.json'));
        $headers = json_decode($headers);

        $headerOptions = [];
        foreach ($headers as $header) {
            $headerOptions[$header->name] = str_replace('_', ' ', $header->name);
        }

        asort($headerOptions);

        $headerOptions = [
            '' => __('messages.custom'),
        ] + $headerOptions;

        // Background images
        $backgrounds = file_get_contents(base_path('storage/backgrounds.json'));
        $backgrounds = json_decode($backgrounds);

        $backgroundOptions = [];
        foreach ($backgrounds as $background) {
            $backgroundOptions[$background->name] = str_replace('_', ' ', $background->name);
        }

        asort($backgroundOptions);

        $backgroundOptions = [
            '' => __('messages.custom'),
        ] + $backgroundOptions;

        // Background gradients
        $gradients = file_get_contents(base_path('storage/gradients.json'));
        $gradients = json_decode($gradients);

        $gradientOptions = [];
        foreach ($gradients as $gradient) {
            $gradientOptions[implode(', ', $gradient->colors)] = $gradient->name;
        }

        asort($gradientOptions);

        $gradientOptions = [
            '' => __('messages.custom'),
        ] + $gradientOptions;

        $fonts = file_get_contents(base_path('storage/fonts.json'));
        $fonts = json_decode($fonts);

        $data = [
            'role' => $role,
            'user' => auth()->user(),
            'title' => __('messages.new_schedule'),
            'gradients' => $gradientOptions,
            'backgrounds' => $backgroundOptions,
            'headers' => $headerOptions,
            'fonts' => $fonts,
            // The links section is gated on $role->exists so this is never read here, but the
            // view must not depend on that gate staying put.
            'socialClickTotals' => [],
        ];

        // A first-run form, not the 9,680-line settings page. See role/create.blade.php for why
        // the hidden inputs it carries are load-bearing; $data is unchanged so the two views stay
        // interchangeable if this is ever reverted.
        return view('role/create', $data);
    }

    public function store(RoleCreateRequest $request, CreateSchedule $createSchedule): RedirectResponse
    {
        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();

        $role = $createSchedule->handle($request->toInput());

        if ($role instanceof CreateScheduleRefused) {
            return match ($role->code) {
                CreateScheduleRefused::SCHEDULE_LIMIT => redirect()->back()->with('error', __('messages.schedule_limit')),
                CreateScheduleRefused::INVALID_IMPORT_URL => redirect()->back()->withInput()->withErrors($role->errors),
                default => back()->withErrors($role->errors),
            };
        }

        return $this->nextPage($request, $role, $user);
    }

    /** Where the new-schedule page goes once the schedule is made: its Vendor map, the event form, or its Schedule tab. */
    private function nextPage(RoleCreateRequest $request, Role $role, $user): RedirectResponse
    {
        $message = __('messages.created_schedule');

        // "Running a market, fair or expo?": the map is made now and the schedule opens on its
        // Vendor map tab, where "When is the market?" makes the market's event.
        $vendorMapKind = $request->input('vendor_map');
        if (in_array($vendorMapKind, VendorMapKinds::KINDS, true) && $role->isVenue()) {
            return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'vendor-map']).'?kind='.$vendorMapKind)
                ->with('message', $message);
        }

        // On to the event form: for a pending request as before, and now also for a first
        // schedule. A schedule with nothing in it is not what anybody came for, and 91% of the
        // people who ever create one do it within an hour of signing up - so the next step has to
        // be in front of them while they are still here, rather than behind a dashboard.
        //
        // owner() has just gained this schedule, so a count of one means it is their first.
        $isFirstSchedule = $user->owner()->count() === 1;

        if (session('pending_request') || $isFirstSchedule) {
            // Somebody who came to sell lands on the form's Tickets tab, where create() has
            // already chosen Sell tickets for a first event (the seller fast lane). The fragment
            // is the form's own way of opening a tab (resolveEventSectionHash()).
            $sellerLane = $isFirstSchedule && ! session('pending_request') && $user->arrivedToSell();
            $redirect = redirect(route('event.create', ['subdomain' => $role->subdomain]).($sellerLane ? '#section-tickets' : ''))
                ->with('message', $message);

            // The flash tells EventController::create() not to stamp event_form_viewed_at for a
            // visit it did not choose. Without it, sending every new organizer to the event form
            // makes the funnel's reached_event stage identical to saved_schedule by construction.
            //
            // Only for the FIRST-SCHEDULE redirect. The pending_request one predates this change
            // and has always stamped; suppressing it too would move a number for a reason nothing
            // in this commit is about.
            // Both conditions, because a guest-submit visitor who signs up and then creates a
            // schedule has BOTH flags set - that is the common shape of the pending_request path -
            // so guarding on $isFirstSchedule alone suppressed the stamp for them too, which is
            // exactly what the comment above says it does not do.
            if ($isFirstSchedule && ! session('pending_request')) {
                $redirect->with('onboarding_event_redirect', true);
            }

            return $redirect;
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))->with('message', $message);
    }

    public function edit($subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::with('groups')->subdomain($subdomain)->firstOrFail();

        // Header images
        $headers = file_get_contents(base_path('storage/headers.json'));
        $headers = json_decode($headers);

        $headerOptions = [];
        foreach ($headers as $header) {
            $headerOptions[$header->name] = str_replace('_', ' ', $header->name);
        }

        asort($headerOptions);

        $headerOptions = [
            '' => __('messages.custom'),
        ] + $headerOptions;

        // Background images
        $backgrounds = file_get_contents(base_path('storage/backgrounds.json'));
        $backgrounds = json_decode($backgrounds);

        $backgroundOptions = [];
        foreach ($backgrounds as $background) {
            $backgroundOptions[$background->name] = str_replace('_', ' ', $background->name);
        }

        asort($backgroundOptions);

        $backgroundOptions = [
            '' => __('messages.custom'),
        ] + $backgroundOptions;

        // Background gradients
        $gradients = file_get_contents(base_path('storage/gradients.json'));
        $gradients = json_decode($gradients);

        $gradientOptions = [];
        foreach ($gradients as $gradient) {
            $gradientOptions[implode(', ', $gradient->colors)] = $gradient->name;
        }

        asort($gradientOptions);

        $gradientOptions = [
            '' => __('messages.custom'),
        ] + $gradientOptions;

        $fonts = file_get_contents(base_path('storage/fonts.json'));
        $fonts = json_decode($fonts);

        $approvedSubdomainNames = [];
        if ($role->approved_subdomains) {
            $approvedSubdomainNames = Role::whereIn('subdomain', $role->approved_subdomains)
                ->pluck('name', 'subdomain')
                ->toArray();
        }

        $availableCurators = collect();
        if (! $role->isCurator()) {
            $availableCurators = (new ListingTargets(auth()->user()))->allCurators();
        }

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

        $pivot = $role->users()->where('user_id', auth()->id())->first()?->pivot;
        $notificationSettings = array_merge(
            ['new_sale' => false, 'new_request' => true, 'new_fan_content' => false, 'new_feedback' => false, 'new_poll_option' => false, 'installment_due' => true, 'weekly_digest' => true, 'feed' => true],
            json_decode($pivot?->notification_settings ?? '{}', true)
        );

        $eventCategoryCounts = $role->events()
            ->select('category_id', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->pluck('cnt', 'category_id')
            ->all();

        // Merge candidates: other venues the user is an editor of, surfaced
        // when the source venue is mergeable (unclaimed). canMergeRoles also
        // accepts follower-of-unclaimed targets, but the venue-settings picker
        // stays editor-only to keep the list focused on venues the user owns.
        $mergeCandidates = collect();
        $mergeSuggestion = null;
        if ($role->isVenue() && ! $role->isClaimed()) {
            $candidateIds = auth()->user()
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

        $data = [
            'user' => auth()->user(),
            'role' => $role,
            'title' => __('messages.edit_schedule'),
            'gradients' => $gradientOptions,
            'backgrounds' => $backgroundOptions,
            'headers' => $headerOptions,
            'fonts' => $fonts,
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
            'listAnimationPreviewEvents' => $this->listAnimationPreviewEvents($role),
        ];

        return view('role/edit', $data);
    }

    public function update(RoleUpdateRequest $request, $subdomain, UpdateSchedule $updateSchedule): RedirectResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // The CalDAV connection, the direction it syncs in and what a deleted calendar event does
        // are the owner's: ScheduleSaveGuard holds them for anyone else, with the rest of what this
        // save may not change.
        $isOwner = (int) auth()->id() === (int) $role->user_id;

        $result = $updateSchedule->handle($request->toInput($role, $isOwner));

        // What a step asked to tell the member, flashed before the response's own, as the steps
        // flashed it before the redirect was built.
        foreach ($result->notices as [$key, $message]) {
            session()->flash($key, $message);
        }

        if ($result instanceof UpdateScheduleRefused) {
            $back = redirect()->back();

            // The post as sent, not as ScheduleSaveGuard left it: withInput() reads the app's own
            // request, which the guard never touched (RoleUpdateDoorCharacterizationTest).
            return ($result->withInput ? $back->withInput() : $back)->withErrors($result->errors);
        }

        $redirect = redirect(route('role.view_admin', ['subdomain' => $result->role->subdomain, 'tab' => 'schedule']));
        foreach ($result->with as $key => $value) {
            $redirect->with($key, $value);
        }

        return $redirect->with($result->flashKey, $result->flashMessage);
    }

    public function previewLink(Request $request, $subdomain): JsonResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate(['url' => 'required|string|url|max:1000']);

        // A link to Instagram, Facebook, LinkedIn or X keeps what makes it an account and loses
        // what the app it was copied from added ("instagram.com/band/?igsh=...").
        $urlInfo = LinkPreview::getUrlInfo(SocialPlatforms::tidyAskedLink($request->url));
        if ($urlInfo === null) {
            return response()->json(['error' => __('messages.invalid_url')], 422);
        }

        $urlInfo->brand = SocialPlatforms::getBrand($urlInfo->url);
        $urlInfo->clean_url = WebAddresses::clean($urlInfo->url);
        $urlInfo->platform = SocialPlatforms::detectPlatform($urlInfo->url);
        // Which of the four networks the setup guide asks for this is an account on, if any: the
        // form's buttons for those networks hide by it.
        $urlInfo->asked_platform = SocialPlatforms::askedAccountPlatform($urlInfo->url);

        $role = Role::subdomain($subdomain)->first();
        $taken = $role ? $this->takenSlugs($role) : [];

        // The slug this link gets for free the moment it is saved - the same answer
        // Role::shortLinkSlugs() will give it, computed against everything already spoken for.
        // The AP renders it as the row's live address, so the two must not disagree.
        $urlInfo->auto_slug = ShortLinks::shortLinkSlugs([['url' => $urlInfo->url]], $taken)[0] ?? '';

        // Offered as a placeholder for the editor, never stored on the owner's behalf. Numbered
        // ("promee-2") where auto_slug gives up, so accepting it cannot fail the validation it is
        // about to be checked against.
        $urlInfo->suggested_slug = ShortLinks::suggestLinkSlug($urlInfo->url, $taken);

        return response()->json($urlInfo);
    }

    /**
     * Every first path segment already spoken for on this schedule: sub-schedule slugs, live
     * short links, and the literal routes registered ahead of the /{slug} catch-all.
     *
     * @return array<int, string>
     */
    private function takenSlugs(Role $role): array
    {
        $taken = array_merge(
            $role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->all(),
            ShortLinks::reservedPathSlugs(),
            array_filter($role->shortLinkSlugs()),
        );

        return array_values(array_unique($taken));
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

    public function validateAddress(Request $request)
    {
        $role = new Role;
        $role->fill($request->all());

        if ($address = (new ScheduleAddress($role))->fullAddress()) {
            // Through the shared cache, like the saving hook, so an address already resolved is
            // not paid for twice. Anything but a hit is asked again: someone is waiting on this.
            $geocode = GeocodingService::lookup($address, fresh: true);

            if ($geocode['status'] === GeocodingService::NOT_CONFIGURED) {
                return response()->json(['error' => 'Geocoding service not configured'], 500);
            }

            // Only Google saying "no such address" is a verdict on what was typed. A timeout, an
            // exhausted quota or a rejected key is ours, and must not read as a wrong address.
            if (GeocodingService::isDefinitiveMiss($geocode)) {
                return response()->json(['error' => 'Address validation failed'], 400);
            }

            if (! GeocodingService::isResolved($geocode)) {
                return response()->json(['error' => 'Failed to validate address'], 500);
            }

            $addressComponents = $geocode['address_components'];

            $addressParts = [
                'street_number' => '',
                'route' => '',
                'sublocality_level_1' => '',
                'locality' => '',
                'administrative_area_level_1' => '',
                'postal_code' => '',
                'country' => '',
            ];

            foreach ($addressComponents as $component) {
                foreach ($component['types'] as $type) {
                    if (array_key_exists($type, $addressParts)) {
                        $addressParts[$type] = $type == 'country' ? $component['short_name'] : $component['long_name'];
                    }
                }
            }

            $address1 = trim($addressParts['street_number'].' '.$addressParts['route']);
            $address2 = $addressParts['sublocality_level_1'];
            $city = $addressParts['locality'] ?: $addressParts['sublocality_level_1'];
            $state = $addressParts['administrative_area_level_1'];
            $postal_code = $addressParts['postal_code'];
            $country = $addressParts['country'];

            return response()->json([
                'success' => true,
                'data' => [
                    'address1' => $address1,
                    'address2' => $address2,
                    'city' => $city,
                    'state' => $state,
                    'postal_code' => $postal_code,
                    'country' => $country,
                    'formatted_address' => $address1.' '.$city.' '.$state.' '.$postal_code,
                    'lat' => $geocode['lat'],
                    'lng' => $geocode['lng'],
                ],
            ]);
        }

        return response()->json(['error' => 'No address provided'], 400);
    }

    public function changePlan($subdomain, $plan_type)
    {
        if ($plan_type !== 'free') {
            abort(422);
        }

        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (auth()->user()->id != $role->user_id) {
            return redirect()->back()->with('error', __('messages.unauthorized'));
        }

        if ($role->hasActiveSubscription() || $role->onGracePeriod()) {
            return redirect()->back()->with('error', __('messages.cancel_subscription_first'));
        }

        $role->plan_type = $plan_type;
        $role->plan_expires = null;
        // Back on the free tier, so there is no granted plan left to attribute.
        $role->plan_source = null;
        $role->save();

        return redirect()->back()->with('message', __('messages.plan_changed'));
    }

    public function updateAllSlugs(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $pattern = $request->input('slug_pattern', '');

        // Save the pattern to the role so future events use it too
        $role->slug_pattern = $pattern;
        $role->save();

        // Its own events: a schedule an event is merely linked to does not rename that event's address.
        $events = $role->ownEvents()->with('roles')->get();
        $count = 0;
        $usedSlugs = [];

        foreach ($events as $event) {
            $venue = $event->venue;
            $newSlug = SlugPatternUtils::generateSlug(
                $pattern,
                $event->name,
                $event->name_en,
                $event,
                $role,
                $venue
            );

            // Ensure slug uniqueness within this role
            if (isset($usedSlugs[$newSlug])) {
                $suffix = 2;
                while (isset($usedSlugs[$newSlug.'-'.$suffix])) {
                    $suffix++;
                }
                $newSlug = $newSlug.'-'.$suffix;
            }
            $usedSlugs[$newSlug] = true;

            if ($newSlug !== $event->slug) {
                $event->slug = $newSlug;
                $event->save();
                $count++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => __('messages.events_slugs_updated', ['count' => $count]),
        ]);
    }

    public function updateAllCategories(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $categoryId = (int) $request->input('category_id');
        $validCategories = collect((new ScheduleCategories($role))->getEventCategories())->pluck('id')->all();

        if (! in_array($categoryId, $validCategories, true)) {
            return response()->json(['success' => false, 'message' => __('messages.invalid_value')], 422);
        }

        $categoryName = (new ScheduleCategories($role))->getCategoryName($categoryId);
        $eventIds = $role->ownEvents()->pluck('events.id');
        $count = Event::whereIn('id', $eventIds)->update([
            'category_id' => $categoryId,
            'category_name' => $categoryName,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('messages.events_category_updated', ['count' => $count]),
        ]);
    }

    public function testImport(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $roleId = $role->id;

        if (! $roleId) {
            return response()->json(['success' => false, 'message' => __('messages.role_id_required')]);
        }

        // Ensure roleId is properly formatted
        if (! is_numeric($roleId)) {
            $roleId = UrlUtils::decodeId($roleId);
        }

        try {
            // Get URLs and cities from the request
            $urls = $request->input('urls', []);
            $cities = $request->input('cities', []);

            // Filter out empty values
            $urls = array_filter(array_map('trim', $urls));
            $cities = array_filter(array_map('trim', $cities));

            // Validate URLs against SSRF
            foreach ($urls as $url) {
                if (! SafeFetch::isUrlSafe($url)) {
                    return response()->json([
                        'success' => false,
                        'message' => __('messages.invalid_url'),
                    ]);
                }
            }

            if (empty($urls) && empty($cities)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.please_enter_urls_or_cities'),
                ]);
            }

            // Capture output using BufferedOutput
            $output = new BufferedOutput;

            $artisanParams = [
                '--role_id' => (string) $roleId,
                '--test' => null,
            ];

            // Add URLs and cities as command line arguments
            foreach ($urls as $url) {
                $artisanParams['--urls'][] = $url;
            }
            foreach ($cities as $city) {
                $artisanParams['--cities'][] = $city;
            }

            $exitCode = \Artisan::call('app:import-curator-events', $artisanParams, $output);

            $outputText = $output->fetch();

            // Strip file paths from output to avoid leaking server internals
            $outputText = preg_replace('#(/[a-zA-Z0-9._-]+){3,}#', '[path]', $outputText);

            // Check if the command was successful - look for completion message or successful processing
            $isSuccessful = strpos($outputText, 'Import completed') !== false ||
                           strpos($outputText, 'Import test successful') !== false ||
                           $exitCode === 0;

            // If no events were processed but the command ran successfully, that's still a success
            if ($isSuccessful) {
                return response()->json([
                    'success' => true,
                    'message' => __('messages.import_test_success'),
                    'output' => $outputText,
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.import_test_error'),
                    'output' => $outputText,
                ]);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('messages.import_test_error'),
            ]);
        }
    }
}
