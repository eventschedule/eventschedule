<?php

use App\Services\Marketing\TicketFees;

/*
 * The /hi-events-alternative page: Hi.Events against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Hi.Events cells checked 2026-12-10 against hi.events/pricing (fee, branding add-on), hi.events (features),
// hi.events/licensing and /open-source-event-ticketing (licence prices and what a licence key switches on),
// hi.events/ai-event-management (the MCP server), hi.events/docs/help-center/audience/automations and
// /email-campaigns (reminders and campaigns: on Cloud, a paid licence selfhosted) and
// github.com/HiEventsDev/Hi.Events (license, stack). First checked 2026-09-23.
// Calendar sync, custom domains on Cloud and custom CSS were not verified and are left out.
// The page is shown for "hi.events alternatives" (Search Console, 26 weeks to 2026-12-07), so the
// title and description say what differs, for the reader we really are an alternative for.
return [
    'name' => 'Hi.Events',
    'key' => 'hi-events',
    'slug' => 'hi-events-alternative',
    'meta_title' => 'Hi.Events Alternative: Flat Price, Every Feature Selfhosted',
    'tagline' => 'Both are open source. What differs is how you pay, a flat '.plan_price(self::planPrice()).'/mo here against 1.25% + $0.60 a ticket on Hi.Events Cloud, and what a copy on your own server includes: here, everything, with no licence to buy.',
    'description' => 'Event Schedule vs Hi.Events (Dec 2026): both open source. Pro is a flat '.plan_price(self::planPrice()).'/mo, not 1.25% + $0.60 a ticket, and selfhosting needs no licence for any feature.',
    'keywords' => 'hi.events alternative, hi events alternative, open source ticketing alternative, open source eventbrite alternative, selfhosted ticketing',
    'about' => 'Hi.Events is an open source ticketing platform (AGPL-3.0 with additional terms, built on Laravel, React and PostgreSQL) for concerts, conferences, festivals, nightlife and classes. Its hosted Cloud has no monthly fee and charges 1.25% + $0.60 on each paid ticket. Selfhosting is free, and a licence key, from 249 EUR a year, removes its "Powered by Hi.Events" link and switches on reserved seating, the box office, SSO and its audience tools (December 2026).',
    'competitor_strengths' => [
        'No monthly fee on Cloud: nothing is charged until a paid ticket sells, and buyers pay the fee by default',
        'Audience tools on Cloud: contacts, segments, email and text campaigns, and automated reminder, thank-you and abandoned-checkout emails',
        'An MCP server, so Claude, ChatGPT and other MCP clients can create events, read sales and check people in',
        'Deep ticketing: waitlists, shared capacity, transfers, resale of sold-out tickets, and check-in by phone camera or USB scanner',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'No monthly fee on Cloud (per-ticket fee)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'No subscription (1.25% + $0.60 per ticket)', true],
            ['Platform fees', '0%', '1.25% + $0.60 per ticket (Cloud)', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Stripe, plus offline payments', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['QR check-ins', 'Yes (Free)', 'Yes (check-in lists opened from a link)', false],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes', false],
            ['Recurring events', 'Yes (Free)', 'Yes', false],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (free tickets)', false],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Promoter links with commission', 'Yes (Pro)', 'Tracking links, no commission', true],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (automations on Cloud; a paid licence selfhosted)', false],
            ['Allocated seating', 'Yes (Enterprise; every selfhosted install)', 'Early access on Cloud; a licence add-on selfhosted', false],
            ['Donations / pay what you want', 'Yes (Pro)', 'Yes (donation tickets)', false],
        ],
        'Customization' => [
            ['Remove branding', 'Yes (Pro, hosted)', '$33.99/mo add-on on Cloud, or a selfhost licence from 249 EUR/yr', true],
            ['Custom fields', 'Yes (ticket questions free, event fields Pro)', 'Yes (questions per ticket type)', false],
            ['Built-in analytics', 'Yes (Free)', 'Yes (sales reports)', false],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Ticket widget', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (admin, organizer and view-only roles)', false],
            ['Newsletters to followers', 'Yes (Free)', 'Yes (campaigns on Cloud; a paid licence selfhosted)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Yes', false],
            ['Webhooks', 'Yes (Pro)', 'Yes', false],
            ['MCP server for AI assistants', 'No (OpenAPI spec and llms.txt)', 'Yes', false],
            ['Open source', 'Yes', 'Yes (AGPL-3.0 with additional terms)', false],
            ['Selfhosting', 'Yes (PHP and MySQL, or Docker)', 'Yes (Docker, PostgreSQL, Redis)', false],
            ['Features held back from a selfhosted install', 'None', 'Seating, box office, SSO and audience tools need a licence key', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Flat '.plan_price(self::planPrice()).'/mo Pricing',
            'description' => 'Hi.Events Cloud charges 1.25% + $0.60 on every ticket. Event Schedule Pro is a flat '.plan_price(self::planPrice()).'/mo with zero platform fees, whatever you sell.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free, and anyone can subscribe to your schedule\'s live calendar feed.',
            'icon' => 'calendar',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Every Feature on Your Server',
            'description' => 'A selfhosted install includes allocated seating, newsletters and every Enterprise feature, with no licence key. On Hi.Events those need a licence from 249 EUR a year.',
            'icon' => 'code',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Simpler to Selfhost',
            'description' => 'Event Schedule runs on standard PHP hosting with MySQL. Hi.Events self-hosting uses Docker with PostgreSQL and Redis.',
            'icon' => 'globe',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'A Public Schedule Page',
            'description' => 'Every event sits on one public schedule page with followers, sub-schedules and an embeddable calendar, not only a checkout.',
            'icon' => 'layout',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'AI Event Parsing',
            'description' => 'Paste event details or upload a flyer and the app\'s own parser fills in the name, date, time and venue for you to check, on every plan, with no AI assistant to connect.',
            'icon' => 'ai',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Pretix', 'route' => 'marketing.compare_pretix'],
        ['name' => 'Luma', 'route' => 'marketing.compare_luma'],
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
    ],
    // Hi.Events Cloud's rate from TicketFees::rates() (hi.events/pricing, checked 2026-09-24).
    'fee_example' => [
        'tag' => 'Hi.Events fees, worked out',
        'title' => 'What 100 tickets at $20 cost you on Hi.Events Cloud',
        'lead' => 'Hi.Events Cloud has no subscription. It charges 1.25% + $0.60 on each paid ticket, and Stripe\'s processing fee is charged on top. Event Schedule charges nothing per ticket and asks for Pro instead. Here is one month of $2,000 in ticket sales on each.',
        'total_label' => 'Fees on $2,000',
        'caption' => 'Fees on 100 tickets at $20, each bought in its own order, on Event Schedule Pro, Hi.Events Cloud and Eventbrite.',
        'rows' => self::feeExample(100, 20, [self::ourFeeRow(), self::ratesFeeRow('hi-events', 'Hi.Events Cloud'), self::ratesFeeRow('eventbrite')]),
        'notes' => [
            'The Hi.Events fee on a $20 ticket is $'.number_format(20 * 0.0125 + 0.60, 2).', so Event Schedule Pro costs less once a month passes '.self::feeBreakEven(self::ratesFeeRow('hi-events'), 20).' paid tickets. Below that, a quiet month is cheaper on Hi.Events.',
            'Both are open source, so either can run on your own server instead. The rows above compare the two hosted services.',
            'The rate is the one Hi.Events published, checked again in December 2026. Stripe\'s 30 cents is counted on every ticket because each ticket is its own order here.',
        ],
    ],
    'why_choose' => [
        'summary' => 'Both projects publish their code, so open source does not separate them. What does is how you pay, a cut of each ticket on Hi.Events Cloud against one flat month here, what a selfhosted copy includes without a licence, and what surrounds the checkout: a public schedule with followers and two-way calendar sync.',
        'points' => [
            'Pro at '.plan_price(self::planPrice()).'/mo in place of 1.25% + $0.60 on every ticket, so the platform\'s share does not grow with a sold-out month',
            'Questions on a ticket type are free, as they are on Hi.Events; add-ons and promo codes come with Pro',
            'A month or list calendar of every event for your own website, free, beside the ticket widget on Pro',
            'A venue, a performer or a community calendar gets one public schedule page, and a curator schedule can list other people\'s events beside its own',
            'A selfhosted install runs on PHP and MySQL, or in Docker, and includes every Enterprise feature with no licence key',
            'Start on the hosted service and move to your own server later with a backup of your schedules and their events',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Decide where it runs', 'description' => 'The hosted service needs nothing installed. To selfhost, ordinary PHP hosting with MySQL is enough, with no PostgreSQL or Redis to run beside it.', 'doc' => 'selfhost/installation#requirements'],
        ['title' => 'Read each event page', 'description' => 'Paste the link to a Hi.Events event page into Import from a link. The page is read and the event comes back filled in for you to check.', 'doc' => 'ai-import#link-import'],
        ['title' => 'Rebuild the ticket types', 'description' => 'Per-ticket questions become questions on a ticket type, free. Product add-ons become add-ons, and discount codes become promo codes, both on Pro.', 'doc' => 'tickets#add-ons'],
        ['title' => 'Connect Stripe and open the door', 'description' => 'Connect your own Stripe or PayPal account and sell with no per-ticket fee. At the event, tickets are scanned in any phone\'s browser, with no check-in app to install.', 'doc' => 'tickets#payment'],
    ],
    'limits' => [
        ['tag' => 'A monthly price', 'title' => 'A quiet month still costs Pro', 'text' => 'Hi.Events Cloud charges nothing until a ticket sells, while a priced ticket here needs Pro at '.plan_price(self::planPrice()).'/mo whatever you sell. An organizer who sells only a few paid tickets a year may pay less per ticket there; registering for a free event is free with both.'],
        ['tag' => 'Credit stays on selfhost', 'title' => 'No licence takes our credit off', 'text' => 'Hi.Events sells a licence, from 249 EUR a year, that removes its link from a selfhosted install, and an add-on that removes it on its Cloud. Our license requires an attribution credit on every selfhosted install and nothing removes it there, though on the hosted service Pro takes the Event Schedule branding off.'],
        ['tag' => 'No MCP server', 'title' => 'Assistants come in through the API', 'text' => 'Hi.Events runs an MCP server that Claude and ChatGPT connect to. Event Schedule has none: an agent works through the REST API, on Pro, from its OpenAPI spec and llms.txt, which a developer wires up.'],
    ],
    'faq' => [
        ['question' => 'Are both platforms open source?', 'answer' => 'Yes. Hi.Events is AGPL-3.0 with additional terms that require a visible "Powered by Hi.Events" link unless you buy a licence, and its reserved seating, box office, SSO and audience tools are switched on by a paid licence key (December 2026). Event Schedule is open source under the Attribution Assurance License, and a selfhosted install resolves to Enterprise with nothing held back. It carries an attribution credit too: the license requires it, and no plan removes it on a selfhosted install.'],
        ['question' => 'How does Event Schedule pricing compare to Hi.Events Cloud?', 'answer' => 'Hi.Events Cloud has no monthly fee and charges 1.25% + $0.60 per ticket, paid by buyers by default. Event Schedule Pro is a flat '.plan_price(self::planPrice()).'/mo with zero platform fees, so the saving grows with every ticket you sell.'],
        ['question' => 'Which is easier to selfhost?', 'answer' => 'Event Schedule runs on standard PHP hosting with MySQL, or in Docker. Hi.Events ships an all-in-one Docker image and uses PostgreSQL and Redis, which suits a server you already run Docker on. Its licence is priced by what you sell, from 249 EUR a year for the first 10,000 EUR of paid tickets.'],
        ['question' => 'Does Event Schedule have add-ons and ticket questions?', 'answer' => 'Yes. Questions attached to a ticket type are asked once per order at checkout and are free on every plan. Add-ons, sold beside a ticket with their own stock and a per-order maximum, are on Pro, as are event custom fields and answers collected for each guest.'],
        ['question' => 'Can buyers pay offline?', 'answer' => 'Yes, on Pro. An event can take cash or a payment link instead of a card checkout, and you mark the sale paid when the money comes in. To be paid online, the choices are Stripe, PayPal, Payfast, Razorpay and Invoice Ninja.'],
    ],
];
