<?php

/*
 * The /partiful-alternative page: Partiful against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Partiful cells checked 2026-09-23 against partiful.com and help.partiful.com (pricing, ticket fees, ticketing
// countries, QR check-in, waitlist, promo codes, recurring events, calendar sync, text blasts, cohosts, privacy).
// Partiful publishes no fee percentage, so none is stated here.
return [
    'name' => 'Partiful',
    'key' => 'partiful',
    'slug' => 'partiful-alternative',
    'meta_title' => 'Partiful Alternative With Recurring Events | Event Schedule',
    'tagline' => 'Invites and RSVPs, plus a public schedule page, recurring events and ticketing with zero platform fees.',
    'description' => 'Compare Event Schedule with Partiful: free RSVPs plus recurring events, a public schedule page for every event you host, and zero platform fees.',
    'keywords' => 'partiful alternative, partiful competitor, party invite app alternative, rsvp app, event invitation platform',
    'about' => 'Partiful is a free app for party invites and RSVPs, used mostly by people hosting social events, with organization profiles for groups. Hosts in the US and UK can sell tickets, with fees that depend on event size and ticket price.',
    'competitor_strengths' => [
        'Designed event pages with themes, fonts, effects and music',
        'Text blasts and automatic reminders to guests',
        'Free to use, and guests can RSVP from an invite sent on any platform',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (core app is free)', false],
            ['Platform fees', '0%', 'Ticket fees vary by event size and price', true],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes (US and UK hosts)', true],
            ['QR check-ins', 'Yes (Free)', 'Yes', false],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes', false],
            ['Recurring events', 'Yes (Free)', 'No (clone the event instead)', true],
            ['Free event RSVP', 'Yes (Free)', 'Yes', false],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (SMS and push)', false],
            ['Donations / pay what you want', 'Yes (Pro)', 'Chip In, paid outside Partiful', false],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'Subscription feed, one way', true],
            ['Newsletters', 'Yes (Free)', 'Text blasts (up to 10 per event)', false],
        ],
        'Customization' => [
            ['Custom fields', 'Yes (Pro)', 'Yes (RSVP questions)', false],
        ],
        'Unique Features' => [
            ['Private/password-protected events', 'Yes (Enterprise)', 'Yes (private, password)', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (cohosts)', false],
        ],
        'Platform' => [
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Recurring Events',
            'description' => 'Set a weekly meetup or monthly party once, on every plan. Partiful has no recurring events and suggests cloning each one.',
            'icon' => 'calendar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'One Page for Everything',
            'description' => 'Your schedule lists every event you host on one public page, and people who sign up by email hear about the next one automatically.',
            'icon' => 'globe',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => '0% Platform Fees',
            'description' => 'Event Schedule takes no platform fee on any plan. Paid tickets are on Pro, paid into your own Stripe or PayPal account.',
            'icon' => 'percent',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free, so your own calendar and your public page stay in step.',
            'icon' => 'calendar',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Embed on Your Website',
            'description' => 'Put the calendar on any website, free, and each event links to its own page for RSVPs or tickets.',
            'icon' => 'layout',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Partiful is a hosted app only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Posh', 'route' => 'marketing.compare_posh'],
        ['name' => 'Luma', 'route' => 'marketing.compare_luma'],
        ['name' => 'Facebook Events', 'route' => 'marketing.compare_facebook_events'],
    ],
    'why_choose' => [
        'summary' => 'Partiful is built around one invite at a time. Event Schedule is built around the host: one public page for everything you run, dates that repeat, and people who follow you hear about the next event without being invited again.',
        'points' => [
            'A weekly or monthly event set up once, on Free, instead of a clone for every date',
            'People who sign up by email get a digest when you publish new events, with no invite to send',
            'Paid tickets on Pro wherever your Stripe, PayPal, Payfast or Razorpay account can take payments, not only in the US and UK',
            'A calendar embed for a club or collective website, free',
            'Events created in your Google or Outlook calendar can come into the schedule, and the other way round, free',
            'Fan photos and videos on each event page once you approve them, 25 photos per schedule on Free',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Turn the organization profile into a schedule', 'description' => 'Your group\'s Partiful profile becomes a schedule: one free public page that lists every event you host.', 'doc' => 'getting-started#create-schedule'],
        ['title' => 'Read the subscription feed', 'description' => 'Partiful\'s calendar subscription link goes into the import box as it is. Being a calendar feed, it is read without the AI and costs nothing from the daily allowance.', 'doc' => 'ai-import#link-import'],
        ['title' => 'Fold the clones into a series', 'description' => 'Delete the copies you cloned week by week and set one event to repeat instead. A date you are skipping can be left out on its own.', 'doc' => 'creating-events#recurring'],
        ['title' => 'Ask guests to follow', 'description' => 'Share the schedule link or print its QR code. Guests who sign up by email hear about new events, with nothing for you to send.', 'doc' => 'sharing#qr-code'],
    ],
    'limits' => [
        ['tag' => 'No per-event themes', 'title' => 'One look for the whole schedule', 'text' => 'Partiful lets each invite pick its own theme, font, effects and music. Here the look is set once for the schedule, with its colors, background, header and typeface, and every event page follows it.'],
        ['tag' => 'No text blasts', 'title' => 'Guests hear from you by email', 'text' => 'Partiful texts guests and sends them reminders, and Event Schedule sends guests no text messages. A registration arrives as an email with its QR ticket, and every registered guest and ticket holder gets an email reminder before the event once reminders are on (the default on paid plans).'],
        ['tag' => 'Private events are Enterprise', 'title' => 'Password events need the top plan', 'text' => 'A Partiful invite can be private or sit behind a password. Here Public and Draft are on every plan, while an unlisted event with an optional password, or an internal one for members only, is Enterprise.'],
    ],
    'faq' => [
        ['question' => 'Is Event Schedule free like Partiful?', 'answer' => 'Yes. Unlimited events, free RSVPs with QR tickets, newsletters and calendar sync are on the free plan. Pro at '.plan_price(self::planPrice()).'/mo adds paid tickets with zero platform fees, promo codes and the check-in dashboard.'],
        ['question' => 'Can guests RSVP without an account?', 'answer' => 'Yes. A guest registers with a name and an email address and gets a ticket with a QR code. They can follow your schedule to hear about your next event.'],
        ['question' => 'Can I host the same event every week?', 'answer' => 'Yes. Recurring events repeat weekly, every few weeks or monthly on every plan, and each date keeps its own guest list and capacity.'],
        ['question' => 'Can I keep an event private?', 'answer' => 'Yes, on Enterprise: an event can be unlisted or protected with a password, so only people you share it with can register.'],
        ['question' => 'Can I host with friends?', 'answer' => 'On Enterprise, yes: a schedule can have up to five team members on the hosted service, as admins who run events or viewers who see the calendar and scan tickets. On Free and Pro a schedule is run by one person.'],
        ['question' => 'Can I sell tickets outside the US or UK?', 'answer' => 'Yes. Free RSVPs work anywhere, on any plan. Priced tickets are on Pro and go through your own Stripe, PayPal, Payfast or Razorpay account, so they work wherever that account takes payments; Payfast settles in South African rand and Razorpay in Indian rupees.'],
    ],
];
