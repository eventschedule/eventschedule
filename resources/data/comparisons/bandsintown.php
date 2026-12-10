<?php

/*
 * The /bandsintown-alternative page: Bandsintown against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Bandsintown cells checked 2026-09-23 against artist.bandsintown.com, bandsintown.pro and help.artists.bandsintown.com
// (ticket links, waitlist, email builder pricing, insights, API, team roles). Calendar sync, custom domains and
// private events were not verified and are left out.
return [
    'name' => 'Bandsintown',
    'key' => 'bandsintown',
    'slug' => 'bandsintown-alternative',
    'meta_title' => 'Bandsintown Alternative With Your Own Tickets | Event Schedule',
    'tagline' => 'Your own tour-date page that takes registrations and sells tickets, with calendar sync and zero platform fees.',
    'description' => 'Compare Event Schedule with Bandsintown for Artists: your own schedule page, free registration with QR tickets, paid tickets on Pro, and calendar sync.',
    'keywords' => 'bandsintown alternative, bandsintown for artists alternative, tour dates widget, concert listing for musicians, bandsintown competitor',
    'about' => 'Bandsintown for Artists is a free platform where musicians and their teams publish tour dates, reach fans who follow them, and send those dates on to streaming and search services. It links out to ticket sellers rather than selling tickets itself.',
    'competitor_strengths' => [
        'A large built-in audience of fans who follow artists and get alerts about new dates',
        'Publish once and the dates reach Spotify, Google, Apple Music, Shazam and Amazon Music',
        'Free for artists, with a tour-date widget for your website and 80+ ticketing integrations',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (free for artists)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'Free (paid email and SMS extras)', false],
            ['Platform fees', '0%', 'N/A (links to outside ticket sellers)', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'No (links to outside ticket sellers)', true],
            ['Ticket waitlist', 'Yes (Pro)', 'RSVP waitlist, fans not notified automatically', true],
            ['Online events', 'Yes (Free)', 'Yes (livestreams)', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (to RSVPs)', false],
        ],
        'Integrations' => [
            ['Newsletters', 'Yes (Free)', 'Yes (10,000 free emails/mo, then per email)', false],
        ],
        'Customization' => [
            ['Built-in analytics', 'Yes (Free)', 'Yes (from 100 followers)', false],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Yes (events widget)', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (admin, editor and viewer roles)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Read-only, for a single artist', true],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Tickets on Your Own Page',
            'description' => 'Bandsintown links fans out to other ticket sellers. Event Schedule takes free registrations with QR tickets on every plan, and paid tickets on Pro with zero platform fees.',
            'icon' => 'ticket',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Your Page, Your Audience',
            'description' => 'Your schedule is your own page, with your own followers and email sign-ups, and it keeps working whichever service your fans use.',
            'icon' => 'globe',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free, so the dates in your own calendar and on your page never disagree.',
            'icon' => 'calendar',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Venues and Artists Together',
            'description' => 'Venue and event schedules link to each other, so a show you play appears on the venue\'s schedule as well as your own.',
            'icon' => 'building',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Event Graphics',
            'description' => 'Turn your upcoming dates into a shareable graphic for social media in one click, free.',
            'icon' => 'image',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Bandsintown is a hosted service only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Facebook Events', 'route' => 'marketing.compare_facebook_events'],
        ['name' => 'DICE', 'route' => 'marketing.compare_dice'],
        ['name' => 'Posh', 'route' => 'marketing.compare_posh'],
    ],
    'why_choose' => [
        'summary' => 'Bandsintown is where fans hear about a date, not where they buy a ticket for it. Event Schedule gives the act a page that registers or sells for each show, and keeps those dates in step with the calendar you plan the tour in.',
        'points' => [
            'A booking form on an event schedule, free, so promoters and venues can ask you for a date',
            'Sell a show yourself on Pro, or point any date at an outside seller with Tickets elsewhere on every plan',
            'Fans can add videos and photos from the night to its event page, shown once you approve them',
            'An email digest to everyone who signed up, sent automatically when you publish new dates',
            'A graphic of your upcoming dates for social posts, generated from the schedule, free',
            'A live calendar feed fans subscribe to once, which their calendar app re-reads when a date moves',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Make an event schedule', 'description' => 'Pick Event schedule when you create the schedule, free. It is the act\'s own page, and the type that takes booking requests.', 'doc' => 'getting-started#schedule-types'],
        ['title' => 'Paste the tour', 'description' => 'Copy your list of dates, or a link to a page that lists them, into AI import and look over every show before saving. Name the venue on each date and the show appears on that venue\'s schedule too.', 'doc' => 'ai-import'],
        ['title' => 'Keep or replace the ticket links', 'description' => 'A date sold elsewhere keeps its outside link under Tickets elsewhere, on any plan. Selling a date yourself is Pro, with the buyers paying your own Stripe or PayPal account.', 'doc' => 'tickets#external'],
        ['title' => 'Swap the widget on your site', 'description' => 'Replace the tour-date widget with the schedule\'s embed, pinned to the list for a dates page. Each date links to its own event page.', 'doc' => 'sharing#embed'],
    ],
    'limits' => [
        ['tag' => 'No fan alert network', 'title' => 'Fans follow you one by one', 'text' => 'Bandsintown already has fans who follow artists and get alerts about new dates. A schedule here reaches only the people who followed it or signed up, so the follow link belongs on every post and on the merch table.'],
        ['tag' => 'No streaming-app listings', 'title' => 'Dates are not sent to Spotify', 'text' => 'Event Schedule does not pass your shows on to Spotify, Apple Music, Shazam or Amazon Music the way Bandsintown does. What it publishes is your own page, a calendar feed and an embed, all kept current from one place.'],
        ['tag' => 'A smaller email allowance', 'title' => '10,000 free emails there, fewer here', 'text' => 'On the hosted service a newsletter counts each recipient against 10 emails a month on Free, 100 on Pro and 1,000 on Enterprise, where Bandsintown gives artists 10,000 a month free. Connecting the schedule to your own mail server lifts that cap, and the automatic new-date digest never counts against it.'],
    ],
    'faq' => [
        ['question' => 'Can I use Event Schedule alongside Bandsintown?', 'answer' => 'Yes. Many artists keep a Bandsintown listing for its fan alerts and use an Event Schedule page as the home for their dates, with their own tickets, followers and calendar feed. Paste your dates in and the AI parser fills in each show for you to check.'],
        ['question' => 'How does Event Schedule pricing compare to Bandsintown?', 'answer' => 'Bandsintown is free for artists, with paid extras for email beyond 10,000 a month, promoted emails and SMS. Event Schedule is free for listing dates, registrations and newsletters, and Pro is '.plan_price(self::planPrice()).'/mo for paid tickets with zero platform fees.'],
        ['question' => 'Can I sell tickets to my own shows?', 'answer' => 'Yes, on Pro, through your own Stripe or PayPal account, with zero platform fees. Each buyer gets a ticket with a QR code, scanned at the door on any plan.'],
        ['question' => 'Can I put my tour dates on my website?', 'answer' => 'Yes. The embeddable calendar shows your upcoming dates on any website, free, and each date links to its own event page.'],
        ['question' => 'Can promoters ask to book me?', 'answer' => 'Yes. An event schedule has a booking form on the free plan. A promoter sends the details through it, the request waits on your Requests tab, and you can require your approval before anything appears on your schedule.'],
        ['question' => 'Do fans need an account to hear about new dates?', 'answer' => 'No. A fan types an email address into the sign-up panel, confirms it, and gets a digest whenever you publish new dates. The live calendar feed needs no email address at all.'],
    ],
];
