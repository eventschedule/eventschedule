<?php

namespace App\Queries\Schedules;

use App\Models\Event;
use App\Models\Role;
use App\Services\Schedules\ActVideos;
use App\Services\Schedules\VideoUtils;

/**
 * The acts a curator's Videos tab is about: those on its upcoming accepted events that nobody runs
 * (VideoUtils::isPlaceholder()) and that have no video yet, and apart from them the ones it
 * skipped, so a Skip can be taken back. Each act once, under its soonest event.
 */
final class VideoMatcherActs
{
    /** @var array<int, array<string, mixed>> */
    public array $acts = [];

    /** @var array<int, array<string, mixed>> */
    public array $skipped = [];

    public function __construct(private Role $curator) {}

    public function load(): self
    {
        // creatorRole is eager loaded because getGuestUrl() below reads it through
        // getGuestUrlData(); venue and role() both reuse the already loaded roles collection.
        $events = Event::with(['roles', 'creatorRole'])
            ->upcomingOrOngoing()
            ->whereIn('id', function ($query) {
                $query->select('event_id')
                    ->from('event_role')
                    ->where('role_id', $this->curator->id)
                    ->where('is_accepted', true);
            })
            ->orderBy('starts_at')
            ->get();

        $candidates = [];
        foreach ($events as $event) {
            foreach ($event->roles as $act) {
                // An act somebody runs chooses its own videos: EventFanContentController::clearVideos
                // and VideoUtils::canRemoveVideo both refuse it, so offering it here would let a
                // curator attach a video it could never take back off. `'[]'` is a non-empty
                // string, so `! youtube_links` leaves skipped acts out of the first list.
                if ($act->isTalent() && ! $act->isClaimed() && ! isset($candidates[$act->id])
                    && (! $act->youtube_links || $act->youtube_links === ActVideos::SKIPPED)) {
                    $candidates[$act->id] = [$act, $event];
                }
            }
        }

        $owned = array_flip(VideoUtils::ownedActIds(array_keys($candidates)));

        foreach ($candidates as $id => [$act, $event]) {
            if (isset($owned[$id])) {
                continue;
            }

            if ($act->youtube_links === ActVideos::SKIPPED) {
                $this->skipped[] = $this->row($act, $event);
            } else {
                $this->acts[] = $this->row($act, $event);
            }
        }

        return $this;
    }

    /** @return array<string, mixed> */
    private function row(Role $act, Event $event): array
    {
        return [
            'id' => $act->id,
            'name' => $act->name,
            'profile_image_url' => $act->profile_image_url ?: null,
            'event_name' => $event->name,
            // Pretty, not the raw Y-m-d H:i:s: the matcher renders this.
            'event_date' => $event->localStartsAt(true),
            // The booking is what tells a curator which of two identically named acts this is, so
            // the matcher links out to it. The subdomain is passed explicitly because this is a
            // schedule-scoped screen: without it the helper resolves the event's own home
            // schedule, a different tenant.
            'event_url' => $event->getGuestUrl($this->curator->subdomain),
        ];
    }
}
