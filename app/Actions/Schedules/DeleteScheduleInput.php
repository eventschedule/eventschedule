<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Models\User;

/**
 * What DeleteSchedule is asked to do. The door has found the schedule and decided that $user owns
 * it (the form: roles.user_id; the API: an owner row on role_user, the schedule not deleted).
 */
final readonly class DeleteScheduleInput
{
    public function __construct(
        public Role $role,
        /** The owner deleting it: the audit row, the mail and the push name them. */
        public User $user,
    ) {}
}
