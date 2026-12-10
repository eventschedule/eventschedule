<?php

/*
 * The /mobilizon-alternative page: Mobilizon against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Mobilizon cells checked 2026-09-23 against mobilizon.org/about, docs.mobilizon.org (creating events, RSS and ICS
// feeds, ActivityPub, embedding, group roles) and framagit.org/kaihuri/mobilizon (AGPLv3). The event docs show no
// ticket or payment options, so ticketing is described, not marked No. Recurring events and webhooks are left out.
return [
    'name' => 'Mobilizon',
    'key' => 'mobilizon',
    'slug' => 'mobilizon-alternative',
    'meta_title' => 'Mobilizon Alternative With Ticketing | Event Schedule',
    'tagline' => 'Open source community events with ticketing, recurring events and two-way calendar sync built in.',
    'description' => 'Compare Event Schedule with Mobilizon: open source and selfhostable too, with free registration and QR tickets, recurring events, and two-way calendar sync.',
    'keywords' => 'mobilizon alternative, mobilizon competitor, open source meetup alternative, open source event platform, selfhosted community events',
    'about' => 'Mobilizon is free, open source software (AGPLv3) for publishing local events and running groups, federated with the fediverse over ActivityPub. Framasoft launched it in 2019, and since 2024 the French nonprofit Kaihuri maintains it. Anyone can join an existing instance or run their own.',
    'competitor_strengths' => [
        'Federated over ActivityPub, so events can be followed from Mastodon and other fediverse apps',
        'Privacy-first, with multiple identities and anonymous participation',
        'Free software you can selfhost, with a GraphQL API',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (free software, run by instances)', false],
            ['Platform fees', '0%', 'N/A (no ticketing)', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Participation and place limits only', true],
            ['Online events', 'Yes (Free)', 'Live stream link on the event', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (with optional approval)', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Opt-in by each participant', true],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'ICS and RSS feeds, one way', true],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Via ICS feed or third-party plugins', true],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Yes (link-only events)', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (group roles)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'GraphQL API', false],
            ['Open source', 'Yes', 'Yes (AGPLv3)', false],
            ['Selfhosting', 'Yes', 'Yes (Elixir, PostgreSQL)', false],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Tickets and Check-In',
            'description' => 'Free registration with a QR ticket for every guest, scanned at the door on every plan, and paid tickets on Pro with zero platform fees.',
            'icon' => 'ticket',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free, as well as a live calendar feed anyone can subscribe to.',
            'icon' => 'calendar',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Embed in One Tag',
            'description' => 'Put the calendar on any website with one iframe tag, free, with each event linking to its own page.',
            'icon' => 'layout',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Hosted or Selfhosted',
            'description' => 'Start on the hosted service with nothing to install, or selfhost on standard PHP hosting with MySQL. A selfhosted install resolves to Enterprise.',
            'icon' => 'globe',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Built-in Newsletters',
            'description' => 'Email the people who follow your schedule from inside the app, alongside the automatic digest of your new events.',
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
        ['name' => 'Meetup', 'route' => 'marketing.compare_meetup'],
        ['name' => 'Facebook Events', 'route' => 'marketing.compare_facebook_events'],
        ['name' => 'Hi.Events', 'route' => 'marketing.compare_hi_events'],
    ],
    'why_choose' => [
        'summary' => 'Mobilizon and Event Schedule are both open source and both run on your own server if you want. The difference shows once people turn up: here an event takes registrations with QR tickets, can sell tickets on Pro, and keeps your own calendars in step.',
        'points' => [
            'A registration limit per date, a QR ticket in each guest\'s inbox and a scanner for the door, all on the free plan',
            'Events that repeat daily, weekly on chosen days, every few weeks or monthly by date or weekday, with exceptions',
            'Google, Outlook and CalDAV calendars kept in step both ways, where Mobilizon publishes ICS and RSS feeds one way',
            'A hosted service with a free plan, for a group that would rather not look after an instance',
            'Paid tickets on Pro, or on any selfhosted install, into your own Stripe or PayPal account',
            'Curator schedules that collect other organizers\' events onto one listing, the way a local events guide would',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Read your Mobilizon feed', 'description' => 'Paste the ICS feed Mobilizon publishes for your events into Import from a link. A calendar feed is read as written, with no AI, for the next 12 months.', 'doc' => 'ai-import#link-import'],
        ['title' => 'Keep it in sync while you move', 'description' => 'Press Keep this link in sync and the feed is read about once an hour, so events still posted on Mobilizon arrive too. Feeds are Enterprise on the hosted service and included when you selfhost.', 'doc' => 'managing-schedules#feeds'],
        ['title' => 'Turn place limits into registration', 'description' => 'Where an event had a place limit, choose Free registration and set a Registration Limit, which counts each date of a series on its own.', 'doc' => 'tickets#registration'],
        ['title' => 'Give people the new address', 'description' => 'Share the schedule page or embed it on your site. People can leave an email for new events or subscribe to its calendar feed, which needs no address at all.', 'doc' => 'sharing#calendar-feeds'],
    ],
    'limits' => [
        ['tag' => 'No ActivityPub', 'title' => 'Not on the fediverse', 'text' => 'Mobilizon events can be followed from Mastodon and other fediverse apps, and Event Schedule does not speak ActivityPub. A selfhosted install can instead share the public events of chosen schedules with the eventschedule.com listings, each one linking back to the original.'],
        ['tag' => 'Name and email', 'title' => 'No anonymous sign-ups', 'text' => 'Registering for an event takes a name and an email address, and one person has one identity here, not several. The lightest way in is an event\'s "Notify me" card, which asks for an email address and nothing else.'],
        ['tag' => 'Teams on Enterprise', 'title' => 'Team members cost extra on hosted', 'text' => 'A Mobilizon group has member roles on any instance. On the hosted service, adding team members to a schedule is Enterprise and capped at five, while a selfhosted install has it built in.'],
    ],
    'faq' => [
        ['question' => 'Are both platforms open source?', 'answer' => 'Yes. Mobilizon is AGPLv3 and written in Elixir with PostgreSQL. Event Schedule is open source under the Attribution Assurance License and runs on PHP with MySQL, and a selfhosted install resolves to Enterprise.'],
        ['question' => 'Does Event Schedule federate like Mobilizon?', 'answer' => 'Not over ActivityPub. A selfhosted Event Schedule install can share its public events with the eventschedule.com listings, one schedule at a time and only when the owner opts in, and every listing links back to the original event.'],
        ['question' => 'Can I sell tickets on Event Schedule?', 'answer' => 'Yes, on Pro at '.plan_price(self::planPrice()).'/mo, through your own Stripe or PayPal account with zero platform fees. Free registration with QR tickets is on every plan.'],
        ['question' => 'Do I have to run a server?', 'answer' => 'No. The hosted service has a free plan with nothing to install. Self-hosting is there if you want your events on your own server.'],
        ['question' => 'Can I bring my Mobilizon events across?', 'answer' => 'Yes. Mobilizon publishes an ICS feed, and Import from a link reads a calendar feed directly, listing the next 12 months of events for you to tick. To keep importing as new ones appear, turn the link into a feed, which is Enterprise on eventschedule.com and included when you selfhost.'],
        ['question' => 'Can people take part without giving their name?', 'answer' => 'Not when they register: that asks for a name and an email address, and the QR ticket goes to that address. An event\'s interest list takes an email address only, and the live calendar feed takes nothing. There is no equivalent of Mobilizon\'s anonymous participation.'],
    ],
];
