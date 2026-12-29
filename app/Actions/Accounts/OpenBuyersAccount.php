<?php

namespace App\Actions\Accounts;

use App\Models\User;
use App\Services\Accounts\SignupArrival;
use Illuminate\Support\Facades\Hash;

/**
 * The account a buyer or a registrant asked for with "Create an account" (hosted only). It is not signed
 * in, and its address is proved by nothing here; the door has refused an address that has an account and
 * one the operator's list turns away.
 *
 * No follower link: buying a ticket or taking a place is not following the schedule, and followers get
 * its newsletters. The form's own unticked "Email me updates" box is the way onto its list.
 */
final class OpenBuyersAccount
{
    /**
     * @param  User  $seller  the event's owner, whose language and timezone a new account starts with
     * @param  string|null  $ip  the visitor's own address (Blocklist::address()), never the edge's
     */
    public function handle(string $name, string $email, string $password, User $seller, SignupArrival $arrival, ?string $ip, bool $acceptedTerms): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'timezone' => $seller->timezone,
            'language_code' => $seller->language_code,
            'signup_intent' => 'ticket',
        ] + $arrival->attribution());

        // Where it was made from, as every other door records it, and the consent the form just
        // took: the Terms say creating an account is accepting them, so it carries when.
        $user->forceFill(['signup_ip' => $ip] + ($acceptedTerms ? ['terms_accepted_at' => now()] : []))->save();

        return $user;
    }
}
