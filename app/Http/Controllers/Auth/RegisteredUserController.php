<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Accounts\RegisterUser;
use App\Actions\Accounts\RegisterUserInput;
use App\Http\Controllers\Controller;
use App\Http\Sessions\SignupVisit;
use App\Http\Sessions\WaitingHandoff;
use App\Models\MarketingDailyStat;
use App\Models\PageView;
use App\Models\User;
use App\Notifications\SignupVerificationCode;
use App\Rules\NoFakeEmail;
use App\Rules\NotBlocklisted;
use App\Rules\ValidTurnstile;
use App\Services\Accounts\Blocklist;
use App\Services\Accounts\SignupCodes;
use App\Services\ErrorReporting\ErrorReportConsent;
use App\Services\Events\FlyerPage;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\PageDesign;
use App\Services\Install\ReadySchema;
use App\Services\VendorMaps\VendorMapKinds;
use App\Utils\HoneypotUtils;
use App\Utils\TurnstileUtils;
use App\View\Accounts\KeptPage;
use App\View\Accounts\SelfhostSignup;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

        $this->keepWhatTheyChose();
        $this->keepWhyTheyCame();

        if (! public_registration_enabled() && config('app.url') && ! config('app.is_testing') && ! selfhost_needs_setup() && User::exists()) {
            return redirect()->route('login');
        }

        restore_pending_action();

        $this->speakThePagesLanguage();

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
        $ip = PageView::clientIp(request());
        if (! PageView::isBot(request()->userAgent())
            && ! PageView::isSuspiciousRequest(request())
            && PageView::isFirstDailyVisit('signup_view', $ip, request()->userAgent())) {
            MarketingDailyStat::record('signup_views');
        }

        return $this->signupPage($smsPhone);
    }

    /** Hosted signs up in two steps with a code; a selfhost install sets itself up, or adds an account. */
    private function signupPage(?string $smsPhone): View
    {
        return config('app.hosted')
            ? view('auth.register', ['smsPhone' => $smsPhone, 'keptPage' => $this->keptPage()])
            : view('auth.register-selfhost', ['smsPhone' => $smsPhone, 'page' => new SelfhostSignup]);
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

        $code = app(SignupCodes::class)->make($email);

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

        app(SignupCodes::class)->sent($email);

        $this->countCodeRequest();

        // No name here, even for a stub account (a past buyer or subscriber): anyone can ask for a
        // code to any address, so answering with the name told a stranger who that address
        // belongs to. checkSignupCode() returns it once the right code proves the inbox.
        return response()->json([
            'success' => true,
            'message' => __('messages.code_sent'),
        ]);
    }

    /**
     * The funnel's count of a code asked for, by the door it was asked through (sendVerificationCode()).
     */
    private function countCodeRequest(): void
    {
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
            $ip = PageView::clientIp(request());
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
            $ip = PageView::clientIp(request());
            if (! PageView::isBot(request()->userAgent())
                && ! PageView::isSuspiciousRequest(request())
                && PageView::isFirstDailyVisit('guest_submit_code_request', $ip, request()->userAgent())) {
                MarketingDailyStat::record('guest_submit_code_requests');
            }
        }
    }

    /**
     * Check a sign-up code the moment its sixth digit is typed, without using it up.
     *
     * The page used to learn a code was wrong only after the visitor had also typed a name and a
     * password and pressed Create Account. This answers straight away, so the boxes can turn green
     * or red while the code is still what they are looking at. store() still takes the code, so it
     * is spent only by the real sign-up, and the five wrong tries are one count over every door
     * (SignupCodes). Under is_testing it agrees with store(), which skips the check there, so a
     * local install still accepts any six digits.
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
        $refusal = app(SignupCodes::class)->refusal($email, $request->verification_code);

        if ($refusal !== null) {
            $tooMany = $refusal === SignupCodes::TOO_MANY;
            if (! $tooMany) {
                $this->recordSignupCodeInvalid();
            }

            return response()->json(['valid' => false] + ($tooMany ? ['expired' => true] : []) + ['message' => SignupCodes::says($refusal)]);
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
        $ip = PageView::clientIp(request());

        if (! PageView::isBot(request()->userAgent())
            && ! PageView::isSuspiciousRequest(request())
            && PageView::isFirstDailyVisit('signup_code_invalid', $ip, request()->userAgent())) {
            MarketingDailyStat::record('signup_code_invalid');
        }
    }

    /**
     * Run the next slice of a fresh install's migrations, for the setup wizard (issue #133).
     *
     * A fresh install has some four hundred migrations, or, on an empty database, the hundred and
     * forty tables they make (ReadySchema). Run in the one request that also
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
            $started = microtime(true);

            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }

            // Every table in one go, on a database that has none; the loop below runs what is newer.
            $tables = new ReadySchema(DB::connection());

            if ($tables->load(self::SETUP_MIGRATION_SECONDS, wait: 5) === false) {
                return response()->json(['done' => false, 'migrated' => $tables->progress()[0], 'total' => count($files)]);
            }

            $pending = array_values(array_diff(array_keys($files), $migrator->getRepository()->getRan()));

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
    public function store(Request $request, RegisterUser $registerUser): RedirectResponse|JsonResponse
    {
        // Honeypot. A ValidationException rather than a flash error: x-auth-layout renders
        // only per-field errors, so with('error') would be swallowed by the layout.
        if (HoneypotUtils::isTripped($request)) {
            throw ValidationException::withMessages([
                'email' => __('messages.invalid_request'),
            ]);
        }

        $this->speakThePagesLanguage();

        if (selfhost_needs_setup()) {
            $this->setUpInstall($request);
        }

        if (! public_registration_enabled() && ! config('app.is_testing') && User::count() > 0) {
            return $this->signupRedirect($request, route('login'));
        }

        // A custom message because there is no resources/lang/*/validation.php in this repo, so the
        // `accepted` rule would otherwise fall back to framework English in all 12 locales.
        $request->validate($this->signupRules(), [
            'terms.accepted' => __('messages.terms_must_be_accepted'),
        ]);

        // Validate verification code for hosted mode only
        if (config('app.hosted') && ! config('app.is_testing')) {
            $this->checkEmailedCode($request);
        }

        $reportsErrors = $request->boolean('report_errors') && ErrorReportConsent::isAsked();

        $user = $registerUser->handle(new RegisterUserInput(
            name: $request->input('name'),
            email: $request->input('email'),
            password: $request->input('password'),
            languageCode: $request->input('language_code'),
            timezone: $request->input('timezone'),
            acceptedTerms: $request->boolean('terms'),
            noProductUpdates: $request->boolean('no_product_updates'),
            smsToken: $request->input('sms_token'),
            ip: Blocklist::address($request),
            arrival: SignupVisit::read($request),
        ));
        // Only now: a sign-up that was refused is tried again with it.
        SignupVisit::forget();
        if ($reportsErrors) {
            ErrorReportConsent::give();
        }

        return $this->signupRedirect($request, post_signup_redirect_url($user));
    }

    /**
     * The setup wizard's half of a fresh install's first sign-up: the database, then the .env that names it.
     *
     * @throws ValidationException back to the form, saying why
     */
    private function setUpInstall(Request $request): void
    {
        $request->validate(self::SETUP_DATABASE_RULES);

        $baseUrl = $request->getSchemeAndHttpHost();
        $basePath = $request->getBaseUrl(); // Detects "/public" if present
        $url = rtrim($baseUrl.$basePath, '/');

        $envPath = base_path('.env');

        // Fail fast if we cannot persist configuration, before running migrations.
        if (! is_writable($envPath)) {
            throw ValidationException::withMessages(['database_host' => __('messages.env_not_writable')]);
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

            throw ValidationException::withMessages(['database_host' => __('messages.setup_migration_failed')]);
        }

        // Migrations succeeded: now it is safe to persist the configuration to .env.
        // This preserves the APP_KEY already generated by AppServiceProvider (the
        // per-key preg_replace only touches the listed keys).
        try {
            $this->writeSetupEnv($request, $envPath, $url);
        } catch (\Exception $e) {
            throw ValidationException::withMessages(['database_host' => __('messages.env_not_writable')]);
        }

        // Non-critical for first boot: a failed symlink must not block setup.
        // --force avoids the "link already exists" error on retries.
        try {
            Artisan::call('storage:link', ['--force' => true]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @throws \Exception when it cannot be written */
    private function writeSetupEnv(Request $request, string $envPath, string $url): void
    {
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

        if (! @rename($tempFile, $envPath)) {
            // Fall back to direct write if rename fails (e.g. Docker bind mounts). @: its warning would throw.
            if (file_put_contents($envPath, $envContent) === false) {
                @unlink($tempFile);
                throw new \Exception('Failed to update configuration file');
            }
            @unlink($tempFile);
        }
    }

    /** What the sign-up form is held to on this install. */
    private function signupRules(): array
    {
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

        // Accepting the terms and the privacy policy is a legal record, so it is checked here. The
        // form carries it as a hidden field: the line under its button (partials/auth-terms-line)
        // says that pressing on accepts both, for the email path as for Google. Hosted only: on
        // selfhost the first account is the operator installing their own software, and a
        // missing field there is a failed install rather than a missing consent.
        if (config('app.hosted')) {
            $validationRules['terms'] = ['accepted'];
        }

        // Add verification code validation for hosted mode only
        if (config('app.hosted') && ! config('app.is_testing')) {
            $validationRules['verification_code'] = ['required', 'string', 'size:6'];
        }

        return $validationRules;
    }

    /**
     * The code hosted mailed to the address that is signing up.
     *
     * @throws ValidationException
     */
    private function checkEmailedCode(Request $request): void
    {
        $email = strtolower($request->email);

        $refusal = app(SignupCodes::class)->use($email, $request->verification_code);
        if ($refusal !== null) {
            // The third side of the code wall - see recordSignupCodeInvalid().
            if ($refusal === SignupCodes::WRONG) {
                $this->recordSignupCodeInvalid();
            }

            throw ValidationException::withMessages(['verification_code' => [SignupCodes::says($refusal)]]);
        }

        // Closes the pair with signup_code_requests, and has to be deduped the SAME way or
        // the two are not a pair. That counter is unique per IP + user agent per day, so
        // counting every success made the ratio a comparison between different denominators:
        // two people behind one NAT on the same browser version contribute one request and
        // two verifications, and the code-wall conversion rate reads over 100%.
        // The bot and suspicious-request filters have to match too, for the same reason:
        // the requests side drops those and this side did not, so anything that got past
        // the wall without a plausible user agent counted here and nowhere else.
        $ip = PageView::clientIp(request());

        if (! PageView::isBot(request()->userAgent())
            && ! PageView::isSuspiciousRequest(request())
            && PageView::isFirstDailyVisit('signup_code_verified', $ip, request()->userAgent())) {
            MarketingDailyStat::record('signup_code_verified');
        }
    }

    /** The page they made on the homepage, to show above the form. Every link from there names a design. */
    private function keptPage(): ?array
    {
        return session('signup_schedule_design')
            ? KeptPage::of(session('signup_schedule_name'), session('signup_schedule_look'), FlyerPage::find(session(WaitingHandoff::KEY)))
            : null;
    }

    /**
     * What a sign-up link says about the schedule they mean to make: its type, its vendor map, and
     * the name and look given on the homepage. Kept in the session, so it survives a refused form
     * and the trip to Google.
     */
    private function keepWhatTheyChose(): void
    {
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
        // produces (resources/js/pages/homepage.js slugOf()); anything else is ignored.
        $requestedName = request('schedule');
        if (is_string($requestedName) && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,28}[a-z0-9])?$/', $requestedName)) {
            session(['signup_schedule_name' => $requestedName]);
        }

        // The look picked beside that box, for the same reason: the page they were shown is the page
        // their first schedule starts as.
        if (Aurora::isLook(request('look'))) {
            session(['signup_schedule_look' => request('look')]);
        }

        // And the design that page was drawn in, which every link of the homepage names.
        if (PageDesign::exists(request('design'))) {
            session(['signup_schedule_design' => request('design')]);
        }
    }

    /**
     * A redirect, or its URL as JSON for the fetch-driven hosted form.
     *
     * fetch() follows a 302 on its own and hands the script the HTML of wherever it landed, which
     * it cannot tell apart from a failure. Answering JSON leaves the navigation to the page.
     */
    /**
     * What the sign-up page was opened to do, kept in the session like the type, through Google too.
     */
    private function keepWhyTheyCame(): void
    {
        // Why they came (users.arrival_intent): the seller pages pass ?intent=, the guest page's
        // "Create your own" card passes ?ref=gp, and the bar on an example schedule's pages
        // ?ref=example.
        $requestedIntent = request('intent');
        if (request('ref') === 'gp') {
            $requestedIntent = 'guest_page';
        } elseif (request('ref') === 'example') {
            $requestedIntent = 'example';
        }
        if (in_array($requestedIntent, User::ARRIVAL_INTENTS, true)) {
            session(['signup_arrival_intent' => $requestedIntent]);
        }

        // An agenda or a flyer handed over by a free tool's "Publish as a live event"
        // (App\Services\Events\ToolHandoff): its token, read when the first schedule is made,
        // which sends it on to the event form.
        WaitingHandoff::keepFromSignUp(request()->query());
    }

    private function signupRedirect(Request $request, string $url): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['redirect' => $url]);
        }

        return redirect($url);
    }

    /** The language of the sign-up page's address, which its answers are read in too. */
    private function speakThePagesLanguage(): void
    {
        if (is_valid_language_code(request()->query('lang'))) {
            app()->setLocale(request()->query('lang'));
        }
    }
}
