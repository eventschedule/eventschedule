<?php

namespace App\Queries\Events;

use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the platform shows strangers of everybody's events: the homepage's wall, /browse, /search
 * and /for-talent all start from these queries, so one rule says what may be shown at all. Each
 * caller adds its own hidden-event filter, order and limit.
 */
final class DiscoverableEvents
{
    /**
     * Base query for upcoming, public, non-demo events shown on the homepage Discover, /search
     * and /for-talent. Callers add hidden-state filtering, any text search, ordering and limits.
     *
     * "Upcoming" here is from the start of today (UTC), every series, and anything of a day or
     * longer that is still running. /browse asks a finer question (not ended, to the minute) and
     * asks among() itself.
     */
    public static function upcoming(bool $hiddenSchedulesToo = false): Builder
    {
        return self::among(
            fn (Builder $q) => $q->where(function ($q) {
                $q->where('starts_at', '>=', Carbon::today())
                    ->orWhereNotNull('days_of_week')
                    ->orWhere(function ($q2) {
                        $q2->where('duration', '>=', 24)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [Carbon::today()]);
                    });
            }),
            $hiddenSchedulesToo
        );
    }

    /**
     * all(), of the events $when keeps. $when may ask about an event's own columns only.
     *
     * Asked in two steps. Most of all()'s rules are about an event's schedules, and in one query
     * MySQL works them out from the schedules' side, for every event there has ever been: six times
     * as long as finding the few that are still to come first and asking about those (2026-12-31).
     *
     * @param  \Closure(Builder<Event>): Builder<Event>  $when
     * @return Builder<Event>
     */
    public static function among(\Closure $when, bool $hiddenSchedulesToo = false): Builder
    {
        $ids = $when(self::open(Event::query()))->toBase()->pluck('events.id')->all();

        return self::all($hiddenSchedulesToo)->whereIntegerInRaw('events.id', $ids);
    }

    /**
     * What an event's own columns must say before anything asks about its schedules.
     *
     * @param  Builder<Event>  $events
     * @return Builder<Event>
     */
    private static function open(Builder $events): Builder
    {
        return $events
            ->where('is_private', false)
            ->where('is_draft', false)
            ->where('is_cancelled', false)
            // A save keeps a password only on an unlisted event now, but older rows carry one while
            // listed, and every card here shows the event's name and flyer to anyone. /search
            // matches on its short description too.
            ->notPasswordProtected();
    }

    /**
     * Which events the platform's discovery surfaces may show at all, whenever they are on:
     * public, accepted by a listed schedule, not demo content, not a likely test and not from a
     * schedule a platform admin has hidden. Every caller adds its own rule about time.
     *
     * $hiddenSchedulesToo keeps a hidden schedule's events, for the one caller that has to count
     * them: the notice that says how many a "Hide schedule" took out.
     *
     * @return Builder<Event>
     */
    public static function all(bool $hiddenSchedulesToo = false): Builder
    {
        $excludeCountry = strtolower(trim((string) config('app.search_exclude_country', '')));
        $publicScheduleFilter = self::publicSchedules();

        // creatorRole: every card renders the date in its own schedule's timezone.
        //
        // roles is ordered explicitly because the relation has no ordering of its own, and three
        // things read its FIRST element: getViewableRole() (the name and city on the card),
        // getGuestUrlData() via role()/venue (the card's href and the url in the ItemList JSON-LD)
        // and DiscoveryUtils::scheduleKey() (the schedule an event is counted against, on every surface).
        //
        // event_role.id, NOT roles.id. It is attachment order, which is what the unordered query
        // was already returning in practice - the join drives off the event_id index, whose leaves
        // are (event_id, PK) - so pinning it keeps serving the URLs production already serves.
        // roles.id would pin a DIFFERENT order: the schedule that registered earliest would take
        // the credit on every event it touches, so a venue from 2024 would out-rank every act it
        // books. withPivot('id') already selects the column, so this costs no extra read, and it
        // avoids the filesort that ordering by roles.id forces over the joined result.
        //
        // Scoped to discovery rather than added to Event::roles(), which guest pages, graphics and
        // emails all read. The sitemap deliberately keeps the natural order for the same reason.
        return self::open(Event::with(['roles' => fn ($q) => $q->orderBy('event_role.id'), 'creatorRole']))
            // Only surface events a public schedule has actually accepted (is_accepted = true).
            // Pending (null) or rejected (false) curator associations stay out of discovery,
            // matching the guest portal, which never shows un-accepted events for a schedule.
            ->whereHas('roles', function ($q) use ($publicScheduleFilter) {
                $publicScheduleFilter($q);
                $q->where('event_role.is_accepted', true);
            })
            // Keep demo content out of the public showcase. See Role::scopeDemoContent() for why
            // that is a wider question than the subdomain shapes this used to test.
            //
            // Note this drops an event if ANY attached schedule is demo, where
            // SitemapQueries::eventQuery() instead binds its demo check to the same pivot row as
            // is_accepted, so a real schedule's event survives a demo curator picking it up. The
            // stricter rule here is what actually removes the reported "Wine & Jazz Evening", whose
            // only schedules are demo ones - but widening the predicate widens that exposure, so
            // the asymmetry is deliberate rather than overlooked.
            ->whereDoesntHave('roles', fn ($r) => $r->demoContent())
            // Keep throwaway "test" events (and events under "test"-named schedules) out too.
            ->excludeLikelyTest()
            // And every event FROM a schedule a platform admin hid with "Hide schedule": the ones
            // it owns and the ones it is on as a talent or venue, never a curator's listings
            // (EventConstraints::constrainFromSchedule() says why).
            ->unless($hiddenSchedulesToo, fn ($q) => EventConstraints::constrainNotOnHiddenSchedule($q))
            ->when($excludeCountry !== '', function ($q) use ($excludeCountry) {
                // strict: require at least one schedule with a known country, and exclude events
                // linked to any schedule in the configured country
                $q->whereHas('roles', function ($r) {
                    $r->whereNotNull('country_code')->where('country_code', '!=', '');
                })
                    ->whereDoesntHave('roles', function ($r) use ($excludeCountry) {
                        $r->whereRaw('LOWER(country_code) = ?', [$excludeCountry]);
                    });
            });
    }

    /**
     * Closure constraining a Role query to publicly listed, claimed, verified schedules.
     */
    public static function publicSchedules(): \Closure
    {
        return function ($q) {
            $q->where(function ($query) {
                $query->where(function ($q) {
                    $q->whereNotNull('email')
                        ->whereNotNull('email_verified_at');
                })->orWhere(function ($q) {
                    $q->whereNotNull('phone')
                        ->whereNotNull('phone_verified_at');
                });
            })
                ->where('is_deleted', false)
                ->where('is_unlisted', false)
                ->whereNotNull('user_id');
        };
    }
}
