<?php

namespace App\Services\Sitemap;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Sitemap\SitemapQueries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Which of the events that share a name and a schedule a sitemap lists: one of them.
 */
final class CollapsedEvents
{
    /**
     * GuestEventLookup::getEvent()'s "upcoming" test for a bare slug, bound to [now less a day, now]: the
     * instance a bare /{slug} shows is the next one it passes, else the latest. See winners().
     */
    private const UPCOMING = '(events.starts_at >= ? OR (events.duration >= 24 AND DATE_ADD(events.starts_at, INTERVAL events.duration HOUR) >= ?))';

    public function __construct(
        private readonly SitemapQueries $queries,
        private readonly SitemapScope $scope,
    ) {}

    /**
     * Which instance of each one-off event the sitemap lists: one URL per (creator, slug).
     *
     * Google Calendar sync imports a recurring series with singleEvents (GoogleCalendarService),
     * so every occurrence arrives as a one-off row of its own sharing a slug: one schedule put
     * 3,090 of the 4,441 event URLs in the sitemap, 404 of them a single slug. Each row keeps its
     * page; the sitemap lists one - the one a bare /{slug} shows (GuestEventLookup::getEvent()), which is
     * the next upcoming instance, else the latest. A recurring series is a single row already, and
     * an event with no creator, or another creator's, is never folded into a group.
     *
     * One GROUP BY over the same rows the listing walks, once per map, and only groups of two or
     * more come back, so the map is as small as the problem. The winner's id is packed behind
     * its starts_at - CONCAT(starts_at, LPAD(id, 20, '0')) orders by time, then by id - so an exact
     * tie resolves the same way on every page of the sitemap, not to whichever row a page saw first.
     *
     * That instance is only the preferred one. Whether a row is listed is SitemapScope::eventLoc()'s call, and it
     * reads each row's own schedules: an act that accepted only next week's instance makes that one
     * canonical on the act, so the venue's own sitemap refused it and an unlisted act kept it out of
     * ours - and with every sibling folded into it, the whole event went unlisted. So the preferred
     * instances are checked with the listing's own rule, and a group whose preferred instance fails
     * lists the first of its members, in the same order, that passes. When none does the preferred
     * id stays, and nothing is listed: no instance of that event belongs in this sitemap.
     *
     * @param  callable(): Builder  $eligible  a fresh query over the rows the listing walks
     * @param  callable(Role): bool  $homeAllowed  the listing's own rule for the home, as SitemapScope::eventLoc() applies it
     * @return array<string, int> collapseKey() => the id of the instance to list
     */
    public function winners(callable $eligible, callable $homeAllowed): array
    {
        $now = $this->queries->now;
        $upcoming = self::UPCOMING;
        $bindings = [$now->copy()->subDay()->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s')];
        $packed = "CONCAT(events.starts_at, LPAD(events.id, 20, '0'))";

        $rows = $eligible()
            ->whereNull('events.days_of_week')
            ->whereNotNull('events.creator_role_id')
            ->groupBy('events.creator_role_id', 'events.slug')
            ->havingRaw('COUNT(*) > 1')
            ->selectRaw(
                "events.creator_role_id, events.slug, COALESCE(MIN(CASE WHEN {$upcoming} THEN {$packed} END), MAX({$packed})) AS pick",
                $bindings
            )
            ->toBase()
            ->get();

        $winners = [];
        $groups = [];

        foreach ($rows as $row) {
            $key = self::collapseKey($row->creator_role_id, $row->slug);
            $winners[$key] = (int) substr($row->pick, -20);
            $groups[$key] = [$row->creator_role_id, $row->slug];
        }

        // The groups whose preferred instance the listing would refuse. The listing's own columns
        // and eager loads, so no per-row queries (demoOwnerId() is memoized).
        $refused = [];

        foreach (array_chunk($winners, SitemapQueries::HYDRATE_CHUNK, true) as $chunk) {
            $listed = $this->queries->withListingColumns($eligible())
                ->whereIn('events.id', array_values($chunk))
                ->get()
                ->filter(fn (Event $event) => $this->scope->eventLoc($event, $homeAllowed) !== null)
                ->keyBy(fn (Event $event) => (int) $event->id);

            foreach ($chunk as $key => $id) {
                if (! $listed->has($id)) {
                    $refused[$key] = $groups[$key];
                }
            }
        }

        // Their members, most preferred first: the order the pick above packs - upcoming instances
        // soonest first, then the rest latest first, the id breaking a tie the same way.
        foreach (array_chunk($refused, SitemapQueries::HYDRATE_CHUNK, true) as $unresolved) {
            $members = $this->queries->withListingColumns($eligible())
                ->whereNull('events.days_of_week')
                ->whereIn('events.creator_role_id', array_unique(array_column($unresolved, 0)))
                ->whereIn('events.slug', array_unique(array_column($unresolved, 1)))
                ->orderByRaw("CASE WHEN {$upcoming} THEN 0 ELSE 1 END", $bindings)
                ->orderByRaw("CASE WHEN {$upcoming} THEN events.starts_at END", $bindings)
                ->orderByRaw("CASE WHEN {$upcoming} THEN events.id END", $bindings)
                ->orderByDesc('events.starts_at')
                ->orderByDesc('events.id')
                ->lazy(SitemapQueries::HYDRATE_CHUNK);

            foreach ($members as $event) {
                // The two IN lists cross, so a row may belong to another group, or to none.
                $key = self::collapseKey($event->creator_role_id, $event->slug);

                if (! isset($unresolved[$key]) || $this->scope->eventLoc($event, $homeAllowed) === null) {
                    continue;
                }

                $winners[$key] = (int) $event->id;
                unset($unresolved[$key]);

                if (! $unresolved) {
                    break;
                }
            }
        }

        return $winners;
    }

    /**
     * winners() for the global sitemap, cached.
     *
     * Every events-N page needs the whole map, and working it out now hydrates rows, so it is done
     * once per cache period rather than once per page - which also keeps the pages of one crawl in
     * agreement. Under its own key, with the section list's TTLs: folding it into that entry would
     * change the shape of an entry a stale cache still serves after a deploy. A stale map can only
     * list another instance of a group, or leave one out for a while when its chosen instance has
     * since gone. The per-schedule sitemap is one request, and works its map out every time.
     *
     * A cache store that fails costs the cache, never the sitemap: the map is worked out directly.
     *
     * @return array<string, int>
     */
    public function globalWinners(): array
    {
        $compute = fn () => $this->winners(
            fn () => $this->queries->discoverableEventQuery(),
            self::listedGlobally(...)
        );

        try {
            return Cache::flexible(
                'sitemap:collapse:'.config('app.url'),
                [SitemapSections::CACHE_SECONDS, SitemapSections::CACHE_STALE_SECONDS],
                $compute
            );
        } catch (\Throwable $e) {
            report($e);

            return $compute();
        }
    }

    /** Whether $event is an instance winners() folded into another. */
    public function foldsAway(Event $event, array $winners): bool
    {
        // The same rows the GROUP BY took: days_of_week IS NULL, creator_role_id IS NOT NULL.
        if ($event->days_of_week !== null || ! $event->creator_role_id) {
            return false;
        }

        $winner = $winners[self::collapseKey($event->creator_role_id, $event->slug)] ?? null;

        return $winner !== null && $winner !== (int) $event->id;
    }

    /**
     * The global sitemap's rule for an event's home: an unlisted one keeps its events out of OUR
     * listing, as it keeps itself out of SitemapQueries::discoverableScheduleQuery(). The per-schedule sitemap has
     * no such rule.
     */
    public static function listedGlobally(Role $home): bool
    {
        return ! $home->is_unlisted;
    }

    /**
     * Lower-cased because MySQL grouped the slugs case-insensitively. Only ever finer than the
     * collation, so a mismatch can leave an instance listed, never drop the one that was picked.
     */
    private static function collapseKey($creatorRoleId, ?string $slug): string
    {
        return $creatorRoleId.'|'.mb_strtolower((string) $slug);
    }
}
