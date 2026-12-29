<?php

namespace App\Actions\Schedules;

use App\Models\Role;

/**
 * Whoever reads a schedule's address wants no more mail there (roles.is_subscribed): said on the
 * unsubscribe page, through a signed link, or with a mail app's one click. Every schedule with that
 * address, since the person cannot know which of them wrote.
 */
final class StopScheduleMail
{
    public function handle(string $email): void
    {
        // Not a save(): that works out the whole schedule again and says its page has changed.
        Role::where('email', $email)->get()->each->writeOperationalColumns(['is_subscribed' => false]);
    }
}
