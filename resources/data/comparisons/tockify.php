<?php

/*
 * The /tockify-alternative page: Tockify against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Tockify cells checked 2026-09-23 against tockify.com/i/site/trialPlanPicker, /i/docs/faq/subscription,
// /i/docs/howto/googlesync, /i/docs/howto/whitelabel and /i/docs/api. Prices are the US figures; Tockify
// bills in USD, GBP or EUR by country. Newsletters, QR check-in and webhooks were not verified and are left out.
return [
    'name' => 'Tockify',
    'key' => 'tockify',
    'slug' => 'tockify-alternative',
    'meta_title' => 'Tockify Alternative With Ticketing Built In | Event Schedule',
    'tagline' => 'An embeddable event calendar that also takes registrations and sells tickets, with a free plan.',
    'description' => 'Compare Event Schedule with Tockify: an embeddable calendar with free registration and QR check-in, two-way Google sync, and Pro at '.plan_price(self::planPrice()).'/mo.',
    'keywords' => 'tockify alternative, tockify competitor, embeddable event calendar, website event calendar, free event calendar widget',
    'about' => 'Tockify is a hosted, embeddable website calendar used by museums, theatres, schools, churches and gyms. It has a free plan and paid plans charged per calendar, and it sends visitors to another site for tickets.',
    'competitor_strengths' => [
        'Good-looking, customizable calendar views: agenda, pinboard, month and mini',
        'Simple per-calendar pricing, with a free plan',
        'RSVP forms and events submitted by the public',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (agenda view, 2,000 views/mo)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', '$8/mo per calendar (Premium)', false],
            ['Platform fees', '0%', 'N/A (no ticketing)', false],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'No', true],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'No (links out to your ticket page)', true],
            ['Recurring events', 'Yes (Free)', 'Yes (Premium)', true],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (Premium)', true],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Opt-in on RSVP forms (Premium)', true],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'Google import only (read-only)', true],
        ],
        'Customization' => [
            ['Custom domains', 'Yes (Enterprise)', 'Yes (White Label, for event links)', false],
            ['Remove branding', 'Yes (Pro)', 'Yes (White Label, $40/mo)', true],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Yes', false],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Calendar passcode (experimental)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'No (embedding API only)', true],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Tickets on the Page',
            'description' => 'Tockify sends visitors to another site for tickets. Event Schedule takes free registrations with QR tickets on every plan, and paid tickets on Pro with zero platform fees.',
            'icon' => 'ticket',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Event Graphics',
            'description' => 'Turn your upcoming events into a shareable graphic for social media in one click, free.',
            'icon' => 'image',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free. Tockify reads from Google Calendar with read-only access.',
            'icon' => 'calendar',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Built-in Newsletters',
            'description' => 'Email the people who follow your schedule from inside the app, on every plan.',
            'icon' => 'mail',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Remove Branding on Pro',
            'description' => 'Pro removes the Event Schedule branding. Tockify removes its branding on the White Label plan, at $40/mo.',
            'icon' => 'shield',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Tockify is a hosted service only.',
            'icon' => 'globe',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Timely', 'route' => 'marketing.compare_timely'],
        ['name' => 'The Events Calendar', 'route' => 'marketing.compare_the_events_calendar'],
        ['name' => 'AddEvent', 'route' => 'marketing.compare_addevent'],
    ],
    'why_choose' => [
        'summary' => 'Tockify draws a good-looking calendar and then sends people to another site to pay. Event Schedule keeps the registration, the ticket and the door scan on the page each calendar entry opens.',
        'points' => [
            'Free registration with a QR ticket for each guest on the free plan, where Tockify keeps RSVP forms for Premium',
            'Repeating events on Free: daily, weekly on chosen days, monthly by date or weekday, with dates left out',
            'Sub-schedules split one schedule into programmes, each with its own page and its own embed, at no extra cost',
            'Events the public sends in arrive as requests you accept or turn down, on every plan',
            'Visitors can subscribe to the schedule\'s live calendar feed, so a moved date updates in their own calendar',
            'Priced tickets on Pro at '.plan_price(self::planPrice()).'/mo, charged through your own Stripe or PayPal account with no platform fee',
        ],
    ],
    'switch_steps' => [
        ['title' => 'One schedule, or one with sub-schedules', 'description' => 'Each Tockify calendar can become a schedule of its own, or a sub-schedule when several share one audience, such as a museum\'s talks and family days. Both are free.', 'doc' => 'creating-schedules#customize-subschedules'],
        ['title' => 'Connect the Google Calendar it reads', 'description' => 'If Tockify reads your events from Google Calendar, connect that calendar here. The sync runs both ways on the free plan, so you keep entering events where you do now.', 'doc' => 'creating-schedules#integrations-google'],
        ['title' => 'Replace the ticket links', 'description' => 'Where an event linked out, choose Free registration on its Tickets tab, or keep the link with Tickets elsewhere, which every plan has. A ticket with a price is Pro.', 'doc' => 'tickets#registration'],
        ['title' => 'Swap the embed code', 'description' => 'From the Actions menu choose Embed Schedule, pick the month calendar or the list, and paste the iframe where the Tockify embed sat.', 'doc' => 'sharing#embed-code'],
    ],
    'limits' => [
        ['tag' => 'Two layouts', 'title' => 'A month grid and a list', 'text' => 'Tockify offers agenda, pinboard, month and mini views of one calendar. Event Schedule draws two, the month calendar and the list, and an embed can pin either one or follow the schedule\'s own default.'],
        ['tag' => 'Custom domain on Enterprise', 'title' => 'Your own domain is the top plan', 'text' => 'Tockify puts event links on your domain with its White Label plan. Here a custom domain is Enterprise, and a schedule on Free or Pro lives at its eventschedule.com address while the embed shows it on your own site.'],
        ['tag' => 'Passwords on Enterprise', 'title' => 'Private events cost more', 'text' => 'An event that is members-only, or reachable by link behind a password, is Enterprise. Free and Pro have Drafts, which stay off the public calendar until you publish them.'],
    ],
    'faq' => [
        ['question' => 'Is it easy to switch from Tockify to Event Schedule?', 'answer' => 'Yes. Create a free schedule, connect Google Calendar or paste your event details for the AI parser, then swap the embed code on your website for the Event Schedule calendar.'],
        ['question' => 'How does Event Schedule pricing compare to Tockify?', 'answer' => 'Tockify\'s free plan is an agenda view with Tockify branding, Premium is $8/mo per calendar and White Label is $40/mo. Event Schedule\'s free plan includes the embeddable calendar, and Pro is '.plan_price(self::planPrice()).'/mo, which also removes our branding.'],
        ['question' => 'Can people register for events on my calendar?', 'answer' => 'Yes. Free registration and RSVP are unlimited on every plan, each guest gets a ticket with a QR code, and paid tickets are on Pro with zero platform fees, paid into your own Stripe or PayPal account.'],
        ['question' => 'Can I keep my events in Google Calendar?', 'answer' => 'Yes. Google Calendar sync runs both ways on every plan, so an event added in either place shows up in the other. Outlook and CalDAV calendars sync the same way.'],
        ['question' => 'Can one account run several calendars?', 'answer' => 'Yes. Make a schedule for each, or keep one schedule and divide it into sub-schedules, which are free and each get their own page. To embed one sub-schedule on its own, add ?schedule= and its slug to the embed address. Tockify prices each calendar separately.'],
        ['question' => 'Can visitors suggest events for my calendar?', 'answer' => 'Yes, on every plan. A visitor sends an event through your schedule\'s request form by pasting its details or uploading a flyer. With Require Approval on, it waits on the Requests tab until you accept it, and you can ask submitters to sign in first.'],
    ],
];
