<?php

namespace App\Actions\Newsletters;

/** Renames a schedule's newsletter segment, and changes what it is narrowed to. */
final class UpdateSegment
{
    public function handle(UpdateSegmentInput $input): ?SegmentRefused
    {
        $segment = $input->segment;
        $changes = ['name' => $input->name];

        // The filter changes only when the page sent one, and only the one this type has. A
        // rename used to post no filter and so wiped the event a ticket buyers segment was
        // narrowed to, which then reached the buyers of every event.
        if ($input->filterSent) {
            // Whatever else the segment is narrowed by (a date range) stays as it was.
            $kept = is_array($segment->filter_criteria) ? $segment->filter_criteria : [];

            if (in_array($segment->type, ['ticket_buyers', 'waitlist'], true)) {
                // One of this schedule's events, or the one the segment already had.
                if ($input->eventId && $input->eventId !== (int) ($kept['event_id'] ?? 0)
                    && ! $segment->role->events()->where('events.id', $input->eventId)->exists()) {
                    return SegmentRefused::NotYourEvent;
                }
                unset($kept['event_id']);
                if ($input->eventId) {
                    $kept['event_id'] = $input->eventId;
                }
                $changes['filter_criteria'] = $kept ?: null;
            } elseif ($segment->type === 'group') {
                if (! $segment->role->groups()->where('id', $input->groupId)->exists()) {
                    return SegmentRefused::NotYourSubSchedule;
                }
                $changes['filter_criteria'] = ['group_id' => $input->groupId] + $kept;
            }
        }

        $segment->update($changes);

        return null;
    }
}
