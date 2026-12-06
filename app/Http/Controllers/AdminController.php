<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Admin\AdminReauthUtils;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminController extends Controller
{
    /**
     * Show the admin password confirmation form.
     */
    public function showConfirmPassword(Request $request): View|RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            return redirect()->route('home');
        }

        // Arriving from the invitation to join the network: say why a password is asked for.
        $intended = (string) session('url.intended', '');
        $fromInvite = str_contains($intended, 'card=federation') && str_contains($intended, 'from=invite');

        return view('admin.confirm-password', ['fromFederationInvite' => $fromInvite]);
    }

    /**
     * Confirm the admin's password and bind session to User Agent.
     */
    public function confirmPassword(Request $request): RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            return redirect()->route('home');
        }

        $request->validate([
            'password' => 'required|string',
        ]);

        if (! Auth::guard('web')->validate([
            'email' => $request->user()->email,
            'password' => $request->password,
        ])) {
            AuditService::log(
                AuditService::ADMIN_PASSWORD_FAILED,
                $request->user()->id,
            );

            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        // Regenerate on the privilege step: this request raises a plain session to an admin one.
        // regenerate() migrates the session data, so url.intended - written by the
        // redirect()->guest() that sent the user here - survives for the intended() below.
        $request->session()->regenerate();

        // Resets BOTH clocks: entering the password is the one thing that moves the ceiling.
        AdminReauthUtils::markConfirmed($request->session());

        AuditService::log(
            AuditService::ADMIN_PASSWORD_CONFIRMED,
            $request->user()->id,
        );

        return redirect()->intended(route('admin.dashboard', absolute: false));
    }
}
