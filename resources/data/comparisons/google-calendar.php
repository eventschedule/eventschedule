<?php

/*
 * The /google-calendar-alternative page: Google Calendar against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

return [
    'name' => 'Google Calendar',
    'key' => 'google-calendar',
    'slug' => 'google-calendar-alternative',
    'meta_title' => 'Google Calendar Alternative for Public Events | Event Schedule',
    'tagline' => 'A purpose-built event platform vs a general scheduling tool.',
    'description' => 'Compare Event Schedule with Google Calendar: public event pages, ticket sales, a live feed your audience can subscribe to, and two-way sync with Google.',
    'keywords' => 'google calendar alternative, google calendar for events, event calendar platform, public event calendar, google calendar vs event platform',
    'about' => 'Google Calendar is a popular personal scheduling tool used by hundreds of millions of people. It excels at managing appointments, meetings, and personal reminders with deep Google ecosystem integration. The good news? You don\'t have to choose - Event Schedule syncs with Google Calendar, so you can use both together.',
    'competitor_strengths' => [
        'Free and ubiquitous, with a huge existing user base',
        'Deep Google ecosystem integration (Gmail, Meet, Drive)',
        'Excellent mobile apps with push notifications',
    ],
    'sections' => [
        'Core Purpose' => [
            ['Public event pages', 'Yes (Free)', 'No', true],
            ['Event discovery & SEO', 'Yes (Free)', 'No', true],
            ['Personal scheduling', 'No', 'Yes', false],
            ['Meeting invites', 'No', 'Yes', false],
        ],
        // Row labels and tiers are deliberately the SAME strings the other
        // fifteen comparison tables use. This page had its own older
        // vocabulary - "Ticket sales", "QR code check-in",
        // "Sub-schedules/categories" - and with it two tiers that stopped
        // being true when the free plan started selling.
        'Ticketing & Payments' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'No', true],
            ['Unlimited ticket sales', 'Yes (Pro)', 'No', true],
            ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay (processor rates apply)', 'Paid appointment bookings through your Stripe (premium plans)', true],
            ['QR check-ins', 'Yes (Free)', 'No', true],
            ['Ticket waitlist', 'Yes (Pro)', 'No', true],
            ['Check-in dashboard', 'Yes (Pro)', 'No', true],
            ['Sale notifications', 'Yes (Pro)', 'No', true],
            ['Sales data export', 'Yes (Pro)', 'No', true],
            ['Promo/discount codes', 'Yes (Pro)', 'No', true],
            ['Post-event feedback', 'Yes (Pro)', 'No', true],
            ['Free event RSVP', 'Yes (Free)', 'Invite link (up to 200 guests)', true],
            ['Platform fees', '0%', '0% (Stripe fees on paid bookings)', false],
        ],
        'Event Features' => [
            ['AI suite (event parsing, flyer gen, style gen)', 'Parsing on Free, flyer and style on Enterprise', 'Gemini creates events from a prompt', true],
            ['Event graphics gen', 'Yes (Free)', 'No', true],
            ['Rich descriptions (Markdown)', 'Yes (Free)', 'Basic rich text, no Markdown', true],
            ['Custom fields', 'Yes (Pro)', 'Booking-form questions (appointments)', true],
            ['Fan videos & comments', 'Yes (Free)', 'No', true],
            ['Event polls', 'Yes (Pro)', 'No', true],
            ['Recurring events', 'Yes (Free)', 'Yes', false],
            ['Private/password-protected events', 'Yes (Enterprise)', 'Private visibility, no password', false],
            ['Availability management', 'Yes (Enterprise)', 'Personal working hours and booking pages', true],
            ['WhatsApp event creation', 'Yes (Enterprise)', 'No', true],
            ['Carpool matching', 'Yes (Pro)', 'No', true],
            ['Scheduled graphic emails', 'Yes (Enterprise)', 'No', true],
        ],
        'Sharing & Promotion' => [
            ['Shareable event pages', 'Yes (Free)', 'Basic public event link', true],
            ['Link preview images', 'Yes (Free)', 'No', true],
            ['Newsletter integration', 'Yes (Free)', 'No', true],
            ['Embeddable calendars', 'Yes (customizable)', 'Yes (limited styling)', true],
            ['Sponsor/partner logos', 'Yes (Pro)', 'No', true],
        ],
        'Organization' => [
            ['Sub-schedules', 'Yes (Free)', 'Multiple calendars', true],
            ['Team collaboration', 'Yes (Enterprise)', 'Yes', false],
            ['Built-in analytics', 'Yes (Free)', 'No', true],
        ],
        'Platform' => [
            ['Custom domains', 'Yes (Enterprise)', 'No', true],
            ['Custom CSS', 'Yes (Pro)', 'No', true],
            ['Webhooks', 'Yes (Pro)', 'Change notifications through the API', false],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
            ['Calendar sync, both ways', 'Yes (Free)', 'N/A', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Built for Public Events',
            'description' => 'Google Calendar is for personal scheduling. Event Schedule is purpose-built for sharing events with the world - with SEO-optimized public pages.',
            'icon' => 'globe',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'Ticketing & Payments',
            'description' => 'Sell tickets through your own Stripe or PayPal account, with QR check-in at the door and refunds from the Sales page. Google Calendar has no payment or ticketing capabilities whatsoever.',
            'icon' => 'dollar',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'AI Event Parsing',
            'description' => 'Paste event details in any format and our AI extracts dates, times, and descriptions automatically. Google Calendar does not read a flyer or a pasted listing into a public event page.',
            'icon' => 'ai',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Event Graphics',
            'description' => 'Generate custom, shareable event graphics automatically. Perfect for social media promotion - something Google Calendar simply cannot do.',
            'icon' => 'image',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
        [
            'title' => 'Professional Embeds',
            'description' => 'Embed fully customizable calendars on your website. Google Calendar embeds are rigid and difficult to style to match your brand.',
            'icon' => 'globe',
            'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Fully open source with selfhosting option. Own your data completely, unlike Google\'s proprietary ecosystem.',
            'icon' => 'code',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Eventbrite', 'route' => 'marketing.compare_eventbrite'],
        ['name' => 'Luma', 'route' => 'marketing.compare_luma'],
        ['name' => 'AddEvent', 'route' => 'marketing.compare_addevent'],
    ],
    'why_choose' => [
        'summary' => 'Event Schedule is purpose-built for sharing events publicly with ticketing, newsletters, and custom branding - things Google Calendar was never designed for.',
        'points' => [
            'Ticketing through your own Stripe or PayPal account on Pro, with QR check-in at the door and refunds from the Sales page',
            'Two-way sync with Google, Outlook and CalDAV keeps both platforms in sync automatically',
            'Public schedule pages with embeddable widgets, and your own domain on Enterprise',
            'Built-in newsletters, event graphics, and AI-powered event import',
            'A live calendar feed people subscribe to once, and an interest list that emails them when tickets go on sale',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Create a schedule for the public side', 'description' => 'Google Calendar keeps your meetings. The schedule is the page the public sees, at an address of its own, and it is free.', 'doc' => 'getting-started#create-schedule'],
        ['title' => 'Give public events their own calendar', 'description' => 'Make a separate calendar in Google for what you want published. The form warns you if you pick your main calendar, because that one usually holds meetings and reminders.', 'doc' => 'creating-schedules#integrations-google'],
        ['title' => 'Choose the direction and the deletes', 'description' => 'Bidirectional Sync carries an edit made on either side to the other. You also decide whether an event deleted in Google is kept, marked cancelled or deleted here.', 'doc' => 'creating-schedules#delete-sync'],
        ['title' => 'Hand out the feed, not invites', 'description' => 'Share the schedule\'s live calendar feed. People subscribe once in their own calendar app, and a date you move reaches them without anyone sending an invitation.', 'doc' => 'sharing#calendar-feeds'],
    ],
    'limits' => [
        ['tag' => 'Not a personal calendar', 'title' => 'Meetings stay in Google', 'text' => 'Event Schedule does not send meeting invitations to a guest list or keep your own reminders. Keep Google Calendar for that, and let the two-way sync carry the public events between the two.'],
        ['tag' => 'No Meet rooms', 'title' => 'Video links come from elsewhere', 'text' => 'Google Calendar is tied into Meet, Gmail and Drive, and Event Schedule hosts no video. For an online event you paste the address of the meeting, wherever it is held, and the Outlook sync can create a Teams meeting for one.'],
        ['tag' => 'Shared editing is Enterprise', 'title' => 'One editor on Free and Pro', 'text' => 'Google lets several people work on one calendar at no cost. Here more than one team member on a schedule is an Enterprise feature, at most five on the hosted platform, and each member can then point the schedule at a Google calendar of their own.'],
    ],
    'faq' => [
        ['question' => 'Can I use Event Schedule alongside Google Calendar?', 'answer' => 'Yes. Event Schedule offers two-way Google Calendar sync on the free plan. Your events stay in sync between both platforms, so you can use Google Calendar as your personal view while Event Schedule powers your public schedule and ticketing.'],
        ['question' => 'Is Event Schedule free like Google Calendar?', 'answer' => 'Event Schedule has a free plan that includes unlimited events, two-way Google Calendar sync, newsletters and a live calendar feed your audience can subscribe to. Free registration is unlimited and every ticket scans at the door. Selling paid tickets is on the Pro plan at '.plan_price(self::planPrice()).'/mo, which also adds the live check-in dashboard and branding removal.'],
        ['question' => 'Can Event Schedule handle ticketing that Google Calendar cannot?', 'answer' => 'Yes. Google Calendar has no ticketing features. Event Schedule sells tickets through your own Stripe or PayPal account on the Pro plan, each one scanned at the door, with refunds from the Sales page. Free registration is unlimited on every plan. Pro also adds the live check-in dashboard, ticket waitlists, sale notifications and sales CSV export, all with zero platform fees.'],
        ['question' => 'Can people subscribe to all my events in their own calendar?', 'answer' => 'Yes, free. Every schedule has a live calendar feed, offered in the sign-up panel on your schedule and event pages and in the Add to Calendar menu. Their calendar app re-reads the feed, so an added or moved date shows up without anyone sending a new invite, which a one-off download cannot do. It costs them no email address.'],
    ],
];
