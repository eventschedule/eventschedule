<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Models\User;

/** A follower leaves a schedule, from its page or among several on the Following page. */
final class UnfollowSchedule
{
    /**
     * A follower only. An owner or a team member leaves from the Team tab; taken off here, an owner
     * lost their own schedule and it could be marked deleted behind them.
     *
     * @return bool whether they were following it
     */
    public function handle(User $user, Role $role): bool
    {
        if (! $user->isFollowing($role->subdomain)) {
            return false;
        }

        $user->roles()->detach($role->id);

        // A page made for somebody, with nobody to reach about it and nobody left on it.
        if (! $role->email && $role->users()->count() === 0) {
            $role->is_deleted = true;
            $role->save();
        }

        return true;
    }
}
