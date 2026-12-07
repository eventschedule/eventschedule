<?php

namespace App\Services\Audience;

use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\User;
use App\Services\Schedules\ScheduleAccess;
use Illuminate\Support\Facades\Password;

/**
 * What somebody confirming a subscription is offered of the account it comes with: a password to
 * set, a sign-in, or nothing, where it is another person's.
 */
final class SubscriberAccount
{
    /**
     * Whether the confirm page carries its optional password field.
     *
     * The page has to be loaded and its button has to be pressed either way, so a field here costs
     * nothing and saves the whole /sub/done round trip - and it puts the account offer ALONGSIDE
     * the thing the visitor came for rather than after it, where the heading already says the work
     * is done.
     *
     * OPTIONAL, always. A required field would turn a working confirmation into a signup form, and
     * everyone it bounced would be somebody who was about to become a confirmed subscriber - the
     * owner's actual product traded away for account conversion.
     *
     * Decidable at GET time even though ConfirmSubscription has not run: the subscriber row carries the
     * address, so the account that confirming would reuse or create can be looked up now. The three
     * refusals mirror claim(), which answers the same question one step later.
     */
    public static function offersPassword(Role $role, RoleSubscriber $subscriber, ?int $signedInId): bool
    {
        if (! (new ScheduleAccess($role))->willCreateAccountOnConfirm()) {
            return false;
        }

        $user = User::where('email', $subscriber->email)->first();

        // Signed in as somebody else, looking at a stub belonging to another mailbox. Offering the
        // field would be offering them that person's account.
        if ($signedInId !== null && (! $user || $signedInId !== $user->id)) {
            return false;
        }

        // A real account has nothing to set. /sub/done says "sign in and you will see this on your
        // Following list", which is the useful thing, and it can say it after the pivot exists.
        return ! $user || $user->isStub();
    }

    /**
     * What /sub/done renders, and the one-shot credential POST /sub/account requires.
     *
     * The claim token is a standard password-reset token (60 minutes, config/auth.php) and it goes
     * ONLY into the session. claimAccount() reads it there and ignores whatever the form posts,
     * which is what stops that endpoint being a general stub-takeover: password reset links can be
     * minted for any stub by anyone, including a team-invite stub sitting at admin level, and
     * NewPasswordController deliberately refuses to verify an email or sign anybody in off one.
     */
    public static function claim(Role $role, RoleSubscriber $subscriber, ?User $user, ?int $signedInId): array
    {
        $state = [
            'role_id' => $role->id,
            'locale' => $subscriber->locale,
            'claim_token' => null,
            'claim_email' => null,
            'existing_email' => null,
        ];

        if (! $user || ! public_registration_enabled()) {
            return $state;
        }

        // Somebody signed in as a different account is looking at a stub belonging to another
        // mailbox. Offering them the password form would be offering them that person's account.
        if ($signedInId !== null && $signedInId !== $user->id) {
            return $state;
        }

        if (! $user->isStub()) {
            // A real account, already signed in as themselves, has nothing to do here. Signed out,
            // the useful thing to say is "sign in and you will see this on your Following list".
            $state['existing_email'] = $signedInId !== null ? null : $user->email;

            return $state;
        }

        $state['claim_token'] = Password::createToken($user);
        $state['claim_email'] = $user->email;
        // Carried so claimAccount() can fill a blank account name without a second query.
        // ConfirmSubscription REUSES an account that already matches the address, and the newsletter
        // import writes name => '', so the stub being claimed is often not the one this sign-up
        // created and the subscription is the only place a real name exists.
        $state['claim_name'] = $subscriber->name;

        return $state;
    }
}
