<?php

namespace App\Http\Controllers;

use App\Queries\Sitemap\SitemapQueries;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Sitemap\SitemapEntries;
use App\Services\Sitemap\SitemapScope;
use App\Services\Sitemap\SitemapSections;
use App\View\SitemapXml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The sitemap is a sitemap index (/sitemap.xml) pointing at paginated children.
 *
 * Everything here is streamed, chunked and flushed on purpose. The previous single-file
 * implementation loaded every schedule and every public event into memory as hydrated models and
 * rendered the whole document into one cached string, which grew until it exhausted the PHP memory
 * limit and turned /sitemap.xml into a zero-byte 500 in production. Memory here is flat regardless
 * of row count, and nothing is ever held in full.
 *
 * Nothing is written to disk. The hosted deployment has an ephemeral, per-container filesystem, so
 * pre-generated files would be wiped on every deploy and would only exist on whichever container
 * generated them.
 *
 * There is one representation per sitemap and it is uncompressed; the CDN negotiates the encoding.
 * The legacy /sitemap*.xml.gz paths redirect here (routes/web/sitemap.php), and /sitemap.xml is the URL
 * every robots.txt advertises - which is what authorises the tenant-subdomain and custom-domain
 * URLs the children are made of to be cross-submitted from this host.
 */
class SitemapController extends Controller
{
    /** Bytes buffered before forcing them out to the client. Bounds peak memory (see write()). */
    private const FLUSH_BYTES = 65536;

    /**
     * GET /sitemap.xml - the sitemap index.
     *
     * Query strings are ignored entirely. The old implementation keyed its cache on
     * md5(fullUrl()), so any crawler-appended parameter minted a new entry and a fresh full
     * generation; the legacy ?events= / ?roles= splits are gone with it.
     */
    public function index(): StreamedResponse
    {
        $sections = (new SitemapSections(new SitemapQueries))->all();

        return $this->streamed(function (callable $write) use ($sections) {
            $write('<?xml version="1.0" encoding="UTF-8"?>'."\n");
            $write('<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n");

            foreach ($sections as $section) {
                $write('    <sitemap>'."\n");
                $write('        <loc>'.SitemapXml::escape(url('/sitemap-'.$section['name'].'.xml')).'</loc>'."\n");

                if (! empty($section['lastmod'])) {
                    $write('        <lastmod>'.$section['lastmod'].'</lastmod>'."\n");
                }

                $write('    </sitemap>'."\n");
            }

            $write('</sitemapindex>'."\n");
        });
    }

    /**
     * GET /sitemap-{section}.xml - one child sitemap.
     *
     * The section must appear in the same list index() renders, so the index can never advertise
     * a child that 404s and a page number outside the current range is rejected here rather than
     * producing an empty document.
     */
    public function section(string $section)
    {
        $queries = new SitemapQueries;

        $meta = collect((new SitemapSections($queries))->all())->firstWhere('name', $section);

        if (! $meta) {
            // Either a genuinely unknown section, or the section list is degraded (see SitemapSections::all()).
            // A 404 is right for both: it is not a server error, and a crawler retries.
            abort(404);
        }

        $entries = new SitemapEntries($queries, SitemapScope::baseDomain());

        return match (explode('-', $section, 2)[0]) {
            'pages' => $this->pagesSection(),
            'blog' => $this->urlset(fn (callable $write) => $entries->blog($meta, $write)),
            'schedules' => $this->urlset(fn (callable $write) => $entries->schedules($meta, $write)),
            'events' => $this->urlset(fn (callable $write) => $entries->events($meta, $write)),
            default => abort(404),
        };
    }

    /**
     * GET /sitemap.xml on a tenant host - one schedule's own sitemap.
     *
     * This exists because a customer custom domain cannot be covered by the global sitemap: Google
     * honours the robots.txt cross-submission grant for our own subdomains but rejects a
     * third-party host as "URL not allowed", so those URLs are discarded wherever else they are
     * listed. Served here, on the host that owns them, they are in scope.
     *
     * A single urlset rather than an index: this is one schedule, and the largest custom-domain
     * schedule is three orders of magnitude below the per-file cap.
     */
    public function schedule(Request $request, ?string $subdomain = null)
    {
        $queries = new SitemapQueries;

        // ResolveCustomDomain rewrites the Host header to {subdomain}.{base} so tenant routing
        // matches, and stashes what the request actually arrived on. That original host - not the
        // rewritten one - is what this sitemap is allowed to list.
        $scope = SitemapScope::host($request->attributes->get('custom_domain_host') ?: $request->getHost());

        $subdomain = $request->attributes->get('custom_domain_subdomain') ?: $subdomain;

        // scheduleQuery() is ScheduleAccess::isIndexableHost() in SQL, so a schedule whose pages answer
        // noindex - unverified, deleted, demo content - has no sitemap to offer.
        $role = $subdomain
            ? $queries->scheduleQuery()->where('roles.subdomain', $subdomain)->first()
            : null;

        $url = $role ? $role->getCanonicalUrl() : null;

        // Unknown or not indexable - or canonical somewhere other than the host being asked, which
        // is what a schedule with an active custom domain looks like when its subdomain is asked
        // instead. A 404 rather than an empty document: a crawler retries a 404, and an empty
        // urlset would read as "this schedule has nothing". A schedule with no accepted event
        // and no description answers noindex on its own page (ScheduleAccess::hasNothingToIndex()),
        // so it has nothing to offer either.
        if (! $url || ! $scope->isListable($url) || ! $scope->isTenantUrl($url) || (new ScheduleAccess($role))->hasNothingToIndex()) {
            abort(404);
        }

        return $this->urlset(fn (callable $write) => (new SitemapEntries($queries, $scope))->schedule($role, $url, $write));
    }

    /**
     * The static marketing and docs pages, still hand-authored in resources/views/sitemap.blade.php
     * so that adding a page there remains the only step required. ~150 URLs, safe to render whole.
     * The view gates the marketing block on is_nexus itself and still emits the site root, so this
     * section is always present, and it needs no database - which is what makes it a usable
     * fallback when the section list is degraded.
     *
     * Each page dates itself from the committed config/sitemap_lastmod.php manifest (rebuilt by
     * `php artisan sitemap:lastmod`). Every page used to report the same date - on the hosted
     * deploy, the container's boot time - so every release told Google the whole marketing site
     * had changed, which is how a site teaches Google to ignore lastmod entirely.
     */
    private function pagesSection(): StreamedResponse
    {
        $content = view('sitemap', ['lastmodTag' => $this->lastmodTag(...)])->render();

        return $this->streamed(fn (callable $write) => $write($content));
    }

    /**
     * The <lastmod> element for one static page, or an empty string when the manifest has no date
     * for it. Absent beats wrong: Google discounts the signal site-wide once it can prove it is
     * unreliable, and an undated page simply keeps its previously discovered date.
     *
     * The format check is not paranoia about the generated file so much as about a hand-edit of
     * it: an unparseable <lastmod> makes the whole document invalid, and Google rejects the file
     * rather than the row.
     */
    private function lastmodTag(string $path): string
    {
        // The whole array, not config('sitemap_lastmod.'.$path): the keys are URL paths and
        // Arr::get would read a dot in one of them as a level of nesting.
        $date = (config('sitemap_lastmod') ?: [])[$path] ?? null;

        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}(T[\d:.]+(Z|[+-]\d{2}:\d{2}))?$/', $date)) {
            return '';
        }

        return '<lastmod>'.$date.'</lastmod>';
    }

    /**
     * Stream a <urlset>. The closing tag is written even when the body fails: once streaming has
     * started the headers are already sent, so a failure cannot become a 500 - a short but
     * well-formed sitemap is better than truncated XML.
     */
    private function urlset(callable $body): StreamedResponse
    {
        return $this->streamed(function (callable $write) use ($body) {
            $write('<?xml version="1.0" encoding="UTF-8"?>'."\n");
            $write('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n");

            try {
                $body($write);
            } catch (\Throwable $e) {
                report($e);
            }

            $write('</urlset>'."\n");
        });
    }

    /**
     * Wrap a writer in a streamed response, flushing incrementally so the body is never held in
     * memory in full.
     *
     * Nothing is compressed here. The bodies used to be gzipped in-process for the .xml.gz URLs
     * and served with Content-Encoding: gzip, but that header describes the *transport*, so any
     * proxy is free to decode it and re-negotiate - Cloudflare does, which meant the same .gz URL
     * returned a gzip stream or bare XML depending on the caller's Accept-Encoding, and never the
     * gzip *file* a .gz sitemap is supposed to be. Content negotiation at the edge already gets
     * the same bytes on the wire (776KB of events XML leaves as 72KB), so the .gz paths are now
     * redirects and there is one representation of each sitemap.
     */
    private function streamed(callable $emit): StreamedResponse
    {
        $headers = [
            // Keep this as application/xml. ResolveCustomDomain calls setContent() on text/html
            // and application/json responses, and StreamedResponse::setContent() throws on
            // anything non-null - so a text/html content type here would 500 on custom domains.
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age='.SitemapSections::CACHE_SECONDS,
        ];

        return response()->stream(function () use ($emit) {
            $pending = 0;

            $write = function (string $chunk) use (&$pending) {
                $pending += strlen($chunk);

                // Symfony only flushes after the whole callback returns, so without this an
                // unbounded output_buffering (or zlib.output_compression) would buffer the entire
                // document in memory - reintroducing the exact OOM this controller exists to fix.
                echo $chunk;

                if ($pending >= self::FLUSH_BYTES) {
                    $pending = 0;
                    $this->flushOutput();
                }
            };

            $emit($write);

            $this->flushOutput();
        }, 200, $headers);
    }

    private function flushOutput(): void
    {
        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
