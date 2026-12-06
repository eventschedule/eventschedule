<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\AuditService;

/** A step of UpdateSchedule: what a change of the event categories does to the events filed under them, and its audit trail. Answers how many events took a renamed category's new name. */
final class RecordEventCategoryChanges
{
    public function handle(UpdateScheduleInput $input, Role $role, bool $eventCategoriesSubmitted, $oldEventCategories): int
    {
        $renamedEventCount = 0;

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

        }

        return $renamedEventCount;
    }

    /**
     * What a save that moved events to a renamed category flashes beside its other notices, for
     * the endings that say something else (a picture refused, a confirmation sent).
     *
     * @return list<array{0: string, 1: mixed}>
     */
    public static function notices(int $renamedEventCount): array
    {
        return $renamedEventCount > 0 ? [['message', __('messages.categories_updated_with_events', ['count' => $renamedEventCount])]] : [];
    }

    /**
     * The success message of a save. The rename notice is a 'message' too, and until 2026-11-30
     * this one replaced it, so the owner never heard that events took the new name: say both.
     */
    public static function savedMessage(int $renamedEventCount): string
    {
        return $renamedEventCount > 0
            ? __('messages.updated_schedule_with_renamed_events', ['count' => $renamedEventCount])
            : __('messages.updated_schedule');
    }
}
