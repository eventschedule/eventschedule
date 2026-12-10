<?php

/*
 * The /timely-alternative page: Timely against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Timely cells checked 2026-09-23 against time.ly/pricing, time.ly/event-management-software-features,
// help.time.ly (ticket fees, import feeds, private calendars). Two-way sync was not found and is not claimed.
return [
    'name' => 'Timely',
    'key' => 'timely',
    'slug' => 'timely-alternative',
    'meta_title' => 'Timely Alternative With a Free Plan | Event Schedule',
    'tagline' => 'An event calendar with ticketing built in, a free plan, and zero platform fees.',
    'description' => 'Compare Event Schedule with Timely: a free plan and published prices where Timely quotes on request, zero platform fees on tickets, and calendar sync both ways.',
    'keywords' => 'timely alternative, time.ly alternative, timely event calendar alternative, event calendar software, timely competitor',
    'about' => 'Timely (time.ly) is hosted event calendar and event management software used by nonprofits, schools, universities, tourism boards and media companies. Its plans are billed annually, and registration and ticketing are sold as an add-on.',
    'competitor_strengths' => [
        'Many calendar views, including stream, tile, posterboard, map and year',
        'A registration and ticketing add-on with time-slot bookings, badge printing and QR check-in',
        'Built for institutions, with WCAG 2.1 AA, SSO on Enterprise and community event submissions',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'No', true],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'Not published (request pricing or book a demo)', true],
            ['Platform fees', '0%', '2.5% + $0.90 per paid ticket (add-on)', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Timely Pay/Stripe/Square/PayPal/Authorize.net', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes (paid add-on)', false],
            ['QR check-ins', 'Yes (Free)', 'Yes (add-on)', false],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes (add-on)', false],
            ['Recurring events', 'Yes (Free)', 'Yes', false],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes ($0.90 per registration)', true],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes (add-on)', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (with the ticketing add-on)', false],
            ['Donations / pay what you want', 'Yes (Pro)', 'No', true],
            ['Promoter links with commission', 'Yes (Pro)', 'No', true],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'Imports feeds (two-way sync not listed)', true],
            ['Newsletters', 'Yes (Free)', 'Mailchimp integration (Growth plan and up)', true],
        ],
        'Customization' => [
            ['Custom domains', 'Yes (Enterprise)', 'Yes (Professional and up)', false],
            ['Remove branding', 'Yes (Pro)', 'Yes (Enterprise)', true],
            ['Custom fields', 'Yes (Pro)', 'Yes (add-on, up to 8)', false],
            ['Built-in analytics', 'Yes (Free)', 'Yes (Professional and up)', true],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Yes', false],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Yes (logged-in users only)', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (3 on Growth, 4 on Professional, custom on Enterprise)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Yes (Enterprise)', true],
            ['Webhooks', 'Yes (Pro)', 'Yes (Enterprise)', true],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'A Free Plan',
            'description' => 'Event Schedule has a free plan with unlimited events and the embeddable calendar. Every Timely plan is paid and billed annually, at a price Timely quotes on request.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => '0% Platform Fees',
            'description' => 'Timely\'s ticketing add-on charges 2.5% + $0.90 per paid ticket and $0.90 per free registration. Event Schedule takes no platform fee on any plan.',
            'icon' => 'percent',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free. Timely imports calendar feeds on an hourly schedule and does not list two-way sync.',
            'icon' => 'calendar',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Built-in Newsletters',
            'description' => 'Email the people who follow your schedule from inside the app. Timely connects to Mailchimp from its Growth plan up.',
            'icon' => 'mail',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'API and Webhooks on Pro',
            'description' => 'The REST API and webhooks come with Pro at '.plan_price(self::planPrice()).'/mo. On Timely both are Enterprise features.',
            'icon' => 'code',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Timely is a hosted service only.',
            'icon' => 'globe',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'The Events Calendar', 'route' => 'marketing.compare_the_events_calendar'],
        ['name' => 'Tockify', 'route' => 'marketing.compare_tockify'],
        ['name' => 'AddEvent', 'route' => 'marketing.compare_addevent'],
    ],
    'why_choose' => [
        'summary' => 'Timely is calendar software for institutions, billed by the year, with registration and ticketing sold as an add-on. Event Schedule starts on a free plan, and the embed, calendar sync and unlimited free registration are part of it rather than extras.',
        'points' => [
            'A free plan, where every Timely plan is paid and quoted on request',
            'Free registrations cost nothing per person, against $0.90 each on Timely\'s ticketing add-on',
            'Sub-schedules for departments or programs, free, and an embed that can show just one of them',
            'A request form for community submissions on every plan, with your approval before a submitted event goes live',
            'Edits made in Google Calendar, Outlook or a CalDAV calendar come back to the schedule, and edits made here go out',
            'Pro billed by the month at '.plan_price(self::planPrice()).' after a '.self::trialDays().'-day trial, with the REST API and webhooks that Timely keeps for Enterprise',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Open a schedule for the calendar', 'description' => 'One schedule for each public calendar, free. Departments, venues or programs become sub-schedules, and each one gets a page of its own.', 'doc' => 'creating-schedules#customize-subschedules'],
        ['title' => 'Read the feeds Timely was reading', 'description' => 'If your Timely calendar pulls from a Google or Outlook calendar or an .ics feed, paste that same address into Import from a link. A feed is read without AI and uses none of the daily allowance.', 'doc' => 'ai-import#link-import'],
        ['title' => 'Swap the embed code', 'description' => 'Replace the Timely embed on your website with the iframe from Embed Schedule, set to the month calendar or the list. Embedding is free on every plan.', 'doc' => 'sharing#embed'],
        ['title' => 'Move ticketing off the add-on', 'description' => 'Free registration needs no plan and has no charge per person. Priced tickets are on Pro and settle into your own Stripe or PayPal account.', 'doc' => 'tickets#registration'],
    ],
    'limits' => [
        ['tag' => 'Two calendar layouts', 'title' => 'Month or list, not posterboard', 'text' => 'Timely can show a calendar as a stream, tiles, a posterboard, a map or a whole year. A schedule here has a month calendar and a list, and a page can embed both, each in its own frame.'],
        ['tag' => 'No single sign-on', 'title' => 'Staff keep their own logins', 'text' => 'Timely\'s Enterprise plan signs staff in through SSO, and Event Schedule has no SAML or SSO connection. Each team member signs in to an account of their own, with two-factor sign-in available.'],
        ['tag' => 'No badge printing', 'title' => 'QR tickets, not name badges', 'text' => 'Timely\'s ticketing add-on prints attendee badges, which Event Schedule does not do. Every registration comes with a QR ticket that the door scanner checks on any plan, and the live check-in count is on Pro.'],
    ],
    'faq' => [
        ['question' => 'Is it easy to switch from Timely to Event Schedule?', 'answer' => 'Yes. Create a free schedule, then paste event details or upload a flyer and the AI parser fills in the event for you to check. Visitors can follow the schedule, sign up by email, or subscribe to its live calendar feed.'],
        ['question' => 'How does Event Schedule pricing compare to Timely?', 'answer' => 'Timely publishes no plan prices (Growth and Professional are quoted on request, Enterprise after a demo) and has no free plan, and its ticketing add-on charges 2.5% + $0.90 per paid ticket. Event Schedule has a free plan, and Pro is '.plan_price(self::planPrice()).'/mo with zero platform fees on ticket sales.'],
        ['question' => 'Can I embed the calendar on my website like Timely?', 'answer' => 'Yes, on every plan. The embeddable calendar shows your upcoming events on any website, and each event links to its own page, where people can register or buy tickets.'],
        ['question' => 'Are free registrations charged per person?', 'answer' => 'No. Free registration and RSVP are unlimited on every plan, with no per-registration fee. You can set a capacity, and each guest gets a ticket with a QR code that is scanned at the door.'],
        ['question' => 'My Timely calendar is fed from Google Calendar. Can Event Schedule use it?', 'answer' => 'Yes. Connect that Google calendar, or an Outlook one, under Integrations and it syncs both ways on the free plan, so a change made in either place reaches the other. A CalDAV calendar works the same way.'],
        ['question' => 'Can a university or nonprofit split one calendar by department?', 'answer' => 'Yes, with sub-schedules, free. Each sub-schedule has its own page and can be embedded on its own, so a department\'s website shows only its events while the main calendar shows everything. A curator schedule can also gather the events that other schedules publish.'],
    ],
];
