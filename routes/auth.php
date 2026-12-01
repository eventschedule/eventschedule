<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\PhoneVerificationController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

// Every throttle in this group is NAMED, and that is load-bearing rather than tidy.
//
// App\Http\Middleware\ThrottleRequests only scopes by route for an AUTHENTICATED request; a guest
// falls through to the framework's resolveRequestSignature(), which keys on
// `$route->getDomain().'|'.$request->ip()` - no route name and no URI. Nothing in this file
// declares a domain, so without a prefix every POST below shared ONE bucket per IP, governed by
// whichever limit was strictest. Sending a sign-up code, resending it and mistyping it twice then
// spent the login allowance too, and two people behind one office NAT blocked each other.
//
// The prefix is prepended to that signature by the framework (`'key' => $prefix.$signature`), so a
// distinct string per route is the whole fix. Same reasoning as the /claim and /audience/join
// routes in routes/web/hosted-guest.php - see the comment above Route::get('/claim').
//
// config('app.is_testing') short-circuits the middleware entirely, so no feature test can see any
// of this. tests/Unit/ThrottleRequestsTest.php drives it with the flag off.
Route::middleware(['app_subdomain', 'guest'])->group(function () {
    Route::get('sign_up', [RegisteredUserController::class, 'create'])
        ->name('sign_up');

    Route::post('sign_up/send-code', [RegisteredUserController::class, 'sendVerificationCode'])
        ->name('sign_up.send_code')
        ->middleware('throttle:5,1,signup_code');

    Route::post('sign_up/check-code', [RegisteredUserController::class, 'checkSignupCode'])
        ->name('sign_up.check_code')
        ->middleware('throttle:10,1,signup_check');

    Route::post('sign_up', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:10,1,signup');

    // The selfhost setup wizard's migrations, a slice per request. Answers only while the
    // install still needs setup; EnsureSelfhostSetup lets sign_up/* through.
    Route::post('sign_up/migrate', [RegisteredUserController::class, 'migrateForSetup'])
        ->name('sign_up.migrate')
        ->middleware('throttle:60,1,signup_migrate');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:30,1,login');

    Route::get('reset-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('reset-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email')
        ->middleware('throttle:5,1,password_reset');

    Route::get('update-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('update-password', [NewPasswordController::class, 'store'])
        ->name('password.store')
        ->middleware('throttle:5,1,password_update');

    Route::get('auth/google', [SocialAuthController::class, 'redirectToGoogle'])
        ->name('auth.google');

    Route::get('auth/google/callback', [SocialAuthController::class, 'handleGoogleCallback'])
        ->name('auth.google.callback');

    // Facebook Login. Always registered so the names resolve; every action 404s unless
    // facebook_login_enabled().
    Route::get('auth/facebook', [SocialAuthController::class, 'redirectToFacebook'])
        ->name('auth.facebook');

    Route::get('auth/facebook/callback', [SocialAuthController::class, 'handleFacebookCallback'])
        ->name('auth.facebook.callback');

    Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');

    Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:5,1,two_factor_challenge');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:5,1');

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('two-factor/enable', [TwoFactorController::class, 'enable'])
        ->name('two-factor.enable')
        ->middleware('throttle:5,1');

    Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->name('two-factor.confirm')
        ->middleware('throttle:5,1');

    Route::post('two-factor/disable', [TwoFactorController::class, 'disable'])
        ->name('two-factor.disable')
        ->middleware('throttle:5,1');

    Route::post('two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
        ->name('two-factor.recovery-codes')
        ->middleware('throttle:5,1');

    Route::post('phone/send-code', [PhoneVerificationController::class, 'sendCode'])
        ->name('phone.send_code')
        ->middleware('throttle:5,1');

    Route::post('phone/verify-code', [PhoneVerificationController::class, 'verifyCode'])
        ->name('phone.verify_code')
        ->middleware('throttle:10,1');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    // Google re-authentication for setting password (for Google-only users)
    Route::get('auth/google/set-password', [SocialAuthController::class, 'redirectToGoogleForSetPassword'])
        ->name('auth.google.set_password');

    Route::get('auth/google/set-password/callback', [SocialAuthController::class, 'handleGoogleCallbackForSetPassword'])
        ->name('auth.google.set_password.callback');

    // Google account connection from settings (for existing users who want to link Google)
    Route::get('auth/google/connect', [SocialAuthController::class, 'redirectToGoogleConnect'])
        ->name('auth.google.connect');

    Route::get('auth/google/connect/callback', [SocialAuthController::class, 'handleGoogleConnectCallback'])
        ->name('auth.google.connect.callback');

    Route::post('auth/google/disconnect', [SocialAuthController::class, 'disconnectGoogle'])
        ->name('auth.google.disconnect');

    // Facebook: re-authentication to set a password, and connect/disconnect from Settings
    Route::get('auth/facebook/set-password', [SocialAuthController::class, 'redirectToFacebookForSetPassword'])
        ->name('auth.facebook.set_password');

    Route::get('auth/facebook/set-password/callback', [SocialAuthController::class, 'handleFacebookCallbackForSetPassword'])
        ->name('auth.facebook.set_password.callback');

    Route::get('auth/facebook/connect', [SocialAuthController::class, 'redirectToFacebookConnect'])
        ->name('auth.facebook.connect');

    Route::get('auth/facebook/connect/callback', [SocialAuthController::class, 'handleFacebookConnectCallback'])
        ->name('auth.facebook.connect.callback');

    Route::post('auth/facebook/disconnect', [SocialAuthController::class, 'disconnectFacebook'])
        ->name('auth.facebook.disconnect');
});
