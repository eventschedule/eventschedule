<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the event URL pattern's "Update all events" starts from on the schedule form (Settings > New events in
 * role/edit.blade.php, resources/js/pages/role-edit/event-slugs.js): where it posts.
 */
final class EventSlugsEditor
{
    public function __construct(private Role $role) {}

    /** @return array{updateAllSlugsUrl: string, csrfToken: string|null} */
    public function setup(): array
    {
        return [
            'updateAllSlugsUrl' => route('role.update_all_slugs', ['subdomain' => $this->role->subdomain]),
            'csrfToken' => csrf_token(),
        ];
    }
}
