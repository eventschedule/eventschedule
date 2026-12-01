<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Event;
use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;

/** A step of UpdateSchedule: the event categories as posted, cleaned before the schedule's save. */
final class NormaliseEventCategories
{
    /** @return list<array{0: string, 1: mixed}> the notices to flash, in order */
    public function handle(UpdateScheduleInput $input, Role $role, bool $eventCategoriesSubmitted, $oldEventCategories): array
    {
        $notices = [];

        // Normalise event_categories: ensure stable structure, drop legacy `disabled`
        // entries from the v1 phase, sort alphabetically by name, auto-null orphaned default_category_id.
        if ($eventCategoriesSubmitted) {
            $submitted = $input->eventCategories;

            // Belt-and-braces: prevent a submitted custom id (>= 100) from colliding with an id
            // that was previously used under this role but is no longer in the saved JSON. The
            // Blade `data-next-id` is set from `nextCustomCategoryId()` which already considers
            // history, but a stale client tab or hand-crafted POST could still send a colliding id.
            $previousJsonIds = collect($oldEventCategories ?? [])->pluck('id')->filter()->all();
            $historicalCustomIds = Event::where('creator_role_id', $role->id)
                ->where('category_id', '>=', 100)
                ->distinct()
                ->pluck('category_id')
                ->all();
            $reservedIds = array_unique(array_merge($previousJsonIds, $historicalCustomIds));
            $nextSafeId = (int) max([99, ...$reservedIds]) + 1;
            $usedInPayload = [];

            // Lookup of the OLD entries by id, used to preserve `name_en` across saves when the
            // source `name` is unchanged. Skip any legacy `disabled` entries.
            $oldEntriesById = [];
            foreach (($oldEventCategories ?? []) as $old) {
                if (is_array($old) && isset($old['id']) && empty($old['disabled'])) {
                    $oldEntriesById[(int) $old['id']] = $old;
                }
            }

            $normalised = [];
            foreach ($submitted as $entry) {
                if (! is_array($entry) || ! isset($entry['id'], $entry['name'])) {
                    continue;
                }
                // Backward-compat: legacy v1 entries marked disabled are treated as removed.
                if (! empty($entry['disabled'])) {
                    continue;
                }
                $id = (int) $entry['id'];
                $name = trim((string) $entry['name']);
                if ($name === '') {
                    continue;
                }

                // Reassign any custom id that would collide with a historical id not in the payload's
                // previously-saved list, or with another payload entry's id.
                if ($id >= 100 && ! in_array($id, $previousJsonIds, true)) {
                    while (in_array($nextSafeId, $usedInPayload, true) || in_array($nextSafeId, $historicalCustomIds, true)) {
                        $nextSafeId++;
                    }
                    if (in_array($id, $historicalCustomIds, true)) {
                        $id = $nextSafeId;
                        $nextSafeId++;
                    }
                }
                $usedInPayload[] = $id;

                $row = ['id' => $id, 'name' => $name];
                if (array_key_exists('name_en', $entry)) {
                    // Form submitted name_en (possibly empty) — user has explicit control.
                    // Empty = clear so Translate.php regenerates next nightly run.
                    $nameEn = trim((string) $entry['name_en']);
                    if ($nameEn !== '') {
                        $row['name_en'] = $nameEn;
                    }
                } elseif (isset($oldEntriesById[$id]) && ($oldEntriesById[$id]['name'] ?? null) === $name) {
                    // No name_en key submitted (e.g. English-only schedule whose UI hides the field, or API client).
                    // Source name unchanged — preserve the existing English translation.
                    if (! empty($oldEntriesById[$id]['name_en'])) {
                        $row['name_en'] = $oldEntriesById[$id]['name_en'];
                    }
                }
                // else: rename or brand-new with no submitted name_en — leave absent so Translate regenerates it.

                // Color is independent of name_en: an empty/missing color in the submitted payload
                // means the user cleared it, so do NOT inherit from $oldEntriesById.
                $color = trim((string) ($entry['color'] ?? ''));
                if ($color !== '' && preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                    $row['color'] = $color;
                }

                $normalised[] = $row;
            }
            usort($normalised, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $role->event_categories = $normalised ?: null;

            // If the default_category_id is no longer present in the list, auto-null with a flash.
            if ($role->default_category_id) {
                $enabledIds = collect((new ScheduleCategories($role))->getEventCategories())->pluck('id')->all();
                if (! in_array((int) $role->default_category_id, $enabledIds, true)) {
                    $role->default_category_id = null;
                    $notices[] = ['warning', __('messages.default_category_disabled_warning')];
                }
            }
        }

        return $notices;
    }
}
