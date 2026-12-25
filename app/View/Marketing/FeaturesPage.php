<?php

namespace App\View\Marketing;

use App\Services\Messaging\OneSignalService;
use App\Services\Promotions\Stay22Service;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Support\Carbon;

/**
 * What /features shows: forty features on one board and thirty more by plan.
 *
 * Each is written once, with the plan it first arrives on (docs/FEATURES.md is the reference) and the
 * page that says the rest. The board's key, the entry under it and the panel that reads it out are all
 * drawn from that one row.
 */
final class FeaturesPage
{
    public const PLANS = ['free' => 'Free', 'pro' => 'Pro', 'ent' => 'Enterprise'];

    public const BANKS = ['sell' => 'Sell', 'schedule' => 'Schedule', 'promote' => 'Promote', 'engage' => 'Engage', 'own-it' => 'Make it yours'];

    /** Bank, then key: name, plan, what it does, its page. */
    private const BOARD = [
        'sell' => [
            'tickets' => ['Tickets', 'pro', 'Priced ticket types, paid by Stripe, PayPal, Payfast, Razorpay, Invoice Ninja, a payment link or cash.', '/features/ticketing'],
            'registration' => ['Free registration', 'free', 'Sign-ups with no payment step, a cap per date and a QR code for the door.', '/features/registration'],
            'promo' => ['Promo codes', 'pro', 'A percentage or a fixed amount off, with a usage limit and an expiry date.', '/features/promo-codes'],
            'passes' => ['Passes', 'pro', 'One purchase, several events: class packs, memberships, season and festival passes.', '/features/passes'],
            'gift' => ['Gift cards', 'pro', 'Sent by email and redeemed toward tickets for any event on your schedule.', '/features/gift-cards'],
            'installments' => ['Installments', 'pro', 'A buyer splits a ticket over monthly charges, through Stripe.', '/features/installments'],
            'waitlist' => ['Waitlist', 'pro', 'When a sold-out event has tickets again, the people waiting are told. For free registration it is on every plan.', '/features/waitlist'],
            'seating' => ['Reserved seating', 'ent', 'Draw the room once and buyers pick their own seats off the map.', '/features/allocated-seating'],
        ],
        'schedule' => [
            'recurring' => ['Recurring events', 'free', 'Daily, weekly, every few weeks, monthly or yearly, with single dates added or skipped.', '/features/recurring-events'],
            'sync' => ['Calendar sync', 'free', 'Two-way sync with Google Calendar and any CalDAV server.', '/features/calendar-sync'],
            'import' => ['AI import', 'free', 'Paste text, a link or a flyer and the details are read into an event. Daily limits apply.', '/features/ai'],
            'subs' => ['Sub-schedules', 'free', 'Sort events by stage, series or room. Each gets a colour, a filter and its own URL.', '/features/sub-schedules'],
            'online' => ['Online events', 'free', 'Paste the link people join on: Zoom, YouTube, Teams or your own page.', '/features/online-events'],
            'appointments' => ['Appointments', 'free', 'Weekly hours that guests book in their own timezone. One type is free; more, and paid ones, are Pro.', '/features/appointments'],
            'requests' => ['Booking requests', 'free', 'Acts ask a venue for a date, and promoters ask to book an act, on your schedule page.', '/features/booking-requests'],
            'availability' => ['Availability', 'ent', 'Everyone marks the dates they cannot play, where the whole team can see them.', '/features/availability'],
        ],
        'promote' => [
            'newsletters' => ['Newsletters', 'free', 'A digest goes out when you publish. Write the rest in a drag-and-drop builder. 10, 100 or 1,000 emails a month by plan.', '/features/newsletters'],
            'graphics' => ['Event graphics', 'free', 'A shareable image and text of your upcoming events, ready for Instagram or WhatsApp.', '/features/event-graphics'],
            'signup' => ['Email sign-up', 'free', 'One field. A confirmed address gets your new-event digest and an account.', '/features/newsletters#list'],
            'links' => ['Short links', 'free', 'Each social link gets a short address like /instagram, with clicks counted.', '/features/analytics#short-links'],
            'embedcal' => ['Embed calendar', 'free', 'Drop your schedule into any website with a single iframe. No plugin required.', '/features/embed-calendar'],
            'lineup' => ['Lineup', 'free', 'Every act you list shows on the event page, linked where it has a page of its own.', '/features/lineup'],
            'boost' => ['Boost ads', 'pro', 'Turn an event into a live Facebook and Instagram ad. No ad manager required.', '/features/boost'],
            'embedtix' => ['Embed tickets', 'pro', 'Sell tickets straight from your own site with an embeddable checkout.', '/features/embed-tickets'],
        ],
        'engage' => [
            'checkin' => ['Check-in', 'free', 'Scan any ticket at the door with a phone. Each one admits once. The live count of who is in is Pro.', '/features/check-in'],
            'fan' => ['Fan videos', 'free', 'Fans add YouTube videos, photos and comments for you to approve. 25 photos on Free, no cap on Pro.', '/features/fan-videos'],
            'analytics' => ['Analytics', 'free', 'Web traffic, revenue and check-ins, with no third-party tracker involved.', '/features/analytics'],
            'polls' => ['Polls', 'pro', 'Add a poll to any event. Signed-in guests pick one choice and see the result at once.', '/features/polls'],
            'feedback' => ['Feedback', 'pro', 'Attendees are emailed after the event for a star rating and a comment.', '/features/feedback'],
            'carpool' => ['Carpool', 'pro', 'Attendees offer and claim rides to your event, with driver approval and reviews.', '/features/carpool'],
            'gallery' => ['Photo gallery', 'pro', 'Your own photos on an event page, with captions, credits and a full-screen view.', '/features/fan-videos#gallery'],
            'sponsors' => ['Sponsor logos', 'pro', 'A tiered logo wall on your schedule page, for the people funding it.', '/features/lineup#sponsors'],
        ],
        'own-it' => [
            'whitelabel' => ['White label', 'pro', 'Remove Event Schedule branding. A selfhosted install keeps one small credit line.', '/features/white-label'],
            'css' => ['Custom CSS', 'pro', 'Take full control of your schedule\'s styling with your own stylesheet.', '/features/custom-css'],
            'labels' => ['Custom labels', 'pro', 'Rename the words your guests see, so the schedule speaks your language.', '/features/custom-labels'],
            'fields' => ['Custom fields', 'pro', 'Ask buyers for dietary needs, t-shirt sizes or anything else. Questions on a ticket type are on every plan.', '/features/custom-fields'],
            'api' => ['API and webhooks', 'pro', 'A REST API plus webhooks, so Event Schedule fits into whatever you already built.', '/features/integrations#block'],
            'domain' => ['Custom domain', 'ent', 'Point one DNS record at us and the certificate is issued automatically.', '/features/custom-domain'],
            'private' => ['Private events', 'ent', 'Internal events for the team, and unlisted ones by link, with an optional password. Public and draft events are on every plan.', '/features/private-events'],
            'team' => ['Team members', 'ent', 'Invite people by email as admins or viewers and run the schedule together.', '/features/team-scheduling'],
        ],
    ];

    /** @return array<string, array<string, array{name: string, plan: string, says: string, url: string}>> */
    public static function board(): array
    {
        $board = array_map(fn (array $bank) => array_map(fn (array $row) => [
            'name' => $row[0], 'plan' => $row[1], 'says' => $row[2], 'url' => marketing_url($row[3]),
        ], $bank), self::BOARD);

        // Outlook only where this install can sync with it.
        if (outlook_sync_enabled()) {
            $board['schedule']['sync']['says'] = 'Two-way sync with Google Calendar, Outlook and any CalDAV server.';
        }

        return $board;
    }

    /** How many of a bank's features a plan includes. */
    public static function lit(array $features, string $plan): int
    {
        $rank = array_flip(array_keys(self::PLANS));

        return count(array_filter($features, fn (array $feature) => $rank[$feature['plan']] <= $rank[$plan]));
    }

    /**
     * Thirty more, the free ones first, in three columns. A feature this install has not switched on is
     * not listed: its row gives its place to another true one.
     *
     * @return array<int, array<int, array{0: string, 1: string, 2: string, 3: string}>>
     */
    public static function more(): array
    {
        $rows = [['Ticket add-ons', 'Parking, merchandise or a workshop, each with its own stock', 'Pro', '/features/promo-codes#addons'],
            ['Multi-event cart', 'One checkout across several of your events, paid as a single amount', 'Free', '/features/ticketing#cart'],
            ['Sales windows and group rates', 'Open and close each ticket type on a date, and discount bigger orders', 'Free', '/features/ticketing#types'],
            ['PayPal checkout', 'Buyers pay into your own PayPal account, multi-event cart included', 'Pro', '/paypal'],
            ['Individual tickets', 'Every guest on an order gets their own email and their own QR code', 'Pro', '/features/ticketing#individual-tickets'],
            ['Refunds, full or partial', 'Money goes back through Stripe, PayPal or Razorpay, straight from the Sales page', 'Pro', '/features/ticketing#refunds'],
            ['Interest list', 'A "tell me when tickets go on sale" option that asks only for an email', 'Free', '/features/ticketing#interest-list'],
            GoogleWalletService::isConfigured()
                ? [AppleWalletService::isConfigured() ? 'Google and Apple Wallet' : 'Add to Google Wallet', 'Buyers save the ticket, QR and all, to the wallet on their phone', 'Free', '/features/integrations#google-wallet']
                : ['Short links', 'A short address on your schedule\'s domain for each of its social links, with clicks counted', 'Free', '/features/analytics'],
            ['Bulk attendee import', 'Up to 5,000 rows from a CSV, for a list you already hold', 'Pro', '/features/ticketing#attendee-import'],
            ['Sales CSV export', 'Every sale across every schedule you own, custom fields included', 'Pro', '/features/ticketing#sales-export'],
            ['Sale notification emails', 'An email each time a ticket sells, with the buyer, the type and the amount', 'Pro', '/features/ticketing#sale-notifications'],
            OneSignalService::isConfigured()
                ? ['Push notifications', 'Browser and mobile web push mirroring your email alerts', 'Pro', '/features/integrations#web-push']
                : ['Automatic translation', 'A second language for your schedule and its events, with a glossary for your own names', 'Free', '/features/ai'],
            ['Eventbrite import', 'Bring an existing run of events across in one go', 'Pro', '/features/integrations#eventbrite'],
            ['Import from a link', 'Paste your events page or a calendar address and up to 100 events come across', 'Free', '/features/ai#link-import'],
            ['Feeds from other sites', 'A calendar, an RSS feed or an events page your schedule re-reads about once an hour', 'Enterprise', '/features/ai#feeds'],
            ['Event templates', 'Save an event you repeat and start the next one from it', 'Pro', '/features/recurring-events#templates'],
            ['Event cloning', 'Duplicate any event as the starting point for the next one', 'Free', '/features/recurring-events#clone'],
            ['Agenda scanning', 'Photograph a running order and get the parts back as event parts', 'Enterprise', '/features/ai#agenda'],
            ['WhatsApp event creation', 'Message or photograph an event and it lands on the schedule', 'Enterprise', '/features/ai#whatsapp'],
            ['AI flyers, styles and descriptions', 'A poster from the event details, a look for your schedule, or the words for either, generated', 'Enterprise', '/features/ai#generate'],
            ['Scheduled graphic emails', 'Your events graphic emailed daily, weekly or monthly to the addresses you list', 'Enterprise', '/features/event-graphics#scheduled-email'],
            ['Live calendar and RSS feeds', 'Guests subscribe from Add to Calendar, and a moved date updates itself', 'Free', '/features/calendar-sync#feed'],
            ['Schedule transfer', 'Hand a schedule and its ticket revenue to another account', 'Free', '/features/team-scheduling#transfer'],
            ['Audit log', 'When, who and what, for every event, member, sale and check-in on a schedule', 'Free', '/features/team-scheduling#log'],
            ['Pages for the acts you list', 'Name an act or venue who is not here yet and they get a page to claim', 'Free', '/features/lineup#pages'],
            ['Event sources for curators', 'Follow venue and act schedules and everything they publish lands on your guide', 'Free', '/features/lineup#sources'],
            ['Venue logo wall', 'A header of the venues you play, or the acts you host, from your approved events', 'Free', '/features/lineup#wall'],
            ['Participants tab', 'Contacts, notes and links for each act or venue on your events, kept private to your team, with files and photos on Pro', 'Free', '/features/participants'],
            ['Announcement banner', 'A banner of your own across the top of your schedule\'s public pages', 'Pro', '/features/white-label#banner'],
            Stay22Service::isEnabled()
                ? ['Nearby accommodation map', 'Lodging near the venue on your event pages', 'Free', '/features/integrations#accommodation-map']
                : ['Import from Google Calendar', 'Bring the events of a Google calendar onto your schedule in one pass', 'Free', '/features/calendar-sync'],
        ];
        $rank = array_flip(array_values(self::PLANS));
        usort($rows, fn (array $a, array $b) => $rank[$a[2]] <=> $rank[$b[2]]);

        return array_chunk($rows, (int) ceil(count($rows) / 3));
    }

    /**
     * Next month as the calendar beside "Keep the calendar straight" draws it: a jazz night every
     * Saturday, the yard on Wednesdays and the cellar now and then.
     *
     * @return array{title: string, short: string, day: int, blanks: int, days: array<int, string>}
     */
    public static function month(): array
    {
        $first = Carbon::now()->startOfMonth()->addMonth()->locale('en');
        $days = [];
        $saturdays = $fridays = 0;
        $jazz = 0;
        for ($day = 1; $day <= $first->daysInMonth; $day++) {
            $weekday = $first->copy()->day($day)->dayOfWeek;
            $days[$day] = '';
            if ($weekday === Carbon::WEDNESDAY && $day > 4) {
                $days[$day] = 'c';
            } elseif ($weekday === Carbon::FRIDAY && ++$fridays > 1) {
                $days[$day] = $fridays === 3 ? 'b' : 'a';
            } elseif ($weekday === Carbon::SATURDAY) {
                $days[$day] = ++$saturdays === 4 ? 'b' : 'a';
                if ($saturdays === 2) {
                    $jazz = $day;
                    $days[$day] = 'a now';
                }
            }
        }

        return ['title' => $first->format('F Y'), 'short' => $first->format('M'), 'day' => $jazz, 'blanks' => $first->dayOfWeek, 'days' => $days];
    }
}
