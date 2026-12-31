<?php

namespace App\Services\Marketing;

use App\Models\Event;
use App\Models\FederatedEvent;
use App\Queries\Events\DiscoverableEvents;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which events stand on the marketing site's walls: the homepage's, /browse's and the rail on
 * /for-talent. What may stand there at all is DiscoverableEvents; how /browse's are picked and laid
 * out is BrowseWall. The homepage's and /browse's choices are kept (KeptList) as ids, and each
 * visitor's page reads those rows again through the same rules.
 */
final class DiscoveryWalls
{
    /** Listings from other sites shown after the mixed wall, beside "See all". */
    public const NETWORK_TEASER = 6;

    /**
     * The real events on the homepage, which its structured data lists too.
     *
     * Chosen from what /browse chooses from, dated events that have not ended and every series at its
     * next date, and then by StreetPick, which asks more of an event than /browse does: a poster of
     * its own, a title that is an event, an account that has been here a while. ONE event for each
     * schedule, as on /browse. A short list is this page's honest state, and with fewer than
     * HomeStreet::FEWEST the section is not there at all.
     *
     * What is chosen is kept, and read again for each page: an event that was hidden, cancelled, made
     * private, given a password or deleted since, or is over, is not on it.
     */
    public static function home(): Collection
    {
        $now = Carbon::now('UTC');
        $listed = fn (Builder $events) => $events
            ->where('is_hidden_from_discovery', false)
            ->whereNotNull('flyer_image_url')
            ->where('flyer_image_url', '!=', '');

        $chosen = KeptList::read(self::wallCacheKey(), fn () => [
            'ids' => StreetPick::pick(self::dated($listed, $now)->concat(self::series($listed)), $now)->pluck('id')->all(),
        ]);

        return self::again($listed, $chosen['ids'])->filter(fn (Event $event) => BrowseWall::next($event, $now) !== null)->values();
    }

    /**
     * The chosen events as they are now, in the order they were chosen, without those the rules no
     * longer let through.
     *
     * @param  \Closure(Builder<Event>): Builder<Event>  $listed
     * @param  list<int>  $ids
     * @return Collection<int, Event>
     */
    private static function again(\Closure $listed, array $ids): Collection
    {
        $place = array_flip($ids);

        return $ids
            ? $listed(DiscoverableEvents::all())->whereIntegerInRaw('events.id', $ids)->get()->sortBy(fn (Event $event) => $place[$event->id])
            : collect();
    }

    /**
     * The dated half of a pool: events that have not ended, a few for each owning schedule, what is
     * running now first and then by start.
     *
     * @param  \Closure(Builder<Event>): Builder<Event>  $listed  what else the page asks of an event
     */
    private static function dated(\Closure $listed, Carbon $now): Collection
    {
        $at = $now->format('Y-m-d H:i:s');

        $notEnded = fn (Builder $q) => $q
            ->whereNull('days_of_week')
            // Nothing longer than MAX_RUN_DAYS stands here, so nothing older can still be on. A day
            // to spare: this only saves reading every past event for the line after it.
            ->where('starts_at', '>=', $now->copy()->subDays(BrowseWall::MAX_RUN_DAYS + 1)->format('Y-m-d H:i:s'))
            ->whereRaw(
                'DATE_ADD(starts_at, INTERVAL ROUND(IF(duration IS NULL OR duration <= 0, ?, duration) * 60) MINUTE) >= ?',
                [BrowseWall::NO_LENGTH_HOURS, $at]
            )
            ->where(fn ($q) => $q->whereNull('duration')->orWhere('duration', '<=', BrowseWall::MAX_RUN_DAYS * 24));

        return DiscoveryUtils::candidates(
            $listed(DiscoverableEvents::among($notEnded))->orderByRaw('GREATEST(starts_at, ?) ASC, events.id ASC', [$at]),
            BrowseWall::LIMIT,
            1
        );
    }

    /**
     * The other half: every series, because when one is next on cannot be asked of SQL.
     *
     * @param  \Closure(Builder<Event>): Builder<Event>  $listed
     */
    private static function series(\Closure $listed): Collection
    {
        $newest = $listed(DiscoverableEvents::among(fn (Builder $q) => $q->whereNotNull('days_of_week')))->orderByDesc('events.id');

        // Which ones first: sorting whole rows, descriptions and all, is most of the time otherwise.
        $ids = (clone $newest)->toBase()->limit(BrowseWall::SERIES)->pluck('events.id')->all();

        return $newest->whereIntegerInRaw('events.id', $ids)->get();
    }

    /**
     * The proof rail on /for-talent.
     */
    public static function talent()
    {
        // Real upcoming shows from talent schedules, used as the page's proof
        // rail. Same visibility rules as /browse and the homepage: only events
        // whose card resolves to a real image, so no placeholder ever ships.
        // The section hides itself entirely when this comes back empty - it is
        // never padded with demo flyers, which would read as fake proof. Spread
        // across schedules for the same reason: a rail of one schedule's dates
        // proves less than a rail of several. Note the quota is keyed on the
        // schedule the card credits, which for an act playing a claimed venue can
        // be the VENUE, so this spreads rooms as readily as acts. The view wants 8
        // or 4 exactly, so the spread has to reorder rather than drop or the rail
        // can fall through a threshold.
        return DiscoveryUtils::spread(
            DiscoveryUtils::candidates(
                DiscoverableEvents::upcoming()
                    ->where('is_hidden_from_discovery', false)
                    ->whereHas('roles', function ($r) {
                        $r->where('roles.type', 'talent');
                    })
                    ->where(function ($sub) {
                        $sub->where(function ($f) {
                            $f->whereNotNull('flyer_image_url')
                                ->where('flyer_image_url', '!=', '');
                        })
                            ->orWhereHas('roles', function ($r) {
                                $r->where('roles.type', 'talent')
                                    ->whereNotNull('roles.profile_image_url')
                                    ->where('roles.profile_image_url', '!=', '');
                            });
                    })
                    ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END, starts_at IS NULL, starts_at ASC, events.id ASC', [Carbon::today()]),
                8
            ),
            8
        );
    }

    /**
     * What /browse's mixed wall is made of: local events and listings from other sites, one for
     * each schedule (BrowseWall::pickMixed(), at most BrowseWall::NETWORK_CAP from other sites),
     * the schedules among the local ones that have more, the count of listings other sites have
     * on, and the next few of theirs that are not on the wall.
     *
     * Two reads make the local pool. Dated events that have not ended, a few per owning schedule
     * (DiscoveryUtils::candidates()), in the order they are on: what is running now first, then
     * by start. And every series, because when a series is next on cannot be asked of SQL - the
     * rhythm, the skipped dates and the end of the run are Event::nextOccurrenceFrom()'s.
     * Listings come from FederatedEvent::listable(), and when each is next on is worked out from
     * its own dates (BrowseWall::nextListing()).
     *
     * "Not ended" is in the SQL, before the pool is cut, on purpose. Chosen afterwards, a studio
     * with three classes already over today had no row left in its three places, and was off the
     * wall with one on tonight. It is start plus length, and SIX HOURS for an event with no
     * length recorded, which is BrowseWall::NO_LENGTH_HOURS: the two must agree, or the pool
     * holds rows the pick then throws away.
     * An event that runs longer than BrowseWall::MAX_RUN_DAYS is left out in the same place, for
     * the same reason.
     *
     * Only events whose poster shows a picture (own flyer, or a talent/venue schedule's profile
     * photo); a listing always has one. The FAQ on the page describes these rules, so keep the two
     * in step.
     *
     * What is chosen is kept as ids, like the homepage's. Each request reads those rows again
     * through the same visibility rules (listable() for a listing, so an admin's Hide is immediate)
     * and picks again, so an event that has ended or been unpublished since is gone at once, and only
     * a NEW event waits for the next list.
     *
     * @return array{0: Collection, 1: array<string, bool>, 2: int, 3: Collection}
     */
    public static function browse(Carbon $now): array
    {
        $listed = fn (Builder $events) => $events
            ->where('is_hidden_from_discovery', false)
            ->where(function ($sub) {
                $sub->where(function ($f) {
                    $f->whereNotNull('flyer_image_url')
                        ->where('flyer_image_url', '!=', '');
                })
                    ->orWhereHas('roles', function ($r) {
                        $r->whereIn('roles.type', ['talent', 'venue'])
                            ->whereNotNull('roles.profile_image_url')
                            ->where('roles.profile_image_url', '!=', '');
                    });
            });

        $chosen = KeptList::read(self::browseCacheKey(), function () use ($listed, $now) {
            $dated = self::dated($listed, $now);
            $series = self::series($listed);

            $listings = FederatedEvent::listable()
                ->orderBy('next_occurrence_at')
                ->orderBy('id')
                ->limit(BrowseWall::NETWORK_POOL)
                ->get();

            $pool = $dated->concat($series);
            $picked = BrowseWall::pickMixed($pool, $listings, BrowseWall::LIMIT, BrowseWall::NETWORK_CAP, $now);
            $local = $picked->filter(fn ($item) => $item instanceof Event)->values();
            $remote = $picked->filter(fn ($item) => $item instanceof FederatedEvent)->pluck('id')->all();
            $network = BrowseWall::networkPick($listings, $now);

            return [
                'ids' => $local->pluck('id')->all(),
                'remote' => $remote,
                'more' => BrowseWall::schedulesWithMore($pool, $local, $now),
                'network_total' => $network->count(),
                'teaser' => $network->reject(fn ($listing) => in_array($listing->id, $remote, true))
                    ->take(self::NETWORK_TEASER)->pluck('id')->values()->all(),
            ];
        });

        $events = self::again($listed, $chosen['ids']);
        // The wall's listings and the next few after it, in one read.
        $remoteIds = array_merge($chosen['remote'], $chosen['teaser']);
        $read = $remoteIds ? FederatedEvent::listable()->whereIn('id', $remoteIds)->get() : collect();
        $listings = $read->whereIn('id', $chosen['remote'])->values();
        $teaser = BrowseWall::networkPick($read->whereIn('id', $chosen['teaser'])->values(), $now);

        return [
            BrowseWall::pickMixed($events, $listings, BrowseWall::LIMIT, BrowseWall::NETWORK_CAP, $now),
            $chosen['more'],
            $chosen['network_total'],
            $teaser,
        ];
    }

    /**
     * The key home()'s choice is kept under. browse()'s is built on it.
     *
     * Per app URL: a white-label nexus install shares this process's cache store on the hosted
     * deploy and must never be served another install's wall. And v2 for its shape: while a deploy
     * rolls out, the code before it reads the same store, and is given nothing it cannot read.
     */
    public static function wallCacheKey(): string
    {
        return 'marketing.wall.v2.'.md5((string) config('app.url'));
    }

    public static function browseCacheKey(): string
    {
        return self::wallCacheKey().'.browse';
    }

    /**
     * Somebody published, changed or took down an event: both lists are made again, and nobody
     * waits for them. Called from the hooks of a schedule and an event (Event::WALL_CACHE_FIELDS).
     */
    public static function outdate(): void
    {
        KeptList::outdate(self::wallCacheKey());
        KeptList::outdate(self::browseCacheKey());
    }

    /**
     * Both lists are thrown away, and the next page waits for its own. For the admin's Hide and
     * Unhide, whose button stands ON these pages: an old list has no place for an event that was
     * hidden, so Unhide would seem to have done nothing.
     */
    public static function forget(): void
    {
        KeptList::forget(self::wallCacheKey());
        KeptList::forget(self::browseCacheKey());
    }
}
