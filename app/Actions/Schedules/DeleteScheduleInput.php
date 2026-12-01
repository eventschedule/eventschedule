<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Models\User;

/**
 * What DeleteSchedule is asked to do. The door has found the schedule and decided that $user owns
 * it (the form: roles.user_id; the API: an owner row on role_user, the schedule not deleted).
 *
 * The flags are what the two doors did differently when they became one Action (DeleteSchedule's
 * docblock): the form sets every one but $keepRow, the API only $keepRow.
 */
final readonly class DeleteScheduleInput
{
    public function __construct(
        public Role $role,
        /** The owner deleting it: the audit row, the mail and the push name them. */
        public User $user,
        /** Keep the row and release its address (ScheduleDeletionService::markDeleted()) instead of deleting it. */
        public bool $keepRow,
        public bool $deleteSponsorLogos,
        /** A direct custom domain is removed from the DigitalOcean app spec. */
        public bool $giveBackCustomDomain,
        /** The installment plans of the sales of the schedule's events are cancelled. */
        public bool $stopInstallments,
        public bool $pushToOwner,
    ) {}
}
