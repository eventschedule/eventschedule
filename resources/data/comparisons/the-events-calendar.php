<?php

/*
 * The /the-events-calendar-alternative page: The Events Calendar against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// The Events Calendar cells checked 2026-09-23 against liquidweb.com/software/the-events-calendar (tier prices),
// wordpress.org/plugins/the-events-calendar and /event-tickets (GPL, free features, 2% Tickets Commerce fee)
// and docs.nexcess.com (waitlist, embed). Webhooks, team roles and custom CSS were not verified and are left out.
return [
    'name' => 'The Events Calendar',
    'key' => 'the-events-calendar',
    'slug' => 'the-events-calendar-alternative',
    'meta_title' => 'The Events Calendar Alternative, No Plugins | Event Schedule',
    'tagline' => 'Event pages, ticketing and calendar sync without installing or updating a WordPress plugin.',
    'description' => 'Compare Event Schedule with The Events Calendar for WordPress: hosted or selfhosted, two-way calendar sync, and Pro at '.plan_price(self::planPrice()).'/mo instead of from $399 a year.',
    'keywords' => 'the events calendar alternative, wordpress event calendar alternative, events calendar pro alternative, wordpress events plugin alternative, event tickets plus alternative',
    'about' => 'The Events Calendar is a WordPress plugin, now sold by Liquid Web, that adds an event calendar to your own WordPress site. The core plugin is free and GPL-licensed on wordpress.org, and paid tiers add recurring events, check-in, seating maps and email campaigns.',
    'competitor_strengths' => [
        'A free, GPL-licensed core plugin with several calendar views and a WordPress REST API',
        'Runs inside your own WordPress site and theme',
        'A wide range of add-ons, from event imports to seating maps and email campaigns',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (core plugin)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'From $399/yr (Pro)', true],
            ['Platform fees', '0%', '2% on the free Event Tickets plugin, 0% on Pro and Elite', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Stripe/PayPal/Square, WooCommerce on Pro', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes (Event Tickets plugin)', false],
            ['QR check-ins', 'Yes (Free)', 'Yes (Pro tier)', true],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes (Event Tickets Plus)', false],
            ['Recurring events', 'Yes (Free)', 'Yes (paid tiers)', true],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes', false],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes (coupons, paid tiers)', false],
            ['Reserved seating', 'Yes (Enterprise)', 'Yes (Elite tier)', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Elite tier only ($599/yr)', true],
            ['Donations / pay what you want', 'Yes (Pro)', 'Through WooCommerce or GiveWP add-ons', false],
            ['Promoter links with commission', 'Yes (Pro)', 'No', true],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'Calendar export and one-way imports', true],
            ['Newsletters', 'Yes (Free)', 'Yes (Elite tier)', true],
        ],
        'Customization' => [
            ['Custom domains', 'Yes (Enterprise)', 'Runs on your own WordPress domain', false],
            ['Custom fields', 'Yes (Pro)', 'Yes (Pro tier)', false],
            ['Built-in analytics', 'Yes (Free)', 'Attendee reports', false],
        ],
        'Unique Features' => [
            ['Hosted service', 'Yes (Free)', 'No (you run the WordPress site)', true],
            ['Embeddable calendar', 'Yes (Free)', 'Yes (month view embed)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Yes (free core plugin)', false],
            ['Open source', 'Yes', 'Yes (GPLv2 or later)', false],
            ['Selfhosting', 'Yes', 'Yes (on WordPress)', false],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'No WordPress Required',
            'description' => 'Event Schedule is a hosted service with a free plan, so there is no WordPress site, plugin stack or update cycle to keep running. Self-hosting stays available if you want it.',
            'icon' => 'globe',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => plan_price(self::planPrice()).'/mo vs $399/yr',
            'description' => 'Event Schedule Pro is '.plan_price(self::planPrice()).'/mo with a '.self::trialDays().'-day free trial. The Events Calendar paid tiers are $399 and $599 a year, renewed annually.',
            'icon' => 'dollar',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Zero Platform Fees',
            'description' => 'Event Schedule takes no platform fee on any plan, and paid tickets are on Pro. The free Event Tickets plugin takes a 2% application fee on each sale.',
            'icon' => 'percent',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free. The Events Calendar exports to calendar apps and imports feeds in one direction.',
            'icon' => 'calendar',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Built-in Newsletters',
            'description' => 'Email the people who follow your schedule on every plan. On The Events Calendar, email campaigns are part of the Elite tier.',
            'icon' => 'mail',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'AI Event Parsing',
            'description' => 'Paste event details or upload a flyer and the parser fills in the name, date, time and venue for you to check, on every plan.',
            'icon' => 'ai',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Timely', 'route' => 'marketing.compare_timely'],
        ['name' => 'Tockify', 'route' => 'marketing.compare_tockify'],
        ['name' => 'Google Calendar', 'route' => 'marketing.compare_google_calendar'],
    ],
    'why_choose' => [
        'summary' => 'Against a WordPress plugin, the question is who keeps the event system running. Event Schedule is hosted for you, includes recurring events and door check-in on its free plan, where the plugin keeps them for paid tiers, and still lets you run your own copy.',
        'points' => [
            'Recurring series on the free plan, where the plugin keeps them for its paid tiers',
            'QR tickets scanned at the door on Free, where the plugin\'s check-in starts at its Pro tier',
            'Newsletters to your followers on every plan, with no move up to Elite',
            'Nothing added to your WordPress install: no plugin to update and no tables in its database, just one Custom HTML block',
            'Pro at '.plan_price(self::planPrice()).' a month, where the plugin\'s paid tiers start at $399 and renew each year',
            'Open source on both sides, but here as its own PHP and MySQL app, and a selfhosted copy resolves to Enterprise',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Start a schedule beside the site', 'description' => 'Free and hosted, so nothing changes on your WordPress site until you swap the calendar. The plugin can keep running while you check the copy.', 'doc' => 'getting-started#create-schedule'],
        ['title' => 'Read the plugin\'s calendar export', 'description' => 'Paste the iCal export address of your events calendar into Import from a link. A calendar feed is read directly, for the next twelve months, with no AI involved.', 'doc' => 'ai-import#link-import'],
        ['title' => 'Replace the calendar page with one block', 'description' => 'Copy the iframe from Embed Schedule and paste it into a Custom HTML block on your Events page. In the classic editor, paste it on the Text tab.', 'doc' => 'sharing#embed'],
        ['title' => 'Move Event Tickets to the Tickets tab', 'description' => 'Free registrations carry on at no cost. Priced tickets are Pro, through your own Stripe or PayPal account and without the 2% application fee.', 'doc' => 'tickets#payment'],
    ],
    'limits' => [
        ['tag' => 'Not inside your theme', 'title' => 'Events live on the schedule\'s pages', 'text' => 'The plugin runs inside your WordPress site and wears your theme. Here the calendar arrives in an iframe styled by the schedule\'s own colors and typeface, and each event page sits at the schedule\'s address rather than on your WordPress domain.'],
        ['tag' => 'No Square or WooCommerce', 'title' => 'A different set of payment options', 'text' => 'The plugin can take payment through Square, or through WooCommerce on its Pro tier, and Event Schedule supports neither. Payment goes to your own Stripe, PayPal, Payfast or Razorpay account instead, and Invoice Ninja can bill a sale as an invoice.'],
        ['tag' => 'Selfhost is its own app', 'title' => 'Not an upload to WordPress hosting', 'text' => 'A selfhosted Event Schedule is a Laravel application that needs PHP 8.2 or newer, MySQL or MariaDB and a cron entry, not a plugin you add to an existing WordPress host. If that is more server than you want, the hosted service has nothing to install.'],
    ],
    'faq' => [
        ['question' => 'Do I need a WordPress site to use Event Schedule?', 'answer' => 'No. Your schedule gets its own page and an embeddable calendar, so it works with WordPress or any other website builder. On a WordPress site, the calendar goes on a page with one iframe tag.'],
        ['question' => 'How does Event Schedule pricing compare to The Events Calendar?', 'answer' => 'The core plugin is free, and the paid tiers are $399 and $599 a year. Event Schedule has a free plan, and Pro is '.plan_price(self::planPrice()).'/mo with zero platform fees on ticket sales.'],
        ['question' => 'Is Event Schedule open source like The Events Calendar?', 'answer' => 'Yes, both are. The Events Calendar is GPL-licensed and runs inside WordPress. Event Schedule is a standalone app you can selfhost on PHP and MySQL, and a selfhosted install resolves to Enterprise.'],
        ['question' => 'Can I move my events off WordPress?', 'answer' => 'Yes. Paste your event listings or upload flyers and the AI parser fills in the details for you to check, fifty a day on the free and Pro plans. Then embed the new calendar on your WordPress page, or link to your schedule instead.'],
        ['question' => 'Can the embedded calendar match my WordPress site?', 'answer' => 'Mostly. The embed can follow each visitor\'s light or dark setting or be pinned to either, and you choose the month calendar or the list for it. The schedule\'s own colors and typeface style what is inside the frame, and custom CSS for the schedule\'s pages is on Pro.'],
        ['question' => 'Can visitors submit their own events to the calendar?', 'answer' => 'Yes, on every plan. A venue or curator schedule takes requests through a form, and you decide whether a submitted event needs your approval, or an account, before it appears. Requests wait for you on the Requests tab.'],
    ],
];
