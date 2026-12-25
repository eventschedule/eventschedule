<?php

namespace App\View\Marketing;

use App\Services\GuestPages\PageDesign;
use App\Services\Marketing\TicketFees;
use App\Services\Plans\PlatformPricing;
use App\Utils\TurnstileUtils;
use Illuminate\Support\Collection;

/**
 * What the daylight homepage shows (marketing/daylight/home). One anonymous copy is kept at the edge
 * (docs/CACHING.md), so nothing here may depend on who is asking. Every fee is TicketFees' and every
 * price of ours goes through plan_price().
 */
final class DaylightHome
{
    public const TICKETS = 150;

    public const PRICE = 25;

    /** Ours first, then the ones it stands beside. */
    private const PLATFORMS = ['eventschedule' => 'Event Schedule', 'eventbrite' => 'Eventbrite', 'luma' => 'Luma', 'ticketleap' => 'TicketLeap'];

    /** What the checkout beside "Sell" holds: name, note, price, how many. */
    public const LINES = [['General admission', '150 tickets', 25, 2], ['VIP', 'Early entry', 45, 0], ['Parking', 'Add-on', 8, 1]];

    /** The posters are printed with their dates, so the pages that carry them say the same ones. */
    private const PAGES = [
        'jazz' => ['label' => 'A jazz club', 'slug' => 'blue-note', 'name' => 'The Blue Note', 'tagline' => 'Live jazz, five nights a week', 'events' => [
            ['jazz-night', 'Jazz Night', 'Sat 9 Jan, 8:00 PM', '$25'],
            ['open-mic', 'Open Mic', 'Fri 15 Jan, 7:30 PM', 'Free'],
            ['blues-and-brews', 'Blues & Brews', 'Sat 23 Jan, 9:00 PM', '$18'],
        ], 'book' => ['Private hire viewing', '30 min, free', 'Tue 5 Jan', ['9:00 AM', '11:30 AM', '3:00 PM', '4:30 PM']]],
        'comedy' => ['label' => 'A comedy club', 'slug' => 'backroom-comedy', 'name' => 'Backroom Comedy', 'tagline' => 'Stand-up, four nights a week', 'events' => [
            ['stand-up-saturday', 'Stand-up Saturday', 'Sat 9 Jan, 8:00 PM', '$15'],
            ['new-material', 'New Material', 'Thu 14 Jan, 7:30 PM', '$8'],
            ['improv-jam', 'Improv Jam', 'Sun 17 Jan, 6:00 PM', 'Free'],
        ], 'book' => ['Group booking call', '15 min, free', 'Wed 6 Jan', ['10:00 AM', '12:30 PM', '2:00 PM', '5:00 PM']]],
        'yoga' => ['label' => 'A yoga studio', 'slug' => 'harbour-yoga', 'name' => 'Harbour Yoga', 'tagline' => 'Classes every morning and evening', 'events' => [
            ['sunrise-flow', 'Sunrise Flow', 'Sat 9 Jan, 6:45 AM', '$12'],
            ['sunday-reset', 'Sunday Reset', 'Sun 10 Jan, 10:00 AM', '$12'],
            ['breathwork', 'Breathwork', 'Wed 13 Jan, 7:00 PM', 'Free'],
        ], 'book' => ['One-to-one session', '60 min, $60', 'Mon 11 Jan', ['8:30 AM', '11:00 AM', '1:00 PM', '4:00 PM']]],
        'festival' => ['label' => 'A street festival', 'slug' => 'mill-street-fair', 'name' => 'Mill Street Fair', 'tagline' => 'One street, three stages, all weekend', 'events' => [
            ['main-stage', 'Main Stage', 'Sat 12 Jun, 12:00 PM', 'Free'],
            ['food-truck-row', 'Food Truck Row', 'Sat 12 Jun, 11:00 AM', 'Free'],
            ['lantern-walk', 'Lantern Walk', 'Sun 13 Jun, 8:30 PM', 'Free'],
        ], 'book' => ['Stallholder call', '20 min, free', 'Tue 1 Jun', ['9:30 AM', '11:00 AM', '1:30 PM', '3:30 PM']]],
    ];

    /** The two walls beside the headline, three columns each: a poster's name, or a photo's. */
    public const WALLS = [
        'l' => [
            ['open-mic', 'photo:club', 'sunday-reset', 'photo:rock', 'main-stage', 'photo:flowers'],
            ['photo:jazz', 'lantern-walk', 'photo:run', 'stand-up-saturday', 'photo:tasting', 'breathwork'],
            ['blues-and-brews', 'photo:mic', 'food-truck-row', 'photo:hike', 'jazz-night'],
        ],
        'r' => [
            ['stand-up-saturday', 'photo:yoga', 'jazz-night', 'photo:fair', 'sunrise-flow', 'photo:country'],
            ['photo:laughs', 'food-truck-row', 'photo:reading', 'improv-jam', 'photo:wood', 'main-stage'],
            ['breathwork', 'photo:paint', 'new-material', 'photo:rock', 'lantern-walk'],
        ],
    ];

    /** The other features by how large they are set. */
    public const BILL = [
        ['clamp(28px, 5.15vw, 74px)', ['Online events' => 'online-events', 'Event polls' => 'polls']],
        ['clamp(26px, 4.2vw, 60px)', ['Reserved seating' => 'allocated-seating', 'Custom fields' => 'custom-fields']],
        ['clamp(18px, 2.5vw, 36px)', ['Fan videos and comments' => 'fan-videos', 'Sub-schedules' => 'sub-schedules', 'Event graphics' => 'event-graphics']],
        ['clamp(17px, 2.05vw, 29px)', ['Private events' => 'private-events', 'Recurring events' => 'recurring-events', 'White-label branding' => 'white-label', 'Team scheduling' => 'team-scheduling']],
        ['clamp(15px, 1.6vw, 23px)', ['Gift cards' => 'gift-cards', 'Passes' => 'passes']],
    ];

    /** The room's rows: seats, their size, the first and last one's place, how far a row bows, who did not come. */
    private const SEATS = [
        [20, 8.6, 285.7, 945.7, 9.7, 15, [17]],
        [22, 10.8, 232.6, 996.6, 28.8, 18.8, [3, 6, 19]],
        [24, 12.8, 179.6, 1047.6, 52.3, 22.5, [18]],
        [26, 14.9, 126.6, 1098.6, 79.9, 26.3, [11]],
        [28, 17.1, 73.4, 1149.4, 111.6, 30, [9]],
        [30, 19.2, 20.4, 1200.4, 147.6, 33.8, [2]],
    ];

    /** @return array<string, mixed> */
    public static function data(Collection $events): array
    {
        $pages = self::pages();
        $film = 'https://www.youtube-nocookie.com/embed/'.HomePage::FILM.'?autoplay=1&rel=0';

        return [
            'pages' => $pages,
            'first' => reset($pages),
            'suffix' => HomePage::suffix(),
            'street' => HomeStreet::stand($events),
            'pro' => plan_price(PlatformPricing::proMonthly()),
            'fees' => self::fees(),
            'faqs' => self::faqs(),
            'moreFaqs' => self::moreFaqs(),
            'film' => $film,
            'island' => [
                'pages' => $pages,
                'rates' => TicketFees::forScript(array_keys(self::PLATFORMS)),
                'prices' => array_column(self::LINES, 2),
                // The preview is the plain page, so that is the design a dropped flyer starts with.
                'flyer' => [
                    'read' => route_path('home_flyer.read'), 'keep' => route_path('home_flyer.keep'),
                    'captcha' => TurnstileUtils::getSiteKey(), 'design' => PageDesign::CLASSIC,
                ],
                'film' => $film,
                'controls' => route('discovery.controls'),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function pages(): array
    {
        return array_map(fn (array $page) => [
            'events' => array_map(fn (array $event) => [
                'img' => asset("images/marketing/posters/{$event[0]}.webp"), 'title' => $event[1], 'when' => $event[2], 'price' => $event[3],
            ], $page['events']),
        ] + $page, self::PAGES);
    }

    /** A wall's picture: [address, one of three crops]. */
    public static function wallPicture(string $name): array
    {
        return str_starts_with($name, 'photo:')
            ? [asset('images/marketing/home/'.substr($name, 6).'.webp'), 'w']
            : [asset("images/marketing/posters/{$name}.webp"), ''];
    }

    /**
     * What each platform's fees come to, ours first, with the length of its bar as a share of the
     * dearest. The page's script works the same rows out again (resources/js/pages/daylight/home.js).
     *
     * @return array{rows: array<string, array{name: string, note: string, cost: string, bar: float}>, gross: string, more: string}
     */
    private static function fees(): array
    {
        $rates = TicketFees::rates();
        $costs = array_map(fn (string $key) => TicketFees::cost($key, self::TICKETS, self::PRICE, $rates), array_combine(array_keys(self::PLATFORMS), array_keys(self::PLATFORMS)));
        $most = max($costs);
        $rows = [];

        foreach (self::PLATFORMS as $key => $name) {
            $rows[$key] = [
                'name' => $name,
                'note' => $key === 'eventschedule' ? plan_price(PlatformPricing::proMonthly()).' a month + Stripe' : $rates[$key]['label'],
                'cost' => '$'.number_format($costs[$key], 2),
                'bar' => round($costs[$key] / $most * 100, 1),
            ];
        }

        return ['rows' => $rows, 'gross' => '$'.number_format(self::TICKETS * self::PRICE), 'more' => '$'.number_format(round($most - $costs['eventschedule']))];
    }

    /** @return array<int, array{x: float, y: float, size: float, came: bool, delay: float}> */
    public static function seats(): array
    {
        $seats = [];

        foreach (self::SEATS as $row => [$count, $size, $from, $to, $top, $bow, $empty]) {
            for ($i = 0; $i < $count; $i++) {
                $across = $i / ($count - 1);
                $seats[] = [
                    'x' => round($from + ($to - $from) * $across, 1),
                    'y' => round($top + $bow * (1 - (2 * $across - 1) ** 2), 1),
                    'size' => $size,
                    'came' => ! in_array($i, $empty, true),
                    // Not one after another: a room fills here and there.
                    'delay' => round(0.1 + (5 - $row) * 0.16 + (($i * 37 + $row * 11) % 10) / 14, 2),
                ];
            }
        }

        return $seats;
    }

    /**
     * Plans as in docs/FEATURES.md.
     *
     * @return array<int, array{q: string, a: string}>
     */
    private static function faqs(): array
    {
        $pro = plan_price(PlatformPricing::proMonthly());
        $calendars = outlook_sync_enabled() ? 'Google Calendar, Outlook and any CalDAV server' : 'Google Calendar and any CalDAV server';

        return [
            ['q' => 'Can I sell tickets with Event Schedule?', 'a' => "Yes, with zero platform fees. A ticket that carries a price needs the Pro plan, {$pro} a month, while free registration stays unlimited on every plan. Pro also adds extras like parking or merchandise, promo codes and a waitlist for sold-out tickets."],
            ['q' => 'Is Event Schedule free?', 'a' => 'Yes. The Free plan never expires and needs no card: unlimited events and schedules, free registration and QR check-in.'],
            ['q' => 'Do my buyers pay extra fees?', 'a' => 'We add nothing to the ticket price. Your payment provider charges its own processing fee.'],
            ['q' => 'How do I get paid?', 'a' => 'Buyers pay into your own Stripe or PayPal account. We never hold your money.'],
            ['q' => 'Does it sync with my calendar?', 'a' => "Yes, both ways, with {$calendars}."],
            ['q' => 'Can I selfhost it?', 'a' => 'Yes. It is open source, and a selfhosted install includes every paid feature at no cost.'],
        ];
    }

    /** What the homepage before this one answered too, folded under "More questions". */
    private static function moreFaqs(): array
    {
        $pro = plan_price(PlatformPricing::proMonthly());

        return [
            ['q' => "I\u{2019}m on Eventbrite. How do I move?", 'a' => "Pro, the {$pro} plan, imports your Eventbrite events. Check them, publish, and share your new address. On any plan you can paste a link to an event, or drop in its poster."],
            ['q' => "I play other people\u{2019}s venues. Can I still use it?", 'a' => "Yes. List the date on your page and link the button to the venue\u{2019}s own tickets. Your followers still get every date in one place."],
            ['q' => 'Can people book a time with me?', 'a' => "Yes. Open the hours you like and they pick one on your page. One free kind of booking comes with every schedule, and paid bookings are on the {$pro} plan."],
            ['q' => 'What if I want to leave?', 'a' => 'Take everything with you. Back up your schedule, events and pictures included, on any plan. The code is open source, so you can restore it on a server of your own.'],
        ];
    }
}
