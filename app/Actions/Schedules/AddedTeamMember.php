<?php

namespace App\Actions\Schedules;

use App\Models\User;

/**
 * A member added by AddTeamMember: who they are, whether they were invited by text, and what could
 * not be done on the way (the address typed kept off a waiting account, the number typed kept off
 * an account), from which the door words its message.
 */
final readonly class AddedTeamMember
{
    public function __construct(
        public User $user,
        public bool $sendSms,
        public bool $emailUpdateFailed,
        public bool $phoneAssignFailed,
        public bool $userFoundByPhone,
    ) {}
}
