<?php

namespace App\View\Marketing;

use App\Models\DiscoveryHiddenSchedule;
use App\Models\Event;
use App\Models\FederatedEvent;
use App\Queries\Events\DiscoverableEvents;
use App\Services\Marketing\BrowseWall;
use App\Services\Marketing\DiscoveryWalls;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * The browse page's view-model (DiscoveryController::browse(), marketing/browse): the mixed wall, or
 * the listings of other sites, with what an admin alone is shown. The door reads the address and
 * says who is asking.
 */
final class BrowsePage
{
    /** The most listings the "From other sites" view shows, 24 at a time. */
    public const NETWORK_VIEW_CAP = 192;

    /**
     * Everything marketing.browse reads, keyed.
     *
     * @param  bool  $networkView  "From other sites" was asked for, or is implied by one of its filters
     * @param  string  $federatedInstance  the site's encoded id as it was sent, read or not
     * @param  int  $askedLimit  how many listings the address asks for
     */
    public static function data(bool $isAdmin, bool $networkView, string $federatedCountry, string $federatedLanguage, string $federatedInstance, int $askedLimit): array
    {
        $now = Carbon::now('UTC');

        // Admins also see hidden events so they can restore them. Deliberately NOT spread and
        // NOT widened: this is a moderation list, where demoting an event past the 50th row
        // would put it out of reach of the person whose job is to find it. The mixed wall only.
        $hiddenEvents = $isAdmin && ! $networkView
            ? DiscoverableEvents::upcoming()
                ->where('is_hidden_from_discovery', true)
                ->orderByRaw('starts_at IS NULL, starts_at ASC')
                ->limit(50)
                ->get()
            : collect();

        // And the schedules hidden whole ("Hide schedule"), newest first, each with its Unhide.
        $hiddenSchedules = $isAdmin && ! $networkView
            ? DiscoveryHiddenSchedule::with('role')->latest()->latest('id')->limit(100)->get()->filter(fn ($row) => $row->role !== null)
            : collect();

        // The mixed wall: one poster for each schedule, local and from other sites, soonest first
        // (BrowseWall), the count of what other sites have on, and the next few of theirs.
        [$items, $more, $networkTotal, $teaser] = DiscoveryWalls::browse($now);

        $networkItems = collect();
        $federatedTotal = 0;
        $federatedLimit = BrowseWall::LIMIT;
        $nextHash = null;
        $instanceListing = null;

        if ($networkView) {
            $instanceId = (int) ($federatedInstance !== '' ? UrlUtils::decodeId($federatedInstance) : 0);

            $listings = FederatedEvent::listable()
                ->when($federatedCountry !== '', fn ($q) => $q->where('country_code', $federatedCountry))
                ->when($federatedLanguage !== '', fn ($q) => $q->where('language', $federatedLanguage))
                // Keyed on the raw string, NEVER on the decoded id. decodeId() returns null for an
                // unreadable hash, so when($instanceId) would fall through and serve the whole
                // network as though no site had been asked for. Cast to 0, it matches nothing.
                ->when($federatedInstance !== '', fn ($q) => $q->where('federated_instance_id', $instanceId))
                ->orderBy('next_occurrence_at')
                ->orderBy('id')
                ->limit(BrowseWall::NETWORK_POOL)
                ->get();

            $all = BrowseWall::networkPick($listings, $now);
            $federatedTotal = $all->count();
            // 24 at a time, up to 192: past that a country narrows it better than scrolling.
            $federatedLimit = min(max($askedLimit, BrowseWall::LIMIT), self::NETWORK_VIEW_CAP);
            $federatedLimit -= $federatedLimit % BrowseWall::LIMIT;
            $networkItems = $all->take($federatedLimit)->values();

            // "Show more" lands on the first poster it adds (its link names it), not at the top.
            if ($all->count() > $federatedLimit) {
                $nextHash = UrlUtils::encodeId($all->values()[$federatedLimit]->id);
            }

            if ($federatedInstance !== '') {
                $instanceListing = $listings->first();
            }
        }

        // Structured data names this site's own events only: a listing is another site's page.
        $events = $items->filter(fn ($item) => $item instanceof Event)->values();

        return [
            'events' => $events,
            'networkView' => $networkView,
            'wall' => BrowseWall::build($networkView ? $networkItems : $items, $networkView ? [] : $more, $now),
            'teaser' => $networkView ? null : BrowseWall::build($teaser, [], $now, plain: true),
            'networkTotal' => $networkTotal,
            'nextHash' => $nextHash,
            'instanceListing' => $instanceListing,
            'hidden' => BrowseWall::build($hiddenEvents, [], $now, plain: true),
            'browseAdmin' => $isAdmin,
            'hiddenEvents' => $hiddenEvents,
            'hiddenSchedules' => $hiddenSchedules,
            'federatedTotal' => $federatedTotal,
            'federatedLimit' => $federatedLimit,
            'federatedCountries' => $networkView ? self::federatedFilterValues('country_code') : [],
            'federatedLanguages' => $networkView ? self::federatedFilterValues('language') : [],
            'federatedCountry' => $federatedCountry,
            'federatedLanguage' => $federatedLanguage,
            'federatedInstance' => $federatedInstance,
        ];
    }

    /**
     * Distinct filter values actually present in the federated corpus, so the
     * dropdowns never offer a choice that returns nothing.
     */
    private static function federatedFilterValues(string $column): array
    {
        return FederatedEvent::listable()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }
}
