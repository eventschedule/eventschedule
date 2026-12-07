<?php

namespace App\Services\Marketing;

use App\Models\FederatedEvent;
use App\Models\Role;
use App\Queries\Events\DiscoverableEvents;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * What /search finds: the schedules, the events on this site and the events other sites share with
 * it. Nothing until two letters are typed.
 */
final class SiteSearch
{
    /**
     * @return array{schedules: Collection, events: Collection, networkEvents: Collection}
     */
    public static function find(string $query): array
    {
        $schedules = collect();
        $events = collect();
        $networkEvents = collect();

        if (strlen($query) >= 2) {
            $escapedQuery = str_replace(['%', '_'], ['\\%', '\\_'], $query);

            $excludeCountry = strtolower(trim((string) config('app.search_exclude_country', '')));

            $schedules = Role::where(function ($q) use ($escapedQuery) {
                $q->where('subdomain', 'like', $escapedQuery.'%')
                    ->orWhere('name', 'like', '%'.$escapedQuery.'%')
                    ->orWhere('city', 'like', '%'.$escapedQuery.'%')
                    ->orWhere('short_description', 'like', '%'.$escapedQuery.'%');
            })
                ->where(DiscoverableEvents::publicSchedules())
                // Explicit, because demoContent() below is null-safe by necessity and so no longer
                // filters these rows out as a side effect of NULL propagation, the way the
                // `subdomain != ...` pair it replaced did. A schedule with no subdomain has no
                // guest URL, so a result card for it would link nowhere.
                ->whereNotNull('subdomain')
                ->whereNot(fn ($q) => $q->demoContent())
                // A schedule a platform admin hid from discovery is not suggested here either.
                ->whereNot(fn ($q) => $q->hiddenFromDiscovery())
                ->when($excludeCountry !== '', function ($q) use ($excludeCountry) {
                    // strict: only schedules with a known country other than the excluded one
                    $q->whereNotNull('country_code')
                        ->where('country_code', '!=', '')
                        ->whereRaw('LOWER(country_code) != ?', [$excludeCountry]);
                })
                ->orderBy('name')
                ->limit(12)
                ->get();

            // Spread like the other discovery surfaces. It can never hide a match: the pool is
            // drawn from the SAME LIKE, so a lookup that only one schedule answers still returns
            // every one of its events, just with the near-duplicates moved down the list.
            $events = DiscoveryUtils::spread(
                DiscoveryUtils::candidates(
                    DiscoverableEvents::upcoming()
                        ->where(function ($q) use ($escapedQuery) {
                            $q->where('name', 'like', '%'.$escapedQuery.'%')
                                ->orWhere('short_description', 'like', '%'.$escapedQuery.'%');
                        })
                        ->where('is_hidden_from_discovery', false)
                        // Same order as the homepage wall: dated events from today first, soonest first, then the
                        // recurring series whose starts_at is the date the series BEGAN (already past), then
                        // undated rows. A plain starts_at sort put a weekly night that started last year ahead
                        // of next week's one-offs, contradicting the /search page's own "soonest first".
                        // The id tiebreak makes the spread's pick deterministic when events share a start.
                        ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END, starts_at IS NULL, starts_at ASC, events.id ASC', [Carbon::today()]),
                    12
                ),
                12
            );

            // Events other Event Schedule sites share with this one. They have no schedule row
            // here to be found by, so their schedule's name, venue and city are matched as well:
            // otherwise a search for the schedule itself (its name is the obvious thing to type)
            // finds none of its events. listable() is what /browse shows - approved instance,
            // image fetched, not blocked or past - and the intake already applied the
            // excluded-country policy. Soonest first, like /browse's network section.
            if (config('app.is_nexus')) {
                $networkEvents = FederatedEvent::listable()
                    ->where(function ($q) use ($escapedQuery) {
                        $like = '%'.$escapedQuery.'%';
                        $q->where('name', 'like', $like)
                            ->orWhere('short_description', 'like', $like)
                            ->orWhere('schedule_name', 'like', $like)
                            ->orWhere('venue_name', 'like', $like)
                            ->orWhere('city', 'like', $like);
                    })
                    ->orderBy('next_occurrence_at')
                    ->orderBy('id')
                    ->limit(12)
                    ->get();
            }
        }

        return ['schedules' => $schedules, 'events' => $events, 'networkEvents' => $networkEvents];
    }
}
