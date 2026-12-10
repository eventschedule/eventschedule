<?php

/*
 * The /luma-alternative page: Luma against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

return [
    'name' => 'Luma',
    'key' => 'luma',
    'slug' => 'luma-alternative',
    'meta_title' => 'Luma Alternative: Luma Pricing and Fees vs 0% | Event Schedule',
    'tagline' => 'An open source alternative to Luma with zero platform fees, on the free plan too.',
    'description' => 'Luma\'s free plan takes 5% of paid tickets on top of Stripe, and Luma Plus is $59/mo billed annually. Event Schedule takes 0% on every plan, with Pro at '.plan_price(self::planPrice()).'/mo.',
    'keywords' => 'luma alternative, luma pricing, luma fees, luma plus pricing, is luma free, luma vs eventbrite, lu.ma alternative',
    'about' => 'Luma (luma.com) is a modern event platform popular with tech communities and creators. It offers sleek event pages, Zoom and Google Meet integration for online events, and community features.',
    'competitor_strengths' => [
        'Polished, modern event page design with strong visual focus',
        'Zoom and Google Meet integration that creates the meeting and tracks attendance',
        'Popular in tech and startup communities with strong network effects',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (forever)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', '$59/mo', true],
            ['Platform fees', '0%', '5% (free plan), 0% (Plus)', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Stripe (2.9% + $0.30)', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['Unlimited ticket sales', 'Yes (Pro)', 'Yes', false],
            ['QR check-ins', 'Yes (Free)', 'Yes', false],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes', false],
            ['Check-in dashboard', 'Yes (Pro)', 'No', true],
            ['Sale notifications', 'Yes (Pro)', 'Yes (registration alerts by email and push)', false],
            ['Sales data export', 'Yes (Pro)', 'Yes', false],
            ['Recurring events', 'Yes (Free)', 'Clone with a repeat pattern (up to 20 copies), no linked series', true],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes', false],
            ['Event polls', 'Yes (Pro)', 'No', true],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes (coupons)', false],
            ['Post-event feedback', 'Yes (Pro)', 'Yes (Free)', false],
            ['Individual tickets', 'Yes (Pro)', 'No', true],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (email, SMS and push)', false],
            ['Donations / pay what you want', 'Yes (Pro)', 'Yes (Free)', false],
            ['Promoter links with commission', 'Yes (Pro)', 'Referral tracking, no commission', true],
        ],
        'Integrations' => [
            ['Calendar sync, both ways', 'Yes (Free)', 'No (one-way iCal feed)', true],
            ['CalDAV sync', 'Yes (Free)', 'No', true],
            ['Newsletters', 'Yes (Free)', 'Yes', false],
        ],
        'Customization' => [
            ['Custom domains', 'Yes (Enterprise)', 'No (custom luma.com URL on Plus)', true],
            ['Remove branding', 'Yes (Pro)', 'Yes (Plus)', true],
            ['Custom fields', 'Yes (Pro)', 'Yes', false],
            ['Custom CSS', 'Yes (Pro)', 'No', true],
            ['Built-in analytics', 'Yes (Free)', 'Yes', false],
        ],
        'Unique Features' => [
            ['AI suite (event parsing, flyer gen, style gen)', 'Parsing on Free, flyer and style on Enterprise', 'No', true],
            ['Event graphics gen', 'Yes (Free)', 'No', true],
            ['Sub-schedules', 'Yes (Free)', 'No', true],
            ['Fan videos & comments', 'Yes (Free)', 'No', true],
            ['Event boost (ads)', 'Yes (Pro)', 'No', true],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Unlisted only, no password', true],
            ['Availability management', 'Yes (Enterprise)', 'No', true],
            ['WhatsApp event creation', 'Yes (Enterprise)', 'No', true],
            ['Team collaboration', 'Yes (Enterprise)', '3 admins (free), 5 (Plus)', true],
            ['Carpool matching', 'Yes (Pro)', 'No', true],
            ['Sponsor/partner logos', 'Yes (Pro)', 'No', true],
            ['Scheduled graphic emails', 'Yes (Enterprise)', 'No', true],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Yes (Plus)', true],
            ['Webhooks', 'Yes (Pro)', 'Yes (Plus)', false],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => plan_price(self::planPrice()).'/mo vs $59/mo',
            'description' => 'Event Schedule Pro costs '.plan_price(self::planPrice()).'/mo with a '.self::trialDays().'-day free trial. Luma Plus costs $59/mo, billed annually, for comparable features.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => '0% Platform Fees',
            'description' => 'Luma charges 5% on their free plan. Event Schedule never takes a cut of your ticket sales at any tier.',
            'icon' => 'percent',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'AI Event Parsing',
            'description' => 'Paste event details in any format and our AI extracts all the details automatically. Perfect for quickly building your schedule when moving from another platform.',
            'icon' => 'ai',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Fully open source with no vendor lock-in. Selfhost on your own server instead of being locked into Luma\'s closed ecosystem.',
            'icon' => 'code',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'CalDAV Sync',
            'description' => 'Sync with any CalDAV-compatible calendar app including Apple Calendar. Not available on Luma.',
            'icon' => 'calendar',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Event Graphics',
            'description' => 'Generate shareable event graphics automatically. Promote events on social media without needing a designer.',
            'icon' => 'image',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
        ['name' => 'Ticket Tailor', 'route' => 'marketing.compare_ticket_tailor'],
        ['name' => 'Google Calendar', 'route' => 'marketing.compare_google_calendar'],
    ],
    'why_choose' => [
        'summary' => 'Event Schedule delivers comparable features to Luma at a fraction of the cost, with open source transparency and zero platform fees.',
        'points' => [
            plan_price(self::planPrice()).'/month vs Luma\'s $59/month for premium features',
            'Zero platform fees vs Luma\'s 5% on the free plan',
            'Fully open source with selfhosting option for complete data ownership',
            'Two-way Google, Outlook and CalDAV sync included free on every plan',
            'A live calendar feed your community subscribes to once, and an interest list that emails people when tickets go on sale',
            'Stripe or PayPal checkout, with refunds from the Sales page, on Pro',
        ],
    ],
    // Search brings this page people asking what Luma costs (its fees, Luma Plus, whether
    // it is free, how it compares with Eventbrite), so the page answers that with a worked
    // month at Luma's published rates. Rates as published in October 2026.
    'fee_example' => [
        'tag' => 'Luma fees, worked out',
        'title' => 'What 100 tickets at $20 cost you on Luma',
        'lead' => 'Luma\'s free plan takes a 5% platform fee on paid tickets, and Stripe\'s processing fee, typically 2.9% + 30 cents, comes on top. Luma Plus drops the platform fee for $59 a month, billed annually. Here is one month of $2,000 in ticket sales on each, at the rates each company publishes.',
        'total_label' => 'Fees on $2,000',
        'caption' => 'Fees on 100 tickets at $20, each bought in its own order, on Event Schedule Pro, Luma Plus, Luma Free and Eventbrite.',
        'rows' => self::feeExample(100, 20, [
            ['name' => 'Event Schedule Pro', 'charges' => '0% platform fee, Stripe\'s own fee, and Pro at '.plan_price(self::planPrice()).'/mo', 'processing_percent' => 0.029, 'processing_fixed' => 0.30, 'monthly' => self::planPrice(), 'ours' => true],
            ['name' => 'Luma Plus', 'charges' => '0% platform fee, Stripe\'s own fee, and $59/mo billed annually', 'processing_percent' => 0.029, 'processing_fixed' => 0.30, 'monthly' => 59],
            ['name' => 'Luma Free', 'charges' => '5% platform fee on top of Stripe\'s own fee', 'platform_percent' => 0.05, 'processing_percent' => 0.029, 'processing_fixed' => 0.30],
            ['name' => 'Eventbrite', 'charges' => '3.7% + $1.79 a ticket, and 2.9% of each order for processing', 'platform_percent' => 0.037, 'platform_fixed' => 1.79, 'processing_percent' => 0.029],
        ]),
        'notes' => [
            'Stripe\'s fee is on every row because every row pays it: it is the card processor\'s charge, not the platform\'s. Each ticket is counted as its own order, which is what makes the 30 cents count a hundred times.',
            'Between Luma\'s own two plans, the 5% costs less than Luma Plus until a month\'s ticket sales pass $1,180. Event Schedule Pro costs less than Luma\'s 5% once a month\'s sales pass '.plan_price(self::planPrice() / 0.05).', and free registration costs nothing on either.',
            'Luma Plus is billed annually, so its $59 is a twelfth of a $708 bill paid up front. These are the published US rates as of October 2026; your own numbers move with the ticket price, the number of orders and the country.',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Create your schedule', 'description' => 'Free, no card, with its own address the moment it exists. Your Luma pages can stay up while you move.', 'doc' => 'getting-started#create-schedule'],
        ['title' => 'Bring your Luma events across', 'description' => 'Paste the link to a Luma event or calendar page into AI import, and it fills in the name, date, time, venue and description for you to check before anything is saved.', 'doc' => 'ai-import'],
        ['title' => 'Bring your guests across', 'description' => 'Export your guest list from Luma as a CSV and upload it to your newsletter list, up to ten thousand rows, on any plan.', 'doc' => 'newsletters#importing-emails'],
        ['title' => 'Connect Stripe or PayPal and sell', 'description' => 'Paid tickets settle into your own account with no platform fee on top, where Luma\'s free plan takes 5%. Selling a ticket with a price is on Pro.', 'doc' => 'tickets#payment'],
    ],
    'limits' => [
        ['tag' => 'No Zoom integration', 'title' => 'Bring your own video room', 'text' => 'Luma creates the Zoom or Google Meet meeting for a virtual event and records who attended, and Event Schedule does not. An online event here carries the link to the meeting or stream you run somewhere else, and a schedule synced with Outlook can add a Teams meeting link to it.'],
        ['tag' => 'No tech-scene network', 'title' => 'Luma\'s crowd stays on Luma', 'text' => 'Part of Luma\'s pull is the tech and startup community already using it, which a new schedule here does not inherit. People find you through the follow link and its QR code, the live calendar feed, and the "Notify me" card on each event.'],
        ['tag' => 'Co-hosts are Enterprise', 'title' => 'Three free admins there, one here', 'text' => 'Luma lets three admins run a calendar on its free plan and five on Plus. On Event Schedule\'s Free and Pro plans one person runs a schedule, and admins or viewers beside the owner come with Enterprise, up to five on the hosted service.'],
    ],
    'faq' => [
        ['question' => 'Is Luma free?', 'answer' => 'Luma\'s free plan has no monthly charge, but on paid tickets it takes a 5% platform fee, and Stripe\'s processing fee (typically 2.9% + 30 cents) is charged on top. Luma Plus removes the platform fee for $59 a month, billed annually. Event Schedule takes no platform fee on any plan: free registration is unlimited on the free plan, and selling a ticket with a price on it is on Pro at '.plan_price(self::planPrice()).'/mo.'],
        ['question' => 'What does Luma Plus cost, and what does it add?', 'answer' => 'Luma Plus is $59 a month, billed annually, which is $708 a year. It removes the 5% platform fee, raises calendar admins from three to five, and raises invites and newsletters from 500 a week to 5,000. Stripe\'s processing fee still applies. Event Schedule Pro is '.plan_price(self::planPrice()).'/mo with a '.self::trialDays().'-day free trial and no platform fee.'],
        ['question' => 'Luma or Eventbrite: which charges less per ticket?', 'answer' => 'On a $20 ticket, Luma\'s free plan takes $1.00 (5%) and Eventbrite takes $2.53 (3.7% + $1.79), before payment processing on either. Luma Plus takes nothing per ticket for $59 a month. Event Schedule takes nothing per ticket on any plan; the only deduction is your payment processor\'s own.'],
        ['question' => 'Is it easy to switch from Luma to Event Schedule?', 'answer' => 'Yes. Create a free schedule and add your events manually or via AI import. Your audience can sign up by email for an occasional digest of the new events you create, or subscribe to the schedule\'s live calendar feed, which needs no email address.'],
        ['question' => 'How does Event Schedule pricing compare to Luma?', 'answer' => 'Luma Plus is $59/mo billed annually, and Luma\'s free plan takes a 5% platform fee on paid events. Event Schedule Pro is '.plan_price(self::planPrice()).'/mo with zero platform fees. Even the free plan includes unlimited events, two-way calendar sync, unlimited free registration and newsletters, with no platform fee on anything you sell.'],
        ['question' => 'Does Event Schedule support virtual events like Luma?', 'answer' => 'Yes. Event Schedule supports online events with video links, descriptions, and ticketing. Luma creates Zoom and Google Meet meetings for you, while Event Schedule takes the link from any video platform you already use, and the Outlook sync can create a Teams meeting.'],
        ['question' => 'Can people be told when tickets go on sale?', 'answer' => 'Yes, free on every plan. Switch on the "Notify me" card and, on an event page, visitors leave an email address, with no account, and get one email when tickets go on sale, a reminder shortly before the event, and a notice if you cancel it; a change notice reaches them too when you choose to send one. Each date of a recurring event keeps its own list, and every email has a one-click unsubscribe. The event editor shows you how many people are waiting.'],
    ],
];
