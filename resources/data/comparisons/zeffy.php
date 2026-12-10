<?php

/*
 * The /zeffy-alternative page: Zeffy against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Zeffy cells checked 2026-09-23 against zeffy.com/pricing and support.zeffy.com (eligibility and countries,
// ticketing, event form configuration, emails, campaign URLs, API and webhooks, users). Waitlist, online events,
// calendar sync and private events were not verified and are left out.
return [
    'name' => 'Zeffy',
    'key' => 'zeffy',
    'slug' => 'zeffy-alternative',
    'meta_title' => 'Zeffy Alternative for Any Organizer | Event Schedule',
    'tagline' => 'Open source event ticketing with zero platform fees, open to any organizer, not only registered nonprofits.',
    'description' => 'Compare Event Schedule with Zeffy: event ticketing with zero platform fees for any organizer, not only registered nonprofits, plus calendar sync and self-hosting.',
    'keywords' => 'zeffy alternative, zeffy competitor, free event ticketing, nonprofit event ticketing, ticketing for community groups',
    'about' => 'Zeffy is a free fundraising and ticketing platform for nonprofits and registered charities in the US, Canada, the UK, Ireland, Australia and Germany. It covers card fees itself and is funded by optional tips from donors and buyers.',
    'competitor_strengths' => [
        'No fees for the nonprofit: Zeffy covers card and transaction fees',
        'A full fundraising suite: donations, raffles, auctions, memberships and an online store',
        'Unlimited users, with permissions per campaign',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (100% free, tip-funded)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'None (optional tips at checkout)', false],
            ['Platform fees', '0%', '0% (optional tips at checkout)', false],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Stripe (card fees covered by Zeffy)', false],
            ['Open to any organizer', 'Yes', 'No (nonprofits and charities only)', true],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['QR check-ins', 'Yes (Free)', 'Yes', false],
            ['Recurring events', 'Yes (Free)', 'Multi-date events', true],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Reserved seating', 'Yes (Enterprise)', 'Seating chart image, a ticket type per row', true],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (7 days before)', false],
            ['Promoter links with commission', 'Yes (Pro)', 'No', true],
        ],
        'Integrations' => [
            ['Newsletters', 'Yes (Free)', 'Yes (5,000 per email, 30,000 with your own domain)', false],
        ],
        'Customization' => [
            ['Custom domains', 'Yes (Enterprise)', 'No (email sender domain only)', true],
            ['Custom fields', 'Yes (Pro)', 'Yes (custom questions)', false],
            ['Built-in analytics', 'Yes (Free)', 'Yes (reports)', false],
        ],
        'Unique Features' => [
            ['Fundraising & donations', 'Donations at checkout and pay what you want (Pro); no raffles or auctions', 'Yes (donations, raffles, auctions)', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (unlimited users)', false],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Read access (payments, contacts, campaigns)', false],
            ['Webhooks', 'Yes (Pro)', 'Yes (payments and contacts)', false],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Open to Everyone',
            'description' => 'Zeffy is for registered nonprofits and charities in six countries. Event Schedule works for any organizer, anywhere: a community group, a venue, a band or a business.',
            'icon' => 'globe',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => '0% Platform Fees',
            'description' => 'Event Schedule takes no platform fee on any plan, and there is no tip prompt at checkout. Paid tickets are on Pro at '.plan_price(self::planPrice()).'/mo.',
            'icon' => 'percent',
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
            'title' => 'A Public Schedule Page',
            'description' => 'Every event you run sits on one public schedule page, with email subscribers who hear about new events and an embeddable calendar for your website.',
            'icon' => 'layout',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Recurring Events',
            'description' => 'Weekly, monthly or every few weeks, with dates you can skip, on every plan, and each date keeps its own tickets.',
            'icon' => 'calendar',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Zeffy is a hosted service only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Humanitix', 'route' => 'marketing.compare_humanitix'],
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
        ['name' => 'Hi.Events', 'route' => 'marketing.compare_hi_events'],
    ],
    'why_choose' => [
        'summary' => 'What decides it is who may sign up and what the page is for. Event Schedule takes any organizer in any country, puts every event on one public schedule with followers and calendar sync, and asks the buyer for nothing beyond the ticket price.',
        'points' => [
            'No charity status to prove: clubs, venues, bands and businesses sign up the same way',
            'A checkout without a tip request, so the buyer pays the ticket price and nothing more',
            'Payfast for rand and Razorpay for rupees beside Stripe and PayPal, on Pro',
            'Free registration with QR tickets for a gala or a volunteer evening, with no plan needed',
            'A season pass or a membership that buyers redeem across your events, on Pro',
            'Two-way calendar sync and a subscribable feed, so volunteers see the dates in their own calendar',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Sign the organization up', 'description' => 'Free, and no charity number is asked for. Its public page lists every event you run, the fundraiser and the volunteer night alike.', 'doc' => 'getting-started#create-schedule'],
        ['title' => 'Bring each campaign\'s event over', 'description' => 'Paste the text of a Zeffy event page, or its link, into AI import and check the name, date, venue and description before saving.', 'doc' => 'ai-import'],
        ['title' => 'Keep donations where they are', 'description' => 'Event Schedule takes a donation only at an event\'s checkout (on Pro), so keep your Zeffy donation page for giving that is not tied to an event, and add its address to the schedule\'s social links, where it shows as a link on your page.', 'doc' => 'creating-schedules#social-links'],
        ['title' => 'Decide on Pro for priced tickets', 'description' => 'Free events need no plan. A priced ticket is Pro, paid into your own Stripe or PayPal account at its standard card rate, the fee Zeffy was covering.', 'doc' => 'tickets#payment'],
    ],
    'limits' => [
        ['tag' => 'No fundraising tools', 'title' => 'Tickets, not donations', 'text' => 'Zeffy runs donation forms, raffles, auctions and an online store. Event Schedule takes a donation only beside a ticket at checkout, and sells tickets, passes, add-ons and gift cards, on Pro.'],
        ['tag' => 'Card fees are yours', 'title' => 'Nobody covers Stripe for you', 'text' => 'Zeffy pays the card fees on a nonprofit\'s sales and is funded by tips. Here the processor\'s own fee comes out of each sale at your account\'s rate, and selling a priced ticket needs Pro.'],
        ['tag' => 'Five seats, on Enterprise', 'title' => 'Not unlimited volunteers', 'text' => 'Zeffy gives a nonprofit unlimited users, with permissions per campaign. A schedule here is run by one person on Free and Pro, and team members are Enterprise, capped at five on the hosted service.'],
    ],
    'faq' => [
        ['question' => 'Can a group that is not a registered nonprofit use Event Schedule?', 'answer' => 'Yes. Any organizer can use Event Schedule: community groups, clubs, venues, artists and businesses, in any country. Zeffy is limited to nonprofits and charities in six countries.'],
        ['question' => 'How does Event Schedule pricing compare to Zeffy?', 'answer' => 'Zeffy is free for nonprofits and asks buyers for an optional tip at checkout. Event Schedule has a free plan with free registration, and Pro at '.plan_price(self::planPrice()).'/mo adds paid tickets with zero platform fees and no tip prompt.'],
        ['question' => 'Does Event Schedule take donations like Zeffy?', 'answer' => 'At an event\'s checkout, yes: on Pro a buyer can add a donation to their tickets, and a free ticket with donations on is pay what you want. There are no standalone donation forms, raffles or auctions, so if fundraising is the heart of what you do, Zeffy covers more of it.'],
        ['question' => 'Who pays the card fees?', 'answer' => 'Paid tickets go through your own Stripe or PayPal account at its standard rates. Event Schedule adds no platform fee on top, and refunds go back through the same account from the Sales page.'],
        ['question' => 'Can volunteers check people in at the door?', 'answer' => 'On Enterprise, yes: a viewer on the schedule\'s team scans tickets without seeing sales, with up to five members on the hosted service. On Free and Pro, scanning is done from the owner\'s account.'],
        ['question' => 'Can I sell memberships?', 'answer' => 'Yes, as a pass, on Pro. A pass can stand for a membership, a season or a number of visits, buyers redeem it across your events, and each use is tracked on the Subscriptions tab.'],
    ],
];
