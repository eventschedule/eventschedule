<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Accounts\DismissFollowConsent;
use App\Http\Controllers\Controller;
use App\Http\Sessions\WaitingSocialLink;
use App\Models\User;
use App\Services\Accounts\AccountClaims;
use App\Services\Accounts\SocialLoginUtils;
use App\Services\Admin\AuditService;
use App\Support\LastSignInMethod;
use App\Utils\HoneypotUtils;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorChallengeController extends Controller
{
    /**
     * Show the two-factor challenge form.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $loginId = $request->session()->get('login.id');
        $loginExpires = $request->session()->get('login.expires');

        // Redirect to login if no pending 2FA challenge or if expired
        if (! $loginId || ($loginExpires && now()->timestamp > $loginExpires)) {
            $request->session()->forget(['login.id', 'login.remember', 'login.expires']);

            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    /**
     * Verify the two-factor authentication code.
     */
    public function store(Request $request): RedirectResponse
    {
        // Honeypot. A ValidationException rather than a flash error: x-auth-layout renders
        // only per-field errors, so with('error') would be swallowed by the layout.
        if (HoneypotUtils::isTripped($request)) {
            throw ValidationException::withMessages([
                'code' => __('messages.invalid_request'),
            ]);
        }

        $loginId = $request->session()->get('login.id');
        $loginExpires = $request->session()->get('login.expires');

        if (! $loginId || ($loginExpires && now()->timestamp > $loginExpires)) {
            $request->session()->forget(['login.id', 'login.remember', 'login.expires']);

            return redirect()->route('login');
        }

        // Validate that user still exists
        $user = User::find($loginId);
        if (! $user) {
            $request->session()->forget(['login.id', 'login.remember', 'login.expires']);

            return redirect()->route('login');
        }

        $request->validate([
            'code' => ['nullable', 'string', 'digits:6'],
            'recovery_code' => ['nullable', 'string', 'max:25'],
        ]);

        // Wrong codes are counted against the ACCOUNT. The route's limit is per address, and
        // signing in again renewed the five-minute window, so somebody holding the password could
        // go on guessing the six digits.
        $throttleKey = 'two-factor:'.$user->id;

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors(['code' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)])]);
        }

        // Try TOTP code first
        if ($request->filled('code')) {
            $google2fa = new Google2FA;
            $google2fa->setWindow(1);

            if (! $google2fa->verifyKey($user->two_factor_secret, $request->code)) {
                RateLimiter::hit($throttleKey, 300);

                return back()->withErrors(['code' => __('messages.two_factor_invalid_code')]);
            }
        }
        // Try recovery code
        elseif ($request->filled('recovery_code')) {
            $codes = $user->two_factor_recovery_codes;
            if (! $codes) {
                return back()->withErrors(['recovery_code' => __('messages.two_factor_invalid_recovery_code')]);
            }

            $recoveryCodes = json_decode($codes, true);

            if (! is_array($recoveryCodes)) {
                return back()->withErrors(['recovery_code' => __('messages.two_factor_invalid_recovery_code')]);
            }

            $hashedInput = hash('sha256', $request->recovery_code);
            $index = array_search($hashedInput, $recoveryCodes);

            if ($index === false) {
                RateLimiter::hit($throttleKey, 300);

                return back()->withErrors(['recovery_code' => __('messages.two_factor_invalid_recovery_code')]);
            }

            // Remove used recovery code (one-time use)
            unset($recoveryCodes[$index]);
            $user->two_factor_recovery_codes = json_encode(array_values($recoveryCodes));
            $user->save();
        } else {
            return back()->withErrors(['code' => __('messages.two_factor_code_required')]);
        }

        RateLimiter::clear($throttleKey);

        // Clear 2FA session data
        $remember = $request->session()->get('login.remember', false);
        $request->session()->forget(['login.id', 'login.remember', 'login.expires']);

        // Complete authentication
        Auth::login($user, $remember);

        // Process SMS token if present in session (set by registration redirect)
        $smsToken = $request->session()->pull('sms_token');
        if ($smsToken) {
            $smsPhone = Cache::get('sms_signup_'.$smsToken);
            if ($smsPhone) {
                (new AccountClaims($user))->claimRolesByPhone($smsPhone);
                Cache::forget('sms_signup_'.$smsToken);
            }
        }

        $request->session()->regenerate();

        if ($request->session()->pull('pending_follow_consent_dismissed')) {
            app(DismissFollowConsent::class)->handle($user);
        }

        AuditService::log(AuditService::AUTH_LOGIN, $user->id);

        LastSignInMethod::remember('password');

        // A pending Facebook link survives the 2FA step: session()->regenerate() keeps its data.
        $linked = SocialLoginUtils::linkPending($user, WaitingSocialLink::pull());
        $redirect = redirect()->intended(route('home', absolute: false));

        return $linked ? $redirect->with('message', $linked) : $redirect;
    }
}
