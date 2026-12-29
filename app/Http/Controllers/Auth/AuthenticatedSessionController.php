<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Accounts\DismissFollowConsent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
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
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create()
    {
        if (! config('app.hosted') && (selfhost_needs_setup() || ! User::exists())) {
            return redirect()->route('sign_up');
        }

        // Reaching the login page means this is not the register-with-type flow (a validation
        // re-render returns to register, not here), so drop any schedule-type choice left over
        // from an abandoned earlier /register?type= visit. Otherwise a later brand-new Google
        // sign-in would be dropped straight into that stale type's create form. The
        // register->Google path never passes through here, so its choice is preserved. The name
        // typed into a marketing page's claim box goes too, for the same reason: it would
        // otherwise name that later account's first schedule.
        session()->forget(['signup_role_type', 'signup_schedule_name', 'signup_schedule_look', 'signup_schedule_design', 'signup_arrival_intent', 'signup_vendor_map']);

        restore_pending_action();

        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        // Honeypot. A ValidationException rather than a flash error: x-auth-layout renders
        // only per-field errors, so with('error') would be swallowed by the layout.
        if (HoneypotUtils::isTripped($request)) {
            throw ValidationException::withMessages([
                'email' => __('messages.invalid_request'),
            ]);
        }

        $request->authenticate();

        $user = Auth::user();

        // Check if user has 2FA enabled
        if ($user->hasTwoFactorEnabled()) {
            $smsToken = $request->session()->get('sms_token');
            Auth::logout();

            $request->session()->put('login.id', $user->id);
            $request->session()->put('login.remember', $request->boolean('remember'));
            $request->session()->put('login.expires', now()->addMinutes(5)->timestamp);

            if ($smsToken) {
                $request->session()->put('sms_token', $smsToken);
            }

            return redirect()->route('two-factor.challenge');
        }

        AuditService::log(AuditService::AUTH_LOGIN, $user->id);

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

        LastSignInMethod::remember('password');

        // "Continue with Facebook" found this account by email and sent its owner here to prove
        // they hold it; signing in completes the link.
        $linked = SocialLoginUtils::linkPending($user, WaitingSocialLink::pull());
        $redirect = redirect()->intended(route('home', absolute: false));

        return $linked ? $redirect->with('message', $linked) : $redirect;
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        AuditService::log(AuditService::AUTH_LOGOUT, Auth::id());

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
