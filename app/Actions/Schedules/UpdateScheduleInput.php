<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Models\User;

/**
 * A save of a schedule's settings, as values (docs/REFACTOR_PLAN.md 6.2, "An Action's input"). The
 * web form builds it in one place, RoleUpdateRequest::toInput(), after ScheduleSaveGuard has held
 * what the member may not change.
 *
 * The form's fields ride in $form, read with the request's own semantics (a field that was not
 * posted is absent, which every step reads as "leave it alone"). They become explicit fields here,
 * one section at a time, with each `*_submitted` marker as `null` (not sent) or its value and a list
 * that can be emptied as `?array` (A3).
 */
final readonly class UpdateScheduleInput
{
    public function __construct(
        public Role $role,
        public User $user,
        public bool $isOwner,
        public ScheduleForm $form,
    ) {}
}
