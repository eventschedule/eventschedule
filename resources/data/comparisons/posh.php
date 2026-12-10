<?php

/*
 * The /posh-alternative page: Posh against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Posh cells checked 2026-09-23 against support.posh.vip (ticket tiers and service fee, waitlist, promo codes,
// SMS, analytics, team roles, Stripe Connect) and posh.vip/university (webhooks). Posh publishes no pricing page and
// its blog quotes conflicting fee figures, so no percentage is stated here.
return [
    'name' => 'Posh',
    'key' => 'posh',
    'slug' => 'posh-alternative',
    'meta_title' => 'Posh Alternative With 0% Platform Fees | Event Schedule',
    'tagline' => 'Tickets for parties and nights out, paid into your own account, with zero platform fees.',
    'description' => 'Compare Event Schedule with Posh: zero platform fees instead of a service fee on every ticket, payouts through your own Stripe or PayPal, and calendar sync.',
    'keywords' => 'posh alternative, posh.vip alternative, nightlife ticketing, party ticketing platform, posh competitor',
    'about' => 'Posh (posh.vip) is a social platform for discovering and creating in-person events, from club nights and run clubs to fashion shows and festivals. Organizers sell tickets through Stripe Connect, and each paid ticket carries a Posh service fee, added on top of the price the buyer sees.',
    'competitor_strengths' => [
        'SMS blasts to past attendees, with unlimited event-level blasts until shortly after the event',
        'Promoter commissions tracked with unique links',
        'Discovery in the Posh app and on its Explore page that brings organizers new buyers',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'No subscription (service fee per ticket)', false],
            ['Platform fees', '0%', '10% + $0.99 per paid ticket, paid by the buyer', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Stripe Connect', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (RSVP and $0 tickets)', false],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Promoter links with commission', 'Yes (Pro)', 'Yes', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'No (abandoned-cart reminders only)', true],
            ['Donations / pay what you want', 'Yes (Pro)', 'No', true],
        ],
        'Integrations' => [
            ['Newsletters', 'Yes (Free)', 'SMS blasts, email through Mailchimp', false],
        ],
        'Customization' => [
            ['Built-in analytics', 'Yes (Free)', 'Yes', false],
        ],
        'Unique Features' => [
            ['Private/password-protected events', 'Yes (Enterprise)', 'Password or hidden tickets', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (admin, host and door roles)', false],
        ],
        'Platform' => [
            ['Webhooks', 'Yes (Pro)', 'Yes (orders, refunds and transfers)', false],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => '0% Platform Fees',
            'description' => 'Posh adds a service fee to every paid ticket, charged to the buyer on top of your price. Event Schedule takes no platform fee on any plan.',
            'icon' => 'percent',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Flat '.plan_price(self::planPrice()).'/mo for Pro',
            'description' => 'Paid tickets are on Pro at '.plan_price(self::planPrice()).'/mo with a '.self::trialDays().'-day free trial, whether you sell ten tickets a month or ten thousand.',
            'icon' => 'dollar',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Your Own Payment Account',
            'description' => 'Money goes straight into your own Stripe or PayPal account, and refunds go back through it from the Sales page.',
            'icon' => 'ticket',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Recurring Nights',
            'description' => 'Set a weekly or monthly residency once and skip the nights you are closed, on every plan.',
            'icon' => 'calendar',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Built-in Newsletters',
            'description' => 'Email the people who follow your schedule from inside the app, alongside the new-event digest they get automatically.',
            'icon' => 'mail',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Posh is a hosted service only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Partiful', 'route' => 'marketing.compare_partiful'],
        ['name' => 'DICE', 'route' => 'marketing.compare_dice'],
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
    ],
    'why_choose' => [
        'summary' => 'Posh takes a service fee on each ticket and finds buyers through its explore feed. Event Schedule charges one flat plan for paid tickets, takes no cut of them, and treats a weekly night as one event with many dates.',
        'points' => [
            'A residency set up once as a weekly or monthly series, with closed nights skipped, on Free',
            'Guest lists and free entry as RSVPs with no cap and no fee per head',
            'One cart for tickets to several of your nights, paid in a single checkout',
            'A waitlist that emails people when a sold-out ticket frees up, and promo codes, on Pro',
            'A graphic of the coming nights for your story, generated from the schedule for free',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Set up the brand\'s schedule', 'description' => 'A Venue schedule if you run the room, a Curator schedule if you throw parties in other people\'s, free either way.', 'doc' => 'getting-started#schedule-types'],
        ['title' => 'Make the regular night a series', 'description' => 'Create the night once with its weekly or monthly pattern and leave out the dates you are closed. Every date in the series sells and checks in on its own.', 'doc' => 'creating-events#recurring'],
        ['title' => 'Hand the door a scanner', 'description' => 'Whoever runs the schedule opens the scanner and checks QR tickets at the door, on any plan. Separate logins for door staff need team members, which is Enterprise.', 'doc' => 'tickets#check-in'],
        ['title' => 'Price the tickets on Pro', 'description' => 'Connect Stripe or PayPal, then add ticket tiers with a quantity each. Nothing is added to the buyer\'s total or kept back from yours as a platform fee.', 'doc' => 'tickets#payment'],
    ],
    'limits' => [
        ['tag' => 'No SMS', 'title' => 'Email reaches the crowd, not texts', 'text' => 'Posh can text past attendees, and Event Schedule sends no SMS to guests at all. Your reach here is email: newsletters, the automatic digest of new nights, and the "Notify me" list on each event.'],
        ['tag' => 'Door staff are Enterprise', 'title' => 'One login on Free and Pro', 'text' => 'Posh gives door staff a login of their own. Here a viewer, who scans tickets without seeing sales, is a team member, and team members come with Enterprise, at most five on the hosted service.'],
    ],
    'faq' => [
        ['question' => 'Is it easy to switch from Posh to Event Schedule?', 'answer' => 'Yes. Create a free schedule, paste your upcoming nights or upload a flyer and the AI parser fills in each event, then connect Stripe or PayPal and move to Pro to sell paid tickets.'],
        ['question' => 'How does Event Schedule pricing compare to Posh?', 'answer' => 'Posh has no subscription and adds a service fee to every paid ticket. Event Schedule Pro is a flat '.plan_price(self::planPrice()).'/mo with zero platform fees, so what you pay does not grow with the number of tickets you sell.'],
        ['question' => 'Can I run guest lists and free entry?', 'answer' => 'Yes. Free registration and RSVP are unlimited on every plan, each guest gets a QR code, and the door scans it on any plan. The live check-in dashboard is on Pro.'],
        ['question' => 'Can I set up a weekly club night once?', 'answer' => 'Yes. A recurring event repeats weekly, every few weeks or monthly, on every plan, and you can skip the dates you are closed. Each date keeps its own tickets and guest list.'],
        ['question' => 'Can a night be free before midnight and paid after?', 'answer' => 'Yes. Each ticket type has its own sales start and end, on every plan, so a free early tier can stop selling at a set time while a priced tier carries on. A ticket priced at zero sells on any plan, and the priced tiers need Pro.'],
        ['question' => 'Can I see how a night is filling up?', 'answer' => 'Yes. With sale notifications switched on, Pro tells you about every sale by email, once the schedule has its own email settings. On the night, the check-in dashboard on Pro shows a running count, broken down by ticket type.'],
    ],
];
