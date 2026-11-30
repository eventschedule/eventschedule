<?php

namespace App\View\ScheduleAdmin;

use App\Models\EventFeed;
use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The Feeds tab, and on every other tab the strip's count of feeds and what waits on them. A page
 * view-model of the schedule admin page (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class FeedsTab
{
    public function load(Role $role, $tab): array
    {
        // On every tab, for the strip: whether there is a Feeds tab to show, and how much on it
        // is waiting for somebody. One query of at most ten rows; the counts are kept on the feed
        // by each read. Caught rather than asked about (EventFeed::tablesReady() is a schema
        // query per page view): an install that has the code and has not migrated has no feeds.
        $feeds = collect();
        $feedsCount = 0;
        $feedsWaiting = 0;
        try {
            if ($tab === 'feeds') {
                $feeds = EventFeed::where('role_id', $role->id)
                    ->withCount(['items as events_count' => fn ($query) => $query->whereNotNull('event_id')])
                    ->orderBy('id')
                    ->get()
                    // Counted now, on the one tab that lists them: a draft published from the
                    // event's own form leaves the stored number behind until the next read.
                    ->each(fn (EventFeed $feed) => $feed->recount());
                $feedsCount = $feeds->count();
                $feedsWaiting = (int) ($feeds->sum('waiting_count') + $feeds->sum('decide_count'));
            } else {
                $summary = DB::table('event_feeds')->where('role_id', $role->id)
                    ->selectRaw('COUNT(*) as feeds, COALESCE(SUM(waiting_count + decide_count), 0) as waiting')
                    ->first();
                $feedsCount = (int) $summary->feeds;
                $feedsWaiting = (int) $summary->waiting;
            }
        } catch (QueryException $e) {
            // No table yet.
        }

        return ['feeds' => $feeds, 'feedsCount' => $feedsCount, 'feedsWaiting' => $feedsWaiting];
    }
}
