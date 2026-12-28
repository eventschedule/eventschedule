<?php

namespace App\Services\Accounts;

use App\Models\User;

/** Who an emailed code signed in, and whether their account was made (or taken up) by it. */
final readonly class EmailedCodeSignIn
{
    public function __construct(public User $user, public bool $accountMade) {}
}
