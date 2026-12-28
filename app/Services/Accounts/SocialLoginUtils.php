<?php

namespace App\Services\Accounts;

use App\Models\User;

/** Joins a social identity to the account whose owner has just signed in to it. */
class SocialLoginUtils
{
    /**
     * Provider => the users column holding its account id. Only providers that can wait for a
     * sign-in are listed; Google links on its own terms in SocialAuthController.
     */
    private const LINKABLE = [
        'facebook' => 'facebook_id',
    ];

    /**
     * Link the waiting identity to the account that just signed in, if it is still valid.
     *
     * @return string|null a confirmation message to flash, or null when nothing was linked
     */
    public static function linkPending(User $user, ?PendingSocialLink $pending): ?string
    {
        if ($pending === null || ! isset(self::LINKABLE[$pending->provider]) || $pending->isOver()) {
            return null;
        }

        // The account that signed in must be the one the provider's email pointed at. Anything
        // else - a different account in the same browser - is not the person Facebook vouched for.
        if (strtolower((string) $user->email) !== $pending->email) {
            return null;
        }

        $column = self::LINKABLE[$pending->provider];
        $providerId = $pending->providerId;

        if ($providerId === '' || ($user->{$column} && $user->{$column} !== $providerId)) {
            return null;
        }

        if (User::where($column, $providerId)->where('id', '!=', $user->id)->exists()) {
            return null;
        }

        $user->{$column} = $providerId;
        $user->save();

        return __('messages.'.$pending->provider.'_account_connected');
    }
}
