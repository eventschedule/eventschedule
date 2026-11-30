<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Event;
use App\Models\Role;
use App\Services\AuditService;

/** A step of UpdateSchedule: what a change of the event categories does to the events filed under them, and its audit trail. */
final class RecordEventCategoryChanges
{
    /** @return list<array{0: string, 1: mixed}> the notices to flash, in order */
    public function handle(UpdateScheduleInput $input, Role $role, bool $eventCategoriesSubmitted, $oldEventCategories): array
    {
        $notices = [];

        // Bulk-update events.category_name for renames (always — no toggle) and
        // emit audit log entries for adds / renames / removes.
        if ($eventCategoriesSubmitted) {
            $oldMap = [];
            foreach (($oldEventCategories ?? []) as $entry) {
                if (is_array($entry) && isset($entry['id']) && empty($entry['disabled'])) {
                    $oldMap[(int) $entry['id']] = $entry;
                }
            }
            $newMap = [];
            foreach (($role->event_categories ?? []) as $entry) {
                if (is_array($entry) && isset($entry['id'])) {
                    $newMap[(int) $entry['id']] = $entry;
                }
            }

            $renamedEventCount = 0;
            foreach ($newMap as $id => $entry) {
                $old = $oldMap[$id] ?? null;
                $name = $entry['name'] ?? null;
                if (! $old) {
                    AuditService::log('category.added', $input->user->id, 'Role', $role->id, null, ['id' => $id, 'name' => $name]);
                } elseif (($old['name'] ?? null) !== $name) {
                    $renamedEventCount += Event::where('creator_role_id', $role->id)
                        ->where('category_id', $id)
                        ->update(['category_name' => $name]);
                    AuditService::log('category.renamed', $input->user->id, 'Role', $role->id, ['name' => $old['name'] ?? null], ['name' => $name]);
                }
            }
            foreach ($oldMap as $id => $entry) {
                if (! isset($newMap[$id])) {
                    AuditService::log('category.removed', $input->user->id, 'Role', $role->id, ['id' => $id, 'name' => $entry['name'] ?? null], null);
                }
            }

            if ($renamedEventCount > 0) {
                $notices[] = ['message', __('messages.categories_updated_with_events', ['count' => $renamedEventCount])];
            }
        }

        return $notices;
    }
}
