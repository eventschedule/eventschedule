<?php

namespace App\Services\Sitemap;

use App\Models\BlogPost;
use App\Queries\Sitemap\SitemapQueries;
use App\View\SitemapXml;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * How the sitemap is divided: its child documents, and for the paginated ones the rows each covers.
 */
final class SitemapSections
{
    /** Rows read at once while computing page ranges. Only ids and timestamps are read. */
    private const SCAN_CHUNK = 1000;

    public const CACHE_SECONDS = 3600;

    /** How long a stale section list may still be served while it refreshes in the background. */
    public const CACHE_STALE_SECONDS = 7200;

    /**
     * 2000-01-01. Anything older is a build artifact rather than a real edit: reproducible-build
     * images rewrite every file mtime to a fixed epoch. See staticLastmodFallback().
     */
    private const MIN_PLAUSIBLE_MTIME = 946684800;

    /** The section list, once worked out. */
    private ?array $sections = null;

    private ?string $staticLastmod = null;

    public function __construct(private readonly SitemapQueries $queries) {}

    /**
     * The child sitemaps, and for the paginated ones the id range each page covers.
     *
     * This is the single source of truth: the index lists exactly these and a child refuses
     * anything absent, so the two can never disagree.
     */
    public function all(): array
    {
        if ($this->sections !== null) {
            return $this->sections;
        }

        // Always present, needs no database, and keeps the index from ever being empty.
        $static = [['name' => 'pages', 'lastmod' => $this->staticLastmod()]];

        try {
            // flexible(), not remember(): building the ranges walks every id in each source, so a
            // stampede when the entry expires would mean several concurrent full scans while a
            // crawler pulls children in parallel. This serves the stale list immediately and
            // refreshes once, in the background, under a lock.
            $dynamic = Cache::flexible(
                'sitemap:sections:'.config('app.url'),
                [self::CACHE_SECONDS, self::CACHE_STALE_SECONDS],
                fn () => $this->dynamicSections()
            );

            return $this->sections = array_merge($static, $dynamic);
        } catch (\Throwable $e) {
            // This runs BEFORE streaming starts, so an exception here would be an uncaught 500 -
            // the exact failure SitemapController exists to prevent. The try must cover the cache
            // call itself, not just its callback: on an install whose database is not migrated
            // the cache store lookup throws before the callback ever runs.
            report($e);

            return $this->sections = $static;
        }
    }

    private function dynamicSections(): array
    {
        $sections = [];

        // Blog routes are registered conditionally (routes/web/hosted-guest.php, routes/web/blog.php), so route() would throw where
        // they are absent.
        if (Route::has('blog.show')) {
            $sections = array_merge($sections, $this->namedRanges(
                'blog',
                $this->pageRanges($this->queries->blogQuery(), 'asc', fn ($post) => self::blogLastmod($post))
            ));
        }

        // One URL per schedule. Sub-schedules are not listed (see SitemapEntries::schedule()), so a schedule
        // no longer weighs one URL per sub-schedule.
        $sections = array_merge($sections, $this->namedRanges('schedules', $this->pageRanges(
            $this->queries->discoverableScheduleQuery()->select(['id', 'updated_at']),
            'asc',
            fn ($role) => $role->updated_at
        )));

        // Descending, so sitemap-events-1.xml holds the events crawlers care about most.
        $sections = array_merge($sections, $this->namedRanges('events', $this->pageRanges(
            $this->queries->discoverableEventQuery()->select(['id', 'updated_at']),
            'desc',
            fn ($event) => $event->updated_at
        )));

        return $sections;
    }

    private function namedRanges(string $name, array $ranges): array
    {
        return collect($ranges)
            ->map(fn ($range, $i) => array_merge($range, ['name' => $name.'-'.($i + 1)]))
            ->all();
    }

    /**
     * Split a source into pages of at most urlsPerFile URLs, returning the id range each page
     * covers plus its newest timestamp.
     *
     * Ranges rather than LIMIT/OFFSET: each child is a separate HTTP request, minutes or hours
     * apart, so with offsets any row inserted or deleted in between shifts every later page and
     * rows get emitted twice or skipped entirely. Events are ordered by descending id, so every
     * insert lands at the front and the drift is continuous. A keyset range is stable against
     * that, and it also stops deep pages re-scanning everything they skip.
     *
     * Only ids and timestamps are read, one SCAN_CHUNK at a time, so this stays memory-flat.
     *
     * Every row counts as one URL. A page can end up listing fewer - an event whose canonical is on
     * a host this sitemap may not carry is skipped, and so is a collapsed instance (see
     * CollapsedEvents) - which keeps it under the cap either way.
     */
    private function pageRanges($query, string $direction, ?callable $stamp = null): array
    {
        $perFile = self::urlsPerFile();
        $rows = $direction === 'desc'
            ? $query->lazyByIdDesc(self::SCAN_CHUNK)
            : $query->lazyById(self::SCAN_CHUNK);

        $ranges = [];
        $page = null;

        foreach ($rows as $row) {
            if ($page && $perFile < $page['urls'] + 1) {
                $ranges[] = $page;
                $page = null;
            }

            if (! $page) {
                $page = ['min' => $row->id, 'max' => $row->id, 'urls' => 0, 'lastmod' => null];
            }

            $page['min'] = min($page['min'], $row->id);
            $page['max'] = max($page['max'], $row->id);
            $page['urls']++;
            $page['lastmod'] = $this->newest($page['lastmod'], $stamp ? $stamp($row) : null);
        }

        if ($page) {
            $ranges[] = $page;
        }

        if ($ranges) {
            // Leave the two outer edges open so rows created after this list was cached still land
            // in an existing page instead of falling outside every range and vanishing from the
            // sitemap until the next rebuild. That page may run slightly over cap in the meantime,
            // which is self-correcting and harmless against the 50,000-URL limit.
            //
            // Which page holds the highest ids depends on the scan direction: descending sources
            // put them on page 1, ascending ones on the last page. Opening the wrong edge would
            // make page 1 overlap every other page.
            $highest = $direction === 'desc' ? 0 : count($ranges) - 1;
            $lowest = $direction === 'desc' ? count($ranges) - 1 : 0;

            $ranges[$highest]['max'] = null;
            $ranges[$lowest]['min'] = null;
        }

        return collect($ranges)
            ->map(fn ($range) => ['min' => $range['min'], 'max' => $range['max'], 'lastmod' => $range['lastmod']])
            ->all();
    }

    public static function blogLastmod(BlogPost $post)
    {
        return $post->updated_at && $post->published_at && $post->updated_at->gt($post->published_at)
            ? $post->updated_at
            : $post->published_at;
    }

    /** The later of two timestamps, as an ISO 8601 string. */
    private function newest(?string $current, $candidate): ?string
    {
        $candidate = SitemapXml::iso($candidate);

        if (! $candidate) {
            return $current;
        }

        return ($current === null || $candidate > $current) ? $candidate : $current;
    }

    public static function urlsPerFile(): int
    {
        return max(1, (int) config('app.sitemap_urls_per_file', 10000));
    }

    /**
     * The index's roll-up <lastmod> for the pages child: the newest date any page in it reports.
     *
     * The per-page dates come from config/sitemap_lastmod.php (see SitemapController::lastmodTag()), so the newest of
     * those is by definition the newest thing in that child. Only when the manifest is missing or
     * empty - a fresh checkout that has never run `php artisan sitemap:lastmod`, or a selfhost
     * install running ahead of one - does this fall back to the old view-mtime reading, and then to
     * the release stamp for filesystems whose mtimes are build artifacts.
     *
     * Memoized per request rather than cached in the cache store: the fallback is ~90 stat calls,
     * and this must keep working when the cache store is the thing that is broken.
     */
    private function staticLastmod(): string
    {
        if ($this->staticLastmod !== null) {
            return $this->staticLastmod;
        }

        $newest = collect(config('sitemap_lastmod') ?: [])->max();

        if (is_string($newest) && $newest !== '') {
            return $this->staticLastmod = $newest;
        }

        $mtime = collect(glob(resource_path('views/marketing/*.blade.php')) ?: [])
            ->push(resource_path('views/sitemap.blade.php'))
            ->map(fn ($file) => @filemtime($file) ?: 0)
            ->max();

        return $this->staticLastmod = $mtime > self::MIN_PLAUSIBLE_MTIME
            ? now()->setTimestamp($mtime)->toIso8601String()
            : $this->staticLastmodFallback();
    }

    /**
     * <lastmod> for deployments whose filesystem has no usable mtimes.
     *
     * Reproducible-build images normalize every file to a fixed timestamp - the buildpack the
     * hosted deployment runs on stamps 1980-01-01T00:00:01Z - so filemtime() there reports that
     * the marketing pages last changed 46 years ago and crawlers stop revisiting them.
     *
     * The release is the honest substitute: record when the running version was first served and
     * reuse it until the next one ships. rememberForever (not remember) and keyed on the version,
     * so the value is stable for every container on that release and moves only on deploy.
     */
    private function staticLastmodFallback(): string
    {
        $now = now()->toIso8601String();

        try {
            return Cache::rememberForever(
                'sitemap:static_lastmod:'.config('self-update.version_installed'),
                fn () => $now
            );
        } catch (\Throwable $e) {
            // staticLastmod() is the one part of the index that has to survive a broken cache
            // store - all() falls back to the pages section alone, which needs this value.
            report($e);

            return $now;
        }
    }
}
