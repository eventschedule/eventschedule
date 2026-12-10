<?php

use App\Services\Marketing\TicketFees;

/*
 * The /universe-alternative page: Universe against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Universe cells checked 2026-09-24 against universe.com/pricing (plan list and its embedded fee table), universe.com/features
// and support.universe.com (fees, payment processing, payouts, waitlist, discount codes, BoxOffice, embeddable widgets,
// webhooks, OAuth API, Mailchimp, message attendees, private events, product updates). Still onboarding organizers.
// Custom domains and calendar sync were not found and are left out.
return [
    'name' => 'Universe',
    'key' => 'universe',
    'slug' => 'universe-alternative',
    'meta_title' => 'Universe Alternative With 0% Platform Fees | Event Schedule',
    'tagline' => 'Ticketing with zero platform fees, payouts into your own account, two-way calendar sync, and reserved seating on Enterprise.',
    'description' => 'Compare Event Schedule with Universe: 0% platform fees instead of 2% + $0.79 a ticket plus 3% processing, calendar sync, and reserved seating on Enterprise.',
    'keywords' => 'universe alternative, universe.com alternative, universe ticketing alternative, ticketmaster universe alternative, timed entry ticketing',
    'about' => 'Universe is a self-serve ticketing platform owned by Ticketmaster since 2015, used by attractions, clubs and event organizers. Publishing is free, paid tickets carry a per-ticket service fee plus a processing fee, and custom Pro plans add selling on Ticketmaster.',
    'competitor_strengths' => [
        'Timed-entry tools for attractions, with repeating timeslots that each have their own prices and capacity',
        'Selling on Ticketmaster, on custom Pro plans',
        'The BoxOffice app for scanning and card sales at the door, plus a GraphQL API and webhooks',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Free to publish (fees on paid tickets)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'No subscription (Pro plans custom)', false],
            ['Platform fees', '0%', '2% + $0.79 per ticket (US Starter)', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Universe Payments (3%) or your own Stripe', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['QR check-ins', 'Yes (Free)', 'Yes (BoxOffice app)', false],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes (automatic)', false],
            ['Recurring events', 'Yes (Free)', 'Yes (repeating timeslots)', false],
            ['Online events', 'Yes (Free)', 'Yes (virtual events)', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (no fees on free events)', false],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Reserved seating', 'Yes (Enterprise)', 'No (retired in 2019)', true],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (24 hours before)', false],
            ['Donations / pay what you want', 'Yes (Pro)', 'Yes', false],
            ['Promoter links with commission', 'Yes (Pro)', 'Tracking links, no commission', true],
        ],
        'Integrations' => [
            ['Newsletters', 'Yes (Free)', 'Message attendees, Mailchimp sync', false],
        ],
        'Customization' => [
            ['Custom fields', 'Yes (ticket questions free, event fields Pro)', 'Yes (checkout questions)', false],
            ['Built-in analytics', 'Yes (Free)', 'Yes (dashboards and reports)', false],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Yes (ticket, listings and calendar widgets)', false],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Unlisted events, password-protected ticket types', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (Standard tier)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'GraphQL API', false],
            ['Webhooks', 'Yes (Pro)', 'Yes (ticket purchase and update)', false],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => '0% Platform Fees',
            'description' => 'Universe charges US organizers 2% + $0.79 per ticket on Starter plus 3% processing. Event Schedule takes no platform fee on any plan.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Paid Into Your Own Account',
            'description' => 'On Pro, ticket money goes straight into your own Stripe or PayPal account, not into a balance you withdraw after the event.',
            'icon' => 'ticket',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Reserved Seating',
            'description' => 'Venue schedules draw a seat map once and buyers pick their seats, on Enterprise. Universe retired seating plans in 2019.',
            'icon' => 'layout',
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
            'title' => 'A Public Schedule Page',
            'description' => 'Every event sits on one public schedule page with followers, sub-schedules and an embeddable calendar.',
            'icon' => 'globe',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Universe is a hosted service only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
        ['name' => 'DICE', 'route' => 'marketing.compare_dice'],
        ['name' => 'Ticket Tailor', 'route' => 'marketing.compare_ticket_tailor'],
    ],
    // Universe's US Starter rates from TicketFees::rates() (support.universe.com, checked 2026-09-24).
    // At $20 the $19.95 cap on the service fee does not apply.
    'fee_example' => [
        'tag' => 'Universe fees, worked out',
        'title' => 'What 100 tickets at $20 cost you on Universe',
        'lead' => 'On its US Starter tier Universe charges a 2% + $0.79 service fee on each ticket, capped at $'.number_format(TicketFees::rates()['universe']['cap'], 2).', and a 3% processing fee through Universe Payments. Here is one month of $2,000 in ticket sales on each, with every fee absorbed by the organizer.',
        'total_label' => 'Fees on $2,000',
        'caption' => 'Fees on 100 tickets at $20, each bought in its own order, on Event Schedule Pro, Universe Starter and Eventbrite.',
        'rows' => self::feeExample(100, 20, [self::ourFeeRow(), self::ratesFeeRow('universe', 'Universe Starter'), self::ratesFeeRow('eventbrite')]),
        'notes' => [
            'A $20 ticket costs $'.number_format(self::feePerTicket(self::ratesFeeRow('universe'), 20), 2).' in fees on Universe and $'.number_format(self::feePerTicket(self::ourFeeRow(), 20), 2).' on Event Schedule, so Pro costs less once a month passes '.self::feeBreakEven(self::ratesFeeRow('universe'), 20).' tickets.',
            'Connect your own Stripe account to Universe and the service fee stays, with Stripe\'s rate in place of the 3%. The table uses Universe Payments.',
            'These are the US Starter rates in Universe\'s help center as of September 2026.',
        ],
    ],
    'why_choose' => [
        'summary' => 'On Universe Payments a paid ticket carries a service fee and a processing fee, and the money waits in a Universe balance until 48 hours after the event ends. Event Schedule adds no fee of its own and charges each order through your own account as it comes in.',
        'points' => [
            'No 2% + $0.79 service fee on each ticket, and no 3% processing fee on top of it',
            'Seat maps for venue schedules on Enterprise, something Universe stopped offering in 2019',
            'Each date of a recurring event keeps its own tickets and capacity, on the free plan',
            'Followers and email subscribers who hear about your next event, not only the people who bought for the last one',
            'Free registration and door scanning on every plan, with no BoxOffice app to install',
            'Open source, with a selfhosted install that includes every Enterprise feature',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Bring the events in', 'description' => 'Paste each Universe listing, as a link or as its text, into AI import, which fills in the event for you to check before it is saved.', 'doc' => 'ai-import'],
        ['title' => 'Turn timeslots into dates', 'description' => 'An event that repeated on Universe becomes one recurring event, daily or weekly on chosen days, with each date\'s tickets and capacity counted on their own.', 'doc' => 'creating-events#recurring'],
        ['title' => 'Recreate questions and codes', 'description' => 'Checkout questions become questions on a ticket type, free. Discount codes become promo codes, and the waitlist for sold-out tickets switches on, both on Pro.', 'doc' => 'tickets#checkout-fields'],
        ['title' => 'Connect your own Stripe', 'description' => 'If you connected your own Stripe account to Universe, connect it here as well, or use PayPal. Selling a priced ticket is on Pro, and no service fee is added.', 'doc' => 'tickets#stripe'],
    ],
    'limits' => [
        ['tag' => 'No timed entry', 'title' => 'Dates, not half-hour slots', 'text' => 'Universe\'s timed-entry tools give an attraction many entry times a day, each with its own price and capacity. A recurring event here repeats by date at one start time, so it suits a weekly class or a nightly show better than an attraction that admits a group every half hour.'],
        ['tag' => 'No Ticketmaster', 'title' => 'Tickets sell where you put them', 'text' => 'Universe\'s custom Pro plans can list your tickets on Ticketmaster. Event Schedule has no distribution partner: tickets sell on your schedule and event pages, and on Pro in the ticket widget on your own website.'],
        ['tag' => 'No Mailchimp sync', 'title' => 'The mailing list lives here', 'text' => 'Universe can sync attendees to Mailchimp, and Event Schedule does not connect to Mailchimp at all. Buyers who tick the box at checkout join your email subscribers, and newsletters to them are written and sent from inside the app.'],
    ],
    'faq' => [
        ['question' => 'How does Event Schedule pricing compare to Universe?', 'answer' => 'Universe charges US organizers 2% + $0.79 per paid ticket on its Starter plan, plus a 3% processing fee through Universe Payments, passed on to buyers or absorbed by you. Event Schedule Pro is a flat '.plan_price(self::planPrice()).'/mo with zero platform fees, so you pay only Stripe\'s or PayPal\'s own processing.'],
        ['question' => 'When do I get paid?', 'answer' => 'On Pro, paid tickets are charged through your own Stripe or PayPal account, so the money goes there as each order is placed. With Universe Payments, funds reach your Universe balance 48 hours after the event ends, and connecting your own Stripe account is its option for money before the event.'],
        ['question' => 'Does Event Schedule have reserved seating?', 'answer' => 'Yes, on Enterprise. A venue schedule draws its room once, with sections, rows, tables, standing areas and wheelchair spaces, and buyers pick their seats from the map at checkout. Universe stopped offering seating plans for new listings in 2019.'],
        ['question' => 'Can I run a long series of dates?', 'answer' => 'Yes. Recurring events repeat daily, weekly on chosen days, every few weeks or monthly, with dates you can skip, and each date keeps its own tickets and capacity. For attractions with many entry times a day, Universe\'s timed-entry events go further.'],
        ['question' => 'Can I keep my events in Google Calendar?', 'answer' => 'Yes. Google Calendar sync runs both ways on every plan, and Outlook and CalDAV calendars sync the same way. Anyone can also subscribe to your schedule\'s live calendar feed.'],
        ['question' => 'Is it easy to switch from Universe?', 'answer' => 'Yes. Create a free schedule, paste your event details or upload a flyer and the AI parser fills in each event for you to check, then connect Stripe or PayPal and move to Pro to sell paid tickets.'],
        ['question' => 'Does Event Schedule have a door app like BoxOffice?', 'answer' => 'There is nothing to install: tickets are scanned in the browser on any phone, free on every plan, and each ticket admits once. Pro adds a live count of arrivals, broken down by ticket type. Taking a card payment in person is not something Event Schedule does.'],
        ['question' => 'Can I keep some tickets for invited guests only?', 'answer' => 'Not with a password on one ticket type, as Universe allows. On Enterprise a whole event can be Unlisted, reachable only by its link and optionally behind a password, and on Pro a promo code gives the people you choose a lower price.'],
    ],
];
