<?php

namespace App\View\Marketing;

use App\Services\GuestPages\DesignBrief;
use App\Services\GuestPages\LightsDesign;
use App\Services\Marketing\TicketFees;
use App\Services\Plans\PlatformPricing;
use App\Utils\TurnstileUtils;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * What the homepage shows (marketing/index, since 2026-12-22): the lights a name can be lit in, the
 * five kinds of organizer the example page can become, the room's arithmetic, the street and the
 * questions.
 *
 * The page is ONE anonymous copy kept at the edge (docs/CACHING.md), so nothing here may depend on
 * who is asking. Every date is worked out from today, every fee is TicketFees', every plan price
 * goes through plan_price().
 */
final class HomePage
{
    /** The room: this many tickets, at this price in the fee comparison's dollars. */
    public const SEATS = 150;

    public const PRICE = 25;

    /** The film's id on YouTube. It is loaded from there only when somebody presses. */
    public const FILM = 'w1JLIvGmIjQ';

    /**
     * The lights: the product's own Aurora palettes, less the ones that open on purple or pink (the
     * marketing site's rule), as a schedule in the Lights design wears them (LightsDesign). `day` is
     * the same light on a bright section, where the palette's own colours are too dark to carry
     * black type.
     */
    private const LOOKS = [
        'glacier' => ['day' => ['#55c4fa', '#5fe3f4']],
        'lagoon' => ['day' => ['#4fd6c6', '#66c6f7']],
        'meadow' => ['day' => ['#63dc88', '#b6ea5c']],
        'citrus' => ['day' => ['#f3cc3a', '#b2e24c']],
        'ember' => ['day' => ['#ff9440', '#ffc44d']],
        'coral' => ['day' => ['#ff8560', '#ffb884']],
    ];

    /**
     * What each kind says under its name, where it is, and three dates: title, picture, price, days
     * after Monday, hour. A price of 0 is a free sign-up, and 'venue'
     * is a gig whose tickets somebody else sells.
     */
    private const KINDS = [
        'classes' => ['label' => 'Classes', 'book' => 'Book a private class', 'says' => 'Small classes, warm rooms, every level.', 'place' => 'The Loft', 'events' => [
            ['Tuesday Yoga', 'yoga', 0, 1, '6 PM'], ['Learn to Paint', 'paint', 15, 5, '10 AM'], ['Carve a Spoon', 'wood', 20, 6, '2 PM'],
        ]],
        'music' => ['label' => 'Live music', 'book' => 'Book us to play', 'says' => 'Loud guitars, quiet songs, every weekend.', 'place' => 'The Corner Stage', 'events' => [
            ['Jazz Night', 'jazz', 25, 4, '8 PM'], ['All Hands Loud', 'rock', 18, 5, '9 PM'], ['Porch Songs', 'country', 'venue', 6, '4 PM'],
        ]],
        'comedy' => ['label' => 'Comedy', 'book' => 'Book a private show', 'says' => 'New jokes every week. Some of them work.', 'place' => 'The Cellar', 'events' => [
            ['The Late Mic', 'mic', 15, 4, '8 PM'], ['The Big Saturday', 'laughs', 25, 5, '9 PM'], ['Sunday Try-outs', 'club', 0, 6, '7 PM'],
        ]],
        'markets' => ['label' => 'Markets', 'book' => 'Book a stall', 'says' => 'Growers, makers and hot coffee, rain or shine.', 'place' => 'Market Square', 'events' => [
            ['Flower Morning', 'flowers', 0, 4, '9 AM'], ['Harvest Table', 'tasting', 35, 5, '6 PM'], ['Fair on the Green', 'fair', 8, 6, '11 AM'],
        ]],
        'community' => ['label' => 'Community', 'book' => 'Meet the organizers', 'says' => 'Come as you are. Bring a friend.', 'place' => 'The Town Hall', 'events' => [
            ['Dawn Run', 'run', 0, 2, '6 AM'], ['Slow Book Club', 'reading', 0, 4, '5 PM'], ['Blue Pool Hike', 'hike', 12, 6, '9 AM'],
        ]],
    ];

    /** Custom: what somebody might ask their agent for, by the page it makes (home-skin-styles). */
    private const WISHES = ['sleeve' => 'a seventies record sleeve', 'zine' => 'a photocopied zine', 'arcade' => 'a neon arcade'];

    /** @return array<string, mixed> */
    public static function load(Collection $events): array
    {
        $looks = self::looks();
        $kinds = self::kinds();
        $fees = self::fees();

        return [
            'suffix' => self::suffix(),
            'signUp' => app_url('/sign_up?design='.LightsDesign::KEY),
            'looks' => $looks,
            'kinds' => $kinds,
            'first' => reset($kinds),
            'bookDay' => self::day(3)->format('l, F j'),
            'posterDay' => self::day(10)->format('D, F j'),
            'fees' => $fees,
            'gross' => self::dollars(self::SEATS * self::PRICE),
            'wishes' => self::WISHES,
            'pro' => plan_price(PlatformPricing::proMonthly()),
            'enterprise' => plan_price(PlatformPricing::enterpriseMonthly()),
            'faqs' => self::faqs(),
            'street' => HomeStreet::stand($events),
            // What the script is handed: window.HomePage.
            'island' => [
                'day' => LightsDesign::DAY,
                'looks' => array_map(fn ($look) => ['lights' => $look['lights'], 'day' => $look['day']], $looks),
                'kinds' => $kinds,
                'fees' => $fees,
                'seats' => self::SEATS,
                'price' => self::PRICE,
                'free' => plan_price(0),
                // "Drop your flyer here" (HomeFlyerController).
                'flyer' => ['read' => route_path('home_flyer.read'), 'keep' => route_path('home_flyer.keep'), 'captcha' => TurnstileUtils::getSiteKey()],
                // Custom: what "Copy the brief" copies, and the fonts its three pages are set in.
                'brief' => ['text' => DesignBrief::text(), 'look' => DesignBrief::LOOK],
                'skinFonts' => array_map(fn ($font) => asset("vendor/fonts/{$font}/font.css"), ['Fraunces', 'Permanent_Marker', 'Cousine', 'Bungee']),
                'film' => 'https://www.youtube-nocookie.com/embed/'.self::FILM.'?autoplay=1&rel=0',
            ],
        ];
    }

    /** The address a name becomes: this install's own domain, which a white-label one's is not ours. */
    public static function suffix(): string
    {
        $host = _base_domain();

        return '.'.(str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP) ? $host : 'eventschedule.com');
    }

    /** @return array<string, array{label: string, lights: array<int, string>, day: array<int, string>}> */
    private static function looks(): array
    {
        $looks = [];

        foreach (self::LOOKS as $key => $look) {
            $looks[$key] = ['label' => ucfirst($key), 'lights' => LightsDesign::palette($key), 'day' => $look['day']];
        }

        return $looks;
    }

    /** @return array<string, array<string, mixed>> */
    private static function kinds(): array
    {
        return array_map(fn ($kind) => ['events' => array_map(fn ($event) => self::poster(...$event), $kind['events'])] + $kind, self::KINDS);
    }

    /** @return array<string, string|int> */
    private static function poster(string $name, string $picture, int|string $price, int $day, string $time): array
    {
        $at = self::day($day);

        return [
            'name' => $name,
            'img' => asset('images/marketing/home/'.$picture.'.webp'),
            'price' => $price,
            'act' => match ($price) {
                'venue' => 'Tickets at the venue',
                0 => 'Sign up free',
                default => 'Tickets '.self::dollars($price),
            },
            'chip' => match ($price) {
                'venue' => 'At the venue',
                0 => 'Free entry',
                default => self::dollars($price),
            },
            'date' => $at->format('D, M j'),
            'day' => $at->format('l, F j'),
            'week' => $at->format('l'),
            'month' => $at->format('F'),
            'dow' => $at->format('D'),
            'num' => $at->format('j'),
            'mon' => $at->format('M'),
            'time' => $time,
        ];
    }

    /** Days after the Monday of the week after next, so no date on the page is ever over. */
    private static function day(int $add): Carbon
    {
        return Carbon::now()->startOfWeek(Carbon::MONDAY)->addWeeks(2)->addDays($add);
    }

    /**
     * What each platform's fees come to on the room, in dollars and in whole tickets. Ours is
     * Stripe's fee and the plan. The names say who the money goes to: Eventbrite and TicketLeap
     * charge for the payment themselves, on Luma and here it is Stripe's.
     *
     * @return array<string, array{name: string, cost: string, seats: int, ours: string, title: string, text: string}>
     */
    private static function fees(): array
    {
        $rates = TicketFees::rates();
        $ours = TicketFees::cost('eventschedule', self::SEATS, self::PRICE, $rates);
        $gross = self::dollars(self::SEATS * self::PRICE);
        $fees = [];

        foreach (['eventbrite' => 'Eventbrite', 'ticketleap' => 'TicketLeap', 'luma' => 'Luma', 'eventschedule' => 'Event Schedule'] as $key => $name) {
            $amount = TicketFees::cost($key, self::SEATS, self::PRICE, $rates);
            $cost = self::dollars($amount);
            $seats = (int) round($amount / self::PRICE);

            // Said under the others' bills, so that ours is not behind the last button. Worked out
            // from the two amounts as they are printed.
            $less = (int) round($amount) - (int) round($ours);
            $line = $less > 0 ? 'Here: '.self::dollars($ours).', card fees and our plan. You keep '.self::dollars($less).' more.' : '';

            $fees[$key] = ['name' => $name, 'cost' => $cost, 'seats' => $seats, 'ours' => $line] + match ($key) {
                'luma' => ['title' => self::SEATS." tickets sold. Luma costs you {$seats}.", 'text' => "About {$cost} of your {$gross}, Stripe\u{2019}s fee included."],
                'eventschedule' => ['title' => self::SEATS." tickets sold. Here, fees take {$seats}.", 'text' => "About {$cost}: Stripe\u{2019}s own fee, and our ".self::dollars($rates['eventschedule']['monthly']).' plan.'],
                default => ['title' => self::SEATS." tickets sold. {$name} keeps {$seats}.", 'text' => "About {$cost} of your {$gross} goes in fees."],
            };
        }

        return $fees;
    }

    /** The comparison is in dollars on every install: the other platforms publish theirs in dollars. */
    private static function dollars(int|float $amount): string
    {
        return '$'.number_format($amount);
    }

    /**
     * Six questions, so the page may carry FAQ markup. Plans as in docs/FEATURES.md.
     *
     * @return array<int, array{q: string, a: string}>
     */
    private static function faqs(): array
    {
        $pro = plan_price(PlatformPricing::proMonthly());

        return [
            ['q' => 'Is it really free?', 'a' => "Yes. The calendar, free sign-ups and one kind of booking cost nothing, for as long as you like, and there is no card to enter. You pay {$pro} a month when you want to put a price on a ticket."],
            ['q' => 'Do my buyers pay a fee on top?', 'a' => 'Not to us. We add nothing at checkout and take nothing from a ticket. Your payment provider, Stripe or PayPal, takes its own fee out of the payment.'],
            ['q' => "I\u{2019}m on Eventbrite. How do I move?", 'a' => "Pro, the {$pro} plan, imports your Eventbrite events. Check them, publish, and share your new address. On any plan you can paste a link to an event, or drop in its poster."],
            ['q' => "I play other people\u{2019}s venues. Can I still use it?", 'a' => "Yes. List the date on your page and link the button to the venue\u{2019}s own tickets. Your followers still get every date in one place."],
            ['q' => 'Can people book a time with me?', 'a' => "Yes. Open the hours you like and they pick one on your page. One free kind of booking comes with every schedule, and paid bookings are on the {$pro} plan."],
            ['q' => 'What if I want to leave?', 'a' => 'Take everything with you. Back up your schedule, events and pictures included, on any plan. The code is open source, so you can restore it on a server of your own.'],
        ];
    }
}
