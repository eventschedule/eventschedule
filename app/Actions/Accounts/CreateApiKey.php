<?php

namespace App\Actions\Accounts;

use App\Http\Middleware\ApiAuthentication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * An account's API key: the settings page's switch, and the API's own register and login. The key is
 * told once, to whoever asked for it, and kept as a hash and the first eight characters of another, by
 * which it is found. It is good for a year. Each door writes its own audit line.
 */
final class CreateApiKey
{
    /**
     * @param  bool  $unlessItWorks  leave a key that has not run out as it is
     * @return string|null the key, or null when there is one already
     */
    public function handle(User $user, bool $unlessItWorks = false): ?string
    {
        $key = DB::transaction(function () use ($user, $unlessItWorks): ?string {
            // Two sign-ins at once each found no key, and the first was told one the second had replaced.
            $locked = User::lockForUpdate()->findOrFail($user->id);

            if ($unlessItWorks && $locked->api_key_hash && $locked->api_key_expires_at?->isFuture()) {
                return null;
            }

            $key = bin2hex(random_bytes(16));
            $locked->api_key = substr(hash('sha256', $key), 0, 8);
            $locked->api_key_hash = Hash::make($key);
            $locked->api_key_expires_at = now()->addYear();
            $locked->save();

            return $key;
        });

        $user->refresh();

        if ($key !== null) {
            // The one it replaces gets no way past the per-address bucket any more.
            ApiAuthentication::forgetProvenKey($user);
        }

        return $key;
    }
}
