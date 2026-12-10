<?php

/*
 * The /facebook-events-alternative page: Facebook Events against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Facebook Events cells checked 2026-09-23 against facebook.com/help (creating, privacy, repeat and online events,
// co-hosts, add to calendar, event metrics) and developers.facebook.com (Graph API event reference, Page plugin).
// Meta's paid online events pages no longer load, so paid events are not mentioned.
return [
    'name' => 'Facebook Events',
    'key' => 'facebook-events',
    'slug' => 'facebook-events-alternative',
    'meta_title' => 'Facebook Events Alternative You Own | Event Schedule',
    'tagline' => 'An events page you own, that people can see without an account, with ticketing and calendar sync.',
    'description' => 'Compare Event Schedule with Facebook Events: a public schedule page anyone can open without an account, free registration, and two-way calendar sync.',
    'keywords' => 'facebook events alternative, facebook event page alternative, community events calendar, events without facebook, facebook events competitor',
    'about' => 'Facebook Events is the free events feature inside Facebook, used by people, Pages and groups to create events and invite others to them. Guests respond Interested or Going, and a ticket link can send them to another site to buy.',
    'competitor_strengths' => [
        'A huge built-in audience, with invites to friends, groups and past guests',
        'Free, with privacy levels from public to private and group-only',
        'Repeating events and online events through Facebook Live or an external link',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (free)', false],
            ['Platform fees', '0%', 'N/A (no ticketing)', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'No (external ticket link)', true],
            ['Recurring events', 'Yes (Free)', 'Yes', false],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (Interested or Going)', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Facebook notifications, not email', false],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'Per-event export (.ics)', true],
        ],
        'Customization' => [
            ['Built-in analytics', 'Yes (Free)', 'Yes (Page event metrics)', false],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Page plugin events tab', false],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Yes (private events)', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Co-hosts (friends or Pages)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Read-only, Marketing Partners only', true],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'No Account to View',
            'description' => 'Your schedule and every event page open for anyone with the link, with no sign-in wall in front of the details.',
            'icon' => 'globe',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Tickets on the Page',
            'description' => 'Facebook events send buyers to another site. Event Schedule takes free registrations with QR tickets on every plan, and paid tickets on Pro with zero platform fees.',
            'icon' => 'ticket',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Reach People by Email',
            'description' => 'People who sign up by email get a digest of your new events and your newsletters, instead of depending on what a feed decides to show them.',
            'icon' => 'mail',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free, and anyone can subscribe to your schedule\'s live calendar feed.',
            'icon' => 'calendar',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Embed on Your Website',
            'description' => 'Put the calendar on your own website, free, with each event linking to its own page.',
            'icon' => 'layout',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server, so your event listings stay yours.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Meetup', 'route' => 'marketing.compare_meetup'],
        ['name' => 'Partiful', 'route' => 'marketing.compare_partiful'],
        ['name' => 'Mobilizon', 'route' => 'marketing.compare_mobilizon'],
    ],
    'why_choose' => [
        'summary' => 'Facebook Events works inside Facebook, for the people who are on it. An Event Schedule page works on the open web: nothing to sign in to before reading it, a register button on the page itself, and an email list that belongs to you.',
        'points' => [
            'Guests register on the event page itself and each gets a QR code, where Facebook stops at Interested or Going',
            'Your followers\' names and email addresses on your own Followers tab, so the list stays yours',
            'A feed of the whole schedule that a subscriber\'s calendar re-reads, rather than one .ics file per event',
            'Curator schedules for a community calendar that collects the events venues and acts publish, free',
            'Sub-schedules that split a Page\'s events by series or category, each with its own address',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Make a schedule for the Page', 'description' => 'A Page that runs events becomes a schedule: Venue for a place, Event schedule for an act, Curator for a group that lists other people\'s events. All three are free.', 'doc' => 'getting-started#schedule-types'],
        ['title' => 'Screenshot the events, not the link', 'description' => 'Facebook links cannot be read by other sites, so add a screenshot of each event, or paste its text, into AI import and check what comes back.', 'doc' => 'ai-import#image-import'],
        ['title' => 'Replace Interested with Register', 'description' => 'Turn on free registration so each guest gets a QR ticket, with a capacity if the room has one. Priced tickets go on Pro.', 'doc' => 'tickets#registration'],
        ['title' => 'Post links that lead home', 'description' => 'Keep posting on Facebook, but post the event page link, so the people who follow the schedule from it join a list you can email.', 'doc' => 'sharing#followers'],
    ],
    'limits' => [
        ['tag' => 'No friends network', 'title' => 'Nobody is invited for you', 'text' => 'On Facebook an event can go out to friends, groups and past guests in a few taps. Event Schedule has no social network behind it, so people arrive through the links, QR codes and emails you put out.'],
        ['tag' => 'Facebook links are refused', 'title' => 'Bringing events over is by hand', 'text' => 'Facebook does not let other sites read its pages, so the importer turns those links down and cannot pull a Page\'s events in. A screenshot or the pasted text of each event is read instead, within the daily allowance of 50 on Free and Pro.'],
        ['tag' => 'Group-only is Enterprise', 'title' => 'Private events cost more here', 'text' => 'Facebook can make an event private or keep it inside a group at no charge. Here an event only the schedule\'s members can see, or one hidden from the page and reached by link, is part of Enterprise.'],
    ],
    'faq' => [
        ['question' => 'Can people see my events without a Facebook account?', 'answer' => 'Yes. Your schedule and each event page are public web pages, so anyone with the link can read the details, register and add the event to their calendar, with no account.'],
        ['question' => 'Is Event Schedule free like Facebook Events?', 'answer' => 'Yes. Unlimited events, free registration with QR tickets, newsletters, the embeddable calendar and calendar sync are on the free plan. Pro at '.plan_price(self::planPrice()).'/mo adds paid tickets with zero platform fees.'],
        ['question' => 'Can I still share my events on Facebook?', 'answer' => 'Yes. Share each event page link on Facebook as you would any other link, and the event graphic generator makes an image for the post, free. Boost can also run a paid Facebook and Instagram ad for an event, on Pro.'],
        ['question' => 'Can I bring my Facebook events across?', 'answer' => 'Yes. Paste the event details or upload the flyer and the AI parser fills in the name, date, time and venue for you to check, fifty a day on the free and Pro plans.'],
        ['question' => 'Will the people who said Going on Facebook come across?', 'answer' => 'There is no import of a Facebook guest list. Post the new event page on the Facebook event and ask guests to register there; each one gets a QR ticket, and every registration shows on your Sales page.'],
        ['question' => 'Can I run a community calendar of other people\'s events?', 'answer' => 'Yes, with a curator schedule, free. Add the venue and event schedules you want as sources and every event they publish is listed on yours automatically. Visitors can also submit events through a request form, held for your approval if you require it.'],
    ],
];
