<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\CaptureUtmParameters;
use App\Models\MarketingDailyStat;
use App\Models\PageView;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\SignupVerificationCode;
use App\Rules\NoFakeEmail;
use App\Rules\NotBlocklisted;
use App\Rules\ValidTurnstile;
use App\Services\AgendaHandoff;
use App\Services\AuditService;
use App\Services\Blocklist;
use App\Services\VendorMaps\VendorMapKinds;
use App\Utils\HeroExperiment;
use App\Utils\HoneypotUtils;
use App\Utils\StubAccountUtils;
use App\Utils\TimezoneUtils;
use App\Utils\TurnstileUtils;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * The database the selfhost setup wizard posts, checked the same way by every step of it.
     */
    private const SETUP_DATABASE_RULES = [
        'database_host' => ['required', 'string', 'max:255'],
        'database_port' => ['required', 'string', 'max:255'],
        'database_name' => ['required', 'string', 'max:255'],
        'database_username' => ['required', 'string', 'max:255'],
        'database_password' => ['required', 'string', 'max:255'],
    ];

    /**
     * How long one setup request keeps starting migrations. Well under the 30 seconds a shared
     * host's FastCGI timeout is often set to, leaving room for one slow migration at the end.
     */
    private const SETUP_MIGRATION_SECONDS = 10;

    /**
     * Display the registration view.
     */
    public function create()
    {
        // Preserve SMS token in session before any redirects so the login flow can use it
        $smsToken = request('sms_token');
        if (is_string($smsToken) && strlen($smsToken) > 0 && strlen($smsToken) <= 60) {
            session(['sms_token' => $smsToken]);
        }

        // Preserve the marketing-page schedule-type choice across validation
        // failures and the Google OAuth round-trip (same mechanism as sms_token)
        $requestedType = request('type');
        if (in_array($requestedType, ['talent', 'venue', 'curator'], true)) {
            session(['signup_role_type' => $requestedType]);
        }

        // "Running a market, fair or expo?" from the marketing site: the kind of vendor map rides
        // through sign-up with the type, so the new venue opens on its vendor map's setup.
        $requestedVendorMap = request('vendor_map');
        if (in_array($requestedVendorMap, VendorMapKinds::KINDS, true)) {
            session(['signup_vendor_map' => $requestedVendorMap]);
        }

        // The name typed into the homepage's "your-name.eventschedule.com" box, kept the same way
        // so RoleController::create() can start the new schedule with it. Only the shape that box
        // produces (resources/js/marketing-home.js initClaim()); anything else is ignored.
        $requestedName = request('schedule');
        if (is_string($requestedName) && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,28}[a-z0-9])?$/', $requestedName)) {
            session(['signup_schedule_name' => $requestedName]);
        }

        // Why they came (users.arrival_intent): the seller pages pass ?intent=, the guest page's
        // "Create your own" card passes ?ref=gp, and the bar on an example schedule's pages
        // ?ref=example. Kept like the type, through Google too.
        $requestedIntent = request('intent');
        if (request('ref') === 'gp') {
            $requestedIntent = 'guest_page';
        } elseif (request('ref') === 'example') {
            $requestedIntent = 'example';
        }
        if (in_array($requestedIntent, User::ARRIVAL_INTENTS, true)) {
            session(['signup_arrival_intent' => $requestedIntent]);
        }

        // An agenda handed over by the agenda maker's "Publish as a live event"
        // (App\Services\AgendaHandoff): its token, kept like the type through Google too, and read
        // when the first schedule is made, which sends it on to the event form.
        if (AgendaHandoff::isToken(request('agenda'))) {
            session([AgendaHandoff::SESSION_KEY => request('agenda')]);
        }

        if (! public_registration_enabled() && config('app.url') && ! config('app.is_testing') && ! selfhost_needs_setup() && User::exists()) {
            return redirect()->route('login');
        }

        restore_pending_action();

        if (request()->has('lang') && is_valid_language_code(request('lang'))) {
            \App::setLocale(request('lang'));
        }

        $smsPhone = null;
        $smsToken = session('sms_token');
        if ($smsToken) {
            $smsPhone = Cache::get('sms_signup_'.$smsToken);
            if ($smsPhone) {
                // Store in session so it survives Google OAuth redirect and validation failures
                session(['sms_token' => $smsToken]);

                // Check if a non-stub user with this phone already exists
                $existingPhoneUser = User::where('phone', $smsPhone)
                    ->where(function ($q) {
                        $q->whereNotNull('password')
                            ->orWhereNotNull('google_id')
                            ->orWhereNotNull('google_oauth_id')
                            ->orWhereNotNull('facebook_id');
                    })->first();

                if ($existingPhoneUser) {
                    return redirect()->route('login')
                        ->with('status', __('messages.account_exists_please_login'));
                }
            } else {
                // Clear stale token from session
                session()->forget('sms_token');
            }
        }

        // Onboarding funnel stage 2 ("viewed sign-up page"). Count each unique visitor once
        // per UTC day, filtering bots the same way as the marketing counter (UA blocklist +
        // suspicious headers) and deduping by IP+UA so cookieless bots cannot recount.
        // Counted on all deployments (the /sign_up page is served on the app subdomain, not
        // the nexus, so this is not gated on is_nexus).
        $ip = \App\Models\PageView::clientIp(request());
        if (! PageView::isBot(request()->userAgent())
            && ! PageView::isSuspiciousRequest(request())
            && PageView::isFirstDailyVisit('signup_view', $ip, request()->userAgent())) {
            MarketingDailyStat::record('signup_views');
        }

        return view('auth.register', [
            'smsPhone' => $smsPhone,
        ]);
    }

    /**
     * Send verification code to email address.
     */
    public function sendVerificationCode(Request $request): JsonResponse
    {
        // Honeypot check
        if (HoneypotUtils::isTripped($request)) {
            return response()->json([
                'success' => false,
                'message' => __('messages.invalid_request'),
            ], 422);
        }

        // Turnstile verification
        if (TurnstileUtils::isEnabled() && ! config('app.is_testing')) {
            if (! TurnstileUtils::verify($request->input('cf-turnstile-response'), $request->ip())) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.turnstile_verification_failed'),
                    'errors' => ['cf-turnstile-response' => [__('messages.turnstile_verification_failed')]],
                ], 422);
            }
        }

        // The operator's list, before a code is mailed to an address it refuses. This method
        // also serves the guest forms' code step, which makes an account too.
        $emailValidationRules = ['required', 'string', 'email', 'max:255', new NotBlocklisted];

        // Add fake email validation for hosted mode
        if (config('app.hosted')) {
            $emailValidationRules[] = new NoFakeEmail;
        }

        $request->validate([
            'email' => $emailValidationRules,
        ]);

        $email = strtolower($request->email);

        // Check if email is already registered (allow stub users through)
        $existingUser = User::where('email', $email)->first();
        if ($existingUser) {
            $isStub = $existingUser->isStub();

            if (! $isStub) {
                // `reason` lets the sign-up page offer "Log in" beside the message, carrying the
                // address, rather than leave a red line with nothing to do next.
                return response()->json([
                    'success' => false,
                    'message' => __('messages.email_already_registered'),
                    'reason' => 'registered',
                ], 422);
            }
        }

        // Rate limiting: max 5 codes per hour per email
        $attemptsKey = 'signup_code_attempts_'.$email;
        $attempts = Cache::get($attemptsKey, 0);

        if ($attempts >= 5) {
            return response()->json([
                'success' => false,
                'message' => __('messages.code_rate_limit'),
            ], 429);
        }

        // Generate 6-digit code
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Store reverse mapping (code -> email) for validation
        // Each code has its own independent 10-minute expiration
        Cache::put('signup_code_email_'.$code, $email, now()->addMinutes(10));

        // Send BEFORE spending an attempt. The counter used to be incremented first, so an SMTP
        // failure charged the visitor one of their five hourly codes for a mail that never left -
        // five outages in an hour and the address is locked out of signing up until it expires.
        // The per-IP route throttle is what bounds a retry loop here, not this counter.
        try {
            // A way back to the code step for whoever reads this mail somewhere else - on their
            // phone, or after the browser discarded the sign-up tab. Sign-up only: the guest-add
            // flow mounts this same method and has no page of ours to return to.
            $continueUrl = request()->routeIs('sign_up.send_code')
                ? route('sign_up', ['email' => base64_encode($email), 'step' => 'code'])
                : null;

            Notification::route('mail', $email)->notifyNow(new SignupVerificationCode($code, $continueUrl));
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => __('messages.error_sending_code'),
            ], 500);
        }

        // Increment attempts counter (expires in 1 hour)
        Cache::put($attemptsKey, $attempts + 1, now()->addHour());

        // The sign-up page asks "Don't email me product news" in step one only, and step two is
        // often a fresh page (a reload, the mail's ?step=code link) whose copy of the box is
        // unticked. So Continue posts the answer here and store() reads it back. Only when the
        // field is present: Resend and the guest-add flow never send it, and must not clear it.
        if ($request->has('no_product_updates')) {
            if ($request->boolean('no_product_updates')) {
                Cache::put('signup_no_product_updates_'.$email, true, now()->addDay());
            } else {
                Cache::forget('signup_no_product_updates_'.$email);
            }
        }

        // A new code starts a new allowance of checks (see checkSignupCode()). Bounded all the
        // same: this method sends at most five codes an hour per address.
        Cache::forget('signup_code_checks_'.$email);

        // Funnel step between "viewed /sign_up" and "verified account". Hosted signup makes
        // people leave the tab for a 6-digit code, and nothing measured how many never came
        // back. Deduped per day the same way signup_views is, so the ratio between them is
        // apples-to-apples rather than inflated by resends.
        //
        // SIGNUP ONLY. This same method is also mounted on event.guest_send_code for the
        // guest-add flow, which is not a signup and never reaches signup_code_verified. Counting
        // it did more than inflate the numerator: isFirstDailyVisit CLAIMS the day's slot for
        // that IP + user agent, so a guest submission suppressed a real signup request from the
        // same browser and the pair read as a conversion loss that never happened.
        if (request()->routeIs('sign_up.send_code')) {
            $ip = \App\Models\PageView::clientIp(request());
            if (! PageView::isBot(request()->userAgent())
                && ! PageView::isSuspiciousRequest(request())
                && PageView::isFirstDailyVisit('signup_code_request', $ip, request()->userAgent())) {
                MarketingDailyStat::record('signup_code_requests');
            }
        }

        // The guest submit page's own code wall, in its own counter and its own daily slot, for
        // the two reasons above: it is not a sign-up, and it must not claim a sign-up's slot.
        // The booking form asks for a code on this route too (for the few who tick "Create an
        // account" there) and says so with `form`: those are not a stage of the submit page's funnel.
        if (request()->routeIs('event.guest_send_code') && request()->input('form') !== 'booking') {
            $ip = \App\Models\PageView::clientIp(request());
            if (! PageView::isBot(request()->userAgent())
                && ! PageView::isSuspiciousRequest(request())
                && PageView::isFirstDailyVisit('guest_submit_code_request', $ip, request()->userAgent())) {
                MarketingDailyStat::record('guest_submit_code_requests');
            }
        }

        // No name here, even for a stub account (a past buyer or subscriber): anyone can ask for a
        // code to any address, so answering with the name told a stranger who that address
        // belongs to. checkSignupCode() returns it once the right code proves the inbox.
        return response()->json([
            'success' => true,
            'message' => __('messages.code_sent'),
        ]);
    }

    /**
     * Check a sign-up code the moment its sixth digit is typed, without using it up.
     *
     * The page used to learn a code was wrong only after the visitor had also typed a name and a
     * password and pressed Create Account. This answers straight away, so the boxes can turn green
     * or red while the code is still what they are looking at. Cache::get, never pull: store()
     * still takes the code, so it is spent only by the real sign-up.
     *
     * Five wrong checks per address and the code is refused until a new one is sent (sending
     * clears the count), on top of the route's per-IP throttle - so this is no easier a way to
     * guess a code than store() already was. Under is_testing it agrees with store(), which skips
     * the check there, so a local install still accepts any six digits.
     */
    public function checkSignupCode(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'verification_code' => ['required', 'string', 'size:6'],
        ]);

        if (config('app.is_testing')) {
            return response()->json(['valid' => true]);
        }

        $email = strtolower($request->email);
        $checksKey = 'signup_code_checks_'.$email;
        $checks = (int) Cache::get($checksKey, 0);

        if ($checks >= 5) {
            return response()->json([
                'valid' => false,
                'expired' => true,
                'message' => __('messages.code_invalid_request_new'),
            ]);
        }

        $codeEmail = Cache::get('signup_code_email_'.$request->verification_code);

        if (! $codeEmail || strtolower($codeEmail) !== $email) {
            // The code's own lifetime: after ten minutes there is nothing left to guess at.
            Cache::put($checksKey, $checks + 1, now()->addMinutes(10));
            $this->recordSignupCodeInvalid();

            return response()->json([
                'valid' => false,
                'message' => __('messages.code_invalid'),
            ]);
        }

        // The inbox is proven, so the name a stub account (a past buyer or subscriber) already
        // holds can be offered back to pre-fill the form.
        $knownName = User::where('email', $email)->value('name');

        return response()->json(array_filter(['valid' => true, 'name' => $knownName ?: null], fn ($value) => $value !== null));
    }

    /**
     * The third side of the code wall: the visitor came back from their inbox and the code was
     * refused. Without it, "never came back" and "came back and got it wrong" were one number
     * (signup_code_requests minus signup_code_verified). Deduped and filtered exactly like the
     * other two, so it reads as people, not attempts - and a visitor who mistypes and then
     * succeeds counts on both sides. Shared by store() and checkSignupCode(), so a refusal counts
     * the same whichever of them saw it first.
     */
    private function recordSignupCodeInvalid(): void
    {
        $ip = \App\Models\PageView::clientIp(request());

        if (! PageView::isBot(request()->userAgent())
            && ! PageView::isSuspiciousRequest(request())
            && PageView::isFirstDailyVisit('signup_code_invalid', $ip, request()->userAgent())) {
            MarketingDailyStat::record('signup_code_invalid');
        }
    }

    /**
     * Run the next slice of a fresh install's migrations, for the setup wizard (issue #133).
     *
     * A fresh install has close to four hundred migrations. Run in the one request that also
     * creates the account, they took 23 seconds on a fast local MySQL and longer on a shared
     * host, where the web server's FastCGI or proxy timeout (often 30 to 60 seconds) cut the
     * request off: a 500 with nothing in the log, because the worker was killed, and no .env,
     * because it is written only after the migrations succeed. PHP's own time limit never
     * fired, since on Linux it counts CPU time and these run on about one second of it.
     *
     * So the wizard calls this until it answers `done`, then posts the form, and each call stops
     * starting migrations once it has spent SETUP_MIGRATION_SECONDS. A call that is cut off
     * anyway loses only the migration it was in, and the next press carries on from there.
     */
    public function migrateForSetup(Request $request): JsonResponse
    {
        if (config('app.hosted') || ! selfhost_needs_setup()) {
            abort(404);
        }

        $request->validate(self::SETUP_DATABASE_RULES);

        // Before any migration runs, as store() checks it, or the wizard would build the whole
        // database and only then say the settings cannot be saved.
        if (! is_writable(base_path('.env'))) {
            return response()->json(['error' => __('messages.env_not_writable')], 422);
        }

        $this->useSetupDatabase($request);

        try {
            $migrator = app('migrator');
            $files = $migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')]));
            $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $pending = array_values(array_diff(array_keys($files), $ran));
            $started = microtime(true);

            while ($pending !== [] && microtime(true) - $started < self::SETUP_MIGRATION_SECONDS) {
                Artisan::call('migrate', [
                    '--force' => true,
                    '--path' => $files[$pending[0]],
                    '--realpath' => true,
                ]);

                array_shift($pending);
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => __('messages.setup_migration_failed')], 422);
        }

        return response()->json([
            'done' => $pending === [],
            'migrated' => count($files) - count($pending),
            'total' => count($files),
        ]);
    }

    /**
     * Point the live MySQL connection at the database the wizard was given.
     *
     * Reconnects only when a setting differs: the wizard's slices and its final submit all post
     * the same values, and the connection already open is the right one.
     */
    private function useSetupDatabase(Request $request): void
    {
        $settings = [
            'host' => $request->database_host,
            'port' => $request->database_port,
            'database' => $request->database_name,
            'username' => $request->database_username,
            'password' => $request->database_password,
        ];

        $changed = false;

        foreach ($settings as $key => $value) {
            if ((string) config("database.connections.mysql.{$key}") !== (string) $value) {
                config(["database.connections.mysql.{$key}" => $value]);
                $changed = true;
            }
        }

        if ($changed) {
            DB::purge('mysql');
        }
    }

    /**
     * Handle an incoming registration request.
     *
     * The hosted form submits with fetch and `Accept: application/json`, so a rejected code comes
     * back as a 422 the page renders in place. A full-page POST used to reload the form, and the
     * browser never repopulates type="password": one mistyped digit cost the visitor their
     * password as well as the code. Every exit therefore answers JSON to a JSON request - the
     * ValidationExceptions do that on their own, the two redirects go through signupRedirect().
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        // Honeypot. A ValidationException rather than a flash error: x-auth-layout renders
        // only per-field errors, so with('error') would be swallowed by the layout.
        if (HoneypotUtils::isTripped($request)) {
            throw ValidationException::withMessages([
                'email' => __('messages.invalid_request'),
            ]);
        }

        if (selfhost_needs_setup()) {
            $request->validate(self::SETUP_DATABASE_RULES);

            $baseUrl = $request->getSchemeAndHttpHost();
            $basePath = $request->getBaseUrl(); // Detects "/public" if present
            $url = rtrim($baseUrl.$basePath, '/');

            $envPath = base_path('.env');

            // Fail fast if we cannot persist configuration, before running migrations.
            if (! is_writable($envPath)) {
                return back()->withErrors(['database_host' => __('messages.env_not_writable')])->withInput();
            }

            // Apply the posted credentials to the live connection and run migrations
            // BEFORE persisting anything. If the database is not usable, nothing is
            // written to .env, so the setup wizard stays reachable on the next request
            // instead of locking the user out with a half-configured install.
            //
            // The wizard has normally run them already, a slice at a time through
            // migrateForSetup(), so this is a no-op then. It stays for a submit that did
            // not go through the wizard's script.
            $this->useSetupDatabase($request);

            try {
                Artisan::call('migrate', ['--force' => true]);
            } catch (\Throwable $e) {
                report($e);

                return back()->withErrors(['database_host' => __('messages.setup_migration_failed')])->withInput();
            }

            // Migrations succeeded: now it is safe to persist the configuration to .env.
            // This preserves the APP_KEY already generated by AppServiceProvider (the
            // per-key preg_replace only touches the listed keys).
            try {
                $envContent = file_get_contents($envPath);

                // Sanitize input values to prevent .env injection
                // addslashes() is insufficient - we must also block newlines and special chars
                $sanitizeEnvValue = function ($value) {
                    // Remove any newlines, carriage returns, and null bytes which could inject new env vars
                    $value = str_replace(["\r", "\n", "\0"], '', $value);
                    // Escape backslashes and double quotes for .env format
                    $value = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

                    return $value;
                };

                $sanitizedHost = $sanitizeEnvValue($request->database_host);
                $sanitizedPort = (int) $request->database_port;
                $sanitizedName = $sanitizeEnvValue($request->database_name);
                $sanitizedUsername = $sanitizeEnvValue($request->database_username);
                $sanitizedPassword = $sanitizeEnvValue($request->database_password);
                $sanitizedUrl = $sanitizeEnvValue($url);

                $envContent = preg_replace_callback('/APP_ENV=.*/', fn () => 'APP_ENV=production', $envContent);
                $envContent = preg_replace_callback('/APP_URL=.*/', fn () => 'APP_URL="'.$sanitizedUrl.'"', $envContent);

                $envContent = preg_replace_callback('/DB_HOST=.*/', fn () => 'DB_HOST="'.$sanitizedHost.'"', $envContent);
                $envContent = preg_replace_callback('/DB_PORT=.*/', fn () => 'DB_PORT='.$sanitizedPort, $envContent);
                $envContent = preg_replace_callback('/DB_DATABASE=.*/', fn () => 'DB_DATABASE="'.$sanitizedName.'"', $envContent);
                $envContent = preg_replace_callback('/DB_USERNAME=.*/', fn () => 'DB_USERNAME="'.$sanitizedUsername.'"', $envContent);
                $envContent = preg_replace_callback('/DB_PASSWORD=.*/', fn () => 'DB_PASSWORD="'.$sanitizedPassword.'"', $envContent);

                if ($request->report_errors) {
                    $envContent = preg_replace_callback('/REPORT_ERRORS=.*/', fn () => 'REPORT_ERRORS=true', $envContent);
                }

                // Write to temporary file first, then move to prevent corruption
                $tempFile = $envPath.'.tmp';
                if (file_put_contents($tempFile, $envContent) === false) {
                    throw new \Exception('Failed to write configuration file');
                }

                if (! rename($tempFile, $envPath)) {
                    // Fall back to direct write if rename fails (e.g. Docker bind mounts)
                    if (file_put_contents($envPath, $envContent) === false) {
                        @unlink($tempFile);
                        throw new \Exception('Failed to update configuration file');
                    }
                    @unlink($tempFile);
                }
            } catch (\Exception $e) {
                return back()->withErrors(['database_host' => __('messages.env_not_writable')])->withInput();
            }

            // Non-critical for first boot: a failed symlink must not block setup.
            // --force avoids the "link already exists" error on retries.
            try {
                Artisan::call('storage:link', ['--force' => true]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (! public_registration_enabled() && ! config('app.is_testing') && User::count() > 0) {
            return $this->signupRedirect($request, route('login'));
        }

        $validationRules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => array_merge(
                ['required', 'string', 'email', 'max:255', new NotBlocklisted],
                config('app.hosted') ? [new NoFakeEmail] : []
            ),
            'password' => ['required', 'string', 'min:8'],
            'language_code' => ['nullable', 'string', 'max:5'],
            'cf-turnstile-response' => [new ValidTurnstile],
            'sms_token' => ['nullable', 'string', 'max:60'],
        ];

        // Accepting the terms and the privacy policy is a legal record, so it is checked here and
        // not only by the checkbox's `required` attribute - that attribute is now armed by the
        // sign-up form's reveal script, which puts consent behind one JavaScript function. Hosted
        // only: on selfhost the first account is the operator installing their own software, and a
        // missing field there is a failed install rather than a missing consent.
        if (config('app.hosted')) {
            $validationRules['terms'] = ['accepted'];
        }

        // Add verification code validation for hosted mode only
        if (config('app.hosted') && ! config('app.is_testing')) {
            $validationRules['verification_code'] = ['required', 'string', 'size:6'];
        }

        // A custom message because there is no resources/lang/*/validation.php in this repo, so the
        // `accepted` rule would otherwise fall back to framework English in all 12 locales.
        $request->validate($validationRules, [
            'terms.accepted' => __('messages.terms_must_be_accepted'),
        ]);

        // Validate verification code for hosted mode only
        if (config('app.hosted') && ! config('app.is_testing')) {
            $email = strtolower($request->email);

            // Atomically get and remove the code to prevent race conditions
            $originalEmail = Cache::pull('signup_code_email_'.$request->verification_code);
            if (! $originalEmail || strtolower($originalEmail) !== $email) {
                // The third side of the code wall - see recordSignupCodeInvalid().
                $this->recordSignupCodeInvalid();

                throw ValidationException::withMessages([
                    'verification_code' => [__('messages.code_invalid')],
                ]);
            }

            // Closes the pair with signup_code_requests, and has to be deduped the SAME way or
            // the two are not a pair. That counter is unique per IP + user agent per day, so
            // counting every success made the ratio a comparison between different denominators:
            // two people behind one NAT on the same browser version contribute one request and
            // two verifications, and the code-wall conversion rate reads over 100%.
            // The bot and suspicious-request filters have to match too, for the same reason:
            // the requests side drops those and this side did not, so anything that got past
            // the wall without a plausible user agent counted here and nowhere else.
            $ip = \App\Models\PageView::clientIp(request());

            if (! PageView::isBot(request()->userAgent())
                && ! PageView::isSuspiciousRequest(request())
                && PageView::isFirstDailyVisit('signup_code_verified', $ip, request()->userAgent())) {
                MarketingDailyStat::record('signup_code_verified');
            }
        }

        // Default to English if browser language is not supported
        $languageCode = $request->language_code;
        if (! $languageCode || ! array_key_exists($languageCode, config('app.supported_languages', ['en' => 'english']))) {
            $languageCode = 'en';
        }

        $utmParams = session('utm_params', []);

        // Fall back to cookie if session has no UTM data
        if (empty($utmParams) && $request->cookie('utm_params')) {
            $utmParams = json_decode($request->cookie('utm_params'), true) ?? [];
        }

        // Last fallback: the browser-written es_attribution cookie. Marketing HTML is served
        // from the CDN for anonymous visitors, so on that path there is no server session and
        // no consented cookie to read - see CaptureUtmParameters::CLIENT_COOKIE.
        $clientAttribution = CaptureUtmParameters::clientAttribution($request);

        if (empty($utmParams)) {
            $utmParams = $clientAttribution['utm_params'];
        }

        $referrerUrl = session('utm_referrer_url')
            ?? $request->cookie('utm_referrer_url')
            ?? $clientAttribution['utm_referrer_url'];

        $landingPage = session('utm_landing_page')
            ?? $request->cookie('utm_landing_page')
            ?? $clientAttribution['utm_landing_page'];

        // Classify the signup before any session keys are consumed below; the
        // hidden sms_token input is a fallback for when the session copy is gone
        $signupIntent = signup_intent_from_session();
        if ($signupIntent === 'organizer' && $request->filled('sms_token')) {
            $signupIntent = 'claim';
        }

        // Browsers report backward-compat aliases (Chrome: Asia/Calcutta), which the schedule
        // form's `timezone` rule rejected. Store the listed name, and derive the clock format from
        // it too: detect_24_hour_time() reads the prefix, so US/Eastern would read as unknown.
        $timezone = TimezoneUtils::canonicalize(is_string($request->timezone) ? $request->timezone : null) ?? 'America/New_York';

        $email = strtolower($request->email);
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            $isStub = $existingUser->isStub();

            if (! $isStub) {
                throw ValidationException::withMessages([
                    'email' => [__('messages.email_already_registered')],
                ]);
            }

            // Off hosted there is no code step, so nothing here has shown that this person reads
            // the address. An account that is waiting for its owner (an invited team member,
            // somebody who bought a ticket) is not handed to whoever types its address: the
            // address is mailed its set-password link, as the login page does for it.
            if (! config('app.hosted')) {
                throw ValidationException::withMessages([
                    'email' => [match (StubAccountUtils::send($existingUser)) {
                        StubAccountUtils::THROTTLED => __('messages.login_password_link_already_sent'),
                        default => __('messages.login_no_password_yet'),
                    }],
                ]);
            }

            $existingUser->update([
                'name' => $request->name,
                'password' => Hash::make($request->password),
                'timezone' => $timezone,
                'language_code' => $languageCode,
                'use_24_hour_time' => detect_24_hour_time($timezone, $languageCode),
                'utm_source' => $utmParams['utm_source'] ?? null,
                'utm_medium' => $utmParams['utm_medium'] ?? null,
                'utm_campaign' => $utmParams['utm_campaign'] ?? null,
                'utm_content' => $utmParams['utm_content'] ?? null,
                'utm_term' => $utmParams['utm_term'] ?? null,
                'referrer_url' => $referrerUrl,
                'landing_page' => $landingPage,
                'hero_variant' => CaptureUtmParameters::heroVariant($request),
                // Keep the stub's original acquisition context (team invite,
                // newsletter subscriber) rather than re-labeling it organizer
                'signup_intent' => $existingUser->signup_intent ?? $signupIntent,
                'arrival_intent' => $existingUser->arrival_intent ?? arrival_intent_from_session(),
                ...pending_schedule_from_session(),
            ]);
            $user = $existingUser;
        } else {
            $user = User::create([
                'name' => $request->name,
                'email' => $email,
                'password' => Hash::make($request->password),
                'timezone' => $timezone,
                'language_code' => $languageCode,
                'use_24_hour_time' => detect_24_hour_time($timezone, $languageCode),
                'utm_source' => $utmParams['utm_source'] ?? null,
                'utm_medium' => $utmParams['utm_medium'] ?? null,
                'utm_campaign' => $utmParams['utm_campaign'] ?? null,
                'utm_content' => $utmParams['utm_content'] ?? null,
                'utm_term' => $utmParams['utm_term'] ?? null,
                'referrer_url' => $referrerUrl,
                'landing_page' => $landingPage,
                'hero_variant' => CaptureUtmParameters::heroVariant($request),
                'signup_intent' => $signupIntent,
                'arrival_intent' => arrival_intent_from_session(),
                ...pending_schedule_from_session(),
            ]);
        }

        // Link referral if referral code exists in session
        if (config('app.hosted')) {
            $referralCode = session('referral_code') ?? $clientAttribution['referral_code'];
            if ($referralCode) {
                $referrer = User::where('referral_code', $referralCode)->first();
                if ($referrer && $referrer->id !== $user->id) {
                    $user->referred_by_user_id = $referrer->id;
                    $user->save();

                    Referral::create([
                        'referrer_user_id' => $referrer->id,
                        'referred_user_id' => $user->id,
                        'status' => 'pending',
                    ]);
                }
            }
        }

        session()->forget(['utm_params', 'utm_referrer_url', 'utm_landing_page', 'guest_language', 'referral_code', 'signup_arrival_intent', HeroExperiment::SESSION_KEY]);

        // Record the consent that was just validated. `terms` is only required on hosted - on
        // selfhost the first account is the operator installing their own software - so a null
        // here keeps meaning "not recorded" rather than "declined".
        if (config('app.hosted') && $request->boolean('terms')) {
            $user->terms_accepted_at = now();
        }

        // The sign-up form's "Don't email me news, tips or digests" box: the objection product
        // email needs the chance of at the moment the address is collected. The box is only shown
        // in step one, so the answer normally arrives from sendVerificationCode(), which kept it
        // against the address; the posted field covers a submit with no code request before it.
        $objectedAtStepOne = (bool) Cache::pull('signup_no_product_updates_'.strtolower((string) $request->email));

        if (config('app.hosted') && ($request->boolean('no_product_updates') || $objectedAtStepOne)) {
            $user->is_subscribed = false;
        }

        // On any non-nexus install (selfhost or a self-hosted SaaS), make the first user the
        // instance admin so they can reach the admin portal and self-updater.
        if (! config('app.is_nexus') && User::count() === 1) {
            $user->is_admin = true;
        }

        // Every path that reaches here has proved the address: hosted verified the emailed code a
        // few lines up, and selfhost has no code step to fail. The condition this replaces read
        // `(hosted && !testing) || !hosted || testing`, which is true for all four combinations -
        // so it never guarded anything, while looking like it did. Written out because the save
        // below now also persists terms_accepted_at, and consent must not depend on a tautology
        // surviving the next person who reads it.
        $user->email_verified_at = now();
        // Where the account was made from, for /admin/blocked. A stub that becomes an account
        // here is made here too.
        $user->signup_ip = Blocklist::address($request);
        $user->save();

        if (session()->pull('pending_follow_consent_dismissed')) {
            $user->follow_consent_dismissed = true;
            $user->save();
        }

        // The email counterpart of the SMS claim below, and the reason the ClaimRole invitation
        // we already mail has never worked: this controller verifies the address inline a few
        // lines up, so VerifyEmailController - where this used to live - short-circuits on its own
        // hasVerifiedEmail() guard and never runs. Placed before the SMS branch so a signup that
        // carries both settles the email side first; both are idempotent.
        $user->claimRolesByEmail();
        $user->claimSalesByEmail();

        // Process SMS signup token - auto-verify phone and claim matching roles
        $smsToken = $request->sms_token ?? session('sms_token');
        if ($smsToken) {
            $smsPhone = Cache::get('sms_signup_'.$smsToken);
            if ($smsPhone) {
                $user->claimRolesByPhone($smsPhone);
                Cache::forget('sms_signup_'.$smsToken);
            }
            // Clean up session token (stored in create() for Google OAuth flow)
            $request->session()->forget('sms_token');
        }

        event(new Registered($user));

        Auth::login($user, true);

        AuditService::log(AuditService::AUTH_REGISTER, $user->id, 'User', $user->id);

        return $this->signupRedirect($request, post_signup_redirect_url($user));
    }

    /**
     * A redirect, or its URL as JSON for the fetch-driven hosted form.
     *
     * fetch() follows a 302 on its own and hands the script the HTML of wherever it landed, which
     * it cannot tell apart from a failure. Answering JSON leaves the navigation to the page.
     */
    private function signupRedirect(Request $request, string $url): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['redirect' => $url]);
        }

        return redirect($url);
    }
}
