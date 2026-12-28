<?php

namespace App\Support;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Sessions\SignupVisit;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\Blocklist;
use App\Services\Accounts\GuestAccountInput;
use App\Services\Accounts\GuestAccountService;
use App\Services\Accounts\PasswordSignInRefused;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The account step of the two forms a visitor asks a schedule with, the "Submit your event" page
 * and the booking form: reads it off the request, hands it to GuestAccountService, and once there
 * is an account forgets what the visit had kept for one.
 */
final class GuestAccountDoor
{
    /** @throws ValidationException when nobody is signed in, under the password as the form shows it */
    public static function signIn(Request $request): User
    {
        $request->validate([
            'account_email' => ['required', 'string', 'email'],
            'account_password' => ['required', 'string'],
        ]);

        $email = (string) $request->input('account_email');
        $signedIn = app(GuestAccountService::class)->loginWithPassword(
            $email, (string) $request->input('account_password'), LoginRequest::throttleKeyFor($email, $request->ip()),
        );

        if ($signedIn instanceof User) {
            return $signedIn;
        }

        if ($signedIn->code === PasswordSignInRefused::LOCKED) {
            event(new Lockout($request));
        }

        throw ValidationException::withMessages(['account_password' => [match ($signedIn->code) {
            PasswordSignInRefused::LOCKED => trans('auth.throttle', ['seconds' => $signedIn->seconds, 'minutes' => ceil($signedIn->seconds / 60)]),
            PasswordSignInRefused::WRONG => __('messages.incorrect_password'),
            PasswordSignInRefused::BLOCKED => __('messages.account_blocked'),
            PasswordSignInRefused::TWO_FACTOR => __('messages.two_factor_sign_in_first'),
        }]]);
    }

    /** @throws ValidationException */
    public static function makeWithCode(Request $request, Role $role, string $intent = 'request'): User
    {
        $user = app(GuestAccountService::class)->createWithCode(self::input(
            $request, $request->input('account_name'), $request->input('account_email'), $request->input('account_password'),
        ), $role, $intent);
        SignupVisit::forgetAttribution();

        return $user;
    }

    /** @throws ValidationException */
    public static function makeAtOnce(Request $request): User
    {
        // The form posts account fields under account_* to avoid colliding with the event's own
        // name/email fields in the same payload (older callers may still send name/email/password).
        $user = app(GuestAccountService::class)->createAtOnce(self::input(
            $request,
            $request->input('account_name', $request->input('name')),
            $request->input('account_email', $request->input('email')),
            $request->input('account_password', $request->input('password')),
        ));
        SignupVisit::forgetAttribution();

        return $user;
    }

    private static function input(Request $request, mixed $name, mixed $email, mixed $password): GuestAccountInput
    {
        return new GuestAccountInput(
            name: $name,
            email: $email,
            password: $password,
            terms: $request->input('terms'),
            timezone: $request->input('timezone'),
            verificationCode: $request->input('verification_code'),
            ip: Blocklist::address($request),
            arrival: SignupVisit::read($request),
        );
    }
}
