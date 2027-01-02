<?php

namespace App\View;

use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleAccess;

/**
 * robots.txt, as each host serves it (SiteFileController::robots()): what a crawler may not read on
 * this host, and where its sitemap is.
 */
final class RobotsTxt
{
    /**
     * App routes a crawler has no business in, for the hosts that serve them (see body()).
     *
     * Each is written three ways - /x$, /x/ and /x? - rather than as the bare prefix /x, which is
     * a PREFIX match: on selfhost every schedule lives at /{subdomain}, so /events also blocked
     * /eventsnyc and /login blocked /login-lounge. Google and Bing both honour $.
     */
    private const APP_PATHS = [
        'login', 'sign_up', 'reset-password', 'update-password', 'confirm-password', 'verify-email',
        'two-factor-challenge', 'events', 'settings', 'checkout', 'admin',
    ];

    /**
     * Prefixes blocked on every host that serves them. Each carries a secret in the path, so it
     * must never be fetched, whatever the page says about indexing:
     *  - /appointment/view/, /cancel/, /pay/, /checkout/, /ical/ and /reschedule/: a booking's
     *    manage page, its cancel and pay actions, its payment return, its calendar file and its
     *    reschedule page;
     *  - /gift-card/view/ and /installment/view/: a gift card and a payment plan;
     *  - /ticket/view/, /ticket/status/, /ticket/qr_code/, /ticket/wallet/ and /ticket/order/: a ticket, its QR
     *    code, its wallet pass and an order;
     *  - /sub/c/, /sub/m/, /sub/u/ and /int/u/: an audience subscription's confirm, manage and
     *    unsubscribe links, and an event-interest unsubscribe;
     *  - /nl/o/, /nl/c/ and /nl/u/: a newsletter's open pixel, click redirect and unsubscribe;
     *  - /ne/c/ and /ne/u/: a schedule's shared notification address, its confirm and remove links.
     *
     * Every host, because these routes answer on every host: an emailed link names the base URL,
     * and /sub/c/ and /int/u/ redirect to app., so a rule on only one of them misses where a
     * crawler lands. And the full prefix each time, never /appointment/, /ticket/ or /sub/ alone:
     * on a schedule's own host an event page is /{slug}/{id}, so an event slugged "ticket" lives
     * at /ticket/{id}.
     *
     * /promo/ is a click-counting redirect: a crawler following it would spend an advertiser's
     * budget on traffic that was never a person.
     */
    private const SECRET_PATHS = [
        '/appointment/view/', '/appointment/cancel/', '/appointment/pay/', '/appointment/checkout/',
        '/appointment/ical/', '/appointment/reschedule/',
        '/gift-card/view/', '/installment/view/',
        '/ticket/view/', '/ticket/status/', '/ticket/qr_code/', '/ticket/wallet/', '/ticket/order/',
        '/sub/c/', '/sub/m/', '/sub/u/', '/int/u/',
        '/nl/o/', '/nl/c/', '/nl/u/',
        '/ne/c/', '/ne/u/',
        '/promo/',
    ];

    /**
     * Secret-bearing links that a rule can name exactly only off a schedule's own host: on the
     * apex, www., blog., app. and selfhost. Each first segment is a reserved schedule name, so on
     * selfhost no schedule made today lives under one.
     *  - /feedback/{event_id}/{secret}: a buyer's feedback form;
     *  - /schedule-transfer/{token}: a schedule's ownership handover;
     *  - /user/unsubscribe: a signed per-person link. The GET only renders a confirm button now
     *    (the POST acts), but it still names an address and has no business in an index.
     *  - /agenda-maker/start/{token} and /flyer-maker/start/{token}: a free tool's hand-over of
     *    what was typed to Publish, and /flyer-maker/image/{token}, the flyer it hands over.
     *  - /setup/{secret}: what a visitor asked us to set up, in their own words.
     *
     * Not on a schedule's own host. There /feedback/ is also where an event slugged "feedback"
     * lives (/feedback/{id}, /feedback/{id}/{date}), so the feedback page's own noindex is what
     * covers it. The other two never reach their pages there: the schedule's /{slug}/{id} route
     * answers first.
     */
    private const APP_SECRET_PATHS = ['/feedback/', '/schedule-transfer/', '/user/unsubscribe', '/agenda-maker/start/', '/flyer-maker/start/', '/flyer-maker/image/', '/setup/'];

    /**
     * The checkout, payment and gift-card return pages under a schedule's own address, each with
     * a sale's or a gift card's id in the path. A tenant host serves them at its root; selfhost
     * serves them under /{subdomain}/, which body() writes as a /* wildcard.
     *
     * The return prefix each time, never /checkout/ or /payment/ alone. Those words are an event's
     * slug too: one slugged before such words gained "-event" (EventUrls::storableSlug()) keeps it,
     * and its page is /checkout/{id} on its schedule's host, or /{subdomain}/checkout/{id} on
     * selfhost.
     */
    private const TENANT_RETURN_PATHS = [
        '/checkout/success/', '/checkout/cancel/', '/payment/success/', '/payment/cancel/',
        '/gift-cards/success/', '/gift-cards/cancel/', '/gift-cards/payment/',
    ];

    /**
     * Crawl paths on a schedule's own host that hold nothing an index wants and that crawlers
     * walked without end, on a web container with four PHP workers:
     *  - /{slug}/{id}/ical and /{slug}/{id}/{date}/ical: an event's calendar file, one per date.
     *    Two segments before it, so the subscription feed (/feed/ical) stays open to calendar apps.
     *  - ?month= on any page: the calendar's month arrows. Each month is a page whose canonical is
     *    the schedule's own, and each lists that month's dates of every series, so a crawler
     *    following "next month" reached occurrence pages in 2099 and 2120.
     *  - .../POLL_HASH: the placeholder the event page's poll script fills in before it posts.
     *    Crawlers read it out of the script and asked for it, 490 times in those two hours, and
     *    the POST-only routes answered 405.
     * In a two-hour runtime log of 2026-11-19, these and the demo schedules (below) were about
     * 3,000 of 19,400 dynamic requests, nearly all from Meta's and Amazon's crawlers, and Search
     * Console was reporting 5xx on such URLs while the container was saturated.
     */
    private const TENANT_CRAWL_TRAPS = ['/*/*/ical$', '/*?month=', '/*&month=', '/*/POLL_HASH$'];

    /**
     * robots.txt, which differs by host.
     *
     * A tenant host (hosted: a custom domain, or a schedule's subdomain) blocks only its checkout,
     * payment and gift-card returns and the secret-bearing paths. It used to get the apex's body,
     * whose app rules (/events, /admin, /login and friends) mean nothing there and whose bare
     * prefixes also matched the schedule's own event slugs. Never /api/: the calendar renders from
     * it.
     *
     * The apex, www., blog. and every selfhost install keep the app rules. app. is the same without
     * the Sitemap line: it serves no page the sitemap lists. Selfhost also serves every schedule's
     * own returns and promo clicks, one segment down at /{subdomain}/..., so it adds them as /*
     * wildcards, which Google and Bing both honour (RFC 9309).
     *
     * sitemap_url() is host-aware: a custom domain points at its own sitemap, because Google
     * rejects a third-party host inside the global one ("URL not allowed") whatever robots.txt
     * says. The same helper builds the <link rel="sitemap"> tag in layouts/app.blade.php, so the
     * two can never disagree on a page served from this host.
     *
     * @param  string  $host  the host asked, as the request has it
     * @param  bool  $onCustomDomain  the visitor came by a schedule's own domain
     * @param  string  $sitemap  the sitemap of that host (sitemap_url())
     */
    public static function body(string $host, bool $onCustomDomain, string $sitemap): string
    {
        $host = strtolower($host);
        $base = strtolower(_base_domain());
        $label = str_ends_with($host, '.'.$base) ? explode('.', $host)[0] : null;

        $isTenantHost = config('app.hosted')
            && ($onCustomDomain
                || ($label !== null && ! in_array($label, ['www', 'app', 'blog'], true)));

        if ($isTenantHost) {
            // A schedule whose pages all answer noindex (ScheduleAccess::isIndexableHost(): a demo, one with
            // no verified contact, a deleted one) is closed to crawlers but for its home page,
            // where they can still read that noindex. The demo schedules, re-seeded every hour,
            // were the largest single share of crawler traffic. A subdomain that names no
            // schedule keeps the ordinary body.
            $role = $label !== null ? Role::where('subdomain', $label)->first() : null;
            $closed = $role !== null && ! (new ScheduleAccess($role))->isIndexableHost();

            $content = "User-agent: *\n"
                .($closed ? "Allow: /$\nDisallow: /\n" : '')
                .collect(self::TENANT_RETURN_PATHS)
                    ->merge(self::SECRET_PATHS)
                    ->merge(self::TENANT_CRAWL_TRAPS)
                    ->map(fn ($path) => 'Disallow: '.$path."\n")
                    ->implode('')
                ."\nSitemap: ".$sitemap."\n";
        } else {
            // A hosted install serves a schedule's returns and promo clicks on the schedule's own
            // host, above; only selfhost has them under this one.
            $scheduleRules = config('app.hosted')
                ? []
                : array_map(fn ($path) => '/*'.$path, ['/promo/', ...self::TENANT_RETURN_PATHS]);

            $appRules = collect(self::APP_PATHS)
                ->flatMap(fn ($path) => ["/{$path}$", "/{$path}/", "/{$path}?"])
                ->merge(['/auth/', '/admin-edit-event/'])
                ->merge(self::SECRET_PATHS)
                ->merge(self::APP_SECRET_PATHS)
                ->merge($scheduleRules)
                ->map(fn ($path) => 'Disallow: '.$path."\n")
                ->implode('');

            $content = "User-agent: *\n".$appRules;

            if (! (config('app.hosted') && $label === 'app')) {
                $content .= "\nSitemap: ".$sitemap."\n# AI/LLM-friendly docs: ".config('app.url')."/llms.txt\n";
            }
        }

        return $content;
    }
}
