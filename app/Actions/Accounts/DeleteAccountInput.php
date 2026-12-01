<?php

namespace App\Actions\Accounts;

use App\Models\User;

/**
 * What DeleteAccount is asked to do. The door has refused the demo account and a selfhost
 * install's last admin, and checked the password.
 */
final readonly class DeleteAccountInput
{
    public function __construct(
        public User $user,
        /** What the person wrote about why they are leaving; null when they wrote nothing. */
        public ?string $feedback,
    ) {}
}
