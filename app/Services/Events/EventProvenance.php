<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedItem;
use App\Models\Role;

/**
 * Where an event came from, as the code that must treat it differently asks: whether a feed
 * made it and still keeps it (isFromFeed(), keptByFeed()), whether a standing calendar sync read it
 * in from its schedule's calendar (cameFromCalendarSync()), and whether a schedule's "Hide schedule"
 * in discovery would take it away (isFromSchedule(), the PHP twin of
 * App\Queries\Events\EventConstraints::constrainFromSchedule()). Moved verbatim from
 * App\Models\Event (REFACTOR_PLAN.md P-B); its callers build it with the event
 * (`new EventProvenance($event)`), and the model keeps no delegate for it.
 */
final class EventProvenance
{
    public function __construct(private Event $event) {}

    /**
     * Whether a feed made this event and is still keeping it up to date. Such an event is
     * written by its feed and by its owner, and by nothing else: an inbound calendar sync that
     * rewrote it would look to the feed exactly like the owner editing every field.
     *
     * "Still": import_source says where an event came from and stays for good. Once its feed is
     * removed, or the owner has dismissed it from the feed, it is an event like any other.
     */
    public function isFromFeed(): bool
    {
        return $this->event->import_source === Event::IMPORT_FEED
            && EventFeed::tablesReady()
            && EventFeedItem::where('event_id', $this->event->id)
                ->whereIn('state', [EventFeedItem::STATE_IMPORTED, EventFeedItem::STATE_DECIDE])
                ->exists();
    }

    /** The feed that is keeping this event up to date, for a page that says so. Null for any other event. */
    public function keptByFeed(): ?EventFeed
    {
        if (! $this->event->exists || $this->event->import_source !== Event::IMPORT_FEED || ! EventFeed::tablesReady()) {
            return null;
        }

        return EventFeedItem::where('event_id', $this->event->id)
            ->whereIn('state', [EventFeedItem::STATE_IMPORTED, EventFeedItem::STATE_DECIDE])
            ->with('feed')
            ->first()
            ?->feed;
    }

    /**
     * Whether a standing calendar sync read this event in from its schedule's calendar, so the
     * entry there is the owner's own and this event the copy, not the other way round. Unpublishing
     * or cancelling the copy must not reach back and delete the original (deleting the copy does,
     * only while the schedule pushes its changes to that calendar), and the original must not be
     * created a second time when the copy is published.
     *
     * A one-time import from the same calendar names the same source but always carries a batch
     * (ImportRun), which a standing sync never writes. An event synced before import_source existed
     * (2026-10-04) cannot be told from one made here and pushed out, and answers no.
     */
    public function cameFromCalendarSync(?string $provider = null, ?Role $role = null): bool
    {
        $source = $this->event->import_source;

        if (! in_array($source, Event::CALENDAR_SYNC_SOURCES, true) || $this->event->import_batch !== null) {
            return false;
        }

        if ($provider !== null && $source !== $provider) {
            return false;
        }

        return $role === null || (int) $this->event->creator_role_id === (int) $role->id;
    }

    /**
     * constrainFromSchedule() for one loaded event, over its loaded roles and their pivots: whether
     * a "Hide schedule" of $role would take this event out of discovery. The discovery cards offer
     * that pill only where it would, so the card that was pressed is always one that goes.
     */
    public function isFromSchedule(Role $role): bool
    {
        if ($this->event->creator_role_id) {
            if ((int) $this->event->creator_role_id === (int) $role->id) {
                return true;
            }
        } else {
            $first = $this->event->roles->sortBy(fn ($r) => (int) $r->pivot?->id)->first();

            if ($first && (int) $first->id === (int) $role->id) {
                return true;
            }
        }

        $link = $this->event->roles->first(fn ($r) => (int) $r->id === (int) $role->id);

        return $link
            && in_array($link->type, ['talent', 'venue'], true)
            && $link->pivot
            && ($link->pivot->is_accepted === null || (bool) $link->pivot->is_accepted);
    }
}
