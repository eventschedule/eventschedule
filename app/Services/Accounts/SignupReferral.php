<?php

namespace App\Services\Accounts;

use App\Models\Referral;
use App\Models\User;

/**
 * Who sent a new account here: the code its visit carried, for the sign-up form
 * (Actions\Accounts\RegisterUser) and for Google and Facebook (SocialAuthController). Hosted only,
 * which each of them asks.
 */
final class SignupReferral
{
    public function __construct(private User $user) {}

    public function link(?string $code): void
    {
        if ($code) {
            $referrer = User::where('referral_code', $code)->first();
            if ($referrer && $referrer->id !== $this->user->id) {
                $this->user->referred_by_user_id = $referrer->id;
                $this->user->save();

                Referral::create([
                    'referrer_user_id' => $referrer->id,
                    'referred_user_id' => $this->user->id,
                    'status' => 'pending',
                ]);
            }
        }
    }
}
