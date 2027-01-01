<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\ValidTurnstile;
use App\Services\Mail\InstallMail;
use App\Utils\HoneypotUtils;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Honeypot. A ValidationException rather than a flash error: x-auth-layout renders
        // only per-field errors, so with('error') would be swallowed by the layout.
        if (HoneypotUtils::isTripped($request)) {
            throw ValidationException::withMessages([
                'email' => __('messages.invalid_request'),
            ]);
        }

        $request->validate([
            'email' => ['required', 'email'],
            'cf-turnstile-response' => [new ValidTurnstile],
        ]);

        // Nothing is mailed from here, so nothing may say it was. The answer is the same for every
        // address; where mail is written to the log, the link of an account is written there.
        $sent = InstallMail::sends() ? __('passwords.sent') : __('messages.no_mail_reset_logged');

        if (! InstallMail::sends() && ! InstallMail::keepsALog()) {
            return back();
        }

        // Per-email rate limit: at most 3 reset emails per 10 minutes for a
        // given address. Complements the existing per-IP throttle and blunts
        // targeted flooding of a single victim's inbox. Silently swallow the
        // attempt when hit so we don't leak which addresses are targeted.
        $emailKey = 'password-reset-email:'.strtolower((string) $request->email);
        if (RateLimiter::tooManyAttempts($emailKey, 3)) {
            return back()->with('status', $sent);
        }
        RateLimiter::hit($emailKey, 600);

        // Send reset link - silently handles non-existent or unverified emails.
        // Password::sendResetLink() already upserts the token row, so there is
        // no need to delete the existing row first (and doing so would widen an
        // enumeration timing window).
        Password::sendResetLink(
            $request->only('email')
        );

        // Always return the same generic message to prevent email enumeration
        return back()->with('status', $sent);
    }
}
