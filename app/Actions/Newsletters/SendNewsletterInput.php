<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\Role;
use App\Models\User;

/**
 * Send now, from either door. $role is null for a platform newsletter. $checks is the order of
 * NewsletterSendGates the door asks before anything is sent: the owner's every gate after the
 * status, the platform's the status alone.
 */
final readonly class SendNewsletterInput
{
    /** @param  list<string>  $checks */
    public function __construct(
        public Newsletter $newsletter,
        public ?Role $role,
        public User $user,
        public array $checks,
    ) {}
}
