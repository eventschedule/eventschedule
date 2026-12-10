<?php

use App\Services\Marketing\TicketFees;

/*
 * The /eventbrite-alternative page: Eventbrite against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

return [
    'name' => 'Eventbrite',
    'key' => 'eventbrite',
    'slug' => 'eventbrite-alternative',
    'meta_title' => 'Eventbrite Alternative With 0% Platform Fees | Event Schedule',
    'tagline' => 'A simpler, more affordable alternative to Eventbrite with zero platform fees.',
    'description' => 'Compare Event Schedule with Eventbrite: zero platform fees instead of 3.7% + $1.79 a ticket, payouts to your own Stripe or PayPal account, and an importer.',
    'keywords' => 'eventbrite alternative, eventbrite alternative free, free event platform, no platform fees ticketing, eventbrite competitor',
    'about' => 'Eventbrite is one of the largest event ticketing platforms, widely used for conferences, festivals, and community events. It offers a comprehensive suite of tools for event promotion and ticket sales.',
    'competitor_strengths' => [
        'Large marketplace with built-in event discovery and audience',
        'Comprehensive event promotion and marketing tools',
        'Established brand with wide consumer recognition',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Free to publish events', true],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'Free (fees on tickets); Eventbrite Pro email marketing from $15/mo', true],
            ['Platform fees', '0%', '3.7% + $1.79/ticket', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Built-in (2.9% per order, on top)', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', false],
            ['Unlimited ticket sales', 'Yes (Pro)', 'Yes', false],
            ['QR check-ins', 'Yes (Free)', 'Yes', false],
            ['Ticket waitlist', 'Yes (Pro)', 'Yes', false],
            ['Check-in dashboard', 'Yes (Pro)', 'Yes', false],
            ['Sale notifications', 'Yes (Pro)', 'Yes', false],
            ['Sales data export', 'Yes (Pro)', 'Yes', false],
            ['Recurring events', 'Yes (Free)', 'Yes', false],
            ['Online events', 'Yes (Free)', 'Yes', false],
            ['Free event RSVP', 'Yes (Free)', 'Yes', false],
            ['Event polls', 'Yes (Pro)', 'No', true],
            ['Promo/discount codes', 'Yes (Pro)', 'Yes', false],
            ['Post-event feedback', 'Yes (Pro)', 'Yes (star ratings, public paid events in US, Canada and UK)', false],
            ['Individual tickets', 'Yes (Pro)', 'Yes', false],
            ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes (48 hours before)', false],
            ['Donations / pay what you want', 'Yes (Pro)', 'Yes', false],
            ['Promoter links with commission', 'Yes (Pro)', 'Tracking links, no commission', true],
        ],
        'Integrations' => [
            ['Eventbrite auto-import', 'Yes (Pro)', 'N/A', true],
            ['Calendar sync, both ways', 'Yes (Free)', 'No native 2-way sync', true],
            ['CalDAV sync', 'Yes (Free)', 'No', true],
            ['Newsletters', 'Yes (Free)', 'Yes (250 a day free, more on Eventbrite Pro)', false],
        ],
        'Customization' => [
            ['Custom domains', 'Yes (Enterprise)', 'No', true],
            ['Remove branding', 'Yes (Pro)', 'No', true],
            ['Custom fields', 'Yes (Pro)', 'Yes', false],
            ['Custom CSS', 'Yes (Pro)', 'No', true],
            ['Built-in analytics', 'Yes (Free)', 'Yes', false],
        ],
        'Unique Features' => [
            ['AI suite (event parsing, flyer gen, style gen)', 'Parsing on Free, flyer and style on Enterprise', 'AI writes the description, summary and cover image', true],
            ['Event graphics gen', 'Yes (Free)', 'No', true],
            ['Sub-schedules', 'Yes (Free)', 'No', true],
            ['Fan videos & comments', 'Yes (Free)', 'No', true],
            ['Event boost (ads)', 'Yes (Pro)', 'Yes (paid)', false],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Yes (password)', false],
            ['Availability management', 'Yes (Enterprise)', 'No', true],
            ['WhatsApp event creation', 'Yes (Enterprise)', 'No', true],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes', false],
            ['Carpool matching', 'Yes (Pro)', 'No', true],
            ['Sponsor/partner logos', 'Yes (Pro)', 'No', true],
            ['Scheduled graphic emails', 'Yes (Enterprise)', 'No', true],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Yes', false],
            ['Webhooks', 'Yes (Pro)', 'Yes', false],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => '0% Platform Fees',
            'description' => 'Eventbrite charges 3.7% + $1.79 per ticket, plus 2.9% payment processing per order. With Event Schedule, you keep your revenue minus Stripe or PayPal processing.',
            'icon' => 'dollar',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Custom Domain',
            'description' => 'Use your own domain for your event pages, on Enterprise. Eventbrite does not offer custom domain support at any price.',
            'icon' => 'globe',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'AI Event Parsing',
            'description' => 'Paste event details in any format, or upload a flyer, and the parser fills in the event for you to check. Fifty a day on the free and Pro plans.',
            'icon' => 'ai',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Fully open source with no vendor lock-in. Selfhost on your own server instead of depending on Eventbrite\'s platform and fee structure.',
            'icon' => 'code',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Calendar Sync',
            'description' => 'Two-way Google, Outlook and CalDAV sync included free. Eventbrite lacks native two-way calendar sync.',
            'icon' => 'calendar',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Eventbrite Auto-Import',
            'description' => 'Connect your Eventbrite account and import all your events in one click. Event details, tickets, venues, and images are transferred automatically. On Pro.',
            'icon' => 'import',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Luma', 'route' => 'marketing.compare_luma'],
        ['name' => 'Ticket Tailor', 'route' => 'marketing.compare_ticket_tailor'],
        ['name' => 'Tito', 'route' => 'marketing.compare_tito'],
    ],
    'auto_import' => [
        'title' => 'Bring your Eventbrite events with you',
        'description' => 'Connect your Eventbrite account and import all your events in one click. No manual data entry or copy-pasting needed.',
        'bullets' => [
            'Event details and descriptions',
            'Ticket types and pricing',
            'Venue information',
            'Event images',
        ],
        'steps' => [
            ['title' => 'Connect your account', 'description' => 'Link your Eventbrite account with one click.'],
            ['title' => 'Select your events', 'description' => 'Browse your Eventbrite events and choose which to import.'],
            ['title' => 'Import instantly', 'description' => 'All details, tickets, venues, and images transfer automatically.'],
        ],
    ],
    'why_choose' => [
        'summary' => 'Event Schedule sells, scans and refunds tickets without taking a platform fee on any of them, and adds what Eventbrite does not have: your own domain, open source code and two-way calendar sync.',
        'points' => [
            'Zero platform fees vs Eventbrite\'s 3.7% + $1.79 per ticket',
            'The Eventbrite importer (Pro) brings your events across with their ticket types, venues and images',
            'Your own domain (Enterprise) and no Event Schedule branding (Pro), which Eventbrite does not offer at any price',
            'AI event parsing on every plan, and two-way sync with Google, Outlook and CalDAV',
            'Stripe or PayPal checkout into your own account, one cart across several events, and refunds from the Sales page',
            'Reserved seating with a seat map on Enterprise, and an interest list that emails people when tickets go on sale',
        ],
    ],
    // Eventbrite is the one competitor with a real importer, so its
    // second step is the connector rather than the paste-and-parse
    // route the default steps describe.
    'switch_steps' => [
        ['title' => 'Create your schedule', 'description' => 'Free, no card, and it has its own address the moment it exists.'],
        ['title' => 'Connect Eventbrite', 'description' => 'Authorise the connection once and your events come across with their ticket types, venues and images. On Pro.'],
        ['title' => 'Bring your list across', 'description' => 'Export your Eventbrite attendees and paste them in or upload a CSV, up to ten thousand rows, on any plan.'],
        ['title' => 'Connect Stripe or PayPal and sell', 'description' => 'Payouts land in your own Stripe or PayPal account, with zero platform fees instead of 3.7% + $1.79 a ticket.'],
    ],
    // Eventbrite's rates from TicketFees::rates() (eventbrite.com/organizer/pricing, checked
    // 2026-09-24), the same reader /ticket-fee-calculator uses, so the two cannot disagree.
    'fee_example' => [
        'tag' => 'Eventbrite fees, worked out',
        'title' => 'What 100 tickets at $20 cost you on Eventbrite',
        'lead' => 'Eventbrite charges a 3.7% + $1.79 service fee on each paid ticket and a separate 2.9% payment processing fee on each order, with no cap on either. Buyers pay both on top by default. The table shows them absorbed, which is what it costs to keep the price you advertise the price people pay.',
        'total_label' => 'Fees on $2,000',
        'caption' => 'Fees on 100 tickets at $20, each bought in its own order, on Event Schedule Pro, Eventbrite and Luma Free.',
        'rows' => self::feeExample(100, 20, [self::ourFeeRow(), self::ratesFeeRow('eventbrite'), ['name' => 'Luma Free', 'charges' => '5% platform fee, and Stripe\'s own fee', 'platform_percent' => 0.05, 'processing_percent' => 0.029, 'processing_fixed' => 0.30]]),
        'notes' => [
            'On a $20 ticket Eventbrite\'s two fees come to $'.number_format(self::feePerTicket(self::ratesFeeRow('eventbrite'), 20), 2).', against $'.number_format(self::feePerTicket(self::ourFeeRow(), 20), 2).' in Stripe fees on Event Schedule, so Pro costs less once a month passes '.self::feeBreakEven(self::ratesFeeRow('eventbrite'), 20).' paid tickets.',
            'A free event carries no Eventbrite fee, and free registration is unlimited on Event Schedule\'s free plan, so a month of free events costs nothing on either.',
            'These are Eventbrite\'s published US rates as checked in September 2026. Each ticket is counted as its own order, the dearest case for any fee charged per payment.',
        ],
    ],
    'limits' => [
        ['tag' => 'Eventbrite\'s buyers stay there', 'title' => 'Nobody browses in for you', 'text' => 'Eventbrite\'s marketplace sends its own buyers to an event, and that audience does not come across with your listings. The people who turn up here are the ones you bring: your schedule\'s followers, the subscribers who get its digest of new events, and visitors to the calendar you embed on your own site.'],
        ['tag' => 'Bring a payment account', 'title' => 'Eventbrite processes, we do not', 'text' => 'Eventbrite takes the card payment itself, so selling there needs no account of your own. Here the money is taken by a Stripe, PayPal, Payfast or Razorpay account in your name, connected once in Settings, and that processor\'s fee and payout timing apply.'],
        ['tag' => 'Pro for priced tickets', 'title' => 'A monthly plan, sales or not', 'text' => 'Publishing on Eventbrite costs nothing until a ticket sells, because its fee comes out of each sale. Here a ticket with a price needs the Pro plan, which costs '.plan_price(self::planPrice()).'/mo even in a month with no sales, while free registration stays unlimited on the free plan.'],
    ],
    'faq' => [
        ['question' => 'Can I import my existing Eventbrite events?', 'answer' => 'Yes. With the Pro plan, you can connect your Eventbrite account and import your events in bulk. Event details, ticket types, venues, and images are all transferred automatically.'],
        ['question' => 'Is it easy to switch from Eventbrite to Event Schedule?', 'answer' => 'Yes. There is no need to migrate your Eventbrite history. Create a free schedule, add your upcoming events (or use AI import to paste and parse them), and share your new schedule URL with your audience.'],
        ['question' => 'How does Event Schedule pricing compare to Eventbrite?', 'answer' => 'Eventbrite\'s US pricing is a 3.7% + $1.79 service fee per paid ticket, plus a 2.9% payment processing fee per order. Event Schedule charges zero platform fees at every plan level, so you pay only Stripe\'s or PayPal\'s own processing. The Pro plan is a flat '.plan_price(self::planPrice()).'/mo regardless of how many tickets you sell.'],
        ['question' => 'Does Event Schedule have an event marketplace like Eventbrite?', 'answer' => 'Event Schedule focuses on giving organizers their own branded schedule pages rather than a shared marketplace. You get a dedicated URL (or your own domain on Enterprise), embeddable calendar widgets, a live calendar feed people can subscribe to, and an optional interest list on each event that emails people when tickets go on sale.'],
        ['question' => 'Can I refund a ticket buyer?', 'answer' => 'Yes, from the Sales page. Refunds come with paid ticketing on Pro, because that is where the money is taken in the first place. A Stripe, PayPal or Razorpay sale can be refunded in full or in part, and the money goes back through the provider before the sale changes status. A partial refund keeps the tickets valid and shows how much has gone back so far; a full refund returns the tickets to sale. A sale paid another way, such as cash, is marked as refunded instead, because no money moves through us.'],
        ['question' => 'Does Event Schedule do reserved seating?', 'answer' => 'Yes, on the Enterprise plan. A venue schedule draws its room once, with sections, rows, tables, standing areas and wheelchair spaces, and buyers pick their seats from the map at checkout. A box office view handles holds, phone bookings and seat moves. On Free and Pro, ticket types have a name, a price and a quantity, without assigned seats.'],
    ],
];
