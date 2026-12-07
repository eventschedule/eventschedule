<?php

namespace App\Services\Sitemap;

use App\Models\BlogPost;
use App\Models\Role;
use App\Queries\Sitemap\SitemapQueries;
use App\View\SitemapXml;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * The entries of one sitemap, written as they are read: each method is handed the rows to cover and
 * a callable that takes the next piece of XML, so nothing is ever held in full.
 */
final class SitemapEntries
{
    private readonly CollapsedEvents $collapsed;

    public function __construct(
        private readonly SitemapQueries $queries,
        private readonly SitemapScope $scope,
    ) {
        $this->collapsed = new CollapsedEvents($queries, $scope);
    }

    /**
     * One schedule and its events, in that order.
     *
     * No sub-schedules: a sub-schedule page canonicalizes to the schedule root, so listing it
     * submitted a URL that names another as the page to index (109 of them, in production).
     *
     * Deliberately SitemapQueries::eventQuery(false): the discovery flags say "do not surface this from OUR
     * listings", and a schedule's own sitemap on its own host is the owner's listing, not ours.
     */
    public function schedule(Role $role, string $url, callable $write): void
    {
        $cap = SitemapSections::urlsPerFile();
        $written = 0;

        $write(SitemapXml::urlNode($url, $role->updated_at));
        $written++;

        // Same shape as SitemapQueries::eventQuery()'s acceptance check, narrowed to this schedule. A closure,
        // because the collapse needs the same rows as a separate query.
        $eligible = fn () => $this->queries->eventQuery(false)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('event_role')
                ->whereColumn('event_role.event_id', 'events.id')
                ->where('event_role.role_id', $role->id)
                ->where('event_role.is_accepted', true));

        // An event listed on several schedules is canonical on only one of them, and this sitemap
        // lists it only when that one is this schedule. Checking the host alone was not enough: on
        // selfhost every schedule shares one host, so each schedule's sitemap listed the canonicals
        // of every event it had accepted.
        $homeAllowed = fn (Role $home) => $home->is($role);

        // Not cached, unlike the global map: one schedule's instances are few, and this sitemap is
        // one request rather than pages that have to agree.
        $winners = $this->collapsed->winners($eligible, $homeAllowed);

        $this->queries->withListingColumns($eligible())
            ->chunkByIdDesc(SitemapQueries::HYDRATE_CHUNK, function ($events) use ($write, $cap, $winners, $homeAllowed, &$written) {
                foreach ($events as $event) {
                    if ($written >= $cap) {
                        return false;
                    }

                    if ($this->collapsed->foldsAway($event, $winners)) {
                        continue;
                    }

                    $loc = $this->scope->eventLoc($event, $homeAllowed);

                    if (! $loc) {
                        continue;
                    }

                    $write(SitemapXml::urlNode($loc, $event->updated_at));
                    $written++;
                }
            });

        if ($written >= $cap) {
            // Never silently truncate: a schedule this large needs the paginated treatment the
            // global sitemap gets, and this is the signal to go build it.
            Log::warning('sitemap: schedule '.$role->subdomain.' hit the '.$cap.'-URL cap and was truncated');
        }
    }

    public function blog(array $range, callable $write): void
    {
        if (! Route::has('blog.show')) {
            return;
        }

        // The blog's section pages, once: on the page whose lower edge is open, which is exactly
        // one of them (SitemapSections::pageRanges()). A section is a page of its own from SECTION_MIN_POSTS
        // posts; blog/index keeps a thinner one out of the index, so it is not listed here either.
        if ($range['min'] === null && Route::has('blog.category')) {
            $perSection = BlogPost::published()->selectRaw('category, count(*) as posts')->groupBy('category')->pluck('posts', 'category');

            foreach (array_keys(BlogPost::CATEGORIES) as $section) {
                if (($perSection[$section] ?? 0) >= BlogPost::SECTION_MIN_POSTS) {
                    $write(SitemapXml::urlNode(route('blog.category', $section)));
                }
            }
        }

        $this->queries->applyRange($this->queries->blogQuery(), $range)
            ->orderBy('id')
            ->chunkById(SitemapQueries::HYDRATE_CHUNK, function ($posts) use ($write) {
                foreach ($posts as $post) {
                    $write(SitemapXml::urlNode(route('blog.show', $post->slug), SitemapSections::blogLastmod($post)));
                }
            });
    }

    public function schedules(array $range, callable $write): void
    {
        // Every column read by Role::getCanonicalUrl() -> getGuestUrl() / isClaimed() /
        // servesOnCustomDomain() must be listed here. A column that is read but not selected reads
        // as null instead of raising, so omissions fail silently. Indexability needs no columns:
        // SitemapQueries::discoverableScheduleQuery() decides it in SQL.
        //
        // No sub-schedules. Their pages canonicalize to the schedule root, so every one listed was
        // a URL naming another as the page to index - 109 of them, in production.
        $this->queries->applyRange($this->queries->discoverableScheduleQuery(), $range)
            ->select([
                'id', 'subdomain', 'user_id', 'email_verified_at', 'phone_verified_at',
                'custom_domain', 'custom_domain_mode', 'custom_domain_status', 'updated_at',
            ])
            ->orderBy('id')
            ->chunkById(SitemapQueries::HYDRATE_CHUNK, function ($roles) use ($write) {
                foreach ($roles as $role) {
                    $url = $role->getCanonicalUrl();

                    if (! $url || ! $this->scope->isListable($url) || ! $this->scope->isTenantUrl($url)) {
                        continue;
                    }

                    $write(SitemapXml::urlNode($url, $role->updated_at));
                }
            });
    }

    public function events(array $range, callable $write): void
    {
        $skipped = 0;

        // Over every eligible event, not just this page's range: the instances of one slug are
        // spread across pages, and each page has to agree on which one is listed.
        $winners = $this->collapsed->globalWinners();

        $this->queries->withListingColumns($this->queries->applyRange($this->queries->discoverableEventQuery(), $range))
            ->chunkByIdDesc(SitemapQueries::HYDRATE_CHUNK, function ($events) use ($write, $winners, &$skipped) {
                foreach ($events as $event) {
                    if ($this->collapsed->foldsAway($event, $winners)) {
                        continue;
                    }

                    $loc = $this->scope->eventLoc($event, CollapsedEvents::listedGlobally(...));

                    if (! $loc) {
                        $skipped++;

                        continue;
                    }

                    $write(SitemapXml::urlNode($loc, $event->updated_at));
                }
            });

        if ($skipped) {
            Log::info('sitemap: skipped '.$skipped.' events with no routable, indexable or in-scope URL');
        }
    }
}
