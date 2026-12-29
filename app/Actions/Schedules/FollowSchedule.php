<?php

namespace App\Actions\Schedules;

use App\Actions\Accounts\DismissFollowConsent;
use App\Models\Role;
use App\Models\User;
use App\Services\Outbound\ScheduleWebhooks;

/**
 * A person follows a schedule (RoleFollowController::follow(), which HomeController::home() also
 * runs for a follow begun before signing up): their choice about the consent step is kept, and
 * they become a follower unless they are already on the schedule at any level, so an owner or a
 * team member is never demoted. The door decides who may follow, and counts the follow.
 */
final class FollowSchedule
{
    /**
     * @param  bool  $consentDismissed  the visitor ticked "don't show this again" on the consent step
     * @return bool whether they became a follower now
     */
    public function handle(User $user, Role $role, bool $consentDismissed): bool
    {
        if ($consentDismissed) {
            app(DismissFollowConsent::class)->handle($user);
        }

        if (! $user->isConnected($role->subdomain)) {
            $user->roles()->attach($role->id, ['level' => 'follower', 'created_at' => now()]);
            ScheduleWebhooks::followed($role, $user);

            return true;
        }

        return false;
    }
}
