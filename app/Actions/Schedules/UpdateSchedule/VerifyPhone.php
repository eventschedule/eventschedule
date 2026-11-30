<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;

/**
 * A step of UpdateSchedule: a schedule's new number taken as verified on selfhost, and on hosted
 * when it is the saving member's own verified number.
 */
final class VerifyPhone
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        // Auto-verify phone for selfhost, or if it matches the user's verified phone
        if (! config('app.hosted') && $role->phone && $role->isDirty('phone')) {
            $role->phone_verified_at = now();
        }
        $user = $input->user;
        if (config('app.hosted') && $role->phone && $user->phone === $role->phone && $user->hasVerifiedPhone()) {
            $role->phone_verified_at = now();
        }
    }
}
