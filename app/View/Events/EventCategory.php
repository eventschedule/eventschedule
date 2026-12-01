<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;

/**
 * An event's category as a page shows it: its name, from the creator schedule's own list so a
 * rename reaches every event, else the name cached on the event, else the system default
 * (resolveCategoryName()), and the colour the creator schedule gave it (resolveCategoryColor()).
 * Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B); its callers build it with the
 * event (`new EventCategory($event)`), and the model keeps no delegate for it.
 */
final class EventCategory
{
    public function __construct(private Event $event) {}

    /**
     * Resolve the display name for this event's category.
     * Prefers the creator schedule's effective list (so renames are retroactive),
     * falls back to the cached snapshot, then to system defaults.
     */
    public function resolveCategoryName(?string $locale = null): ?string
    {
        if (! $this->event->category_id) {
            return null;
        }

        $creator = $this->event->relationLoaded('creatorRole') ? $this->event->creatorRole : null;
        if (! $creator && $this->event->creator_role_id) {
            $creator = Role::find($this->event->creator_role_id);
        }
        if ($creator) {
            $name = (new ScheduleCategories($creator))->getCategoryName((int) $this->event->category_id, $locale);
            if ($name) {
                return $name;
            }
        }

        if ($this->event->category_name) {
            return $this->event->category_name;
        }

        $systemDefaults = config('app.event_categories', []);

        return $systemDefaults[$this->event->category_id] ?? null;
    }

    /**
     * Resolve the assigned color for this event's category, via the creator schedule.
     * Returns null when no color is set or no creator schedule is known.
     */
    public function resolveCategoryColor(): ?string
    {
        if (! $this->event->category_id) {
            return null;
        }

        $creator = $this->event->relationLoaded('creatorRole') ? $this->event->creatorRole : null;
        if (! $creator && $this->event->creator_role_id) {
            $creator = Role::find($this->event->creator_role_id);
        }

        return $creator ? (new ScheduleCategories($creator))->getCategoryColor((int) $this->event->category_id) : null;
    }
}
