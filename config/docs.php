<?php

/**
 * Documentation manifest - the single source of truth for the /docs page list.
 *
 * Before this file existed the page list was duplicated seven times
 * (getDocNavigation(), the /docs index card grid, getDocSearchIndex()'s route
 * map, the search widget's icon map, sitemap.blade.php, HelpUtils.php and
 * RouteLoadTest) and had already drifted - the index card order did not match
 * the prev/next chain.
 *
 * Consumed by App\Services\Docs\DocsUtils, <x-docs-page>, the docs left rail, the
 * /docs index (its line-up and stage) and the docs search index.
 *
 * IMPORTANT: this file is var_export()ed by `php artisan config:cache`.
 * Scalars and arrays only - never call route(), url() or __() here. Store
 * route NAMES and paths; resolve them at request time in DocsUtils.
 *
 * Docs are intentionally English-only for SEO (the marketing layout
 * canonicalizes every ?lang= variant), so titles and blurbs stay plain
 * strings rather than translation keys.
 *
 * Array order within each group IS the display and prev/next order.
 *
 * Page keys mirror the blade path under resources/views/marketing/docs/
 * (e.g. 'selfhost/stripe'), so <x-docs-page page="..."> reads naturally.
 *
 * Per-page keys:
 *   group     - key into 'groups' below
 *   route     - route name, registered by the marketing pages in routes/web/marketing.php
 *   path      - URL path, used by the sitemap and to cross-check HelpUtils
 *   title     - <h1> and nav label
 *   nav_title - optional shorter label for the left rail
 *   blurb     - one line, used on the index cards and in search results
 *   icon      - key into resources/views/components/docs/icon.blade.php
 *   cluster   - index-page grouping (User Guide only)
 *   shot      - User Guide only: the picture the /docs home shows beside this guide's name, a
 *               file name under public/images/docs (the guide's own screenshots, light and
 *               dark). shot_alt says what it shows.
 *   hub       - true when the page is also its group's landing page
 *   layout    - 'standard' (default) or 'reference' (wide, code-rail)
 *   (no plan key: a page's plan badge in the hero comes from <x-docs-page plan="...">
 *   in the page itself, which is what App\View\Components\DocsPage reads)
 *   feature   - optional route NAME of the marketing page for this page's feature.
 *               The hero links it (DocsUtils::featureFor()) and that page's
 *               related strip links back (DocsUtils::guideForPath()), so the guide
 *               and the pitch can each be reached from the other. Several guides
 *               may name one page; the first in this file is the one it links.
 *   published / modified - TechArticle JSON-LD dates
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Groups
    |--------------------------------------------------------------------------
    |
    | 'category' must match the category strings used by
    | App\Services\Marketing\DocSearchIndex::entries() so search results can be
    | labelled from the manifest.
    |
    | 'index_route' is the group's landing page. When it equals a page's own
    | route, DocsUtils::breadcrumb() suppresses the middle crumb so the page
    | does not link to itself.
    |
    */

    'groups' => [

        'user-guide' => [
            'title' => 'User Guide',
            'category' => 'User Guide',
            'blurb' => 'Learn how to use Event Schedule.',
            'icon' => 'book',
            'accent' => 'guide',
            'index_route' => null,
        ],

        'selfhost' => [
            'title' => 'Selfhost',
            'category' => 'Selfhost',
            'blurb' => 'Deploy Event Schedule on your own server.',
            'icon' => 'server',
            'accent' => 'selfhost',
            'index_route' => 'marketing.docs.selfhost',
        ],

        'saas' => [
            'title' => 'SaaS',
            'category' => 'SaaS',
            'blurb' => 'Run Event Schedule as a multi-tenant SaaS.',
            'icon' => 'cloud',
            'accent' => 'saas',
            'index_route' => 'marketing.docs.saas.setup',
        ],

        'developer' => [
            'title' => 'Developer',
            'category' => 'Developer',
            'blurb' => 'Build integrations with the REST API and webhooks.',
            'icon' => 'code',
            'accent' => 'developer',
            'index_route' => 'marketing.docs.developer.api',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Index page clusters
    |--------------------------------------------------------------------------
    |
    | The /docs index groups the User Guide into task-shaped clusters that
    | mirror the admin portal's structure: the five acts its line-up is set
    | under. 'accent' is the act's colour there (blue, sky, cyan, teal or
    | emerald; the colours themselves are in the page's stylesheet).
    |
    */

    'clusters' => [
        'set-up' => [
            'title' => 'Set up',
            'blurb' => 'Create an account, a schedule, and make it yours.',
            'accent' => 'blue',
        ],
        'events' => [
            'title' => 'Events',
            'blurb' => 'Add events by hand, from text, or from a photo.',
            'accent' => 'sky',
        ],
        'sell' => [
            'title' => 'Sell',
            'blurb' => 'Take money for tickets, passes and bookings.',
            'accent' => 'cyan',
        ],
        'promote' => [
            'title' => 'Promote',
            'blurb' => 'Get your events in front of an audience.',
            'accent' => 'teal',
        ],
        'manage' => [
            'title' => 'Manage',
            'blurb' => 'Run the day to day and see how it is going.',
            'accent' => 'emerald',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Screenshots that are not a whole screen of the admin portal
    |--------------------------------------------------------------------------
    |
    | The /docs home shows the guides' screenshots with the admin portal's
    | sidebar and top bar cut away. A picture named here is framed otherwise:
    | 'page' is a page a visitor sees, which has neither and is shown at its
    | full width; 'dialog' is a dialog open over the app, and is shown alone.
    |
    | 'empty_shots' are pictures of a screen with nothing on it yet. The
    | guides need them (an empty state is what a new organizer sees); the
    | home page passes them over.
    |
    */

    'shot_frames' => [
        'sharing--guest-portal' => 'page',
        'allocated-seating--picker' => 'page',
        'vendor-maps--map-page' => 'page',
        'vendor-maps--vendor-link' => 'page',
        'vendor-maps--sign' => 'page',
        'appointments--booking-page' => 'page',
        'sharing--embed-dialog' => 'dialog',
    ],

    'empty_shots' => [
        'getting-started--dashboard',
        'managing-schedules--videos-tab',
        'fan-content--videos-tab',
    ],

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    */

    'pages' => [

        // ---- User Guide -----------------------------------------------------

        'getting-started' => [
            'group' => 'user-guide',
            'cluster' => 'set-up',
            'route' => 'marketing.docs.getting_started',
            'path' => '/docs/getting-started',
            'title' => 'Getting Started',
            'blurb' => 'Create your account and set up your first schedule.',
            'icon' => 'bolt',
            'shot' => 'creating-events--schedule-tab',
            'shot_alt' => 'A schedule in the admin panel, on a month of events',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'creating-schedules' => [
            'group' => 'user-guide',
            'cluster' => 'set-up',
            'route' => 'marketing.docs.creating_schedules',
            'path' => '/docs/creating-schedules',
            'title' => 'Creating Schedules',
            'blurb' => 'Configure details, page content, sub-schedules, tickets, settings and integrations.',
            'icon' => 'cog',
            'shot' => 'creating-schedules--section-details',
            'shot_alt' => 'The schedule form, open on its Details tab',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'schedule-styling' => [
            'group' => 'user-guide',
            'cluster' => 'set-up',
            'route' => 'marketing.docs.schedule_styling',
            'path' => '/docs/schedule-styling',
            'feature' => 'marketing.custom_css',
            'title' => 'Schedule Styling',
            'blurb' => 'Customize colors, fonts, and branding for your schedule.',
            'icon' => 'swatch',
            'shot' => 'schedule-styling--section-style',
            'shot_alt' => 'The Style tab, with its live preview',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'creating-events' => [
            'group' => 'user-guide',
            'cluster' => 'events',
            'route' => 'marketing.docs.creating_events',
            'path' => '/docs/creating-events',
            'title' => 'Creating Events',
            'blurb' => 'Add events and configure event settings.',
            'icon' => 'plus',
            'shot' => 'creating-events--add-event',
            'shot_alt' => 'The Add Event form',
            'published' => '2024-01-01',
            'modified' => '2026-11-28',
        ],

        'ai-import' => [
            'group' => 'user-guide',
            'cluster' => 'events',
            'route' => 'marketing.docs.ai_import',
            'path' => '/docs/ai-import',
            'feature' => 'marketing.ai',
            'title' => 'AI Import',
            'blurb' => 'Import events from a link, text, images, a Google calendar or Eventbrite.',
            'icon' => 'sparkles',
            'shot' => 'creating-events--import',
            'shot_alt' => 'The Import Events page',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'scan-agenda' => [
            'group' => 'user-guide',
            'cluster' => 'events',
            'route' => 'marketing.docs.scan_agenda',
            'path' => '/docs/scan-agenda',
            'feature' => 'marketing.ai',
            'title' => 'Scan Agenda',
            'blurb' => 'Use AI to scan a photo of a printed agenda and automatically create event parts.',
            'icon' => 'camera',
            'shot' => 'scan-agenda--page',
            'shot_alt' => 'The Scan Agenda page',
            'published' => '2024-01-01',
            'modified' => '2026-10-07',
        ],

        'tickets' => [
            'group' => 'user-guide',
            'cluster' => 'sell',
            'route' => 'marketing.docs.tickets',
            'path' => '/docs/tickets',
            'feature' => 'marketing.ticketing',
            'title' => 'Selling Tickets',
            'blurb' => 'Set up ticketing and manage sales.',
            'icon' => 'ticket',
            'shot' => 'tickets--sales',
            'shot_alt' => 'The Sales page, listing orders',
            'published' => '2024-01-01',
            'modified' => '2026-11-11',
        ],

        'subscriptions' => [
            'group' => 'user-guide',
            'cluster' => 'sell',
            'route' => 'marketing.docs.subscriptions',
            'path' => '/docs/subscriptions',
            'feature' => 'marketing.passes',
            'title' => 'Subscriptions & Passes',
            'nav_title' => 'Subscriptions & Passes',
            'blurb' => 'Sell one pass a guest reuses across many events.',
            'icon' => 'pass',
            'shot' => 'creating-events--tickets-tab',
            'shot_alt' => 'The Tickets tab of an event, where a ticket type becomes a pass',
            'published' => '2026-06-11',
            'modified' => '2026-10-23',
        ],

        'allocated-seating' => [
            'group' => 'user-guide',
            'cluster' => 'sell',
            'route' => 'marketing.docs.allocated_seating',
            'path' => '/docs/allocated-seating',
            'feature' => 'marketing.allocated_seating',
            'title' => 'Allocated Seating',
            'blurb' => 'Sell reserved seats from a plan of your venue.',
            'icon' => 'seats',
            'shot' => 'allocated-seating--designer',
            'shot_alt' => 'The seating plan designer',
            'published' => '2026-08-23',
            'modified' => '2026-10-15',
        ],

        'gift-cards' => [
            'group' => 'user-guide',
            'cluster' => 'sell',
            'route' => 'marketing.docs.gift_cards',
            'path' => '/docs/gift-cards',
            'feature' => 'marketing.gift_cards',
            'title' => 'Gift Cards',
            'blurb' => 'Sell prepaid gift cards buyers send to someone else.',
            'icon' => 'gift',
            'shot' => 'gift-cards--settings',
            'shot_alt' => 'The Gift cards row of a schedule\'s Tickets tab',
            'published' => '2026-07-16',
            'modified' => '2026-10-23',
        ],

        'appointments' => [
            'group' => 'user-guide',
            'cluster' => 'sell',
            'route' => 'marketing.docs.appointments',
            'path' => '/docs/appointments',
            'feature' => 'marketing.appointments',
            'title' => 'Appointments',
            'blurb' => 'Let guests book a time with you on a public page.',
            'icon' => 'clock',
            'shot' => 'appointments--types',
            'shot_alt' => 'The Appointments tab, listing appointment types',
            'published' => '2026-07-26',
            'modified' => '2026-10-23',
        ],

        'sharing' => [
            'group' => 'user-guide',
            'cluster' => 'promote',
            'route' => 'marketing.docs.sharing',
            'path' => '/docs/sharing',
            'feature' => 'marketing.embed_calendar',
            'title' => 'Sharing Your Schedule',
            'nav_title' => 'Sharing',
            'blurb' => 'Embed, share on social, and grow followers.',
            'icon' => 'share',
            'shot' => 'sharing--embed-dialog',
            'shot_alt' => 'The Embed Schedule dialog',
            'published' => '2024-01-01',
            'modified' => '2026-11-28',
        ],

        'event-graphics' => [
            'group' => 'user-guide',
            'cluster' => 'promote',
            'route' => 'marketing.docs.event_graphics',
            'path' => '/docs/event-graphics',
            'feature' => 'marketing.event_graphics',
            'title' => 'Event Graphics',
            'blurb' => 'Generate shareable images for social media.',
            'icon' => 'image',
            'shot' => 'event-graphics--graphic-page',
            'shot_alt' => 'The Events Graphic page',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'newsletters' => [
            'group' => 'user-guide',
            'cluster' => 'promote',
            'route' => 'marketing.docs.newsletters',
            'path' => '/docs/newsletters',
            'feature' => 'marketing.newsletters',
            'title' => 'Newsletters',
            'blurb' => 'Send branded emails to your audience.',
            'icon' => 'mail',
            'shot' => 'newsletters--create',
            'shot_alt' => 'The newsletter builder',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'boost' => [
            'group' => 'user-guide',
            'cluster' => 'promote',
            'route' => 'marketing.docs.boost',
            'path' => '/docs/boost',
            'feature' => 'marketing.boost',
            'title' => 'Boost',
            'blurb' => 'Promote events with automated Facebook and Instagram ads.',
            'icon' => 'megaphone',
            'shot' => 'boost--page',
            'shot_alt' => 'The Boost Event page',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'managing-schedules' => [
            'group' => 'user-guide',
            'cluster' => 'manage',
            'route' => 'marketing.docs.managing_schedules',
            'path' => '/docs/managing-schedules',
            'feature' => 'marketing.team_scheduling',
            'title' => 'Managing Schedules',
            'blurb' => 'Manage events, team, availability, requests, and more.',
            'icon' => 'clipboard',
            'shot' => 'managing-schedules--requests-tab',
            'shot_alt' => 'The Requests tab, with an event waiting for an answer',
            'published' => '2024-01-01',
            'modified' => '2026-11-28',
        ],

        'vendor-maps' => [
            'group' => 'user-guide',
            'cluster' => 'manage',
            'route' => 'marketing.docs.vendor_maps',
            'path' => '/docs/vendor-maps',
            'feature' => 'marketing.vendor_map',
            'title' => 'Vendor Maps',
            'blurb' => 'A map of a market, fair or expo that vendors claim and shoppers open.',
            'icon' => 'map',
            'shot' => 'vendor-maps--tab',
            'shot_alt' => 'The Vendor map tab of a farmers market, with requests waiting',
            'published' => '2026-11-23',
            'modified' => '2026-11-23',
        ],

        'analytics' => [
            'group' => 'user-guide',
            'cluster' => 'manage',
            'route' => 'marketing.docs.analytics',
            'path' => '/docs/analytics',
            'feature' => 'marketing.analytics',
            'title' => 'Analytics',
            'blurb' => 'Track views, devices, traffic sources, and conversions.',
            'icon' => 'chart',
            'shot' => 'analytics--dashboard',
            'shot_alt' => 'The Analytics page',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'account-settings' => [
            'group' => 'user-guide',
            'cluster' => 'manage',
            'route' => 'marketing.docs.account_settings',
            'path' => '/docs/account-settings',
            'title' => 'Account Settings',
            'blurb' => 'Manage your profile, payments, and API access.',
            'icon' => 'account',
            'shot' => 'account-settings--settings',
            'shot_alt' => 'The Settings page',
            'published' => '2024-01-01',
            'modified' => '2026-11-28',
        ],

        'referral-program' => [
            'group' => 'user-guide',
            'cluster' => 'manage',
            'route' => 'marketing.docs.referral_program',
            'path' => '/docs/referral-program',
            'title' => 'Referral Program',
            'blurb' => 'Earn free months by referring other organizers.',
            'icon' => 'referral',
            'shot' => 'referral-link',
            'shot_alt' => 'The Referral Program page',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        // ---- Selfhost -------------------------------------------------------

        'selfhost/index' => [
            'group' => 'selfhost',
            'hub' => true,
            'route' => 'marketing.docs.selfhost',
            'path' => '/docs/selfhost',
            'feature' => 'marketing.selfhost',
            'title' => 'Selfhost',
            'nav_title' => 'Overview',
            'blurb' => 'Install, configure and run Event Schedule on your own server.',
            'icon' => 'server',
            'published' => '2024-01-01',
            'modified' => '2026-11-11',
        ],

        'selfhost/installation' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.installation',
            'path' => '/docs/selfhost/installation',
            'feature' => 'marketing.open_source',
            'title' => 'Installation',
            'blurb' => 'Step-by-step server setup: database, web server, and first run.',
            'icon' => 'terminal',
            'published' => '2024-01-01',
            'modified' => '2026-11-11',
        ],

        'selfhost/docker' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.docker',
            'path' => '/docs/selfhost/docker',
            'feature' => 'marketing.open_source',
            'title' => 'Docker',
            'blurb' => 'Run it with Docker Compose: HTTPS behind a proxy, email, Stripe, backups and updates.',
            'icon' => 'code',
            'published' => '2026-11-06',
            'modified' => '2026-11-06',
        ],

        'selfhost/synology' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.synology',
            'path' => '/docs/selfhost/synology',
            'feature' => 'marketing.open_source',
            'title' => 'Synology NAS',
            'blurb' => 'Run the Docker setup in Container Manager, with HTTPS from DSM\'s reverse proxy and backups to Hyper Backup.',
            'icon' => 'server',
            'published' => '2026-12-04',
            'modified' => '2026-12-04',
        ],

        'selfhost/stripe' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.stripe',
            'path' => '/docs/selfhost/stripe',
            'feature' => 'marketing.stripe',
            'title' => 'Stripe Integration',
            'nav_title' => 'Stripe',
            'blurb' => 'Stripe, PayPal, Payfast, Razorpay and Invoice Ninja on a selfhost or SaaS install, and how refunds work.',
            'icon' => 'credit-card',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'selfhost/google-calendar' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.google_calendar',
            'path' => '/docs/selfhost/google-calendar',
            'feature' => 'marketing.google_calendar',
            'title' => 'Google Calendar',
            'blurb' => 'Bidirectional Google Calendar sync.',
            'icon' => 'calendar',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'selfhost/google-wallet' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.google_wallet',
            'path' => '/docs/selfhost/google-wallet',
            'title' => 'Google Wallet',
            'blurb' => 'Let buyers save tickets to Google Wallet.',
            'icon' => 'ticket',
            'published' => '2026-09-07',
            'modified' => '2026-11-11',
        ],

        'selfhost/apple-wallet' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.apple_wallet',
            'path' => '/docs/selfhost/apple-wallet',
            'title' => 'Apple Wallet',
            'blurb' => 'Let buyers save tickets to Apple Wallet.',
            'icon' => 'ticket',
            'published' => '2026-11-11',
            'modified' => '2026-11-11',
        ],

        'selfhost/microsoft-calendar' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.microsoft_calendar',
            'path' => '/docs/selfhost/microsoft-calendar',
            'feature' => 'marketing.outlook_calendar',
            'title' => 'Outlook Calendar',
            'blurb' => 'Bidirectional Outlook sync via Microsoft Graph.',
            'icon' => 'calendar',
            'published' => '2026-07-14',
            'modified' => '2026-10-23',
        ],

        'selfhost/email' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.email',
            'path' => '/docs/selfhost/email',
            'title' => 'Email Setup',
            'nav_title' => 'Email',
            'blurb' => 'Set up SMTP, Amazon SES or another mail driver, and see which emails go out automatically.',
            'icon' => 'mail',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'selfhost/ai' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.ai',
            'path' => '/docs/selfhost/ai',
            'feature' => 'marketing.ai',
            'title' => 'AI Setup',
            'nav_title' => 'AI',
            'blurb' => 'Configure Google Gemini or OpenAI for import, scanning and translation.',
            'icon' => 'sparkles',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'selfhost/boost' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.boost',
            'path' => '/docs/selfhost/boost',
            'feature' => 'marketing.boost',
            'title' => 'Boost Setup',
            'nav_title' => 'Boost',
            'blurb' => 'Configure the Meta ads integration behind the boost feature.',
            'icon' => 'megaphone',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'selfhost/admin' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.admin',
            'path' => '/docs/selfhost/admin',
            'title' => 'Admin Panel',
            'blurb' => 'Monitor users, revenue and analytics, and manage platform settings.',
            'icon' => 'shield',
            'published' => '2024-01-01',
            'modified' => '2026-11-28',
        ],

        'selfhost/federation' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.federation',
            'path' => '/docs/selfhost/federation',
            'title' => 'Event Schedule Network',
            'blurb' => 'Share your public events with the eventschedule.com listings.',
            'icon' => 'globe',
            'published' => '2026-07-26',
            'modified' => '2026-10-23',
        ],

        'selfhost/accessibility' => [
            'group' => 'selfhost',
            'route' => 'marketing.docs.selfhost.accessibility',
            'path' => '/docs/selfhost/accessibility',
            'title' => 'Web accessibility',
            'nav_title' => 'Accessibility',
            'blurb' => 'Accessibility declarations, configuration and user-generated content.',
            'icon' => 'accessibility',
            'published' => '2026-05-03',
            'modified' => '2026-10-23',
        ],

        // ---- SaaS -----------------------------------------------------------

        'saas/setup' => [
            'group' => 'saas',
            'hub' => true,
            'route' => 'marketing.docs.saas.setup',
            'path' => '/docs/saas',
            'feature' => 'marketing.saas',
            'title' => 'SaaS Setup',
            'nav_title' => 'Overview',
            'blurb' => 'Subdomain-based multi-tenant routing, branding and plans.',
            'icon' => 'cloud',
            'published' => '2024-01-01',
            'modified' => '2026-11-11',
        ],

        'saas/custom-domains' => [
            'group' => 'saas',
            'route' => 'marketing.docs.saas.custom_domains',
            'path' => '/docs/saas/custom-domains',
            'feature' => 'marketing.saas',
            'title' => 'Custom Domains',
            'blurb' => 'Let Enterprise schedules use their own domain, by redirect or served directly with automatic SSL.',
            'icon' => 'link',
            'published' => '2026-02-01',
            'modified' => '2026-10-23',
        ],

        'saas/twilio' => [
            'group' => 'saas',
            'route' => 'marketing.docs.saas.twilio',
            'path' => '/docs/saas/twilio',
            'feature' => 'marketing.saas',
            'title' => 'Twilio Integration',
            'nav_title' => 'Twilio',
            'blurb' => 'Phone verification, SMS invitations and WhatsApp event creation.',
            'icon' => 'phone',
            'published' => '2026-02-27',
            'modified' => '2026-10-23',
        ],

        'saas/facebook-login' => [
            'group' => 'saas',
            'route' => 'marketing.docs.saas.facebook_login',
            'path' => '/docs/saas/facebook-login',
            'feature' => 'marketing.saas',
            'title' => 'Facebook Login',
            'blurb' => 'Let your customers sign up and log in with Facebook.',
            'icon' => 'account',
            'published' => '2026-09-23',
            'modified' => '2026-10-23',
        ],

        'saas/federation' => [
            'group' => 'saas',
            'route' => 'marketing.docs.saas.federation',
            'path' => '/docs/saas/federation',
            'feature' => 'marketing.saas',
            'title' => 'Event Schedule Network',
            'blurb' => 'Share your public events with the eventschedule.com listings.',
            'icon' => 'globe',
            'published' => '2026-07-26',
            'modified' => '2026-10-23',
        ],

        // SaaS group only: a single-tenant selfhost has no free tier, so nothing is ever
        // monetized there and the page would only confuse.
        'saas/monetization' => [
            'group' => 'saas',
            'route' => 'marketing.docs.saas.monetization',
            'path' => '/docs/saas/monetization',
            'feature' => 'marketing.saas',
            'title' => 'Monetization',
            'blurb' => 'Show ads on free schedules and sell promotional placement to paid ones.',
            'icon' => 'megaphone',
            'published' => '2026-07-28',
            'modified' => '2026-10-23',
        ],

        // ---- Developer ------------------------------------------------------

        'developer/api' => [
            'group' => 'developer',
            'hub' => true,
            'layout' => 'reference',
            'route' => 'marketing.docs.developer.api',
            'path' => '/docs/developer/api',
            'feature' => 'marketing.for_ai_agents',
            'title' => 'API Reference',
            'blurb' => 'Programmatically manage schedules and events over REST.',
            'icon' => 'code',
            'published' => '2024-01-01',
            'modified' => '2026-10-23',
        ],

        'developer/webhooks' => [
            'group' => 'developer',
            'route' => 'marketing.docs.developer.webhooks',
            'path' => '/docs/developer/webhooks',
            'title' => 'Webhooks',
            'blurb' => 'HMAC-signed POST notifications for sales, events and check-ins.',
            'icon' => 'webhook',
            'published' => '2026-03-01',
            'modified' => '2026-10-23',
        ],

    ],

];
