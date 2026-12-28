<?php

namespace App\Actions\Accounts;

use App\Models\User;
use App\Services\Accounts\AccountClaims;
use App\Services\Accounts\FirstAccount;
use App\Services\Accounts\SignupReferral;
use App\Services\Accounts\StubAccountUtils;
use App\Services\Admin\AuditService;
use App\Utils\TimezoneUtils;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * The account a sign-up makes once RegisteredUserController::store() has validated the request
 * (and, on hosted, checked the emailed code): a new account or the waiting one it takes over, with
 * the language, the timezone and what the visit carried (SignupArrival); the referral, consent and
 * the objection to product email, the first admin of a selfhost install, what the address and an
 * SMS token claim, and the sign-in. The validation stays at the door because its rules are built
 * per install, and so does forgetting what the visit carried (SignupVisit::forget()).
 */
final class RegisterUser
{
    /**
     * @throws ValidationException for an address that already has an account, and off hosted for
     *                             one that is waiting for its owner
     */
    public function handle(RegisterUserInput $input): User
    {
        // The hidden sms_token input is a fallback for when the session copy is gone
        $signupIntent = $input->arrival->intent;
        if ($signupIntent === 'organizer' && filled($input->smsToken)) {
            $signupIntent = 'claim';
        }

        $email = strtolower($input->email);
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            $this->refuseUnlessWaiting($existingUser);

            $existingUser->update([
                ...$this->attributes($input),
                // Keep the stub's original acquisition context (team invite,
                // newsletter subscriber) rather than re-labeling it organizer
                'signup_intent' => $existingUser->signup_intent ?? $signupIntent,
                'arrival_intent' => $existingUser->arrival_intent ?? $input->arrival->arrivalIntent,
            ]);
            $user = $existingUser;
        } else {
            // On any non-nexus install (selfhost or a self-hosted SaaS), the first account is the
            // instance admin, so it can reach the admin portal and the self-updater.
            $user = FirstAccount::make(! config('app.is_nexus'), function (bool $first) use ($input, $email, $signupIntent) {
                $user = User::create([
                    ...$this->attributes($input),
                    'email' => $email,
                    'signup_intent' => $signupIntent,
                    'arrival_intent' => $input->arrival->arrivalIntent,
                ]);

                if ($first) {
                    $user->forceFill(['is_admin' => true])->save();
                }

                return $user;
            });
        }

        // Link referral if referral code exists in session
        if (config('app.hosted')) {
            (new SignupReferral($user))->link($input->arrival->referralCode);
        }

        $this->stampAccount($input, $user);

        // The email counterpart of the SMS claim below, and the reason the ClaimRole invitation
        // we already mail has never worked: the sign-up verifies the address inline
        // (stampAccount()), so VerifyEmailController - where this used to live - short-circuits on its own
        // hasVerifiedEmail() guard and never runs. Placed before the SMS branch so a signup that
        // carries both settles the email side first; both are idempotent.
        (new AccountClaims($user))->claimRolesByEmail();
        (new AccountClaims($user))->claimSalesByEmail();

        $this->claimByPhone($input, $user);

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
    private function attributes(RegisterUserInput $input): array
    {
        // Default to English if browser language is not supported
        $languageCode = $input->languageCode;
        if (! $languageCode || ! array_key_exists($languageCode, config('app.supported_languages', ['en' => 'english']))) {
            $languageCode = 'en';
        }

        // Browsers report backward-compat aliases (Chrome: Asia/Calcutta), which the schedule
        // form's `timezone` rule rejected. Store the listed name, and derive the clock format from
        // it too: detect_24_hour_time() reads the prefix, so US/Eastern would read as unknown.
        $timezone = TimezoneUtils::canonicalize(is_string($input->timezone) ? $input->timezone : null) ?? 'America/New_York';

        return [
            'name' => $input->name,
            'password' => Hash::make($input->password),
            'timezone' => $timezone,
            'language_code' => $languageCode,
            'use_24_hour_time' => detect_24_hour_time($timezone, $languageCode),
            ...$input->arrival->attribution(),
            'hero_variant' => $input->arrival->heroVariant,
            ...$input->arrival->pendingSchedule,
        ];
    }

    /**
     * What this sign-up decided about the account: consent, the objection to product email, the first admin,
     * the proved address.
     */
    private function stampAccount(RegisterUserInput $input, User $user): void
    {
        // Record the consent that was just validated. `terms` is only required on hosted - on
        // selfhost the first account is the operator installing their own software - so a null
        // here keeps meaning "not recorded" rather than "declined".
        if (config('app.hosted') && $input->acceptedTerms) {
            $user->terms_accepted_at = now();
        }

        // The sign-up form's "Don't email me news, tips or digests" box: the objection product
        // email needs the chance of at the moment the address is collected. The box is only shown
        // in step one, so the answer normally arrives from sendVerificationCode(), which kept it
        // against the address; the posted field covers a submit with no code request before it.
        $objectedAtStepOne = (bool) Cache::pull('signup_no_product_updates_'.strtolower($input->email));

        if (config('app.hosted') && ($input->noProductUpdates || $objectedAtStepOne)) {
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
        $user->signup_ip = $input->ip;
        $user->save();

        if ($input->arrival->followConsentDismissed) {
            $user->follow_consent_dismissed = true;
            $user->save();
        }
    }

    private function claimByPhone(RegisterUserInput $input, User $user): void
    {
        // Process SMS signup token - auto-verify phone and claim matching roles
        $smsToken = $input->smsToken ?? $input->arrival->smsToken;
        if ($smsToken) {
            $smsPhone = Cache::get('sms_signup_'.$smsToken);
            if ($smsPhone) {
                (new AccountClaims($user))->claimRolesByPhone($smsPhone);
                Cache::forget('sms_signup_'.$smsToken);
            }
        }
    }
}
