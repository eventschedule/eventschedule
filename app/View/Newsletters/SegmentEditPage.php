<?php

namespace App\View\Newsletters;

use App\Models\NewsletterSegment;
use App\Models\Role;
use App\Services\Events\LinkRights;
use App\Utils\UrlUtils;

/**
 * A segment's edit page (newsletter/segment-edit, admin/newsletters/segment-edit): a page
 * view-model for both doors, NewsletterSegmentController and AdminNewsletterSegmentController.
 * A manual segment lists its people a page of 50 at a time, which Laravel's paginator reads from
 * the current request, as paginate() always does; a segment by rule lists the first 50 it
 * reaches now.
 */
final class SegmentEditPage
{
    /**
     * A schedule's segment, with the choices for the one filter its type has.
     *
     * @param  mixed  $sortBy  the address's sort_by ('created_at' when absent)
     * @param  mixed  $sortDir  the address's sort_dir ('desc' when absent)
     */
    public function forSchedule(Role $role, NewsletterSegment $segment, $sortBy, $sortDir): array
    {
        $recipientCount = $segment->recipientCount();

        if ($segment->type === 'manual') {
            $sortDir = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';
            $allowedSortColumns = ['name', 'email', 'created_at'];
            if (! in_array($sortBy, $allowedSortColumns)) {
                $sortBy = 'created_at';
            }

            $subscribers = $segment->segmentUsers()
                ->orderBy($sortBy, $sortDir)
                ->paginate(50)
                ->withQueryString();
        } else {
            $sortBy = 'created_at';
            $sortDir = 'desc';
            $subscribers = $segment->resolveRecipients()->take(50);
        }

        // The choices for the one filter this type has, so it can be changed here: before, a
        // segment of the wrong event had to be deleted and made again.
        $filterEvents = [];
        if (in_array($segment->type, ['ticket_buyers', 'waitlist'], true)) {
            $filterEvents = $role->events()
                ->with('creatorRole')
                ->where('event_role.is_accepted', true)
                ->tap(fn ($events) => LinkRights::constrainListOf($role, $events))
                ->where('is_draft', false)
                ->where('name', '!=', '')
                ->whereNotNull('name')
                ->orderBy('starts_at', 'desc')
                ->get()
                ->map(fn ($event) => [
                    'id' => $event->id,
                    'hash' => UrlUtils::encodeId($event->id),
                    'name' => $event->translatedName(),
                    'date' => $event->starts_at ? $event->getShortDateRangeDisplay('M j, Y') : null,
                ])
                ->all();

            // The event the segment is narrowed to stays a choice even when it is no longer one of
            // the list's (a draft now, or turned down): otherwise the select would open on "All
            // events", and saving a new name would widen the segment to every buyer.
            $currentEventId = (int) ($segment->filter_criteria['event_id'] ?? 0);
            if ($currentEventId && ! collect($filterEvents)->contains('id', $currentEventId)) {
                $current = $role->events()->where('events.id', $currentEventId)->first();
                array_unshift($filterEvents, [
                    'id' => $currentEventId,
                    'hash' => UrlUtils::encodeId($currentEventId),
                    'name' => $current?->translatedName() ?: '#'.UrlUtils::encodeId($currentEventId),
                    'date' => $current?->starts_at ? $current->getShortDateRangeDisplay('M j, Y') : null,
                ]);
            }
        }
        $groups = $segment->type === 'group' ? $role->groups()->orderBy('name')->get() : collect();

        return [
            'role' => $role,
            'segment' => $segment,
            'subscribers' => $subscribers,
            'recipientCount' => $recipientCount,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'filterEvents' => $filterEvents,
            'groups' => $groups,
        ];
    }

    /** A platform segment: its people, newest first, and how many it reaches. */
    public function forPlatform(NewsletterSegment $segment): array
    {
        if ($segment->type === 'manual') {
            $subscribers = $segment->segmentUsers()->orderBy('created_at', 'desc')->paginate(50);
            $recipientCount = $segment->segmentUsers()->count();
        } else {
            $recipients = $segment->resolveRecipients();
            $recipientCount = $recipients->unique('email')->count();
            $subscribers = $recipients->take(50);
        }

        return compact('segment', 'subscribers', 'recipientCount');
    }
}
