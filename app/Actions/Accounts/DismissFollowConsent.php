<?php

namespace App\Actions\Accounts;

use App\Models\User;

/**
 * "Don't ask again" on the box that says a schedule will see a follower's name and email. Kept with the
 * account by a follow, and by each way of signing in for somebody who ticked it on their way there.
 */
final class DismissFollowConsent
{
    public function handle(User $user): void
    {
        if (! $user->follow_consent_dismissed) {
            $user->update(['follow_consent_dismissed' => true]);
        }
    }
}
