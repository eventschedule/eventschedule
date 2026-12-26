<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(request()->get('lang'), ['he', 'ar']) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title ?? 'Event Schedule - The simple way to share your event schedule' }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}" sizes="32x32">
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-96.png') }}" sizes="96x96">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">

    {{-- No preconnect or dns-prefetch to Google Analytics: either one opens a connection (and
         shows Google the visitor's IP) on every page view, before anyone has been asked. gtag.js
         is requested only after analytics consent (partials/google-analytics.blade.php). --}}

    @if (browser_error_reporting())
    <script {!! nonce_attr() !!}>
        @include('layouts.sentry')
    </script>
    @include('partials.sentry-sdk', ['afterLoad' => true])
    @endif

    <!-- Theme color -->
    <meta name="theme-color" content="#4E81FA" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0a0a0f" media="(prefers-color-scheme: dark)">

    <!-- SEO Meta Tags -->
    @php
        // Marketing pages are English-only for SEO. The page bodies are not translated,
        // so we canonicalize every ?lang= variant onto the clean English URL and do not
        // emit hreflang language alternates. The ?lang= switcher still works for users.
        // SeoUtils::canonicalUrl() is also what <x-seo.webpage> names as the page's @id.
        $basePath = \App\Services\Marketing\SeoUtils::canonicalUrl();
    @endphp
    {{-- An error page answers at the URL that was asked for, so "this page's URL" would be the
         missing one: no canonical, og:url, twitter:url or breadcrumb for it (MarketingLayout). --}}
    @unless ($errorPage ?? false)
    <link rel="canonical" href="{{ $canonical ?? $basePath }}">
    @endunless
    <meta name="description" content="{{ $description ?? 'Free, open-source event calendar and ticketing platform. Publish your events on one page, sell tickets with zero platform fees and grow your audience.' }}">
    <meta name="robots" content="{{ $robots ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' }}">
    <meta name="author" content="Event Schedule">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    @unless ($errorPage ?? false)
    <meta property="og:url" content="{{ $canonical ?? $basePath }}">
    @endunless
    <meta property="og:title" content="{{ $title ?? 'Event Schedule' }}">
    <meta property="og:description" content="{{ $description ?? 'Free, open-source event calendar and ticketing platform. Publish your events on one page, sell tickets with zero platform fees and grow your audience.' }}">
    @php
        if (isset($socialImage) && str_starts_with($socialImage, 'http')) {
            $ogImage = $socialImage;
        } else {
            // The blog by route name, as the breadcrumb does: on the blog host the index's path
            // is "/" (which read as the homepage) and a post's is its bare slug (which could match
            // an unrelated section, pricing-* reading as /pricing).
            $pathSlug = request()->routeIs('blog.index', 'blog.category', 'blog.show') ? 'blog' : (trim(request()->path(), '/') ?: 'home');
            $pathSlug = str_replace('/', '-', $pathSlug);
            // Fall back from an exact page image to a section image (e.g. docs-getting-started -> docs), then home.
            $section = explode('-', $pathSlug)[0];
            // JPEG first: that is what app:generate-social-images writes now, because WhatsApp
            // silently renders no preview at all for an image over roughly 300 KB and the PNG
            // captures were 460 KB. The .png files are the pre-JPEG generation, still on disk for
            // links already shared, and still the answer for any slug that has no .jpg yet.
            $ogImagePath = function (string $slug): ?string {
                foreach (['jpg', 'png'] as $extension) {
                    if (file_exists(public_path("images/social/{$slug}.{$extension}"))) {
                        return \App\Services\Marketing\SeoUtils::siteUrl() . "/images/social/{$slug}.{$extension}";
                    }
                }

                return null;
            };
            $ogImage = $ogImagePath($pathSlug)
                ?? ($section !== $pathSlug ? $ogImagePath($section) : null)
                ?? $ogImagePath('home')
                ?? \App\Services\Marketing\SeoUtils::siteUrl() . '/images/social/home.jpg';
        }

        // $socialImage can be a page's own file (a blog post's featured image), so read the type
        // off the URL rather than assuming whatever the generator currently writes.
        $ogImageType = match (strtolower(pathinfo((string) parse_url($ogImage, PHP_URL_PATH), PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/png',
        };

        // And read the size off the file for the same reason. Every generated social card is
        // 1200x630, but a blog post ships its own 1200x600 twin (BlogPost::socialImageUrl()), and
        // a declared size the bytes do not have gets the image re-cropped by every scraper that
        // trusts the tags. Anything this install does not serve itself keeps the card default.
        [$ogImageWidth, $ogImageHeight] = \App\Services\Marketing\SeoUtils::imageDimensions($ogImage) ?: [1200, 630];
    @endphp
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:type" content="{{ $ogImageType }}">
    <meta property="og:image:width" content="{{ $ogImageWidth }}">
    <meta property="og:image:height" content="{{ $ogImageHeight }}">
    <meta property="og:image:alt" content="{{ $title ?? 'Event Schedule' }}">
    <meta property="og:site_name" content="Event Schedule">
    @php
        $ogLocaleMap = [
            'en' => 'en_US', 'es' => 'es_ES', 'de' => 'de_DE',
            'fr' => 'fr_FR', 'it' => 'it_IT', 'pt' => 'pt_BR', 'pt-PT' => 'pt_PT',
            'he' => 'he_IL', 'nl' => 'nl_NL', 'ar' => 'ar_SA', 'et' => 'et_EE', 'ru' => 'ru_RU', 'ro' => 'ro_RO', 'tr' => 'tr_TR',
        ];
        $currentOgLocale = $ogLocaleMap[app()->getLocale()] ?? 'en_US';
    @endphp
    <meta property="og:locale" content="{{ $currentOgLocale }}">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    @unless ($errorPage ?? false)
    <meta name="twitter:url" content="{{ $canonical ?? $basePath }}">
    @endunless
    <meta name="twitter:title" content="{{ $title ?? 'Event Schedule' }}">
    <meta name="twitter:description" content="{{ $description ?? 'Free, open-source event calendar and ticketing platform. Publish your events on one page, sell tickets with zero platform fees and grow your audience.' }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $title ?? 'Event Schedule' }}">
    <meta name="twitter:site" content="@ScheduleEvent">

    <!-- Structured Data -->
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {
        "@context": "https://schema.org",
        "@type": "WebSite",
        "@id": "{{ \App\Services\Marketing\SeoUtils::siteUrl() }}/#website",
        "name": "Event Schedule",
        "url": "{{ \App\Services\Marketing\SeoUtils::siteUrl() }}",
        "description": "A free, open-source event calendar and ticketing platform for performers, venues and curators: one page for every event, tickets with zero platform fees, and newsletters to the people who follow you.",
        "publisher": {
            "@id": "{{ \App\Services\Marketing\SeoUtils::siteUrl() }}/#organization"
        },
        "potentialAction": {
            "@type": "SearchAction",
            "target": {
                "@type": "EntryPoint",
                "urlTemplate": "{{ \App\Services\Marketing\SeoUtils::siteUrl() }}/search?q={search_term_string}"
            },
            "query-input": "required name=search_term_string"
        }
    }
    </script>
    {{-- The same node every docs page and blog post names as its publisher (SeoUtils::organization()),
         plus the site-wide facts only this top-level copy carries. --}}
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {!! \App\Services\Marketing\SeoUtils::jsonLd(['@context' => 'https://schema.org'] + \App\Services\Marketing\SeoUtils::organization() + [
        'description' => 'Event Schedule is an open-source platform for sharing events, selling tickets, and bringing communities together.',
        'sameAs' => [
            'https://github.com/eventschedule/eventschedule',
            'https://www.facebook.com/appeventschedule',
            'https://www.instagram.com/eventschedule/',
            'https://youtube.com/@EventSchedule',
            'https://x.com/ScheduleEvent',
            'https://www.linkedin.com/company/eventschedule/',
        ],
        'foundingDate' => '2024',
        'contactPoint' => [
            '@type' => 'ContactPoint',
            'email' => 'support@eventschedule.com',
            'contactType' => 'customer service',
        ],
    ]) !!}
    </script>
    {{-- The product, once. Pages describe themselves with <x-seo.webpage>, which points here by
         @id, instead of each carrying a product node of its own. Only where the marketing site is
         (the nexus), and not on an error page, which is not about anything. --}}
    @if (config('app.is_nexus') && ! ($errorPage ?? false))
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {!! \App\Services\Marketing\SeoUtils::jsonLd(\App\Services\Marketing\SeoUtils::softwareApplication()) !!}
    </script>
    @endif
    {{ $structuredData ?? '' }}

    {{-- Every page but the homepage. The blog index is named because on the blog host its path
         is "/" too. --}}
    @if ((request()->routeIs('blog.index') || (! request()->is('/') && ! request()->is(''))) && ! ($errorPage ?? false))
    <!-- BreadcrumbList Schema for subpages -->
    @php
        // A title reaches this as a RENDERED slot, so it is already HTML-escaped and may hold a
        // quote or an entity. Decode it back to plain text and let SeoUtils::jsonLd escape it.
        // A Blade echo tag HTML-escapes but does NOT JSON-escape, so interpolating the title that
        // way put a raw double quote inside a JSON string and invalidated the whole block.
        $crumbName = fn ($value) => trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8'));

        // The deepest crumb IS this page, so it has to be the URL the canonical claims rather
        // than whatever host happened to serve the request. $basePath is the config('app.url')
        // form built for the canonical above; blog pages pass their own $canonical because they
        // live on the blog host.
        $selfUrl = trim((string) ($canonical ?? $basePath));
        $pageName = $crumbName($breadcrumbTitle ?? $title ?? 'Page');

        // The section crumbs are absolute on config('app.url'), never url(): the blog is a second
        // host, and url('/use-cases') built on blog.eventschedule.com named a page that does not
        // exist there. That is how 144 of 213 posts shipped a 404 in their BreadcrumbList.
        // One spelling of the site root, SeoUtils::siteUrl(), the one every @id in the graph uses:
        // a raw config('app.url') with a trailing slash would name a second website and a second
        // organization that the WebPage nodes never point at.
        $siteUrl = \App\Services\Marketing\SeoUtils::siteUrl();

        $breadcrumbs = [['name' => 'Home', 'url' => $siteUrl]];
        $path = request()->path();
        $skipBreadcrumb = false;
        // Blog pages by ROUTE NAME, never by path. On the hosted blog host a post's path is its
        // bare slug, so a path test never saw the blog at all, and a post slugged for-* or
        // *-alternative fell into the marketing branches below. Both registrations (the blog host
        // and the path-based /blog) use these names.
        if (request()->routeIs('blog.index')) {
            $breadcrumbs[] = ['name' => 'Blog', 'url' => blog_url()];
        } elseif (request()->routeIs('blog.category')) {
            $breadcrumbs[] = ['name' => 'Blog', 'url' => blog_url()];
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } elseif (request()->routeIs('blog.show')) {
            $breadcrumbs[] = ['name' => 'Blog', 'url' => blog_url()];
            // The post's section, when the page names one (blog/show does).
            if (isset($breadcrumbSection, $breadcrumbSectionUrl)) {
                $breadcrumbs[] = ['name' => trim((string) $breadcrumbSection), 'url' => trim((string) $breadcrumbSectionUrl)];
            }
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } elseif ($path === 'docs') {
            $breadcrumbs[] = ['name' => 'Documentation', 'url' => $selfUrl];
        } elseif (str_starts_with($path, 'docs/')) {
            // Every page under /docs/ is an <x-docs-page> and renders its own
            // visible BreadcrumbList via <x-docs-breadcrumb>; skip the layout's
            // to avoid a duplicate. /docs/selfhost used to be special-cased
            // above this branch and so emitted a second one.
            $skipBreadcrumb = true;
        } elseif (str_starts_with($path, 'features/')) {
            $breadcrumbs[] = ['name' => 'Features', 'url' => $siteUrl.'/features'];
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } elseif (str_starts_with($path, 'for-')) {
            $breadcrumbs[] = ['name' => 'Use Cases', 'url' => $siteUrl.'/use-cases'];
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } elseif (str_ends_with($path, '-alternative')) {
            $breadcrumbs[] = ['name' => 'Compare', 'url' => $siteUrl.'/compare'];
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } elseif (str_ends_with($path, '-replacement')) {
            $breadcrumbs[] = ['name' => 'Replace', 'url' => $siteUrl.'/replace'];
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } elseif (in_array($path, ['stripe', 'paypal', 'google-calendar', 'outlook-calendar', 'caldav', 'invoiceninja'])) {
            $breadcrumbs[] = ['name' => 'Integrations', 'url' => $siteUrl.'/features/integrations'];
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } elseif ($path === 'use-cases') {
            $breadcrumbs[] = ['name' => 'Use Cases', 'url' => $selfUrl];
        } elseif ($path === 'features') {
            $breadcrumbs[] = ['name' => 'Features', 'url' => $selfUrl];
        } elseif ($path === 'compare') {
            $breadcrumbs[] = ['name' => 'Compare', 'url' => $selfUrl];
        } elseif ($path === 'replace') {
            $breadcrumbs[] = ['name' => 'Replace', 'url' => $selfUrl];
        } elseif (\App\Services\Marketing\FreeTools::isTool(request()->route()?->getName())) {
            // A free tool sits under its hub, as the trail above its hero says
            // (components/marketing/tool-breadcrumb). By route name, from config/marketing_tools.php,
            // so a tool added there is placed without a line here. The hub's name is its own crumb's.
            $breadcrumbs[] = ['name' => 'Free Tools', 'url' => $siteUrl.'/tools'];
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        } else {
            $breadcrumbs[] = ['name' => $pageName, 'url' => $selfUrl];
        }

        $breadcrumbPayload = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($i, $crumb) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            ], array_keys($breadcrumbs), $breadcrumbs),
        ];
    @endphp
    @if (! $skipBreadcrumb)
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {!! \App\Services\Marketing\SeoUtils::jsonLd($breadcrumbPayload) !!}
    </script>
    @endif
    @endif

    @include('partials.consent-state')
    @include('partials.google-analytics')

    {{ $preload ?? '' }}
    @vite(array_merge([
        'resources/css/marketing-app.css',
        'resources/css/marketing.css',
        'resources/js/marketing.js',
    ], ($docs ?? false) ? [
        'resources/css/docs.css',
        'resources/js/docs.js',
    ] : []))

    @if ($docs ?? false)
        {{-- Motion gate. Hidden pre-reveal states only apply when this class is
             present, so no-JS visitors, crawlers and reduced-motion users always
             see everything. Skipped on anchor arrival: docs are routinely entered
             mid-page from search, the AP Help button and release notes, and a hero
             animating in above an already-scrolled viewport just reads as jank.

             Deliberately gated on $docs rather than hoisted to every marketing
             page - marketing.css hides [data-reveal] content behind html.es-anim,
             and a page that never loads the reveal observer would hide it forever. --}}
        <script {!! nonce_attr() !!}>
            if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches && !window.location.hash) {
                document.documentElement.classList.add('es-anim');
            }
        </script>
    @endif

    {{-- Every page has the daylight header and footer; the styles reach only inside an .es element. --}}
    @include('marketing.daylight.head')

    @include('partials.theme-script', ['variants' => false])

    {{-- The page is the edge's one anonymous copy for everyone (docs/CACHING.md), so the header
         asks the browser whether it is signed in (MarkSignedIn) before it paints. --}}
    <style {!! nonce_attr() !!}>
        html.es-signed-in .es-auth-guest, html:not(.es-signed-in) .es-auth-user { display: none !important; }
    </style>
    <script {!! nonce_attr() !!}>
        if (/(?:^|;\s*)es_signed_in=1(?:;|$)/.test(document.cookie)) {
            document.documentElement.classList.add('es-signed-in');
        }
    </script>


    {{-- The blog exists on the nexus only, but this layout also renders the legal pages and the
         404 off it, so the feed is linked only where the route is registered. --}}
    @if (Route::has('blog.feed'))
    <link rel="alternate" type="application/rss+xml" title="Event Schedule Blog" href="{{ route('blog.feed') }}">
    @endif

    {{ $headMeta ?? '' }}

</head>
<body class="font-sans antialiased bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:z-[100] focus:rounded-lg focus:bg-blue-600 focus:px-4 focus:py-2 focus:text-white ltr:focus:left-4 rtl:focus:right-4">
        {{ __('accessibility.skip_to_main') }}
    </a>

    @if ($look === 'daylight')
        {{-- One element carries the look: its colours, its type and everything it scopes. English
             reads left to right whatever ?lang= says, because these pages are not translated. --}}
        <div class="es page rich{{ $green ? ' green' : '' }}" dir="ltr" lang="en">
            @include('marketing.daylight.header', ['active' => $page])
            <main id="main-content" tabindex="-1">
                {{ $slot }}
            </main>
            @include('marketing.daylight.footer')
        </div>
    @else
    {{-- The same header and footer around a page of another build. The wrapper has no box of its own
         (.es.bare), or the header would stick to it and not to the window. --}}
    <div class="es rich bare" dir="ltr" lang="en">
        {{-- The guides are Docs and an audience page is a use case; the rest are under no link. --}}
        @include('marketing.daylight.header', ['active' => match (true) {
            request()->routeIs('blog.*') => '',
            request()->is('for-*') => 'usecases',
            request()->is('docs*') => 'docs',
            default => '',
        }])
    </div>

    {{-- overflow-x: clip so nothing inside can put a horizontal scrollbar on a
         phone. Marketing pages are full of things that legitimately sit outside
         their own box - aurora blobs, marquee strips, reveal transforms that
         animate in from the right - and any one of them widened the page at
         390px. `clip` rather than `hidden` on purpose: hidden would make this a
         scroll container and break `position: sticky` inside it, and neither
         value makes it the containing block for `position: fixed`, so the guest
         CTA bar stays fixed (see CLAUDE.md on filter/transform and fixed). --}}
    <main id="main-content" class="[overflow-x:clip]">
        @if ($hp)
            {{-- The house style (resources/css/daylight-kit.css): everything it does is scoped to this element. --}}
            <div id="hp">
                {{ $slot }}
            </div>
        @else
            {{ $slot }}
        @endif
    </main>

    <div class="es rich bare" dir="ltr" lang="en">
        @include('marketing.daylight.footer')
    </div>
    @endif

    @include('partials.cookie-banner')

    @unless ($errorPage ?? false)
        @include('partials.realtime-beacon', ['surface' => 'wp'])
    @endunless

    @guest
        {{-- Anonymous marketing HTML is cached at the edge (see docs/CACHING.md and
             App\Http\Middleware\CacheableMarketingResponse), so the origin never sees most
             page views and the two things the server used to do per visit have to happen in
             the browser instead: count the view, and remember where the visitor came from.

             Both are gated on @guest: a signed-in visitor is not a funnel prospect and needs
             no signup attribution. --}}

        {{-- Only where the route it posts to exists: marketing.visit is the nexus's, and a
             selfhost install draws its bundled privacy policy and terms in this layout too. --}}
        @php($esVisitRoute = \Illuminate\Support\Facades\Route::has('marketing.visit') && \App\Http\Middleware\TrackMarketingVisit::isCountableRouteName(\Illuminate\Support\Facades\Route::currentRouteName()) ? \Illuminate\Support\Facades\Route::currentRouteName() : null)

        @if ($esVisitRoute)
            {{-- Page-view beacon. Flagging the request here is what makes TrackMarketingVisit
                 stand down, so exactly one of the two counts any given view. --}}
            @php(request()->attributes->set(\App\Http\Middleware\TrackMarketingVisit::BEACON_ATTRIBUTE, true))
            <script {!! nonce_attr() !!}>
                (function () {
                    var url = @json(url('/marketing/visit'));
                    var body = JSON.stringify({ route: @json($esVisitRoute) });
                    try {
                        if (navigator.sendBeacon && navigator.sendBeacon(url, new Blob([body], { type: 'application/json' }))) {
                            return;
                        }
                    } catch (e) {}
                    try {
                        fetch(url, {
                            method: 'POST',
                            keepalive: true,
                            credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json' },
                            body: body
                        }).catch(function () {});
                    } catch (e) {}
                })();
            </script>
        @endif

        @unless ($errorPage ?? false)
            @include('partials.marketing-page-stats', ['statsPage' => \Illuminate\Support\Facades\Route::currentRouteName()])
        @endunless

        {{-- First-touch attribution: the landing page, off-site referrer, ?utm_* and ?ref= for
             the marketing-to-signup hop, which the server session used to hold before this HTML
             became edge-cacheable. Attribution is not strictly necessary for anything the visitor
             asked for, so under ePrivacy Art. 5(3) it is written only with MARKETING consent, the
             same category as the 30-day cookies CaptureUtmParameters writes. A visitor who grants
             it later on the same page is recorded then, from this page. Withdrawing marketing
             consent deletes it (cookie-consent.js). Without it, sign-up simply carries no source.

             Written by the browser, so it never appears in a server response and cannot make
             a page uncacheable. Session-scoped (no expiry) and first-touch (never overwritten
             while it exists). Read back at sign-up by CaptureUtmParameters::clientAttribution().

             The one exception to first-touch is `hero`, the homepage test's variant (a headline,
             or one of two pages: App\Services\Marketing\HeroExperiment), which the homepage's hero script leaves in window.esHero.
             A visitor who landed on another page first already has the cookie, so the variant is
             merged into it rather than skipped; every other field is left as it was. --}}
        <script {!! nonce_attr() !!}>
            (function () {
                var record = function () {
                    try {
                        var domain = @json(config('session.domain'));
                        var write = function (value) {
                            document.cookie = 'es_attribution=' + value
                                + '; path=/'
                                + (domain ? '; domain=' + domain : '')
                                + '; samesite=lax'
                                + (location.protocol === 'https:' ? '; secure' : '');
                        };
                        var hero = window.esHero && window.esHero.key;

                        var existing = document.cookie.match(/(?:^|;\s*)es_attribution=([^;]*)/);
                        if (existing) {
                            if (hero) {
                                var current = JSON.parse(decodeURIComponent(existing[1]));
                                if (current && typeof current === 'object' && current.hero !== hero) {
                                    current.hero = hero;
                                    var merged = encodeURIComponent(JSON.stringify(current));
                                    if (merged.length <= 2048) {
                                        write(merged);
                                    }
                                }
                            }
                            return;
                        }

                        var data = { landing: location.pathname.replace(/^\/+/, '') || '/' };

                        if (hero) {
                            data.hero = hero;
                        }

                        if (document.referrer) {
                            var a = document.createElement('a');
                            a.href = document.referrer;
                            var base = function (h) { return h.toLowerCase().split('.').slice(-2).join('.'); };
                            if (a.hostname && base(a.hostname) !== base(location.hostname)) {
                                // 512, not 2048: encodeURIComponent roughly triples the URL
                                // characters in a referrer, so an untrimmed one on its own could
                                // push the whole cookie past the limit below and lose the landing
                                // page and the utm_* values with it.
                                data.referrer = document.referrer.slice(0, 512);
                            }
                        }

                        var params = new URLSearchParams(location.search);
                        ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'ref'].forEach(function (key) {
                            var value = params.get(key);
                            if (value) {
                                data[key] = value.slice(0, 255);
                            }
                        });

                        var value = encodeURIComponent(JSON.stringify(data));
                        if (value.length > 2048 && data.referrer) {
                            // The referrer is the only unbounded field left, and the least
                            // valuable: drop it rather than the landing page and the campaign.
                            delete data.referrer;
                            value = encodeURIComponent(JSON.stringify(data));
                        }
                        if (value.length > 2048) {
                            return;
                        }

                        write(value);
                    } catch (e) {}
                };

                var consented = function () {
                    try { return !!(window.esConsent && window.esConsent.has('marketing')); } catch (e) { return false; }
                };

                if (consented()) {
                    record();
                } else {
                    var onChange = function () {
                        if (consented()) {
                            document.removeEventListener('es:consent-change', onChange);
                            record();
                        }
                    };
                    document.addEventListener('es:consent-change', onChange);
                }
            })();
        </script>

        {{-- "Chat with a person" (resources/js/support-chat-boot.js). Everything here is the
             same for every visitor, because this HTML is edge-cached: whether anyone is online,
             and who, is fetched by the script after load, and the widget itself is only
             downloaded when someone is. --}}
        @if (config('app.hosted') && config('app.is_nexus') && ! ($errorPage ?? false) && str_starts_with((string) \Illuminate\Support\Facades\Route::currentRouteName(), 'marketing.'))
            <div id="es-support-chat-host"></div>
            <script type="application/json" id="es-support-chat-config">@json(\App\Http\Controllers\SupportChatGuestController::widgetConfig())</script>
        @endif
    @endguest

    {{-- @if (config('app.is_testing'))
        <style {!! nonce_attr() !!}>
            @keyframes es-ping { 0% { transform: scale(1); opacity: 0.5; } 100% { transform: scale(3); opacity: 0; } }
        </style>
        <div class="fixed bottom-4 right-4 z-50 pointer-events-none" style="width:24px;height:24px">
            <div style="position:absolute;inset:0;border-radius:9999px;background:#f97316;animation:es-ping 3s cubic-bezier(0,0,0.2,1) infinite"></div>
            <div style="position:absolute;inset:0;border-radius:9999px;background:#f97316;animation:es-ping 3s cubic-bezier(0,0,0.2,1) 1.5s infinite"></div>
            <div style="position:absolute;inset:0;border-radius:9999px;background:#f97316"></div>
        </div>
    @endif --}}

</body>
</html>
