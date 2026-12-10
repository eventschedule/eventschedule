<?php

use App\Services\Marketing\TicketFees;

/*
 * The /allevents-alternative page: AllEvents against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// AllEvents cells checked 2026-09-24 against allevents.in/pages/pricing (and its plans_prices feed), /pages/event-ticketing,
// /pages/event-marketing, /pages/events-api and support.allevents.in (commission, payouts, recurring events, seating,
// private events, plugins, ticket embeds, webhooks, admins, QR scanner, discount codes, email credits). Waitlist,
// calendar sync and custom domains were not found and are left out.
return [
    'name' => 'AllEvents',
    'key' => 'allevents',
    'slug' => 'allevents-alternative',
    'meta_title' => 'AllEvents Alternative With No Booking Fees | Event Schedule',
    'tagline' => 'Sell tickets from your own schedule page with no booking fee, unlimited events and two-way calendar sync.',
    'description' => 'Compare Event Schedule with AllEvents: no per-ticket booking fee, unlimited events on the free plan, two-way calendar sync, and the API and webhooks on Pro.',
    'keywords' => 'allevents alternative, allevents.in alternative, allevents competitor, event listing platform alternative, sell event tickets online',
    'about' => 'AllEvents (allevents.in) is an event discovery platform founded in 2011 that lists events in over 40,000 cities, many of them gathered from other websites. Organizers can publish events and sell tickets for a booking fee charged to buyers, and buy paid promotion.',
    'competitor_strengths' => [
        'A discovery marketplace it says reaches 20 million event seekers a month',
        'Paid promotion run by its own marketing team, plus email invite credits',
        'Ticket money paid straight into your own Stripe or PayPal account, outside India',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (5 active upcoming events)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'USD 12, 60 or 200/mo', false],
            ['Platform fees', '0%', 'USD 1 per paid ticket (buyers pay by default)', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Your Stripe or PayPal (India: AllEvents)', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['QR check-ins', 'Yes (Free)', 'Yes (Event Manager app)', false],
            ['Recurring events', 'Yes (Free)', 'Yes', false],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (free tickets)', false],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Reserved seating', 'Yes (Enterprise)', 'Seat map built by their team on request', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (Essential plan and up)', true],
            ['Donations / pay what you want', 'Yes (Pro)', 'Yes (donation tickets)', false],
            ['Promoter links with commission', 'Yes (Pro)', 'Yes (Essential plan and up)', false],
        ],
        'Integrations' => [
            ['Newsletters', 'Yes (Free)', 'Email invite credits, buyer broadcasts', false],
        ],
        'Customization' => [
            ['Custom fields', 'Yes (ticket questions free, event fields Pro)', 'Yes (custom registration form)', false],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Yes (event list and ticket embeds)', false],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Private (link-only) listings', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (event admins)', false],
            ['Event boost (ads)', 'Yes (Pro)', 'Paid promotion packages', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Events data API by request only', true],
            ['Webhooks', 'Yes (Pro)', 'Essential plan (USD 12/mo) and up', true],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'No Booking Fee',
            'description' => 'AllEvents adds USD 1 to each paid ticket sold online, and 10% + INR 10 to one priced in rupees. Event Schedule takes no platform fee on any plan, and Pro is a flat '.plan_price(self::planPrice()).'/mo.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Unlimited Events, Free',
            'description' => 'The free plan has no cap on events. The AllEvents free plan allows 5 upcoming events at a time.',
            'icon' => 'ticket',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free, and anyone can subscribe to your schedule\'s live calendar feed.',
            'icon' => 'calendar',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'API and Webhooks on Pro',
            'description' => 'Both come with Pro. On AllEvents, webhooks start on the Essential plan at USD 12 a month.',
            'icon' => 'link',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Your Own Page',
            'description' => 'Your schedule lists only your events, with your followers, instead of sitting in a city feed beside everyone else\'s.',
            'icon' => 'layout',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. AllEvents is a hosted service only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
        ['name' => 'Meetup', 'route' => 'marketing.compare_meetup'],
        ['name' => 'Facebook Events', 'route' => 'marketing.compare_facebook_events'],
    ],
    // AllEvents' booking fee from TicketFees::rates() (allevents.in pricing feed, checked 2026-09-24).
    'fee_example' => [
        'tag' => 'AllEvents fees, worked out',
        'title' => 'What 100 tickets at $20 cost you on AllEvents',
        'lead' => 'AllEvents adds a $1 booking fee to each paid ticket sold online, charged to the buyer unless you absorb it. Outside India the ticket money settles into your own Stripe or PayPal account, whose fee comes on top. The table absorbs the booking fee, which is what keeping your advertised price costs.',
        'total_label' => 'Fees on $2,000',
        'caption' => 'Fees on 100 tickets at $20, each bought in its own order, on Event Schedule Pro, AllEvents and Eventbrite.',
        'rows' => self::feeExample(100, 20, [self::ourFeeRow(), self::ratesFeeRow('allevents'), self::ratesFeeRow('eventbrite')]),
        'notes' => [
            'Both settle through your own Stripe account, so the card fee is the same on each, and the difference is $1 a ticket against Pro\'s '.plan_price(self::planPrice()).' a month: Pro costs less once a month passes '.self::feeBreakEven(self::ratesFeeRow('allevents'), 20).' paid tickets.',
            'Passed to the buyer instead, the booking fee costs you nothing and costs every buyer $1, so a $20 ticket checks out at $21.',
            'Events priced in Indian rupees pay 10% + INR 10 a ticket instead, collected by AllEvents itself. The table uses the US dollar rate published in September 2026.',
        ],
    ],
    'why_choose' => [
        'summary' => 'AllEvents is a city feed you post into, with a cap on upcoming events and a dollar on each paid ticket. Event Schedule is a page that holds only your events, as many as you like, with nothing added to the price a buyer sees.',
        'points' => [
            'No USD 1 booking fee for buyers to pay or for you to absorb',
            'As many upcoming events as you want on the free plan, where AllEvents lists 5 at a time',
            'Rupee prices through Razorpay on Pro, settled into your own Razorpay account rather than collected by AllEvents',
            'A curator schedule that gathers other organizers\' events, for a city guide that is yours',
            'Registration and door scanning in a phone browser on every plan, with no Event Manager app',
            'A Facebook and Instagram ad for an event, set up from inside the app, on Pro',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Pull your listings across', 'description' => 'Paste the link to an AllEvents event page into Import from a link, check what it fills in, and save. A page the AI has to read counts once against the daily import allowance.', 'doc' => 'ai-import#link-import'],
        ['title' => 'List other organizers too', 'description' => 'If you posted other people\'s events to AllEvents, make a curator schedule and add the ones already on Event Schedule as sources, so their dates arrive as they publish them.', 'doc' => 'creating-schedules#event-sources'],
        ['title' => 'Take payment without the booking fee', 'description' => 'Connect Stripe or PayPal, or Razorpay for events priced in rupees, and tickets carry no booking fee. Paid tickets are on Pro.', 'doc' => 'tickets#razorpay'],
        ['title' => 'Build an audience of your own', 'description' => 'Show the follower QR code at your events. Whoever scans it can sign up to hear about your next ones from you, not from a city feed.', 'doc' => 'sharing#qr-code'],
    ],
    'limits' => [
        ['tag' => 'No city feed', 'title' => 'Strangers will not stumble on you', 'text' => 'AllEvents says it reaches 20 million event seekers a month, in listings across more than 40,000 cities. The Event Schedule browse page shows one upcoming event per schedule, a far smaller window, so most of your audience will arrive through links you share.'],
        ['tag' => 'No promotion team', 'title' => 'Nobody runs a campaign for you', 'text' => 'AllEvents sells promotion run by its own marketing team. The nearest thing here is boosting an event on Pro, a Facebook and Instagram ad that you set up and pay for yourself.'],
        ['tag' => 'Newsletter allowance', 'title' => 'Sends are counted per recipient', 'text' => 'On eventschedule.com a newsletter counts each recipient against a monthly allowance: 10 on Free, 100 on Pro and 1,000 on Enterprise. The limit lifts once the schedule sends through its own email settings, and the automatic digest of new events never counts against it.'],
    ],
    'faq' => [
        ['question' => 'How does Event Schedule pricing compare to AllEvents?', 'answer' => 'AllEvents adds a booking fee of USD 1 to each paid ticket sold online (10% + INR 10 on events priced in rupees), charged to buyers unless you absorb it, and its paid plans at USD 12, 60 and 200 a month raise how many upcoming events you can list at once. Event Schedule has no booking fee, and Pro at '.plan_price(self::planPrice()).'/mo adds paid tickets with zero platform fees.'],
        ['question' => 'Do I need a paid plan to list more events?', 'answer' => 'No. The free plan has no limit on events, and free registration with QR tickets is unlimited too. The AllEvents free plan allows 5 upcoming events at a time, and its paid plans raise that to 20, 100 or more.'],
        ['question' => 'When do I get paid for ticket sales?', 'answer' => 'On Pro, paid tickets are charged through your own Stripe or PayPal account, so the money goes there as each order is placed. AllEvents also pays into your own PayPal or Stripe account, except for events priced in Indian rupees, which it pays out a few business days after the event.'],
        ['question' => 'Can Event Schedule promote my event like AllEvents?', 'answer' => 'Event Schedule is built around your own schedule page rather than a shared marketplace. People who sign up on your schedule get an email when you add events, you can send newsletters, and on Pro you can boost an event with a Facebook and Instagram ad. If reaching strangers in your city matters most, AllEvents does more of that.'],
        ['question' => 'Can I sell tickets on my own website?', 'answer' => 'Yes, on Pro. The ticket widget puts checkout on your own site, and the embeddable calendar, which is free, lists every upcoming event. AllEvents offers event list plugins and a ticket embed as well.'],
        ['question' => 'Are the API and webhooks included?', 'answer' => 'Yes, both are on Pro at '.plan_price(self::planPrice()).'/mo, with a REST API for events, schedules and sales. AllEvents includes webhooks from its Essential plan at USD 12 a month, and its API is a data product for event listings rather than for managing your own events.'],
        ['question' => 'Can people who do not know me still find my events?', 'answer' => 'Some can. Public events can appear on the Event Schedule browse page, which shows one upcoming event from each schedule, and every public event page can be listed by search engines. That is a much smaller audience than AllEvents\' city listings.'],
        ['question' => 'Can I sell tickets for an event priced in rupees?', 'answer' => 'Yes, on Pro, through Razorpay, which settles Indian rupees into your own Razorpay account with no platform fee from us. AllEvents charges buyers INR 10 a ticket on rupee events and takes 5% to 10% of sales from the organizer, and pays out a few business days after the event.'],
    ],
];
