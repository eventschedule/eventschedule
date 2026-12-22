<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the event URL pattern's "Update all events" starts from on the schedule form (Settings > New events in
 * role/edit.blade.php, resources/js/pages/role-edit/event-slugs.js): where it posts, which a schedule not saved
 * yet has not.
 */
final class EventSlugsEditor
{
    public function __construct(private Role $role) {}

    /** @return array{roleHasSubdomain: bool, updateAllSlugsUrl: string|null, csrfToken: string|null} */
    public function setup(): array
    {
        $saved = $this->role->exists && $this->role->subdomain;

        return [
            'roleHasSubdomain' => $saved,
            'updateAllSlugsUrl' => $saved ? route('role.update_all_slugs', ['subdomain' => $this->role->subdomain]) : null,
            'csrfToken' => csrf_token(),
        ];
    }
}
