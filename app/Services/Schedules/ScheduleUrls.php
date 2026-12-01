<?php

namespace App\Services\Schedules;

use App\Models\CustomDomainSetting;
use App\Models\Role;
use App\Support\HomeSchedule;

/**
 * Where a schedule lives: its guest URL (on its subdomain, its custom domain or, for a selfhost
 * install's home schedule, the site's root), the claim URL of a placeholder, its canonical URL,
 * which custom domain it hands out and whether it is served on one, the ?lang= suffix of its second
 * language, the base its short links and sub-schedules hang off, and the hosts no schedule may claim.
 * Moved verbatim from App\Models\Role (REFACTOR_PLAN.md P-B); the model keeps one-line delegates
 * for getGuestUrl(), getCanonicalUrl() and getClaimUrl(), which many views read; other callers build
 * it with the schedule.
 */
final class ScheduleUrls
{
    public function __construct(private Role $role) {}

    /**
     * The address this schedule's sub-pages hang off: its short links (/{slug}) and sub-schedules
     * (/{group}). The same as getGuestUrl() for every schedule but a selfhost install's home
     * schedule, whose own page is at the site's root while everything under it stays under its
     * path: site/facebook would be another schedule's address, or nobody's.
     */
    public function guestPathBase($useCustomDomain = false): string
    {
        if ($this->role->isClaimed() && HomeSchedule::is($this->role)) {
            return route('role.view_guest', ['subdomain' => $this->role->subdomain]);
        }

        return (string) $this->getGuestUrl($useCustomDomain);
    }

    /**
     * The public address of a schedule nobody has claimed yet.
     *
     * A separate method rather than relaxing getGuestUrl(), whose '' for an unclaimed schedule is
     * load-bearing falsiness: SitemapController::writeSchedules skips on it, EventUrls::getGuestUrlData()
     * picks a subdomain by it, and two guest views print a fallback when it is empty. Widening it
     * would put placeholders into the sitemap and behind other schedules' canonical URLs.
     *
     * Returns '' for anything that has an owner, is deleted, or is a demo row, so a caller can use
     * it the same falsy way.
     */
    public function getClaimUrl(): string
    {
        if (! (new ScheduleAccess($this->role))->isClaimable()) {
            return '';
        }

        return route('role.view_guest', ['subdomain' => $this->role->subdomain]);
    }

    public function getGuestUrl($useCustomDomain = false)
    {
        if (! $this->role->isClaimed()) {
            return '';
        }

        if ($useCustomDomain && ($domain = $this->handedOutCustomDomain())) {
            return $domain;
        }

        // A selfhost install's home schedule is served at the site's own address, and that is the
        // address handed out. Its old path keeps answering.
        if (HomeSchedule::is($this->role)) {
            return url('/');
        }

        return route('role.view_guest', ['subdomain' => $this->role->subdomain]);
    }

    /**
     * The custom domain the app hands out for this schedule (mail, shares, the QR code, the admin's
     * copy button, generated text), or null when it hands out the subdomain. The one rule behind
     * getGuestUrl(true), Event::getGuestUrl(..., true), EventTextGenerator and the event graphics.
     *
     * Redirect mode keeps handing out its domain, which forwards to the subdomain. Direct mode does
     * once the domain is active, unless the owner made the subdomain the main address
     * (mainAddressIsCustomDomain()).
     */
    public function handedOutCustomDomain(): ?string
    {
        if (! $this->role->custom_domain) {
            return null;
        }

        if ($this->role->custom_domain_mode === 'direct') {
            return $this->mainAddressIsCustomDomain() ? $this->role->custom_domain : null;
        }

        return $this->role->custom_domain;
    }

    /**
     * Whether the schedule is served directly on its custom domain (DigitalOcean direct mode,
     * provisioned and active). This is the only mode where the custom domain renders the page
     * itself, so it is the only mode whose URL may be the SEO canonical, and it is, unless the
     * owner made the subdomain the main address (mainAddressIsCustomDomain()). Redirect mode 301s
     * the custom domain to the subdomain, so the subdomain stays canonical there.
     */
    public function servesOnCustomDomain(): bool
    {
        return $this->role->custom_domain
            && $this->role->custom_domain_mode === 'direct'
            && $this->role->custom_domain_status === 'active';
    }

    /**
     * Whether the custom domain is this schedule's MAIN address: served directly on it, and the
     * owner has not made the subdomain the main one (CustomDomainSetting). servesOnCustomDomain()
     * still answers where the pages are served, which routing, cookies, allow-lists and gateway
     * return URLs ask; this answers what the canonical, the sitemaps and every handed-out link name.
     *
     * Read once per request for every schedule (CustomDomainSetting::subdomainFirstIds()), and only
     * reached for one served on an active domain, so a list of a thousand events costs no query.
     */
    public function mainAddressIsCustomDomain(): bool
    {
        return $this->servesOnCustomDomain()
            && CustomDomainSetting::mainAddressOf($this->role) === CustomDomainSetting::CUSTOM;
    }

    /**
     * The schedule's canonical guest URL: the custom domain when it is the main address
     * (mainAddressIsCustomDomain()), else the subdomain route.
     */
    public function getCanonicalUrl()
    {
        return $this->getGuestUrl($this->mainAddressIsCustomDomain());
    }

    /**
     * The query a guest URL of this schedule carries when shown in $lang: "?lang={code}" for its
     * second language, nothing for its first. The primary language lives on the clean URL - the one
     * the sitemap submits and people link to - so only the alternate carries the parameter.
     *
     * The one definition layouts/app-guest.blade.php prints on the canonical tag and the JSON-LD
     * prints as each node's url (EventSchema::schemaNode(), schemaNode()), so the two cannot drift.
     */
    public function langQuerySuffix(?string $lang): string
    {
        return ($lang && $this->role->offersTranslation() && $lang !== $this->role->language_code) ? '?lang='.$lang : '';
    }

    /**
     * Hostnames a tenant may never claim as a custom domain.
     *
     * The old check was the literal string 'eventschedule.com', which left an operator running
     * their own SaaS with no guard at all. ResolveCustomDomain already refuses to SERVE the base
     * domain, so the traffic was never at risk - but nothing stopped a tenant storing it, and
     * deleting that schedule later called removeDomain() on it and dropped the operator's own
     * hostname out of the DigitalOcean app spec. The add is a silent no-op (the apex is already
     * in the spec), which is why nothing surfaced until the delete.
     */
    public static function isReservedCustomDomainHost(?string $host): bool
    {
        $host = strtolower(trim((string) $host));

        if ($host === '') {
            return false;
        }

        if (str_contains($host, 'eventschedule.com')) {
            return true;
        }

        $base = strtolower(_base_domain() ?: '');

        return $base !== '' && ($host === $base || str_ends_with($host, '.'.$base));
    }
}
