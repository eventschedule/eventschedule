<?php

namespace App\Actions\Accounts;

use App\Http\Middleware\ApiAuthentication;
use App\Models\User;

/** API access is switched off: the key opens nothing from now on. */
final class RemoveApiKey
{
    public function handle(User $user): void
    {
        $user->api_key = null;
        $user->api_key_hash = null;
        $user->api_key_expires_at = null;
        $user->save();

        ApiAuthentication::forgetProvenKey($user);
    }
}
