<?php

namespace App\Services\Setups;

use App\Mail\SetupCode;
use App\Models\SetupRequest;
use App\Models\User;
use App\Services\Accounts\GuestAccountService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * The first mail of a request: the six digits that show the address is theirs. The code, its limits
 * and the sign-in it gives are GuestAccountService's, so that a code is one thing in this app.
 *
 * The page that sent the request is told the same thing whoever the address belongs to. An account
 * that may not sign in with a mailed code (two-step sign-in, the platform's own) is mailed a link to
 * sign in the ordinary way instead, and a blocked one nothing.
 */
final class SetupCodes
{
    public function __construct(private GuestAccountService $accounts) {}

    /** @throws ValidationException under `email` */
    public function send(SetupRequest $request): void
    {
        $user = User::where('email', $request->email)->first();

        if ($user?->isBlocked()) {
            return;
        }

        if ($user && self::signsInItself($user)) {
            $this->mail($request, null);

            return;
        }

        $this->accounts->sendSignInCode($request->email, fn (string $code) => $this->mail($request, $code));
    }

    /**
     * Once more, and to another address when the first was mistyped. Another address is a mail to
     * somebody nobody has heard from, so it counts as a request of this visitor's.
     *
     * @throws ValidationException under `email`
     */
    public function sendAgain(SetupRequest $request, ?string $email, ?string $address): void
    {
        $email = strtolower(trim((string) $email));

        if ($email !== '' && $email !== $request->email && ! $request->isConfirmed()) {
            if (SetupLimits::visitorHasHadTheirs($address)) {
                throw ValidationException::withMessages(['email' => [__('messages.describe_too_many')]]);
            }
            SetupLimits::count($address);
            $request->update(['email' => $email]);
        }

        if (filled($request->email)) {
            $this->send($request);
        }
    }

    /** Whether an account has to come in through the sign-in page (GuestAccountService says why). */
    public static function signsInItself(User $user): bool
    {
        return $user->hasTwoFactorEnabled() || $user->is_admin;
    }

    /** Sent at once and not queued: somebody is looking at the page that waits for it. */
    private function mail(SetupRequest $request, ?string $code): void
    {
        Mail::to($request->email)->locale($request->language_code)->send(new SetupCode($request->secret, $code));
    }
}
