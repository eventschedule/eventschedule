<?php

namespace App\Services\Sitemap;

use App\Models\Event;
use App\Services\Demo\DemoService;
use App\Services\Events\EventUrls;
use App\Services\Schedules\ScheduleAccess;
use Illuminate\Support\Facades\DB;

/**
 * Which URLs the sitemap being served may list: those on the host it is served for (and, for the
 * global one, on the hosts under it) that a schedule's pages answer on. One instance per request.
 */
final class SitemapScope
{
    /** The longest a DNS label may be. See isListable(). */
    private const MAX_LABEL_LENGTH = 63;

    /**
     * The platform's own hosts under the base domain. None of them serves a schedule page. See
     * isTenantUrl().
     */
    private const PLATFORM_HOST_LABELS = ['app', 'www', 'blog'];

    /** See demoOwnerId(). */
    private ?int $demoOwnerId = null;

    private function __construct(
        private readonly string $scopeHost,
        private readonly bool $scopeIncludesSubdomains,
    ) {}

    /** The global sitemap covers this install's own host and everything under it. */
    public static function baseDomain(): self
    {
        return new self(_base_domain(), true);
    }

    /** One schedule's own sitemap covers the host it is served on, and no other. */
    public static function host(string $host): self
    {
        return new self($host, false);
    }

    /**
     * The URL an event is listed at, or null when it must not be listed.
     *
     * The URL is the canonical the page prints (EventUrls::canonicalTarget()), so the sitemap never
     * submits a URL that names another as the page to index. It is listed only when the schedule it
     * is canonical on answers "index, follow" (ScheduleAccess::isIndexableHost(), the page's own robots rule)
     * and passes $homeAllowed: SitemapQueries::eventQuery() only proves that SOME indexable schedule accepted the
     * event, and the canonical can sit on another - a performer whose contact was never verified,
     * say - whose page would refuse indexing.
     *
     * canonicalTarget() rather than getCanonicalUrl(), which logs an error per unroutable event:
     * walking every event in the database would flood the log.
     */
    public function eventLoc(Event $event, callable $homeAllowed): ?string
    {
        [$url, $home] = (new EventUrls($event))->canonicalTarget();

        if (! $url || ! $home || ! (new ScheduleAccess($home))->isIndexableHost($this->demoOwnerId()) || ! $homeAllowed($home)) {
            return null;
        }

        return $this->isListable($url) && $this->isTenantUrl($url) ? $url : null;
    }

    /**
     * Whether a <loc> may appear in the sitemap being served.
     *
     * Google rejects both of these, and both were live in production: a URL outside the sitemap's
     * own host as "URL not allowed" (the robots.txt cross-submission grant covers our own
     * subdomains, but not the customer custom domains getCanonicalUrl() returns for a schedule that
     * servesOnCustomDomain()), and a host with an over-long label as "Invalid URL". The label limit
     * is not cosmetic - such a host predates the 50-character cap in Subdomains::cleanSubdomain() and
     * does not resolve at all, so those URLs are dead links.
     */
    public function isListable(string $loc): bool
    {
        $host = parse_url($loc, PHP_URL_HOST);

        if (! $host) {
            return false;
        }

        $labels = explode('.', $host);

        foreach ($labels as $label) {
            if (strlen($label) > self::MAX_LABEL_LENGTH) {
                return false;
            }
        }

        if ($host === $this->scopeHost) {
            return true;
        }

        return $this->scopeIncludesSubdomains && str_ends_with($host, '.'.$this->scopeHost);
    }

    /**
     * Whether a <loc> is on a host that serves schedule pages at all.
     *
     * The platform's own app., www. and blog. hosts never do - routes/web/hosted-guest.php keeps the tenant
     * group off the first two and registers the blog ahead of it - so a schedule holding one of
     * those names from before they were reserved would be listed at a URL that lands on the
     * dashboard, the apex or the blog. Kept apart from isListable(), which asks whether Google
     * accepts the host in this sitemap at all, and has to accept the blog.
     *
     * Only those hosts under the base domain: a customer's custom domain is free to be www.
     *
     * Hosted only. A selfhost install routes schedules by PATH under its own host, and that host
     * may well be www.example.com or app.example.com - _base_domain() strips the www. and the
     * install's own host would then read as a platform host, so every schedule and event URL it
     * has was dropped and its sitemaps came out empty.
     */
    public function isTenantUrl(string $loc): bool
    {
        $host = strtolower((string) parse_url($loc, PHP_URL_HOST));

        if (! config('app.hosted')) {
            return $host !== '';
        }

        $base = strtolower(_base_domain());

        foreach (self::PLATFORM_HOST_LABELS as $label) {
            if ($host === $label.'.'.$base) {
                return false;
            }
        }

        return $host !== '';
    }

    /**
     * The demo user's id, looked up once per request, or 0 when there is none - an id no row has.
     * Handed to ScheduleAccess::isIndexableHost() so that checking every event's home schedule costs this one
     * query rather than a users query per event.
     */
    private function demoOwnerId(): int
    {
        return $this->demoOwnerId ??= (int) DB::table('users')
            ->where('email', DemoService::DEMO_EMAIL)
            ->value('id');
    }
}
