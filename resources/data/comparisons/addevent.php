<?php

/*
 * The /addevent-alternative page: AddEvent against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

return [
    'name' => 'AddEvent',
    'key' => 'addevent',
    'slug' => 'addevent-alternative',
    'meta_title' => 'AddEvent Alternative With Ticketing Built In | Event Schedule',
    'tagline' => 'A complete event platform that goes beyond "Add to Calendar" buttons.',
    'description' => 'Compare Event Schedule with AddEvent: ticketing, public event pages and a live calendar feed, free, with Pro at '.plan_price(self::planPrice()).'/mo against calendar buttons at $29/mo.',
    'keywords' => 'addevent alternative, add to calendar alternative, addevent competitor, event calendar platform, calendar button alternative',
    'about' => 'AddEvent is a calendar marketing tool focused on "Add to Calendar" buttons, subscription calendars, and RSVP collection. It helps drive event attendance through calendar engagement but does not offer ticketing or event management features.',
    'competitor_strengths' => [
        'Industry-leading "Add to Calendar" buttons supporting all major calendar apps',
        'Subscription calendars that auto-sync updates to followers\' personal calendars',
        'Easy integration with websites, emails, and marketing platforms',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (100 clicks/mo, 20 RSVPs)', true],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'From $36/mo (monthly billing)', true],
            ['Platform fees', '0%', 'N/A (no ticketing)', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'N/A (no ticketing)', true],
        ],
        'Events & Calendar' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'No', true],
            ['Unlimited ticket sales', 'Yes (Pro)', 'N/A (no ticketing)', true],
            ['QR check-ins', 'Yes (Free)', 'No', true],
            ['Free event RSVP', 'Yes (Free)', 'Yes (limited)', true],
            ['Recurring events', 'Yes (Free)', 'Yes', false],
            ['Online events', 'Yes (Free)', 'Yes (join links, Zoom and webinar integrations)', false],
            ['Event polls', 'Yes (Pro)', 'No', true],
            ['Promo/discount codes', 'Yes (Pro)', 'No', true],
            ['Post-event feedback', 'Yes (Pro)', 'No', true],
            ['Add to calendar buttons', 'Yes (Free)', 'Yes (core feature)', false],
            ['Subscription calendars', 'Yes (Free)', 'Yes (core feature)', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (every plan)', false],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'Import only (one-way)', true],
            ['CalDAV sync', 'Yes (Free)', 'No', true],
            ['Newsletters', 'Yes (Free)', 'RSVP emails only', true],
        ],
        'Customization' => [
            ['Custom domains', 'Yes (Enterprise)', 'Yes (via support)', false],
            ['Remove branding', 'Yes (Pro)', 'Yes (paid plans)', false],
            ['Custom fields', 'Yes (Pro)', 'Yes (RSVP forms)', false],
            ['Custom CSS', 'Yes (Pro)', 'Yes (Professional+)', false],
            ['Built-in analytics', 'Yes (Free)', 'Yes (paid plans)', false],
        ],
        'Unique Features' => [
            ['AI suite (event parsing, flyer gen, style gen)', 'Parsing on Free, flyer and style on Enterprise', 'No', true],
            ['Event graphics gen', 'Yes (Free)', 'No', true],
            ['Sub-schedules', 'Yes (Free)', 'No', true],
            ['Fan videos & comments', 'Yes (Free)', 'No', true],
            ['Private/password-protected events', 'Yes (Enterprise)', 'No', true],
            ['Availability management', 'Yes (Enterprise)', 'No', true],
            ['WhatsApp event creation', 'Yes (Enterprise)', 'No', true],
            ['Carpool matching', 'Yes (Pro)', 'No', true],
            ['Sponsor/partner logos', 'Yes (Pro)', 'No', true],
            ['Scheduled graphic emails', 'Yes (Enterprise)', 'No', true],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Yes (Small Business+)', false],
            ['Webhooks', 'Yes (Pro)', 'No (Zapier only)', true],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Full Ticketing',
            'description' => 'Sell tickets with QR check-in and zero platform fees. AddEvent has no ticketing whatsoever.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Public Event Pages',
            'description' => 'SEO-optimized event pages with rich descriptions. AddEvent only offers calendar/RSVP landing pages.',
            'icon' => 'globe',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => plan_price(self::planPrice()).'/mo vs $36/mo',
            'description' => 'AddEvent Small Business is $36/mo on monthly billing, less when paid yearly, and has no ticketing. Event Schedule takes free registrations on the free plan, and paid tickets are on Pro.',
            'icon' => 'percent',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'AI Event Parsing',
            'description' => 'Paste event details and AI extracts everything automatically. Not available on AddEvent.',
            'icon' => 'ai',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Bidirectional Google, Outlook and CalDAV sync. AddEvent only imports one-way.',
            'icon' => 'calendar',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Fully open source with selfhosting. Selfhost for full ownership of your event data and platform.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Google Calendar', 'route' => 'marketing.compare_google_calendar'],
        ['name' => 'Luma', 'route' => 'marketing.compare_luma'],
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
    ],
    'why_choose' => [
        'summary' => 'AddEvent puts a calendar button on pages that live somewhere else. Event Schedule is the page itself: the listing, the sign-up form and the checkout, with a calendar subscription built in.',
        'points' => [
            'Free registration with no cap on sign-ups, where AddEvent\'s free plan stops at 20 RSVPs',
            'Priced tickets on Pro and QR scanning at the door on every plan, neither of which AddEvent offers',
            'Google, Outlook and CalDAV kept in step in both directions, not imported one way',
            'A live feed followers subscribe to once, and a one-date calendar file on each event page as well',
            'Newsletters to everyone who follows the schedule, rather than RSVP emails alone',
            'Webhooks on Pro that post straight to your own address, without routing through Zapier',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Read your events in from a link', 'description' => 'Run import from a link on the page or calendar address where your events are listed. An .ics or webcal address is copied directly, a year ahead, and costs nothing from the AI allowance.', 'doc' => 'ai-import#link-import'],
        ['title' => 'Switch on registration', 'description' => 'Where AddEvent collected RSVPs, press Free registration on the event\'s Tickets tab. Leave the limit blank for unlimited sign-ups.', 'doc' => 'tickets#registration'],
        ['title' => 'Give subscribers the new feed', 'description' => 'Each schedule has a public iCal feed. Share it where your AddEvent subscription link used to go, and calendars that add it re-read it on their own.', 'doc' => 'sharing#calendar-feeds'],
        ['title' => 'Embed the calendar on your site', 'description' => 'Put the schedule\'s embed code where the AddEvent widget sat. It loads live, so an event you add or move appears on your site with nothing to update.', 'doc' => 'sharing#embed'],
    ],
    'limits' => [
        ['tag' => 'No buttons for other sites', 'title' => 'Add to Calendar lives on our pages', 'text' => 'Event Schedule does not make standalone calendar buttons to paste into your own pages, emails or ads. Add to Calendar sits on each of its event pages, and the embeddable calendar and live feed cover your website and your subscribers.'],
        ['tag' => 'No marketing connectors', 'title' => 'Webhooks, not integrations', 'text' => 'There are no ready-made connectors for email marketing or CRM platforms, and no Zapier app. On Pro, a REST API and webhooks let you wire one up yourself.'],
        ['tag' => 'Domains are Enterprise', 'title' => 'Your own address is the top plan', 'text' => 'Serving a schedule from your own domain is part of Enterprise, where AddEvent sets one up through its support team. On Free and Pro every schedule has an address of its own on a subdomain.'],
    ],
    'faq' => [
        ['question' => 'Is it easy to switch from AddEvent to Event Schedule?', 'answer' => 'Yes. Create a free schedule and add your events manually or via AI import. Event Schedule provides a full event management platform, not just a calendar widget.'],
        ['question' => 'How does Event Schedule pricing compare to AddEvent?', 'answer' => 'AddEvent\'s Small Business plan is $36/mo on monthly billing, and less when paid yearly. Event Schedule Pro is '.plan_price(self::planPrice()).'/mo with zero platform fees. Even the free plan includes unlimited events, two-way calendar sync, unlimited free registration and newsletters.'],
        ['question' => 'How is Event Schedule different from AddEvent?', 'answer' => 'AddEvent focuses on calendar add-to-calendar buttons and embeds. Event Schedule is a complete event management platform with ticketing, QR check-ins, newsletters, AI import, and public schedule pages.'],
        ['question' => 'Can people subscribe to my calendar, like an AddEvent subscription calendar?', 'answer' => 'Yes, free. Every schedule has a live calendar feed that visitors subscribe to from the sign-up panel or an event\'s Add to Calendar menu, and every event page offers Add to Calendar for a single date. Their calendar re-reads the feed, so a moved date updates itself. AddEvent remains the specialist for calendar buttons placed on other sites and in email campaigns.'],
        ['question' => 'Can events I keep in Google Calendar stay there?', 'answer' => 'Yes. Connect the calendar under Integrations and pick a sync direction: from Google, to Google, or both ways. Events that arrive from Google can wait as drafts until you publish them, and Outlook offers the same choices, free on every plan.'],
        ['question' => 'Can visitors join my mailing list from my own site?', 'answer' => 'Yes, free. The embed dialog offers a sign-up form beside the calendar, so visitors to your site can join the schedule\'s mailing list without leaving it. Once they confirm, an automatic digest tells them about new events.'],
    ],
];
