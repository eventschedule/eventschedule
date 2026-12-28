<?php

namespace App\Actions\Accounts;

use App\Http\Middleware\CaptureUtmParameters;
use App\Models\User;
use App\Services\Accounts\AccountClaims;
use App\Services\Accounts\Blocklist;
use App\Services\Accounts\FirstAccount;
use App\Services\Accounts\SignupReferral;
use App\Services\Accounts\StubAccountUtils;
use App\Services\Admin\AuditService;
use App\Services\Marketing\HeroExperiment;
use App\Utils\TimezoneUtils;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * The account a sign-up makes once RegisteredUserController::store() has validated the request
 * (and, on hosted, checked the emailed code): the language, the UTM chain down to the
 * browser-written es_attribution cookie, the timezone, a new account or the waiting one it
 * takes over, the referral, consent and the objection to product email, the first admin of a
 * selfhost install, what the address and an SMS token claim, and the sign-in. Moved verbatim
 * out of store() (docs/REFACTOR_PLAN.md, S1.5); the validation stays there because its rules
 * are built per install. It reads session() as it did there.
 */
final class RegisterUser
{
    /**
     * @throws ValidationException for an address that already has an account, and off hosted for
     *                             one that is waiting for its owner
     */
    public function handle(Request $request): User
    {
        // Classify the signup before any session keys are consumed below; the
        // hidden sms_token input is a fallback for when the session copy is gone
        $signupIntent = signup_intent_from_session();
        if ($signupIntent === 'organizer' && $request->filled('sms_token')) {
            $signupIntent = 'claim';
        }

        $email = strtolower($request->email);
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            $this->refuseUnlessWaiting($existingUser);

            $existingUser->update([
                ...$this->attributes($request),
                // Keep the stub's original acquisition context (team invite,
                // newsletter subscriber) rather than re-labeling it organizer
                'signup_intent' => $existingUser->signup_intent ?? $signupIntent,
                'arrival_intent' => $existingUser->arrival_intent ?? arrival_intent_from_session(),
            ]);
            $user = $existingUser;
        } else {
            // On any non-nexus install (selfhost or a self-hosted SaaS), the first account is the
            // instance admin, so it can reach the admin portal and the self-updater.
            $user = FirstAccount::make(! config('app.is_nexus'), function (bool $first) use ($request, $email, $signupIntent) {
                $user = User::create([
                    ...$this->attributes($request),
                    'email' => $email,
                    'signup_intent' => $signupIntent,
                    'arrival_intent' => arrival_intent_from_session(),
                ]);

                if ($first) {
                    $user->forceFill(['is_admin' => true])->save();
                }

                return $user;
            });
        }

        // Link referral if referral code exists in session
        if (config('app.hosted')) {
            (new SignupReferral($user))->link(session('referral_code') ?? CaptureUtmParameters::clientAttribution($request)['referral_code']);
        }

        session()->forget(['utm_params', 'utm_referrer_url', 'utm_landing_page', 'guest_language', 'referral_code', 'signup_arrival_intent', HeroExperiment::SESSION_KEY]);

        $this->stampAccount($request, $user);

        // The email counterpart of the SMS claim below, and the reason the ClaimRole invitation
        // we already mail has never worked: the sign-up verifies the address inline
        // (stampAccount()), so VerifyEmailController - where this used to live - short-circuits on its own
        // hasVerifiedEmail() guard and never runs. Placed before the SMS branch so a signup that
        // carries both settles the email side first; both are idempotent.
        (new AccountClaims($user))->claimRolesByEmail();
        (new AccountClaims($user))->claimSalesByEmail();

        $this->claimByPhone($request, $user);

        event(new Registered($user));

        Auth::login($user, true);

        AuditService::log(AuditService::AUTH_REGISTER, $user->id, 'User', $user->id);

        return $user;
    }

    /**
     * An address that has an account is taken over only while that account waits for its owner, and only
     * where the sign-up has proved who reads the address.
     *
     * @throws ValidationException
     */
    private function refuseUnlessWaiting(User $existingUser): void
    {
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

        // Shut out by an operator before it ever had a password: it is given none here, nor what
        // waits for its address. The emailed code was right, so only its owner is told.
        if ($existingUser->isBlocked()) {
            throw ValidationException::withMessages(['email' => [__('messages.account_blocked')]]);
        }
    }

    /** What the form and the visit say about an account, new or taken over. */
    private function attributes(Request $request): array
    {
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

        // Browsers report backward-compat aliases (Chrome: Asia/Calcutta), which the schedule
        // form's `timezone` rule rejected. Store the listed name, and derive the clock format from
        // it too: detect_24_hour_time() reads the prefix, so US/Eastern would read as unknown.
        $timezone = TimezoneUtils::canonicalize(is_string($request->timezone) ? $request->timezone : null) ?? 'America/New_York';

        return [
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
            ...pending_schedule_from_session(),
        ];
    }

    /**
     * What this sign-up decided about the account: consent, the objection to product email, the first admin,
     * the proved address.
     */
    private function stampAccount(Request $request, User $user): void
    {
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

        // A waiting account taken over (hosted only: off hosted that is refused above) is the
        // admin when it is the only account. A new one was decided as it was made (FirstAccount).
        if (! config('app.is_nexus') && ! $user->wasRecentlyCreated && User::count() === 1) {
            $user->is_admin = true;
        }

        // Every path that reaches here has proved the address: hosted verified the emailed code in
        // RegisteredUserController::store(), and selfhost has no code step. The condition this replaces read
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
    }

    private function claimByPhone(Request $request, User $user): void
    {
        // Process SMS signup token - auto-verify phone and claim matching roles
        $smsToken = $request->sms_token ?? session('sms_token');
        if ($smsToken) {
            $smsPhone = Cache::get('sms_signup_'.$smsToken);
            if ($smsPhone) {
                (new AccountClaims($user))->claimRolesByPhone($smsPhone);
                Cache::forget('sms_signup_'.$smsToken);
            }
            // Clean up session token (stored in create() for Google OAuth flow)
            $request->session()->forget('sms_token');
        }
    }
}
