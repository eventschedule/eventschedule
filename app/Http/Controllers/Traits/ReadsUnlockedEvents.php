<?php

namespace App\Http\Controllers\Traits;

/**
 * The password-protected events this visitor has unlocked in this session, shared by the guest
 * page, the calendar's feeds and the event search since docs/REFACTOR_PLAN.md S2.6 split
 * RoleController. Moved verbatim.
 */
trait ReadsUnlockedEvents
{
    private function getUnlockedEventIds(): array
    {
        return collect(session()->all())
            ->filter(fn ($value, $key) => str_starts_with($key, 'event_password_') && $value === true)
            ->keys()
            ->map(fn ($key) => (int) str_replace('event_password_', '', $key))
            ->toArray();
    }
}
