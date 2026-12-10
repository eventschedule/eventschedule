<?php

namespace App\Http\Controllers;

use App\Actions\Events\Save\EventFields;
use App\Actions\Events\SubmitEventRequest;
use App\Actions\Events\SubmitEventRequestInput;
use App\Actions\Events\SubmitEventRequestRefused;
use App\Exceptions\EventCreationLimitException;
use App\Http\Controllers\Traits\SpeaksRequestLanguage;
use App\Http\Requests\Concerns\ValidatesCouponDiscount;
use App\Http\Requests\EventParseRequest;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\GuestAccountService;
use App\Services\Ai\EventParser;
use App\Services\Analytics\RequestFormFunnel;
use App\Services\Imports\ImportOptions;
use App\Services\Media\WaitingImage;
use App\Services\Schedules\BookingForm;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Ticketing\ElsewherePrice;
use App\Utils\HoneypotUtils;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * An event a visitor sends a schedule: the "Submit your event" and import request pages, and their
 * sign-in, email check and image upload. The booking request form is BookingRequestController's.
 *
 * Moved verbatim out of EventController (docs/REFACTOR_PLAN.md, S2.8).
 */
class EventSubmissionController extends Controller
{
    use SpeaksRequestLanguage;
    use ValidatesCouponDiscount;

    public function showGuestImport(Request $request, $subdomain)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does: this form used to render either, name and branding included.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        // Query params can arrive as arrays (?lang[]=en). is_valid_language_code() answers false
        // for a non-string now, but $lang is also forwarded as a route parameter below, so keep
        // it narrowed to a string or null.
        $lang = is_string($request->lang) ? $request->lang : null;

        // Require-account curators use the structured single-page submission (event.guest_submit),
        // not this AI-import page; bounce them through the request router, which routes there
        // (redirecting to the canonical subdomain on custom domains). This AI page renders below
        // only for curators that do not require an account. Forward a valid ?lang= so shared
        // localized links keep their language across the hop.
        if ($role->require_account) {
            return redirect(route('role.request', array_filter([
                'subdomain' => $subdomain,
                'lang' => $lang && is_valid_language_code($lang) ? $lang : null,
            ])));
        }

        // With no AI key this page has nothing to read with, and would show a visitor the
        // operator's setup steps: the router sends them to the booking form instead.
        if (! ImportOptions::aiAvailable()) {
            return redirect(route('role.request', array_filter([
                'subdomain' => $subdomain,
                'lang' => $lang && is_valid_language_code($lang) ? $lang : null,
            ])));
        }

        if (! auth()->check()) {
            session()->put('pending_request', $subdomain);
        }

        if ($elsewhere = $this->speakRequestLanguage($role, $lang)) {
            return $elsewhere;
        }

        $currencies = json_decode(file_get_contents(base_path('storage/currencies.json')));

        return view('event.guest-import', ['role' => $role, 'isGuest' => true, 'venues' => [], 'currencies' => $currencies, 'defaultCurrency' => MoneyUtils::getCurrencyForCountry($role->country_code)]);
    }

    /**
     * Structured single-page submission form for curators that require an account: explicit
     * event fields + an inline account section (email/password/verification code, or login for
     * an existing account) + a schedule name, all on one page. Posts to the same
     * event.guest_import.store endpoint as the AI-import single page.
     */
    public function showGuestSubmit(Request $request, $subdomain)
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        // Not accepting submissions → this page doesn't exist. Abort rather than redirect:
        // request() routes require-account curators here without checking acceptEventRequests(),
        // so redirecting back to it would infinite-loop.
        if (! (new ScheduleAccess($role))->acceptEventRequests()) {
            abort(404);
        }

        // Non-account curators use a different form; hand back to the request router (which won't
        // route them here, so no loop).
        if (! $role->require_account) {
            return redirect(route('role.request', ['subdomain' => $subdomain]));
        }

        // Booking-form curators collect submissions through the booking form's vetting questions;
        // request() routes them down the bridged path (never here), so bounce direct URL hits back
        // to the router instead of offering a form that skips their required questions.
        if ((new BookingForm($role))->usesBookingForm()) {
            return redirect(route('role.request', ['subdomain' => $subdomain]));
        }

        // On a custom domain, bounce through the request router, which redirects to this page on
        // the canonical {subdomain}.eventschedule.com so the account+event flow and the post-submit
        // dashboard share the .eventschedule.com cookie (a custom-domain login can't set a cookie
        // the app subdomain reads).
        if ($request->attributes->get('custom_domain_host')) {
            return redirect(route('role.request', ['subdomain' => $subdomain]));
        }

        if (! auth()->check()) {
            session()->put('pending_request', $subdomain);
        }

        // Query params can arrive as arrays (?lang[]=en); is_valid_language_code() answers false
        // for a non-string, so this only narrows what gets stored as the guest language.
        $lang = is_string($request->lang) ? $request->lang : null;

        if ($elsewhere = $this->speakRequestLanguage($role, $lang)) {
            return $elsewhere;
        }

        $currencies = json_decode(file_get_contents(base_path('storage/currencies.json')));

        RequestFormFunnel::count('guest_submit_views', 'guest_submit_view', $request);

        return view('event.guest-submit', ['role' => $role, 'isGuest' => true, 'requireAccount' => true, 'venues' => [], 'currencies' => $currencies, 'defaultCurrency' => MoneyUtils::getCurrencyForCountry($role->country_code)]);
    }

    /**
     * Hand off to Google sign-up from the guest-submit page, remembering to come back.
     *
     * SocialAuthController ends every account path with redirect()->intended(). Without a stored
     * URL the pending_request chain wins and lands the visitor in the admin event editor
     * (HomeController -> role.follow -> RoleFollowController -> event.create), with the curator's form
     * abandoned and the localStorage draft - keyed es_guest_submit_draft_<subdomain> to the page
     * they just left - orphaned.
     *
     * This is a separate route rather than a line in showGuestSubmit() so that only clicking the
     * Google button has the effect. url.intended is not flash data and is consumed by nine call
     * sites across seven controllers, so writing it on every page view hijacked the next login -
     * which would have silently skipped the pending_transfer handover offer and the
     * pending_fan_content submission, both of which reach /login through a plain link and need
     * HomeController to run.
     */
    public function guestSubmitGoogle(Request $request, $subdomain)
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (! (new ScheduleAccess($role))->acceptEventRequests()) {
            abort(404);
        }

        // Already signed in - reachable from a stale tab, where the button is still rendered from
        // the guest-state HTML. Nothing to hand off to, and a key written here would NOT be
        // consumed: auth.google's guest middleware (RedirectIfAuthenticated) never reads
        // url.intended, so it would survive to misdirect the email-verification redirect, which is
        // the one consumer that fires without an intervening logout and does not set its own.
        if (auth()->check()) {
            return redirect(route('event.guest_submit', ['subdomain' => $subdomain]));
        }

        // Mirror the button's own gate (guest-submit.blade.php). Without credentials or with
        // registration closed, /auth/google cannot complete - GOOGLE_CLIENT_ID is null by default -
        // so there is no destination worth remembering, and an ungated write here lets any
        // unauthenticated GET plant url.intended for any schedule.
        if (! config('services.google.client_id') || ! public_registration_enabled()) {
            abort(404);
        }

        // A custom-domain session is scoped to that origin (ResolveCustomDomain nulls
        // session.domain), so a key written here would be invisible to the callback on app. -
        // the same reason showGuestSubmit() bounces these to the canonical host.
        if ($request->attributes->get('custom_domain_host')) {
            return redirect(route('role.request', ['subdomain' => $subdomain]));
        }

        // Not array_filter(): subdomain is a REQUIRED route parameter, and a no-callback filter
        // would drop it on any falsy value rather than only dropping an absent lang.
        $lang = is_string($request->lang) ? $request->lang : null;
        $params = ['subdomain' => $subdomain];

        if (is_valid_language_code($lang)) {
            $params['lang'] = $lang;
        }

        session()->put('url.intended', route('event.guest_submit', $params));

        // auth.google sits behind the app_subdomain middleware, so a bare route() from a tenant
        // host only works via RedirectToAppSubdomain's extra bounce.
        return redirect(app_url(route('auth.google', [], false)));
    }

    public function guestParse(EventParseRequest $request, $subdomain)
    {
        // Honeypot: bail before the request reaches Gemini, which costs real quota.
        if (HoneypotUtils::isTripped($request)) {
            return response()->json(['error' => __('messages.invalid_request')], 422);
        }

        $details = request()->input('event_details');
        $file = null;

        // Handle image data if provided
        if ($request->hasFile('details_image')) {
            $file = $request->file('details_image');
        }

        // Before Gemini is paid for: a deleted schedule, or an unpublished one to anybody outside
        // it, answers as an unknown subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (! (new ScheduleLimits($role))->canMakeAiParseRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => (new ScheduleLimits($role))->aiParseDailyLimit()])], 422);
        }

        try {
            $parsed = EventParser::parseEvent($role, $details, $file);

            return response()->json($parsed);
        } catch (\Exception $e) {
            // Log the full error server-side but return generic message to user
            \Log::error('Guest event parsing failed: '.$e->getMessage(), [
                'role_subdomain' => $subdomain,
            ]);

            return response()->json(['error' => __('messages.event_parsing_failed')], 500);
        }
    }

    public function guestImport(Request $request, $subdomain)
    {
        // Honeypot. Checked here rather than in guestImportWithAccount() so it also covers
        // the AI-import branch below, which curators without require_account use.
        if (HoneypotUtils::isTripped($request)) {
            return response()->json(['message' => __('messages.invalid_request')], 422);
        }

        // Where the lookup has always been, after the honeypot: an unknown subdomain answers a
        // tripped one too, so a hidden schedule has to as well.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (! (new ScheduleAccess($role))->acceptEventRequests()) {
            abort(403, __('messages.not_authorized'));
        }

        $this->venueLinesAsText($request);

        $this->validateSubmission($request);

        $this->dropVisibility($request);

        $this->checkRequestFormAnswers($request, $role);

        // Curators that require an account collect the account + schedule + event on this one
        // page and own the event on the submitter's own talent schedule (linked to the curator).
        if ($role->require_account) {
            // The structured page never renders for booking-form curators (their required
            // vetting questions live on the booking form); block direct posts too.
            if ((new BookingForm($role))->usesBookingForm()) {
                return response()->json(['message' => __('messages.not_authorized')], 403);
            }

            return $this->guestImportWithAccount($request, $role);
        }

        // An anonymous submission is filed under the schedule's owner (events.user_id is NOT NULL,
        // see SaveEvent), and a placeholder nobody has claimed has none to stand in:
        // there the submitter needs the account this form offers. It used to be a server error.
        if (! $request->user() && ! $request->boolean('create_account') && ! $role->user) {
            throw ValidationException::withMessages(['create_account' => __('messages.request_needs_account')]);
        }

        // Asked before the account is made, as the booking form asks it: saveEvent() refuses the
        // same thing a moment later, by which time the visitor had an account and no event.
        if (! (new ScheduleLimits($role))->canCreateEvent($request->user())) {
            throw new EventCreationLimitException;
        }

        // Handle user creation if requested (optional account; event owned by the curator)
        if ($request->boolean('create_account')) {
            // The box beside the terms, required where it is recorded (hosted), as sign-up and the
            // booking form require it. The import page drew the box and never sent it.
            if (config('app.hosted')) {
                $request->validate(['terms' => ['accepted']], [], ['terms' => __('messages.terms_of_service')]);
            }

            app(GuestAccountService::class)->createAtOnce($request);
        }

        $filed = app(SubmitEventRequest::class)->handle($this->eventRequestInput($request, $role, $request->user()));
        [$event, $isAccepted] = [$filed->event, $filed->isAccepted];

        // Clear the pending request session
        session()->forget(['pending_request', 'pending_request_allow_guest', 'pending_request_form']);

        return response()->json([
            'success' => true,
            'event' => [
                'status' => $isAccepted ? 'live' : 'pending',
                'view_url' => $isAccepted ? $event->getGuestUrl($subdomain) : null,
                'schedule_url' => $role->getGuestUrl(),
                'message' => $isAccepted
                    ? __('messages.event_created_guest')
                    : __('messages.event_request_received', ['name' => $role->getDisplayName(true)]),
            ],
        ]);
    }

    private function venueLinesAsText(Request $request): void
    {
        // The flyer reader sometimes answers a postal code or a house number as a NUMBER, and
        // the page posts it as it came. A number under `max:255` is compared by value, so 90210
        // would be refused on a field that looks fine: these are text, whatever their JSON type.
        foreach (['venue_name', 'venue_address1', 'venue_address2', 'venue_city', 'venue_state', 'venue_postal_code'] as $venueKey) {
            if (is_int($request->input($venueKey)) || is_float($request->input($venueKey))) {
                $request->merge([$venueKey => (string) $request->input($venueKey)]);
            }
        }
    }

    /**
     * What both submit pages post, checked against the columns it is saved into.
     */
    private function validateSubmission(Request $request): void
    {
        // An event needs a name; reject empty/null up front - before guestImportWithAccount()
        // creates the user account + talent schedule - so a null name can't reach the typed
        // SlugPatternUtils::generateSlug(string $eventName) inside saveEvent() (TypeError otherwise).
        // Covers both the non-account save below and the require_account path.
        //
        // Everything below is checked here, before guestImportWithAccount() creates the account
        // and the schedule: a start time Carbon cannot read threw a 500 from saveEvent(), and a
        // venue line longer than its column was a 1406 from the venue's own save, each of them
        // AFTER the visitor had been given an account for an event that was never saved.
        $request->validate(array_merge([
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'venue_name_en' => ['nullable', 'string', 'max:255'],
            'short_description_en' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date_format:Y-m-d H:i:s'],
            'duration' => ['nullable', 'numeric', 'min:0', 'max:8760'],
            // decimal(13,3) and a TEXT column: the ceilings the save would hit, met here first.
            // 15,000 characters is the most that fits a TEXT column whatever they are (65,535
            // bytes, four to a character at worst); `max` counts characters, the column bytes.
            'ticket_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'description' => ['nullable', 'string', 'max:15000'],
            // The rest of what these two pages post into a column with a size. The page name
            // becomes the submitter's own schedule (roles.name), written after their account:
            // one over 255 characters was a 500 that left the account behind with no schedule.
            'schedule_name' => ['nullable', 'string', 'max:255'],
            'event_url' => ['nullable', 'string', 'max:500'],
            'coupon_code' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'venue_name' => ['nullable', 'string', 'max:255'],
            'venue_address1' => ['nullable', 'string', 'max:255'],
            'venue_address2' => ['nullable', 'string', 'max:255'],
            'venue_city' => ['nullable', 'string', 'max:255'],
            'venue_state' => ['nullable', 'string', 'max:255'],
            'venue_postal_code' => ['nullable', 'string', 'max:255'],
        ], $this->couponDiscountRules($request->input('coupon_discount_type'))), [], [
            'starts_at' => __('messages.start_time'),
            'ticket_price' => __('messages.price'),
            'description' => __('messages.description'),
            'schedule_name' => __('messages.schedule_name'),
            'event_url' => __('messages.event_url'),
            'coupon_code' => __('messages.coupon_code'),
            'category_id' => __('messages.category'),
            'venue_name' => __('messages.venue_name'),
            'venue_address1' => __('messages.street_address'),
            'venue_address2' => __('messages.street_address'),
            'venue_city' => __('messages.city'),
            'venue_state' => __('messages.state_province'),
            'venue_postal_code' => __('messages.postal_code'),
        ]);

        // The top of a price range: a number, beside a price, and not below it.
        ElsewherePrice::validate($request->all());
    }

    private function dropVisibility(Request $request): void
    {
        // Prevent guests from injecting any visibility state. Both callers of this endpoint post
        // JSON, and Request::getInputSource() reads the JSON bag for those - so removing from
        // $request->request alone does nothing to what $request->all() (and therefore
        // $event->fill()) sees. Clear both bags. Unset rather than force false, so the schedule's
        // default_event_visibility still applies.
        foreach (['is_draft', 'is_private', 'is_internal'] as $visibilityKey) {
            $request->json()->remove($visibilityKey);
            $request->request->remove($visibilityKey);
        }
    }

    private function checkRequestFormAnswers(Request $request, Role $role): void
    {
        // Custom fields the schedule opted to ask on its request form. Normalizing before the rules
        // run reconciles the two shapes the request pages send (the AI import page posts a
        // multiselect as one comma-joined string) and clears AI-guessed values that are not on the
        // option list, which would otherwise fail on a field the guest sees as blank.
        $requestCustomFields = $role->isPro() ? (new ScheduleCustomFields($role))->getRequestFormCustomFields() : [];
        $customFieldValues = $requestCustomFields
            // Keep only keys for fields actually on the form, so a crafted post cannot set the rest.
            ? array_intersect_key((array) $request->input('custom_field_values', []), $requestCustomFields)
            : [];
        // Merge [] rather than null: input() returns a present null as-is, not the default.
        $request->merge([
            'custom_field_values' => (new ScheduleCustomFields($role))->normalizeCustomFieldValues($customFieldValues, $requestCustomFields),
        ]);

        if ($requestCustomFields) {
            $request->validate(
                (new ScheduleCustomFields($role))->getEventCustomFieldValidationRules($requestCustomFields),
                [],
                (new ScheduleCustomFields($role))->getEventCustomFieldValidationAttributes($requestCustomFields, forGuest: true)
            );
        }
    }

    /**
     * Single-page submission for curators that require an account: create (or sign in) the
     * submitter, ensure they have a talent schedule, save the event on it, and link it to the
     * curator (pending the curator's approval unless auto-accepted).
     */
    private function guestImportWithAccount(Request $request, Role $role)
    {
        if (is_demo_mode()) {
            return response()->json(['message' => __('messages.not_authorized')], 403);
        }

        // Server backstop for the curator-configured required submission fields (the form
        // enforces these client-side). Runs before account creation so a rejected submission
        // doesn't mint an account. group_id arrives as curator_group_id in the guest flow.
        $requestKeyByField = [
            'short_description' => 'short_description',
            'description' => 'description',
            'ticket_price' => 'ticket_price',
            'coupon_code' => 'coupon_code',
            'registration_url' => 'registration_url',
            'category_id' => 'category_id',
            'group_id' => 'curator_group_id',
        ];
        $rules = [];
        foreach ($role->import_config['required_fields'] ?? [] as $field => $isRequired) {
            // A stale group_id requirement must not brick submissions: the form hides the
            // sub-schedule field (and skips its client-side check) when the curator has no
            // sub-schedules, so don't demand server-side what the guest cannot provide.
            if ($field === 'group_id' && ! $role->groups()->exists()) {
                continue;
            }

            if ($isRequired && isset($requestKeyByField[$field])) {
                $rules[$requestKeyByField[$field]] = ['required'];
            }
        }
        // The structured page cannot be submitted without a date and a start time.
        $rules['starts_at'] = ['required'];

        $request->validate($rules, [], ['starts_at' => __('messages.start_time')]);

        // A required sub-schedule must resolve to a real group for this curator, not merely be
        // present: the rule above is presence-only, and the attach step below silently drops an
        // unresolvable curator_group_id, so a crafted non-empty value would otherwise slip the
        // requirement and file the event uncategorized. Same skip condition as the rule (:2231).
        if (($role->import_config['required_fields']['group_id'] ?? false) && $role->groups()->exists()) {
            $groupId = UrlUtils::decodeId($request->curator_group_id);
            if (! $groupId || ! Group::where('id', $groupId)->where('role_id', $role->id)->exists()) {
                throw ValidationException::withMessages([
                    'curator_group_id' => [__('messages.select_sub_schedule')],
                ]);
            }
        }

        $user = auth()->user();

        if (! $user) {
            // The account step lives in GuestAccountService, which the vendor map's link shares.
            if ($request->input('account_mode') === 'login') {
                $user = app(GuestAccountService::class)->loginWithPassword($request);
            } else {
                $user = app(GuestAccountService::class)->createWithCode($request, $role, 'request');
            }
        }

        $filed = app(SubmitEventRequest::class)->handle($this->eventRequestInput($request, $role, $user));

        if ($filed instanceof SubmitEventRequestRefused) {
            return $filed->code === SubmitEventRequestRefused::SCHEDULE_LIMIT
                ? response()->json(['message' => __('messages.schedule_limit')], 422)
                : response()->json(['message' => __('messages.error_saving_event')], 500);
        }

        [$event, $talent, $isAccepted] = [$filed->event, $filed->talent, $filed->isAccepted];

        session()->forget(['pending_request', 'pending_request_allow_guest', 'pending_request_form']);

        RequestFormFunnel::count('guest_submit_submissions', 'guest_submit_submission', $request);

        return response()->json([
            'success' => true,
            'event' => [
                'status' => $isAccepted ? 'live' : 'pending',
                'event_name' => $event->name,
                'view_url' => $event->getGuestUrl($talent->subdomain),
                'dashboard_url' => app_url(route('role.view_admin', ['subdomain' => $talent->subdomain, 'tab' => 'schedule'], false)),
            ],
            // The submitter's schedules, so "Submit another" can offer the real picker (a
            // login-mode client has no way to know them otherwise).
            'posted_as' => UrlUtils::encodeId($talent->id),
            'talents' => $user->talents()->get()
                ->map(fn ($t) => ['id' => UrlUtils::encodeId($t->id), 'name' => $t->name])
                ->values(),
        ]);
    }

    /**
     * The input SubmitEventRequest files from, built here for both of guestImport()'s paths: the
     * request itself as the event's fields (SaveEvent fills from it), and the page's
     * own values, each only when it was filled, as the code that moved read them.
     */
    private function eventRequestInput(Request $request, Role $role, ?User $submitter): SubmitEventRequestInput
    {
        return new SubmitEventRequestInput(
            role: $role,
            submitter: $submitter,
            eventFields: EventFields::fromRequest($request),
            selectedTalentId: $request->filled('selected_talent_id') ? $request->selected_talent_id : null,
            scheduleName: $request->input('schedule_name'),
            curatorGroupId: $request->filled('curator_group_id') ? $request->curator_group_id : null,
            socialImage: $request->social_image,
        );
    }

    /**
     * Check whether an account already exists for the given email (drives the single-page
     * on-blur register/login switch). Returns whether it exists and whether it is a stub.
     */
    public function checkEmail(Request $request)
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $user = User::where('email', strtolower($request->email))->first();

        return response()->json([
            'exists' => (bool) $user,
            'stub' => $user ? $user->isStub() : false,
        ]);
    }

    public function guestUploadImage(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        // Honeypot. 200 rather than an error status: the caller throws a generic
        // "Request failed" on !response.ok, and only reads data.message on a 200.
        if (HoneypotUtils::isTripped($request)) {
            return response()->json(['success' => false, 'message' => __('messages.invalid_request')]);
        }

        $file = $request->file('image');

        if (! $file) {
            return response()->json(['success' => false, 'error' => 'No file uploaded', 'message' => __('messages.error_uploading_image')], 400);
        }

        if ($refused = WaitingImage::refuses($file)) {
            return response()->json(['success' => false, 'error' => $refused, 'message' => __('messages.image_type_not_supported')], 400);
        }

        $basename = WaitingImage::keep($file);

        return response()->json(['success' => true, 'filename' => $basename]);
    }

    /**
     * Clear the pending_request session and redirect back to the current URL
     */
    public function clearPendingRequest(Request $request)
    {
        // Clear the pending request session
        session()->forget('pending_request');
        session()->forget('pending_request_allow_guest');
        session()->forget('pending_request_form');

        // Get the redirect URL from the form, or fall back to the current URL
        $redirectUrl = $request->input('redirect_url', url()->current());

        // Validate redirect URL to prevent open redirect attacks
        $parsedUrl = parse_url($redirectUrl);
        $appHost = parse_url(config('app.url'), PHP_URL_HOST);

        // Only allow redirects to same host or relative paths
        if (isset($parsedUrl['host']) && $parsedUrl['host'] !== $appHost) {
            // External redirect not allowed - use home page instead
            $redirectUrl = url('/');
        }

        // Block javascript: and data: URLs
        $lowerUrl = strtolower(trim($redirectUrl));
        if (str_starts_with($lowerUrl, 'javascript:') || str_starts_with($lowerUrl, 'data:')) {
            $redirectUrl = url('/');
        }

        return redirect($redirectUrl);
    }
}
