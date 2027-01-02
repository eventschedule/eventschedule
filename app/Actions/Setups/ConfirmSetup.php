<?php

namespace App\Actions\Setups;

use App\Models\SetupRequest;
use App\Models\User;
use App\Services\Accounts\EmailedCodeInput;
use App\Services\Accounts\EmailedCodeSignIn;
use App\Services\Accounts\GuestAccountService;
use App\Services\Setups\SetupLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The address is theirs, so the work begins. Until here nothing was read and nobody had an account.
 *
 * The right code signs its address in, and makes the account when there is none (the page says so
 * above the button). Somebody signed in with that very address, verified, needs no code: that is how
 * an account with two-step sign-in comes through. The same press on a request that began long ago only
 * signs in, which is how its page is used from another device.
 */
final class ConfirmSetup
{
    public function __construct(private GuestAccountService $accounts, private StartSetup $start) {}

    /**
     * @return EmailedCodeSignIn|null null when they were signed in already
     *
     * @throws ValidationException under `code` or `email`
     */
    public function run(SetupRequest $request, ConfirmSetupInput $input): ?EmailedCodeSignIn
    {
        // Asked before the code is used up: it still works tomorrow's way, by asking for another.
        if (! $request->isConfirmed() && SetupLimits::full()) {
            throw ValidationException::withMessages(['code' => [__('messages.describe_full_kept')]]);
        }

        $signedIn = self::isTheirs($request, $input->by) ? null : $this->accounts->signInWithCode(new EmailedCodeInput(
            email: (string) $request->email,
            code: $input->code,
            intent: 'organizer',
            name: '',
            timezone: $request->timezone,
            language: $request->language_code,
            ip: $input->ip,
            arrival: $input->arrival,
            homepage: $input->arrival->heroVariant,
        ));

        $this->begin($request, $signedIn->user ?? $input->by, $input->more);

        return $signedIn;
    }

    /** Whether this account is the one whose address the request was sent from. */
    public static function isTheirs(SetupRequest $request, ?User $user): bool
    {
        return $user !== null && filled($request->email) && $user->hasVerifiedEmail()
            && strtolower($user->email) === strtolower($request->email);
    }

    /** @param  list<string>  $more */
    private function begin(SetupRequest $request, User $user, array $more): void
    {
        DB::transaction(function () use ($request, $user, $more) {
            $row = SetupRequest::lockForUpdate()->findOrFail($request->id);
            if ($row->isConfirmed()) {
                return;
            }

            $row->update(['words' => trim(implode("\n\n", [(string) $row->words, ...$more]))]);
            $this->start->confirmed($row, $user->id);
        });

        $request->refresh();
    }
}
