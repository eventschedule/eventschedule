<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoleEmailVerificationRequest;
use App\Models\Role;
use App\Services\Accounts\PhoneCodeService;
use App\Services\Mail\InstallMail;
use App\Services\Messaging\SmsService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Verifying a schedule's contact: the email link and its resend, and the phone code pair. Moved
 * verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleVerificationController extends Controller
{
    public function verify(RoleEmailVerificationRequest $request, $subdomain)
    {
        $role = Role::whereSubdomain($subdomain)->firstOrFail();

        if ($role->hasVerifiedEmail()) {
            return redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']);
        }

        if ($role->markEmailAsVerified()) {
            event(new Verified($role));
        }

        return redirect()
            ->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'])
            ->with('message', __('messages.confirmed_email'));
    }

    public function resendVerify(Request $request, $subdomain)
    {
        // The schedule's own people only: this mails the schedule's address.
        if (! $request->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::whereSubdomain($subdomain)->firstOrFail();

        if ($role->hasVerifiedEmail()) {
            return redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']);
        }

        if (! InstallMail::sends()) {
            return redirect()
                ->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.no_mail_nothing_sent'));
        }

        $role->sendEmailVerificationNotification();

        return redirect()
            ->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'])
            ->with('message', __('messages.sent_confirmation_email'));
    }

    /**
     * Send a phone verification code for a role.
     */
    public function phoneSendCode(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $phone = $role->phone;
        if (! $phone) {
            return response()->json(['success' => false, 'message' => __('messages.phone_number_required')], 422);
        }

        if (! SmsService::isConfigured()) {
            return response()->json(['success' => false, 'message' => __('messages.failed_to_send_sms')], 500);
        }

        // Rate limiting: max 5 codes per hour per phone
        $attemptsKey = 'phone_verify_attempts_'.$phone;
        $attempts = Cache::get($attemptsKey, 0);

        if ($attempts >= 5) {
            return response()->json(['success' => false, 'message' => __('messages.code_rate_limit')], 429);
        }

        $kept = PhoneCodeService::send($phone);

        if ($kept === null) {
            return response()->json(['success' => false, 'message' => __('messages.failed_to_send_sms')], 500);
        }

        Cache::put('role_phone_verify_code_'.$role->id, $kept, now()->addMinutes(10));

        Cache::put($attemptsKey, $attempts + 1, now()->addHour());

        return response()->json(['success' => true, 'message' => __('messages.verification_code_sent_to_phone')]);
    }

    /**
     * Verify a phone code for a role.
     */
    public function phoneVerifyCode(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $cacheKey = 'role_phone_verify_code_'.$role->id;
        $failedKey = 'role_phone_verify_failed_'.$role->id;

        $storedCode = Cache::get($cacheKey);

        if (! $storedCode || ! PhoneCodeService::matches($storedCode, $request->code)) {
            $failed = Cache::get($failedKey, 0) + 1;
            Cache::put($failedKey, $failed, now()->addMinutes(10));

            if ($failed >= 5) {
                Cache::forget($cacheKey);
                Cache::forget($failedKey);
            }

            return response()->json(['success' => false, 'message' => __('messages.phone_verification_code_invalid')], 422);
        }

        Cache::forget($cacheKey);
        Cache::forget($failedKey);

        $role->phone_verified_at = now();
        $role->save();

        return response()->json(['success' => true, 'message' => __('messages.phone_verified')]);
    }
}
