<?php

use App\Services\Marketing\TicketFees;
use App\Utils\MoneyUtils;

/*
 * The /ticketleap-alternative page: TicketLeap against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// TicketLeap cells checked 2026-09-24 against ticketleap.com/info/pricing, /info/features, /solutions/reserved-seating
// and support.ticketleap.com (fees, payouts, recurring events, users, scan app, email campaigns, hidden events,
// Buy Tickets button). Waitlist, online events, API, webhooks, custom domains and calendar sync were not found and are left out.
return [
    'name' => 'TicketLeap',
    'key' => 'ticketleap',
    'slug' => 'ticketleap-alternative',
    'meta_title' => 'TicketLeap Alternative, No Per-Ticket Fees | Event Schedule',
    'tagline' => 'Sell tickets from your own page with zero platform fees, payouts into your own account, and calendar sync.',
    'description' => 'Compare Event Schedule with TicketLeap: zero platform fees instead of $1 + 2% a ticket plus 3% per order, paid to your own Stripe or PayPal, and calendar sync.',
    'keywords' => 'ticketleap alternative, ticketleap competitor, ticketleap fees, haunted attraction ticketing, reserved seating ticketing',
    'about' => 'TicketLeap is a self-serve ticketing platform founded in 2003 and now part of Leap Event Technology. It is free to use, sells in US, Canadian and Australian currencies, and charges a per-ticket fee plus a transaction fee that organizers can pass on to buyers.',
    'competitor_strengths' => [
        'A free drag-and-drop seating chart builder, with tables and held seats',
        'Scanning and box office apps, with card readers for sales at the door',
        'No subscription or contract, and phone support on weekdays',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Free to use (fees on paid tickets)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'No subscription (fees per ticket)', false],
            ['Platform fees', '0%', '$1 + 2% per ticket, plus 3% per order', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Built in (Stripe), paid out after the event', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['QR check-ins', 'Yes (Free)', 'Yes (TicketLeap Scan app)', false],
            ['Recurring events', 'Yes (Free)', 'Yes (schedule builder)', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes (no fees on free events)', false],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Reserved seating', 'Yes (Enterprise)', 'Yes (seating chart builder, free)', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (24 hours before)', false],
            ['Donations / pay what you want', 'Yes (Pro)', 'Yes (name your own price)', false],
        ],
        'Integrations' => [
            ['Newsletters', 'Yes (Free)', 'Email campaigns to ticket buyers', false],
        ],
        'Customization' => [
            ['Custom fields', 'Yes (ticket questions free, event fields Pro)', 'Yes (checkout questions and waivers)', false],
            ['Built-in analytics', 'Yes (Free)', 'Yes (reports, GA4 and Meta Pixel)', false],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Buy Tickets button only', true],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Hidden events (link only)', false],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes (six user roles)', false],
        ],
        'Platform' => [
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => '0% Platform Fees',
            'description' => 'TicketLeap charges $1 + 2% per paid ticket plus a 3% transaction fee per order. Event Schedule takes no platform fee on any plan.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Paid Into Your Own Account',
            'description' => 'On Pro, ticket money goes straight into your own Stripe or PayPal account instead of arriving days after the event.',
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
            'title' => 'Embed on Your Website',
            'description' => 'Put the whole calendar on any website, free, with each event linking to its own page.',
            'icon' => 'layout',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'API and Webhooks on Pro',
            'description' => 'A REST API and webhooks for sales, events and check-ins come with Pro.',
            'icon' => 'link',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. TicketLeap is a hosted service only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
        ['name' => 'Ticket Tailor', 'route' => 'marketing.compare_ticket_tailor'],
        ['name' => 'Brown Paper Tickets', 'route' => 'marketing.compare_brown_paper_tickets'],
    ],
    // TicketLeap's rates from TicketFees::rates() (ticketleap.com/info/pricing, checked 2026-09-24).
    // At $20 neither the $0.49 flat fee (tickets of $5 or less) nor the $20 cap applies.
    'fee_example' => [
        'tag' => 'TicketLeap fees, worked out',
        'title' => 'What 100 tickets at $20 cost you on TicketLeap',
        'lead' => 'TicketLeap has no subscription. It takes $1 + 2% of the price on each ticket and a 3% online transaction fee on each order, and it runs the payment itself, so no Stripe fee is added. Here is a month of $2,000 in ticket sales on each, at the published rates.',
        'total_label' => 'Fees on $2,000',
        'caption' => 'Fees on 100 tickets at $20, each bought in its own order, on Event Schedule Pro, TicketLeap and Eventbrite.',
        'rows' => self::feeExample(100, 20, [self::ourFeeRow(), self::ratesFeeRow('ticketleap'), self::ratesFeeRow('eventbrite')]),
        'notes' => [
            'Counting the card fee on both sides, a $20 ticket costs $'.number_format(self::feePerTicket(self::ratesFeeRow('ticketleap'), 20), 2).' on TicketLeap and $'.number_format(self::feePerTicket(self::ourFeeRow(), 20), 2).' on Event Schedule, so Pro pays for itself once a month passes '.self::feeBreakEven(self::ratesFeeRow('ticketleap'), 20).' tickets.',
            'On a ticket of $'.number_format(TicketFees::rates()['ticketleap']['low_price']).' or less TicketLeap charges a flat $'.number_format(TicketFees::rates()['ticketleap']['low_fixed'], 2).' instead, and its per-ticket fee never passes $20, so its share is lighter on cheap tickets and capped on dear ones. The 3% per order has no cap.',
            'These are TicketLeap\'s US rates as published in September 2026.',
        ],
    ],
    'why_choose' => [
        'summary' => 'Against TicketLeap the question is who holds the money, and for how long. TicketLeap takes its fees out and pays you days after each event; Event Schedule takes no fee and never holds the money at all.',
        'points' => [
            'No $1 + 2% on each ticket and no 3% on each order, on any plan',
            'Each order is charged through your own Stripe or PayPal account the moment it is placed',
            'Prices in any of '.count(MoneyUtils::currencies()).' currencies, from the euro and the pound to the rupee and the rand, not only US, Canadian and Australian dollars',
            'A full calendar of your dates for your own website, free, where TicketLeap gives you a Buy Tickets button',
            'Free events take registrations with QR tickets, scanned in a phone browser, on every plan',
            'A REST API and webhooks on Pro, and Google, Outlook and CalDAV calendars synced both ways for free',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Let current sales run out', 'description' => 'Leave the events already on sale at TicketLeap until they are over, and put the next ones here, so nobody who has bought is asked to buy again.', 'doc' => 'getting-started#create-schedule'],
        ['title' => 'Paste in the coming dates', 'description' => 'Copy the text of a TicketLeap event page, or your own list of dates, into AI import. A run of shows can be one recurring event, with each date counted on its own.', 'doc' => 'ai-import#text-import'],
        ['title' => 'Recreate ticket types and codes', 'description' => 'Ticket types, prices and sales start and end dates go on the event\'s Tickets tab, and promo codes are on Pro. A house with numbered seats needs Enterprise for a seating plan.', 'doc' => 'tickets#ticket-types'],
        ['title' => 'Connect your own payment account', 'description' => 'Upgrade to Pro and connect Stripe or PayPal. Orders settle into that account as they are placed, rather than by direct deposit after the event date.', 'doc' => 'tickets#payment'],
    ],
    'limits' => [
        ['tag' => 'Seating is Enterprise', 'title' => 'The free chart builder is theirs', 'text' => 'TicketLeap includes its seating chart builder, with tables and held seats, at no charge. Here allocated seating is on Enterprise, and Free and Pro sell general admission ticket types.'],
        ['tag' => 'No card readers', 'title' => 'Nothing to swipe a card on', 'text' => 'TicketLeap sells at the door with box office apps and card readers. Event Schedule has no card hardware: the door scans tickets in a phone browser, and a walk-up buyer pays on their own phone through the event page.'],
        ['tag' => 'No waivers', 'title' => 'Terms are a link, not a signature', 'text' => 'TicketLeap can put a waiver into its checkout. A ticket here can carry a link to your own terms, printed on every ticket, but buyers are not asked to accept it when they pay.'],
    ],
    'faq' => [
        ['question' => 'How does Event Schedule pricing compare to TicketLeap?', 'answer' => 'TicketLeap has no subscription and charges $1 + 2% on each paid ticket, plus a 3% transaction fee per order, passed on to buyers or absorbed by you. Event Schedule Pro is a flat '.plan_price(self::planPrice()).'/mo with zero platform fees, so you pay only Stripe\'s or PayPal\'s own processing.'],
        ['question' => 'When does the money from ticket sales reach me?', 'answer' => 'On Pro, paid tickets are charged through your own Stripe or PayPal account, so the money goes there as each order is placed and follows their normal payout schedule. TicketLeap pays organizers by direct deposit 4 to 6 business days after each event date, or weekly once approved for its FastPay advances.'],
        ['question' => 'Can I price tickets in my own currency?', 'answer' => 'Yes, on Pro. Payments go through your own Stripe or PayPal account, so you can price tickets in most of the currencies they support. TicketLeap sells in US, Canadian and Australian dollars.'],
        ['question' => 'Does Event Schedule have reserved seating like TicketLeap?', 'answer' => 'Yes, on Enterprise. A venue schedule draws its room once, with sections, rows, tables, standing areas and wheelchair spaces, and buyers pick their seats from the map at checkout. TicketLeap includes its seating chart builder at no extra cost.'],
        ['question' => 'Can I put my events on my own website?', 'answer' => 'Yes. The embeddable calendar shows your upcoming events on any website, free, and each event links to its own page. On Pro, the ticket widget puts checkout on your site too. TicketLeap offers a Buy Tickets button that links to its own event page.'],
        ['question' => 'Is it easy to switch from TicketLeap?', 'answer' => 'Yes. Create a free schedule, paste your event details or upload a flyer and the AI parser fills in each event for you to check. Then connect Stripe or PayPal and move to Pro to sell paid tickets.'],
        ['question' => 'Can door staff scan tickets without seeing sales?', 'answer' => 'Yes. A team member at the viewer level can scan tickets and sees no sales, while an admin runs the schedule day to day. Adding team members is on Enterprise, up to five on eventschedule.com. TicketLeap has six user roles to choose from.'],
        ['question' => 'What about events already on sale at TicketLeap?', 'answer' => 'Leave them there until they are over. Meanwhile an event here can point to its TicketLeap page with Tickets elsewhere, which is on every plan, so your schedule shows every date in one place.'],
    ],
];
