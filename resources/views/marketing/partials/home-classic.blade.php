{{--
    The homepage before 2026-12-22, whole, as the other half of the test against "your name in lights"
    (HeroExperiment::PAIR_ROUND). marketing/index prints it inside a template element, which a browser
    neither draws nor runs, and puts it on the page for the visitors who are given it.

    It is the page as it was (187d406bb), its styles in home-classic-styles and its shared behaviour in
    resources/js/marketing-home.js. Do not improve it: it is what the new page is measured against. When
    the round is ended on the new page this file, its styles and DiscoveryWalls::classic() go.

    $classicEvents: DiscoveryWalls::classic(). $classicCopy: the variant's headline and subtitle.
--}}
    @php
        // Up to 25 unique posters: the phone strip shows them all in a row, and the desktop wall
        // deals them into four columns, two to each wing (demo flyers only backfill any
        // remaining slots).
        $wallTarget = 25;
        // How many posters may load eagerly. Both breakpoints draw their eager set from the
        // SAME first cards, and the desktop set (one per column = cards 0-3) is a subset of
        // the mobile set (the first 6 of the strip) - so whichever of the two is displayed,
        // the browser is never asked for more than this many images before first paint.
        // Everything else, in both marquee copies, is lazy and low priority.
        $wallEagerCount = 6;
        $wallEventCards = [];
        foreach ($classicEvents as $wallEvent) {
            if (count($wallEventCards) >= $wallTarget) {
                break;
            }
            $wallUrl = $wallEvent->getGuestUrl();
            // 480px WebP derivative when one exists: the slots here are 96 and 208 CSS px,
            // and the originals are up to 4MB PNGs.
            $wallImg = $wallEvent->getImageUrl(480);
            if (! $wallUrl || ! $wallImg) {
                continue;
            }
            $wallEventCards[] = [
                'url' => $wallUrl,
                'img' => $wallImg,
                'name' => $wallEvent->name,
                'date' => $wallEvent->starts_at
                    ? $wallEvent->getShortDateRangeDisplay('M j')
                    : __('messages.recurring'),
            ];
        }
        $wallCards = $wallEventCards;
        // The wall is called what it is ("Coming up on Event Schedule") only when most of it is real:
        // a label over three events and twenty-two demo flyers would be claiming the flyers.
        $hpWallIsReal = count($wallEventCards) > intdiv($wallTarget, 2);
        $wallDemoFlyers = ['jazz', 'party', 'rock', 'dj', 'comedy', 'openmic', 'special'];
        $wallDemoIndex = 0;
        while (count($wallCards) < $wallTarget) {
            $wallCards[] = [
                'url' => null,
                // The card crop (360x480, the 3:4 a card shows of the 4:3 flyer): the 800x600
                // originals were up to 80 KB each for a slot 208 CSS px wide.
                'img' => asset('images/demo/demo_flyer_' . $wallDemoFlyers[$wallDemoIndex % count($wallDemoFlyers)] . '-card.webp'),
                'name' => null,
                'date' => null,
            ];
            $wallDemoIndex++;
        }
        foreach ($wallCards as $wallIndex => $wallCard) {
            $wallCards[$wallIndex]['eager'] = $wallIndex < $wallEagerCount;
            // fetchpriority="high" on card 0 only. It is the first strip poster on a phone and
            // row 0 of column 0 on the wall, so it is the same URL in both breakpoints' markup:
            // marking it in both places still issues ONE high-priority request, whichever of the
            // two is displayed. Any more than one and "high" stops meaning anything against the
            // CSS and fonts the hero text needs.
            $wallCards[$wallIndex]['priority'] = $wallIndex === 0;
        }
        // Four columns, two to a wing. Row 0 of column N is card N, which is what keeps the
        // wall's eager set (cards 0-3) inside the strip's (cards 0-5).
        $wallColumns = [[], [], [], []];
        foreach ($wallCards as $wallIndex => $wallCard) {
            $wallColumns[$wallIndex % 4][] = $wallCard;
        }
        // Each looping half has to outrun the hero, which holds the headline AND the showreel
        // and so stands about two screens tall: seven posters is a little over 2,000px.
        // A column short of seven is topped up from its MIDDLE: topped up from its first poster,
        // the half ended on the poster the next half begins with, and the seam showed it twice
        // running.
        $wallColumns = array_map(function ($column) {
            $own = count($column);
            $half = $column;
            $i = 0;
            while (count($half) < 7) {
                $half[] = $column[(intdiv($own, 2) + $i) % $own];
                $i++;
            }
            return $half;
        }, $wallColumns);
        $wallDurations = [92, 118, 104, 84];
    @endphp
    @php
        // Icons, by name. Kept as path data so a card can be described in one line below.
        $hpIcon = [
            'arrow' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />',
            'check' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />',
            'calendar' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />',
            'pin' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />',
            'ticket' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />',
            'mail' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />',
            'bulb' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />',
            'horn' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />',
            'chart' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />',
            'lock' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />',
            'link' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />',
            'qr' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4h6v6H4V4zm10 0h6v6h-6V4zM4 14h6v6H4v-6zm10 0h2v2h-2v-2zm4 0h2v2h-2v-2zm-4 4h2v2h-2v-2zm4 0h2v2h-2v-2z" />',
            'code' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />',
            'swap' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />',
        ];
        $hpArrow = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">' . $hpIcon['arrow'] . '</svg>';
        $hpCheck = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">' . $hpIcon['check'] . '</svg>';
        $hpQr = 'M0 0h9v9H0V0zm2 2v5h5V2H2zm1 1h3v3H3V3zm17-3h9v9h-9V0zm2 2v5h5V2h-5zm1 1h3v3h-3V3zM0 20h9v9H0v-9zm2 2v5h5v-5H2zm1 1h3v3H3v-3zM12 0h2v2h-2V0zm3 0h2v4h-2V0zm-3 4h2v3h-2V4zm3 3h4v2h-4V7zm-3 3h3v2h-3v-2zm5 0h2v3h-2v-3zm7 1h2v2h-2v-2zm3-1h2v4h-2v-4zM0 12h2v2H0v-2zm3 0h4v2H3v-2zm5 1h2v4H8v-4zm3 3h2v2h-2v-2zm3-2h3v2h-3v-2zm5 1h2v3h-2v-3zm3 1h4v2h-4v-2zm5 1h2v2h-2v-2zm-15 4h4v2h-4v-2zm5 1h2v2h-2v-2zm3-2h2v4h-2v-4zm3 2h4v2h-4v-2zm-7 3h2v4h-2v-4zm-3 1h2v3h-2v-3zm8 0h3v2h-3v-2zm5-1h2v4h-2v-4z';

        // The show is always on the Saturday of the week after next, and the appointment on the
        // Tuesday before it: the show is never in the past, and a weekday can never disagree
        // with its date (the mock-ups used to carry "Tue, Jul 15" beside "Sat, Jul 18", two
        // different years).
        $wkMon = \Carbon\Carbon::now()->startOfWeek(\Carbon\Carbon::MONDAY)->addWeeks(2);
        $wkTue = $wkMon->copy()->addDay();
        $wkSat = $wkMon->copy()->addDays(5);
        $wkLater = [$wkSat->copy()->addDays(6), $wkSat->copy()->addDays(14)];
        // The booking window's month, Monday first, around the Tuesday being booked. Open hours
        // fall on Tuesdays and Thursdays.
        $bookCells = [];
        $bookDay = $wkTue->copy()->startOfMonth()->startOfWeek(\Carbon\Carbon::MONDAY);
        $bookLast = $wkTue->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SUNDAY);
        $bookToday = \Carbon\Carbon::today();
        while ($bookDay->lte($bookLast)) {
            // Outside the month, or already gone: shown faint, and never as a day with times.
            $bookFaint = $bookDay->month !== $wkTue->month || $bookDay->lt($bookToday);
            $bookCells[] = [
                'day' => $bookDay->day,
                'class' => $bookFaint ? 'is-off' : ($bookDay->isSameDay($wkTue) ? 'is-pick' : (in_array($bookDay->dayOfWeekIso, [2, 4], true) ? 'is-open' : '')),
            ];
            $bookDay->addDay();
        }

        // Whose show the page tells. The jazz club is what the server renders; the switch above
        // the three acts re-casts every mock-up from this list in the browser. Names, times and
        // places only: the prices, the counts and every sentence about the product stay as they
        // are. The show the calculator opens on is the one the acts are about.
        $hpShowTickets = 150;
        $hpShowPrice = 25;
        // A ticket's price in the dollar calculator, which is in dollars on every install (see
        // the component's header), not one of our own prices: those go through plan_price().
        $hpShowPriceText = '$'.$hpShowPrice;
        $hpShowGrossText = '$'.number_format($hpShowTickets * $hpShowPrice);
        $hpFeePlatforms = ['eventschedule', 'eventbrite', 'luma', 'ticketleap'];
        // One sentence, printed under the three numerals and in the FAQ's answer about selling, so
        // the two cannot come to say different things. It names Pro's price where "Free forever"
        // and the calculator's monthly figure meet.
        $hpProMonthlyText = plan_price(\App\Services\Plans\PlatformPricing::proMonthly());
        $hpPricedTicketNote = 'A ticket that carries a price needs the Pro plan, '.$hpProMonthlyText.' a month, while free registration stays unlimited on every plan.';

        $hpCasts = [
            'jazz' => ['label' => 'a jazz club', 'initial' => 'B', 'venue' => 'The Blue Note', 'slug' => 'blue-note', 'tagline' => 'Live jazz, five nights a week', 'event' => 'Jazz Night', 'line1' => 'Jazz', 'line2' => 'Night', 'tag' => 'Live', 'tier2' => 'VIP', 'tier2note' => 'Early entry', 'addon' => 'Parking', 'verb' => 'Doors', 'time' => '8:00 PM', 'next1' => 'Open Mic', 'next1time' => '7:30 PM', 'next2' => 'Blues & Brews', 'next2time' => '9:00 PM', 'appt' => 'Private hire viewing', 'img' => asset('images/demo/demo_flyer_jazz.webp')],
            'comedy' => ['label' => 'a comedy club', 'initial' => 'C', 'venue' => 'The Cellar Club', 'slug' => 'cellar-club', 'tagline' => 'Stand-up every Friday and Saturday', 'event' => 'Late Laughs', 'line1' => 'Late', 'line2' => 'Laughs', 'tag' => 'Live', 'tier2' => 'Front table', 'tier2note' => 'Seats four', 'addon' => 'Parking', 'verb' => 'Doors', 'time' => '9:30 PM', 'next1' => 'New Material Night', 'next1time' => '8:00 PM', 'next2' => 'Improv Jam', 'next2time' => '9:00 PM', 'appt' => 'Open-mic audition', 'img' => asset('images/demo/demo_flyer_comedy.webp')],
            'yoga' => ['label' => 'a yoga studio', 'initial' => 'S', 'venue' => 'Stillpoint Yoga', 'slug' => 'stillpoint', 'tagline' => 'Classes from sunrise to sundown', 'event' => 'Night Flow', 'line1' => 'Night', 'line2' => 'Flow', 'tag' => 'Candlelit', 'tier2' => 'Mat included', 'tier2note' => 'Bring nothing', 'addon' => 'Mat hire', 'verb' => 'Doors', 'time' => '7:00 PM', 'next1' => 'Community Class', 'next1time' => '6:00 PM', 'next2' => 'Sound Bath', 'next2time' => '8:00 PM', 'appt' => 'Private session', 'img' => null],
            'festival' => ['label' => 'a street festival', 'initial' => 'R', 'venue' => 'Riverside Fest', 'slug' => 'riverside-fest', 'tagline' => 'Music, food and colour by the river', 'event' => 'Summer Fest', 'line1' => 'Summer', 'line2' => 'Fest', 'tag' => 'Open air', 'tier2' => 'VIP', 'tier2note' => 'Front of stage', 'addon' => 'Parking', 'verb' => 'Gates', 'time' => '6:00 PM', 'next1' => 'Family Day', 'next1time' => '11:00 AM', 'next2' => 'Closing Party', 'next2time' => '9:00 PM', 'appt' => 'Stallholder call', 'img' => asset('images/demo/demo_flyer_special.webp')],
        ];

        // What follows the name in the claim box: this install's own domain. A white-label
        // install is not eventschedule.com, and the box must not promise an address on ours.
        // _base_domain() is what the schedule routes themselves are registered on.
        $claimHost = _base_domain();
        $claimSuffix = '.' . (str_contains($claimHost, '.') && ! filter_var($claimHost, FILTER_VALIDATE_IP) ? $claimHost : 'eventschedule.com');
    @endphp
@include('marketing.partials.home-classic-styles')

    <!-- ============================================================ -->
    <!-- 1. Hero: the headline between two walls of real posters      -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero hp-hero">
        <div class="hp-hero-sky" aria-hidden="true"></div>

        <div class="hp-hero-copy">
            <h1 class="hp-h1">
                <x-marketing.hero-eyebrow class="es-fade-up es-d-1 hp-eyebrow">
                    <span class="hp-live" aria-hidden="true"><i></i></span>
                    <span>Free event calendar. No credit card.</span>
                </x-marketing.hero-eyebrow>
                {{-- 24 characters is the budget per line: .es-mask animates the whole line block,
                     so a line that wraps rises as a two-line slab instead of a crisp single line.
                     From a laptop up the type is sized from the window so that a 24-character
                     line always fits between the two wings of the wall. --}}
                <span class="es-mask"><span class="es-mask-line" data-hero="l1">{{ $classicCopy['line1'] }}</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="text-gradient es-gradient-anim" data-hero="l2">{{ $classicCopy['line2'] }}</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 hp-sub" data-hero="sub">{{ $classicCopy['subtitle'] }}</p>


            {{-- The name box that used to wait at the foot of the page. A name typed here rides
                 into sign-up (?schedule=, see initClaim() in marketing-home.js), and the same
                 name shows in the box in the finale. --}}
            <div class="es-fade-up es-d-3 hp-claimwrap">
                <label for="es-claim-hero" class="hp-claim-label">Pick your link</label>
                <div class="hp-claimrow">
                    <div dir="ltr" class="es-claim hp-claim">
                        <input id="es-claim-hero" type="text" placeholder="your-name" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="30">
                        <span class="hp-claim-suffix">{{ $claimSuffix }}</span>
                    </div>
                    <a href="{{ app_url('/sign_up') }}" class="hp-btn hp-btn-primary">
                        Claim it free
                        {!! $hpArrow !!}
                    </a>
                </div>
            </div>

            {{-- No capability chip row here. A row of four named features under the CTAs turns the
                 fold back into a table of contents, and two of the four (passes and gift cards on
                 Pro, reserved seating on Enterprise) are expansion features that belong to a reader
                 who has already decided and is scrolling. Both are still on this page, in the
                 ticketing feature and the "everything else" grid. --}}
            <p class="es-fade-up es-d-4 hp-hero-foot">
                <a href="#showcase" class="hp-demo" data-video-open>
                    <i aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></i>
                    Watch the 3-minute overview
                </a>
                <span>Set up in under 2 minutes. Open source, and yours to selfhost.</span>
                {{-- The free ways in, said beside the button: the only import this page named
                     before was Eventbrite's, on Pro (the pill further down). Google Calendar and
                     a link are free on every plan, and a poster is read by the AI import, which
                     Free has 50 a day of (docs/FEATURES.md). --}}
                <span class="hp-hero-import">Already listed somewhere? Bring your events in from Google Calendar, a link or a poster, free.</span>
            </p>

            {{-- Below a laptop there are no walls beside the headline, so the visitor's poster
                 arrives here instead, only once a name has been typed. --}}
            <div class="hp-mine-phone">
                <div class="hp-mine" data-claim-poster aria-hidden="true">
                    <span class="hp-mine-top"><i>On the wall</i><i>This week</i></span>
                    <strong data-claim-name="title">Your name</strong>
                    <span class="hp-mine-foot" data-claim-name="url">your-name{{ $claimSuffix }}</span>
                </div>
            </div>

            {{-- Compact clickable poster strip (mobile and tablets) --}}
            <div class="es-fade-up es-d-5 hp-strip lg:hidden">
                @if ($hpWallIsReal)
                    <p class="hp-wall-label"><i aria-hidden="true"></i>Coming up on Event Schedule</p>
                @endif
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($stripCopy = 0; $stripCopy < 2; $stripCopy++)
                                @foreach ($wallCards as $stripCard)
                                    @php $stripEager = $stripCopy === 0 && $stripCard['eager']; @endphp
                                    @if ($stripCard['url'])
                                        <a href="{{ $stripCard['url'] }}" target="_blank" rel="noopener" @if ($stripCopy === 1) aria-hidden="true" tabindex="-1" data-loop-copy @endif aria-label="{{ $stripCard['name'] }}">
                                            <img src="{{ $stripCard['img'] }}" alt="" width="96" height="128" loading="{{ $stripEager ? 'eager' : 'lazy' }}" decoding="async" fetchpriority="{{ $stripEager ? ($stripCard['priority'] ? 'high' : 'auto') : 'low' }}">
                                        </a>
                                    @else
                                        <div class="hp-strip-card" aria-hidden="true" @if ($stripCopy === 1) data-loop-copy @endif>
                                            <img src="{{ $stripCard['img'] }}" alt="" width="96" height="128" loading="{{ $stripEager ? 'eager' : 'lazy' }}" decoding="async" fetchpriority="{{ $stripEager ? ($stripCard['priority'] ? 'high' : 'auto') : 'low' }}">
                                        </div>
                                    @endif
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- The screen. It stands inside the hero so the two walls run on beside it, and it comes
             before the wall in the document. A visitor given the new page has all of today's page
             hidden, the screen too, and its script then leaves the film alone (initShowreel()).
             The page's script reads the address the posters print from the screen's address
             bar. --}}
        <div id="showcase" class="hp-stage">
            <div class="es-persp relative" data-scene="showcase">
                    <div class="es-frame relative overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-900/15 dark:border-white/10 dark:bg-[#101016] dark:shadow-black/50">
                        <!-- Browser chrome -->
                        <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
                            <span class="flex w-14 gap-1.5" aria-hidden="true">
                                <span class="h-3 w-3 rounded-full bg-[#FF5F57]"></span>
                                <span class="h-3 w-3 rounded-full bg-[#FEBC2E]"></span>
                                <span class="h-3 w-3 rounded-full bg-[#28C840]"></span>
                            </span>
                            <span class="mx-auto flex items-center gap-1.5 rounded-lg bg-white px-4 py-1 text-xs font-medium text-gray-600 ring-1 ring-inset ring-slate-200 dark:bg-white/10 dark:text-gray-300 dark:ring-0" aria-hidden="true">
                                <svg aria-hidden="true" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
                                <span data-claim-echo>{{ ltrim($claimSuffix, '.') }}</span>
                            </span>
                            {{-- An auto-looping reel needs a way to stop it (WCAG 2.2.2). It sits up here,
                                 outside the facade link that covers the whole picture, and stays hidden
                                 until initShowreel() wires it, so it never shows as a dead control. --}}
                            <span class="flex w-14 justify-end">
                                <button type="button" data-showreel-toggle
                                        data-label-pause="Pause the showreel" data-label-play="Play the showreel"
                                        aria-label="Pause the showreel"
                                        class="hidden h-8 w-8 items-center justify-center rounded-lg text-gray-500 transition-all duration-200 hover:bg-slate-200/70 hover:text-gray-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white">
                                    <svg data-icon="pause" aria-hidden="true" class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 24 24"><rect x="6" y="5" width="4" height="14" rx="1.2"/><rect x="14" y="5" width="4" height="14" rx="1.2"/></svg>
                                    <svg data-icon="play" aria-hidden="true" class="hidden h-3.5 w-3.5 ltr:ml-0.5 rtl:mr-0.5 rtl:rotate-180" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                </button>
                            </span>
                        </div>
                    {{-- The showreel loops muted while the frame is on screen (see initShowreel() in
                         marketing-home.js); clicking anywhere swaps in the 3-minute YouTube overview.
                         Source: resources/promo/showreel. It comes in a dark and a light cut on one
                         timeline, stacked, and the dark: classes show the cut matching the theme, so
                         a theme switch mid-play carries on from the same moment. Phones get the 540p
                         cut through the media source.
                         The posters are lazy <img>s under the reels, not poster attributes: a browser
                         fetches every <video poster> on page load, even an invisible one, whereas a
                         lazy image waits until the frame is near and is never fetched while
                         display:none, so a visitor loads only their own theme's poster, and only if
                         they scroll this far.
                         Bump $showreelV whenever the reel is re-rendered: the files keep their names,
                         so the query string is the only thing that busts a cached copy.
                         The ground behind the reels is the page's own (--hp-bg), which is the
                         film's in both cuts, so nothing flashes before a poster arrives. --}}
                    @php
                        $showreelV = '2026-10-08';
                        $showreelCuts = ['light' => 'event-schedule-showreel-light', 'dark' => 'event-schedule-showreel'];
                    @endphp
                    <div class="relative aspect-video" style="background: var(--hp-bg);">
                        @foreach ($showreelCuts as $cut => $reel)
                            {{-- WebP at three widths for the frame's 1152 CSS px at most; the JPG is the
                                 fallback src and what the film's own tools write. --}}
                            <img data-showreel-poster="{{ $cut }}" src="{{ asset('videos/' . $reel . '-poster.jpg') }}?v={{ $showreelV }}" alt=""
                                 srcset="{{ asset('videos/' . $reel . '-poster-960.webp') }}?v={{ $showreelV }} 960w, {{ asset('videos/' . $reel . '-poster-1440.webp') }}?v={{ $showreelV }} 1440w, {{ asset('videos/' . $reel . '-poster-1920.webp') }}?v={{ $showreelV }} 1920w"
                                 sizes="(min-width: 1280px) 1152px, 92vw"
                                 width="1920" height="1080" loading="lazy" decoding="async"
                                 class="absolute inset-0 h-full w-full object-cover {{ $cut === 'light' ? 'dark:hidden' : 'hidden dark:block' }}">
                        @endforeach
                        @foreach ($showreelCuts as $cut => $reel)
                            <video data-showreel="{{ $cut }}" class="absolute inset-0 h-full w-full object-cover transition-opacity duration-300 {{ $cut === 'light' ? 'dark:opacity-0' : 'opacity-0 dark:opacity-100' }}" muted loop playsinline preload="none"
                                   width="1920" height="1080" aria-hidden="true" tabindex="-1">
                                <source src="{{ asset('videos/' . $reel . '-mobile.mp4') }}?v={{ $showreelV }}" type="video/mp4" media="(max-width: 767px)">
                                <source src="{{ asset('videos/' . $reel . '.mp4') }}?v={{ $showreelV }}" type="video/mp4">
                                <source src="{{ asset('videos/' . $reel . '.webm') }}?v={{ $showreelV }}" type="video/webm">
                            </video>
                        @endforeach
                        <a href="https://www.youtube-nocookie.com/embed/w1JLIvGmIjQ"
                           target="_blank"
                           rel="noopener"
                           data-video-facade
                           data-video-src="https://www.youtube-nocookie.com/embed/w1JLIvGmIjQ"
                           data-video-title="Event Schedule Overview"
                           class="group absolute inset-0 block transition-colors duration-200 hover:bg-black/10 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-inset focus-visible:ring-[#0284C7] dark:focus-visible:ring-[#22D3EE]"
                           aria-label="Play the 3-minute Event Schedule overview video">
                            <span class="absolute inset-x-0 bottom-0 h-1/4 bg-gradient-to-t from-slate-900/15 to-transparent dark:from-black/35" aria-hidden="true"></span>
                            {{-- Compact on phones, where the full label covered most of the picture. --}}
                            <span class="absolute bottom-2 left-1/2 inline-flex -translate-x-1/2 items-center gap-2 whitespace-nowrap rounded-full bg-white/95 py-1 pe-3.5 ps-1 text-xs font-semibold text-gray-900 shadow-xl shadow-black/30 transition-all duration-200 group-hover:-translate-y-0.5 group-hover:bg-white group-hover:shadow-2xl sm:bottom-6 sm:gap-2.5 sm:py-2 sm:pe-5 sm:ps-2 sm:text-base" aria-hidden="true">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-gradient-to-br from-[#4E81FA] to-[#0EA5E9] text-white sm:h-8 sm:w-8">
                                    <svg aria-hidden="true" class="h-3 w-3 ltr:ml-0.5 rtl:mr-0.5 rtl:rotate-180 sm:h-3.5 sm:w-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                </span>
                                <span class="sm:hidden">3-min overview</span>
                                <span class="hidden sm:inline">Watch the 3-minute overview</span>
                            </span>
                        </a>
                    </div>
                </div>
                    <div class="es-frame-glow" aria-hidden="true"></div>
                </div>
            <div class="hp-stage-cap">
                <h2 class="hp-h2" data-reveal>See Event Schedule in action</h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.1s;">From first event to sold-out show, in one short tour.</p>
            </div>
        </div>

        {{-- The wall (desktop): two wings of drifting poster columns, hinged beside the headline.
             A pointer can open any poster. A keyboard does not stop at them: up to twenty-five
             moving links stood between the claim box and everything else. The first twelve of
             the same events stand still in the Discover rail, and all of them are behind
             Browse all events. --}}
        <div class="es-wall absolute inset-0 hidden lg:block" data-clip-ok aria-hidden="true">
            @if ($hpWallIsReal)
                <p class="hp-wall-label"><i></i>Coming up on Event Schedule</p>
            @endif
            <div class="es-wall-tilt">
                {{-- The visitor's own poster, pasted over the others. It stands in the left wall's
                     plane but outside its fade, shows faintly until a name is typed in the claim
                     box, and then takes the name (the page's script fills data-claim-name). --}}
                <div class="hp-mine-plane">
                <div class="hp-mine" data-claim-poster aria-hidden="true">
                    <span class="hp-mine-top"><i>On the wall</i><i>This week</i></span>
                    <strong data-claim-name="title">Your name</strong>
                    <span class="hp-mine-foot" data-claim-name="url">your-name{{ $claimSuffix }}</span>
                </div>
                </div>
                @foreach ([0, 1] as $wingIndex)
                    <div class="hp-wing {{ $wingIndex === 0 ? 'hp-wing-l' : 'hp-wing-r' }}">
                        @foreach (array_slice($wallColumns, $wingIndex * 2, 2, true) as $wallColumnIndex => $wallColumnCards)
                            <div class="es-wall-col" style="--dur: {{ $wallDurations[$wallColumnIndex] }}s;">
                                <div class="es-wall-track">
                                    @for ($wallCopy = 0; $wallCopy < 2; $wallCopy++)
                                        @foreach ($wallColumnCards as $wallRowIndex => $wallCard)
                                            {{-- Row 0 of column N is card N, so the wall's eager set is
                                                 cards 0-3: the first four of the strip's first six. --}}
                                            @php
                                                $wallEager = $wallCopy === 0 && $wallRowIndex === 0 && $wallCard['eager'];
                                            @endphp
                                            @if ($wallCard['url'])
                                                <a href="{{ $wallCard['url'] }}" target="_blank" rel="noopener" tabindex="-1" class="es-wall-card">
                                                    <img src="{{ $wallCard['img'] }}" alt="" width="208" height="277" loading="{{ $wallEager ? 'eager' : 'lazy' }}" decoding="async" fetchpriority="{{ $wallEager ? ($wallCard['priority'] ? 'high' : 'auto') : 'low' }}">
                                                    <span class="hp-wall-cap">
                                                        <b>{{ $wallCard['name'] }}</b>
                                                        <span>{{ $wallCard['date'] }}</span>
                                                    </span>
                                                </a>
                                            @else
                                                <div class="es-wall-card" aria-hidden="true">
                                                    <img src="{{ $wallCard['img'] }}" alt="" width="208" height="277" loading="{{ $wallEager ? 'eager' : 'lazy' }}" decoding="async" fetchpriority="{{ $wallEager ? ($wallCard['priority'] ? 'high' : 'auto') : 'low' }}">
                                                </div>
                                            @endif
                                        @endforeach
                                    @endfor
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. The line-up: who it's for                                 -->
    <!-- ============================================================ -->
    @php
        $marqueeRows = [
            [
                ['Musicians', 'bg-blue-500', marketing_url('/for-live-concerts')],
                ['Venues', 'bg-sky-500', marketing_url('/for-venues')],
                ['DJs', 'bg-cyan-500', marketing_url('/for-djs')],
                ['Promoters', 'bg-blue-400', marketing_url('/for-curators')],
                ['Spoken Word', 'bg-cyan-500', marketing_url('/for-spoken-word')],
                ['Theaters', 'bg-amber-500', marketing_url('/for-theaters')],
                ['Bars', 'bg-emerald-500', marketing_url('/for-bars')],
                ['Festivals', 'bg-rose-500', marketing_url('/for-festivals')],
            ],
            [
                ['Comedians', 'bg-amber-500', marketing_url('/for-comedians')],
                ['Nightclubs', 'bg-blue-500', marketing_url('/for-nightclubs')],
                ['Yoga Studios', 'bg-emerald-500', marketing_url('/for-fitness-and-yoga')],
                ['Art Galleries', 'bg-rose-500', marketing_url('/for-art-galleries')],
                ['Farmers Markets', 'bg-lime-500', marketing_url('/for-farmers-markets')],
                ['Restaurants', 'bg-orange-500', marketing_url('/for-restaurants')],
                ['Community Centers', 'bg-sky-500', marketing_url('/for-community-centers')],
                ['Magicians', 'bg-cyan-500', marketing_url('/for-magicians')],
            ],
        ];
    @endphp
    {{-- Today's middle, from the line-up to the questions. --}}
    <div class="hp-full">
    <section class="hp-lineup" aria-label="Who uses Event Schedule">
        <h2 class="sr-only">Who uses Event Schedule</h2>
        <div class="es-marquee-mask">
            @foreach ($marqueeRows as $rowIndex => $row)
                <div class="es-marquee" data-marquee="{{ $rowIndex === 0 ? '1' : '-1' }}">
                    <div class="es-marquee-track">
                        @for ($i = 0; $i < 2; $i++)
                            @foreach ($row as [$persona, $dot, $href])
                                <a href="{{ $href }}" @if ($i === 1) aria-hidden="true" tabindex="-1" data-loop-copy @endif class="hp-act">{{ $persona }}<i class="{{ $dot }}" aria-hidden="true"></i></a>
                            @endforeach
                        @endfor
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. Plan, promote, sell: one show in three acts               -->
    <!-- ============================================================ -->
    <section id="features" class="hp-sec">
        <div class="hp-wrap hp-meet">
            <div class="hp-head">
                <span class="hp-kicker" data-reveal>One show, start to finish</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">
                    Everything you need to fill seats
                </h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                    One platform for scheduling, ticketing, newsletters, and check-ins.
                </p>
            </div>
            {{-- Whose show to tell. The page is written around one jazz club; a yoga studio or
                 a festival should not have to read five screens of somebody else's show. --}}
            <div class="hp-casts" role="group" aria-labelledby="hp-casts-label" data-reveal style="--reveal-delay: 0.22s;">
                <span class="hp-casts-label" id="hp-casts-label" data-cast-label>See it as</span>
                @foreach ($hpCasts as $hpCastKey => $hpCast)
                    <button type="button" data-cast-pick="{{ $hpCastKey }}" aria-pressed="{{ $hpCastKey === 'jazz' ? 'true' : 'false' }}">{{ $hpCast['label'] }}</button>
                @endforeach
            </div>
            {{-- The show the three acts are about, introduced before the first of them and
                 standing beside the switch, so a press changes something that is on screen.
                 Until 2026-10 the first thing a press changed was two screens further down.
                 Its words are divs and spans on purpose: the acts count their own headings. --}}
            <div class="hp-show" data-reveal="panel" data-cast-stage aria-hidden="true">
                <div class="hp-show-in">
                <div class="hp-poster">
                    <img src="{{ asset('images/demo/demo_flyer_jazz.webp') }}" alt="" width="800" height="600" loading="lazy" decoding="async" data-cast-img>
                    <div class="hp-poster-top"><span data-cast="tag">Live</span><span>{{ $wkSat->format('D j M') }}</span></div>
                    <div class="hp-poster-type">
                        <small><span data-cast="venue">The Blue Note</span> presents</small>
                        <strong><span data-cast="line1">Jazz</span><br><span data-cast="line2">Night</span></strong>
                        <span><span data-cast="verb">Doors</span> <span data-cast="time">8:00 PM</span> · {{ $hpShowPriceText }}</span>
                    </div>
                </div>
                <div class="hp-stub">
                    <div class="hp-stub-head">
                        <small>Event Schedule</small>
                        <strong data-cast="event">Jazz Night</strong>
                        <span data-cast="tagline">Live jazz, five nights a week</span>
                    </div>
                    <div class="hp-stub-body">
                        <span class="hp-stub-rows">
                            <span><i>Where</i><b data-cast="venue">The Blue Note</b></span>
                            <span><i>When</i><b>{{ $wkSat->format('D, M j') }}</b></span>
                            <span><i data-cast="verb">Doors</i><b data-cast="time">8:00 PM</b></span>
                            <span><i>Tickets</i><b>{{ $hpShowTickets }} at {{ $hpShowPriceText }}</b></span>
                        </span>
                        <span class="hp-stub-foot"><span>GA x1</span><span>#0042</span></span>
                    </div>
                </div>
                </div>
            </div>
            {{-- Said to a screen reader only: the show beside it is drawn (aria-hidden), and on screen
                 the switch and the acts already say it, so the line was a third row of height. --}}
            <p class="hp-meet-note sr-only">The three acts below follow this one show, from its poster to its door.</p>
        </div>

        <!-- Act one of three: plan -->
        <div id="plan" class="hp-verb">
            <div class="hp-vband">
                <div class="hp-wrap is-hung">
                    <div class="hp-vrow">
                        <header class="hp-vcard" data-reveal>
                            <p class="hp-vcard-ix" aria-hidden="true">01 / 03</p>
                            <span class="hp-vbars" aria-hidden="true"><i class="is-now"></i><i></i><i></i></span>
                            <h3 class="hp-vcard-word"><span class="sr-only">Part 1 of 3: </span><span class="hp-ink-grad">Plan.</span></h3>
                            <ul class="hp-vcard-has">
                                <li><a href="#how-it-works">Create your schedule {!! $hpArrow !!}</a></li>
                                <li><a href="#appointments">Appointments {!! $hpArrow !!}</a></li>
                            </ul>
                        </header>
                    </div>
                </div>
            </div>
            <div class="hp-wrap is-hung">
                <div class="hp-run">
                    <div class="hp-step" aria-hidden="true"><span class="hp-vbars"><i class="is-now"></i><i></i><i></i></span><i>Plan</i><b>01 / 03</b></div>
                    <div class="hp-beats">

                        <article id="how-it-works" class="hp-beat">
                            <div class="hp-beat-copy">
                                <h4 class="hp-h3"><span class="hp-kicker">Create your schedule<span class="sr-only">: </span></span>Paste a poster. <span class="hp-soft">Get an event.</span></h4>
                                <p>Sign up free, then fill it however suits you: type an event in, connect a calendar, or paste a poster and let the AI read the details off it.</p>
                                <p class="hp-fine">Set up in under 2 minutes.</p>
                                <div class="hp-blurbs">
                                    <div class="hp-blurb">
                                        <span class="hp-ico bg-blue-100 dark:bg-blue-500/20"><svg class="text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['bulb'] !!}</svg></span>
                                        <div>
                                            <h5>AI-Powered</h5>
                                            <p>Paste a poster, a press release or a screenshot and get a filled-in event back. Generate flyers, descriptions and a whole brand style, and publish in 14 languages.</p>
                                            <a href="{{ marketing_url('/features/ai') }}" class="hp-more">More about AI-powered features {!! $hpArrow !!}</a>
                                        </div>
                                    </div>
                                    <div class="hp-blurb">
                                        <span class="hp-ico bg-sky-100 dark:bg-sky-500/20"><svg class="text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['calendar'] !!}</svg></span>
                                        <div>
                                            <h5>Calendar Sync</h5>
                                            <p>Two-way sync with Google Calendar{{ outlook_sync_enabled() ? ', Microsoft 365' : '' }} and any CalDAV server. Edit an event in either place and the other follows.</p>
                                            <a href="{{ marketing_url('/features/calendar-sync') }}" class="hp-more">More about calendar sync {!! $hpArrow !!}</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="hp-objwrap"><div class="hp-obj hp-obj-ai es-ai-replay" data-reveal="panel" aria-hidden="true">
                                <div class="hp-poster">
                                    <img src="{{ asset('images/demo/demo_flyer_jazz.webp') }}" alt="" width="800" height="600" loading="lazy" decoding="async" data-cast-img>
                                    {{-- Three lines of the poster are marked as they are read, and each
                                         mark's number stands on the field it became. --}}
                                    <div class="hp-poster-top"><span data-cast="tag">Live</span><span class="hp-read" style="--i: 0;" data-n="1">{{ $wkSat->format('D j M') }}</span></div>
                                    <div class="hp-poster-type">
                                        <small class="hp-read" style="--i: 1;" data-n="2"><span data-cast="venue">The Blue Note</span> presents</small>
                                        <strong><span data-cast="line1">Jazz</span><br><span data-cast="line2">Night</span></strong>
                                        <span class="hp-read" style="--i: 2;" data-n="3"><span data-cast="verb">Doors</span> <span data-cast="time">8:00 PM</span> · $25</span>
                                    </div>
                                    <span class="hp-scan"></span>
                                </div>
                                <div class="hp-flow">
                                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['arrow'] !!}</svg>
                                </div>
                                <div class="hp-card hp-event">
                                    <div class="hp-event-top">
                                        <span class="hp-tile"><b>{{ $wkSat->format('M') }}</b><i>{{ $wkSat->format('j') }}</i></span>
                                        <div>
                                            <strong data-cast="event">Jazz Night</strong>
                                            <span>Read from your poster</span>
                                        </div>
                                    </div>
                                    <div class="hp-fields">
                                        <div class="es-ai-field hp-field" style="--i: 0;">
                                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['calendar'] !!}</svg>
                                            <span>{{ $wkSat->format('D, M j') }}</span>
                                            <b class="hp-read-n">1</b>
                                        </div>
                                        <div class="es-ai-field hp-field" style="--i: 1;">
                                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['pin'] !!}</svg>
                                            <span data-cast="venue">The Blue Note</span>
                                            <b class="hp-read-n">2</b>
                                        </div>
                                        <div class="es-ai-field hp-field" style="--i: 2;">
                                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['ticket'] !!}</svg>
                                            <span><span data-cast="verb">Doors</span> <span data-cast="time">8:00 PM</span> · $25</span>
                                            <b class="hp-read-n">3</b>
                                        </div>
                                    </div>
                                    <div class="hp-synced">
                                        @include('marketing.partials.integration-logo', ['name' => 'google', 'class' => ''])
                                        On your Google Calendar too
                                        <i></i>
                                    </div>
                                </div>
                            </div></div>
                        </article>

                        <article id="appointments" class="hp-beat">
                            <div class="hp-beat-copy">
                                <h4 class="hp-h3"><span class="hp-kicker"><span class="hp-kicker-act" aria-hidden="true"><span class="hp-vbars"><i class="is-now"></i><i></i><i></i></span>Plan</span> Appointments<span class="sr-only">: </span></span>Take bookings. <span class="hp-soft">Between shows.</span></h4>
                                {{-- Not "get booked": that is the hero's payoff, and it was Calendly's own pitch
                                     besides. The claim here is bigger than a booking link, and it is the one
                                     thing no competitor in either category can make: the same calendar holds
                                     the shows and the open hours, and will not let one be booked over the
                                     other. That is also why it stands in Plan, beside the shows, and not in a
                                     section of its own. The mock is the booking page as a guest sees it: open
                                     days only, never a named show (book-type.blade.php removes busy times,
                                     it does not explain them). --}}
                                <p><strong>Your open hours, on the same page.</strong> Appointment booking, built in. Guests pick an open time in their own timezone, and the booking lands on your schedule.</p>
                                <ul class="hp-checks">
                                    <li><span class="hp-ok">{!! $hpCheck !!}</span><span>Weekly hours with buffers and minimum notice</span></li>
                                    <li><span class="hp-ok">{!! $hpCheck !!}</span><span>Free or paid appointments with Stripe</span></li>
                                    <li><span class="hp-ok">{!! $hpCheck !!}</span><span>Never double-booked against your synced calendars</span></li>
                                </ul>
                                <p style="margin-top: 1.5rem;">
                                    <a href="{{ route('marketing.appointments') }}" class="hp-more">More about appointments {!! $hpArrow !!}</a>
                                </p>
                            </div>
                            <div class="hp-objwrap"><div class="hp-obj hp-obj-book" data-reveal="panel" aria-hidden="true">
                                <div class="hp-book-wrap">
                                <div class="hp-card hp-book">
                                <div class="hp-browser-bar"><i></i><i></i><i></i><span class="hp-url"><span data-cast="slug">blue-note</span>{{ $claimSuffix }}/book</span></div>
                                <div class="hp-book-grid">
                                    <div>
                                        <div class="hp-month-head">
                                            <strong>{{ $wkTue->format('F') }}</strong>
                                            <span><i>&lsaquo;</i><i>&rsaquo;</i></span>
                                        </div>
                                        <div class="hp-month">
                                            <b>M</b><b>T</b><b>W</b><b>T</b><b>F</b><b>S</b><b>S</b>
                                            @foreach ($bookCells as $bookCell)
                                                <span @class([$bookCell['class'] => $bookCell['class'] !== ''])>{{ $bookCell['day'] }}</span>
                                            @endforeach
                                        </div>
                                        <div class="hp-legend">
                                            <span><i></i>Open hours</span>
                                            <span>Times shown in your timezone</span>
                                        </div>
                                    </div>
                                    <div class="hp-slots">
                                        <strong class="hp-slots-type"><span data-cast="appt">Private hire viewing</span><span class="hp-slots-meta">30 min · Free</span></strong>
                                        <small>{{ $wkTue->format('D, M j') }}</small>
                                        <span class="hp-slot">9:00 AM</span>
                                        <span class="hp-slot">11:30 AM</span>
                                        <span class="hp-slot is-pick">{!! $hpCheck !!}3:00 PM</span>
                                        <span class="hp-slot">4:30 PM</span>
                                        <span class="hp-pay">Book</span>
                                    </div>
                                </div>
                            </div>
                                <span class="hp-chip hp-chip-booked"><span class="hp-ok">{!! $hpCheck !!}</span>Booked · Tue 3:00 PM</span>
                                </div>
                            </div></div>
                        </article>

                    </div>
                </div>
            </div>
        </div>

        <!-- Act two of three: promote -->
        <div id="promote" class="hp-verb">
            <div class="hp-vband">
                <div class="hp-wrap is-hung">
                    <div class="hp-vrow">
                        <header class="hp-vcard" data-reveal>
                            <p class="hp-vcard-ix" aria-hidden="true">02 / 03</p>
                            <span class="hp-vbars" aria-hidden="true"><i class="is-done"></i><i class="is-now"></i><i></i></span>
                            <h3 class="hp-vcard-word"><span class="sr-only">Part 2 of 3: </span><span class="hp-ink-grad">Promote.</span></h3>
                            <ul class="hp-vcard-has">
                                <li><a href="#share">Share your link {!! $hpArrow !!}</a></li>
                                <li><a href="#grow">Grow your audience {!! $hpArrow !!}</a></li>
                            </ul>
                        </header>
                    </div>
                </div>
            </div>
            <div class="hp-wrap is-hung">
                <div class="hp-run">
                    <div class="hp-step" aria-hidden="true"><span class="hp-vbars"><i class="is-done"></i><i class="is-now"></i><i></i></span><i>Promote</i><b>02 / 03</b></div>
                    <div class="hp-beats">

                        <article id="share" class="hp-beat">
                            <div class="hp-beat-copy">
                                <h4 class="hp-h3"><span class="hp-kicker">Share your link<span class="sr-only">: </span></span>One link. <span class="hp-soft">Everywhere.</span></h4>
                                <p>You get yourname.eventschedule.com, or <a href="{{ marketing_url('/features/custom-domain') }}" class="hp-inline">a custom domain</a> on Enterprise. Put it in your bio, print the QR code on a poster, <a href="{{ marketing_url('/features/embed-calendar') }}" class="hp-inline">embed the calendar in your own site</a>, or let guests subscribe to it from their own calendar app.</p>
                                <div class="hp-actions">
                                    <a href="{{ app_url('/sign_up') }}" class="hp-btn hp-btn-primary is-small" data-claim-link><span data-claim-label="Claim your link free">Claim your link free</span> {!! $hpArrow !!}</a>
                                </div>
                                <div class="hp-blurbs">
                                    <div class="hp-blurb">
                                        <span class="hp-ico bg-sky-100 dark:bg-sky-500/20"><svg class="text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['mail'] !!}</svg></span>
                                        <div>
                                            <h5>Newsletters</h5>
                                            <p>Send branded emails to followers and ticket buyers with a drag-and-drop editor and A/B testing.</p>
                                            <p class="hp-fine">Templates · Audience segments · A/B testing</p>
                                            <a href="{{ route('marketing.newsletters') }}" class="hp-more">More about newsletters {!! $hpArrow !!}</a>
                                        </div>
                                    </div>
                                    <div class="hp-blurb">
                                        <span class="hp-ico bg-orange-100 dark:bg-orange-500/20"><svg class="text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['horn'] !!}</svg></span>
                                        <div>
                                            <h5>Boost</h5>
                                            <p>Turn any event into a Facebook or Instagram ad in minutes. Set your budget, pick your audience, and launch with no ad experience needed.</p>
                                            <a href="{{ route('marketing.boost') }}" class="hp-more">More about Boost {!! $hpArrow !!}</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="hp-objwrap"><div class="hp-obj hp-obj-share" data-reveal="panel" aria-hidden="true">
                                {{-- The same schedule in the three places the sentence beside it names,
                                     each with its name pinned to it: the calendar embedded in a site
                                     of their own, the page behind the link in a bio, and a printed
                                     poster with its code. --}}
                                <div class="hp-out is-site">
                                    <span class="hp-chip" style="--i: 2;"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['code'] !!}</svg>Embed on your site</span>
                                    <div class="hp-card hp-browser hp-site">
                                        <div class="hp-browser-bar"><i></i><i></i><i></i><span class="hp-url">yourwebsite.com/events</span></div>
                                        <div class="hp-site-nav"><b data-cast="venue">The Blue Note</b><span>Home</span><span>About</span><span class="is-on">Events</span><span>Contact</span></div>
                                        <div class="hp-sched">
                                            <div class="hp-rows">
                                                <div class="hp-row">
                                                    <span class="hp-tile"><b>{{ $wkSat->format('M') }}</b><i>{{ $wkSat->format('j') }}</i></span>
                                                    <div><strong data-cast="event">Jazz Night</strong><span><span data-cast="time">8:00 PM</span> · $25</span></div>
                                                    <span class="hp-pill hp-pill-green">Tickets</span>
                                                </div>
                                                <div class="hp-row">
                                                    <span class="hp-tile"><b>{{ $wkLater[0]->format('M') }}</b><i>{{ $wkLater[0]->format('j') }}</i></span>
                                                    <div><strong data-cast="next1">Open Mic</strong><span><span data-cast="next1time">7:30 PM</span> · Free</span></div>
                                                    <span class="hp-pill hp-pill-blue">RSVP</span>
                                                </div>
                                                <div class="hp-row">
                                                    <span class="hp-tile"><b>{{ $wkLater[1]->format('M') }}</b><i>{{ $wkLater[1]->format('j') }}</i></span>
                                                    <div><strong data-cast="next2">Blues & Brews</strong><span><span data-cast="next2time">9:00 PM</span> · $18</span></div>
                                                    <span class="hp-pill hp-pill-green">Tickets</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="hp-out is-phone">
                                    <span class="hp-chip" style="--i: 0;"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['link'] !!}</svg>Link in bio</span>
                                    <div class="hp-phone">
                                        <div class="hp-phone-screen">
                                            <span class="hp-phone-bar"><span data-cast="slug">blue-note</span>{{ $claimSuffix }}</span>
                                            <span class="hp-phone-who">
                                                <span class="hp-avatar" data-cast="initial">B</span>
                                                <b data-cast="venue">The Blue Note</b>
                                                <span class="hp-follow">Follow</span>
                                            </span>
                                            <span class="hp-phone-row">
                                                <span class="hp-tile"><b>{{ $wkSat->format('M') }}</b><i>{{ $wkSat->format('j') }}</i></span>
                                                <span><b data-cast="event">Jazz Night</b><i data-cast="time">8:00 PM</i></span>
                                            </span>
                                            <span class="hp-phone-row">
                                                <span class="hp-tile"><b>{{ $wkLater[0]->format('M') }}</b><i>{{ $wkLater[0]->format('j') }}</i></span>
                                                <span><b data-cast="next1">Open Mic</b><i data-cast="next1time">7:30 PM</i></span>
                                            </span>
                                            <span class="hp-phone-cta">Get tickets</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="hp-out is-qr">
                                    <span class="hp-chip" style="--i: 1;"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['qr'] !!}</svg>QR poster</span>
                                    <div class="hp-qrp">
                                        <span class="hp-qrp-top"><span data-cast="venue">The Blue Note</span></span>
                                        <strong>Scan for<br>what's on</strong>
                                        <svg viewBox="0 0 29 29" fill="currentColor"><path d="{{ $hpQr }}"/></svg>
                                        <span class="hp-qrp-url"><span data-cast="slug">blue-note</span><wbr>{{ $claimSuffix }}</span>
                                    </div>
                                </div>
                            </div></div>
                        </article>

                        <article id="grow" class="hp-beat">
                            <div class="hp-beat-copy">
                                <h4 class="hp-h3"><span class="hp-kicker"><span class="hp-kicker-act" aria-hidden="true"><span class="hp-vbars"><i class="is-done"></i><i class="is-now"></i><i></i></span>Promote</span> Grow your audience<span class="sr-only">: </span></span>Keep them <span class="hp-soft">coming back.</span></h4>
                                {{-- app:send-event-announcements, hourly on both rails: CONFIRMED
                                     role_subscribers get one digest per batch of newly published
                                     public events. Account followers are NOT included - they are
                                     reached only by a newsletter the owner writes. --}}
                                <p>Visitors leave an email address and get a digest automatically when you publish new events. Write a newsletter yourself whenever there is more to say.</p>
                                <div class="hp-blurbs">
                                    <div class="hp-blurb">
                                        <span class="hp-ico bg-emerald-100 dark:bg-emerald-500/20"><svg class="text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['chart'] !!}</svg></span>
                                        <div>
                                            <h5>Built-in Analytics</h5>
                                            <p>Page views, traffic sources, devices, check-ins and revenue per event, on three tabs. Built in and first-party, so no Google Analytics account is required.</p>
                                            <a href="{{ route('marketing.analytics') }}" class="hp-more">More about built-in analytics {!! $hpArrow !!}</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="hp-objwrap"><div class="hp-obj hp-obj-grow" data-reveal="panel" aria-hidden="true">
                                {{-- The digest, not a newsletter: app:send-event-announcements mails
                                     confirmed subscribers by itself when new public events are
                                     published, and does not draw on the newsletter allowance. Its
                                     three dates are the three on the schedule above. --}}
                                <div class="hp-card hp-mail">
                                    <span class="hp-mail-head">
                                        <span class="hp-avatar" data-cast="initial">B</span>
                                        <span><b data-cast="venue">The Blue Note</b><i>to subscribers</i></span>
                                    </span>
                                    <strong class="hp-mail-subject">New dates announced</strong>
                                    <span class="hp-mail-rows">
                                        <span><span class="hp-tile"><b>{{ $wkSat->format('M') }}</b><i>{{ $wkSat->format('j') }}</i></span><span><b data-cast="event">Jazz Night</b><i data-cast="time">8:00 PM</i></span></span>
                                        <span><span class="hp-tile"><b>{{ $wkLater[0]->format('M') }}</b><i>{{ $wkLater[0]->format('j') }}</i></span><span><b data-cast="next1">Open Mic</b><i data-cast="next1time">7:30 PM</i></span></span>
                                        <span><span class="hp-tile"><b>{{ $wkLater[1]->format('M') }}</b><i>{{ $wkLater[1]->format('j') }}</i></span><span><b data-cast="next2">Blues & Brews</b><i data-cast="next2time">9:00 PM</i></span></span>
                                    </span>
                                    <span class="hp-pay">See the schedule</span>
                                    <span class="hp-mail-foot"><span class="hp-ok">{!! $hpCheck !!}</span>Sent automatically</span>
                                </div>
                                <div class="hp-grow-side">
                                    <div class="hp-card hp-fans">
                                        <span class="hp-faces">
                                            <i style="background: #3b82f6;">M</i><i style="background: #0ea5e9;">J</i><i style="background: #06b6d4;">A</i><i style="background: #10b981;">S</i><i class="is-more">+936</i>
                                        </span>
                                        <div><strong data-count-to="940">940</strong><span>followers</span></div>
                                    </div>
                                    <div class="hp-card hp-chart">
                                        <div class="hp-chart-head">
                                            <strong data-count-to="12,480">12,480</strong>
                                            <span>page views this week</span>
                                        </div>
                                        <div class="hp-bars">
                                            <div class="es-bar" style="height: 24%; --bd: 0.2s;"></div>
                                            <div class="es-bar" style="height: 31%; --bd: 0.28s;"></div>
                                            <div class="es-bar" style="height: 48%; --bd: 0.36s;"></div>
                                            <div class="es-bar" style="height: 44%; --bd: 0.44s;"></div>
                                            <div class="es-bar" style="height: 72%; --bd: 0.52s;"></div>
                                            <div class="es-bar is-peak" style="height: 100%; --bd: 0.6s;"></div>
                                            <div class="es-bar" style="height: 58%; --bd: 0.68s;"></div>
                                        </div>
                                        <div class="hp-days"><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span class="is-peak">Sat</span><span>Sun</span></div>
                                    </div>
                                </div>
                            </div></div>
                        </article>

                    </div>
                </div>
            </div>
        </div>

        <!-- Act three of three: sell, which ends on the night of the show -->
        <div id="sell" class="hp-verb">
            <div class="hp-vband">
                <div class="hp-wrap is-hung">
                    <div class="hp-vrow">
                        <header class="hp-vcard" data-reveal>
                            <p class="hp-vcard-ix" aria-hidden="true">03 / 03</p>
                            <span class="hp-vbars" aria-hidden="true"><i class="is-done"></i><i class="is-done"></i><i class="is-now"></i></span>
                            <h3 class="hp-vcard-word"><span class="sr-only">Part 3 of 3: </span><span class="hp-ink-grad">Sell.</span></h3>
                            <ul class="hp-vcard-has">
                                <li><a href="#tickets">Ticketing {!! $hpArrow !!}</a></li>
                                <li><a href="#doors">QR Check-ins {!! $hpArrow !!}</a></li>
                            </ul>
                        </header>
                    </div>
                </div>
            </div>
            {{-- The evening: tickets go on sale under a sky that darkens as it is read, and the
                 night band below takes over where it ends. --}}
            <div class="hp-eve">
            <div class="hp-wrap is-hung">
                <div class="hp-run">
                    <div class="hp-step" aria-hidden="true"><span class="hp-vbars"><i class="is-done"></i><i class="is-done"></i><i class="is-now"></i></span><i>Sell</i><b>03 / 03</b></div>
                    <div class="hp-beats">

                        <article id="tickets" class="hp-beat">
                            <div class="hp-beat-copy">
                                <h4 class="hp-h3"><span class="hp-kicker">Ticketing<span class="sr-only">: </span></span>Tickets on sale. <span class="hp-soft">No platform fees.</span></h4>
                                <p>Multiple ticket types, add-ons, promo codes and reserved seating. Switch on the "Notify me" card and, before tickets go on sale, visitors can ask to be told when they do.</p>
                                <p class="hp-paid">
                                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['lock'] !!}</svg>
                                    Get paid by Stripe, PayPal, Payfast, Razorpay, Invoice Ninja, a payment link or cash
                                </p>
                                {{-- What a priced ticket needs, said where selling is, not first in the FAQ. Kept
                                     out of the fold: the hero names no paid plan (MarketingHeroClaimTest). --}}
                                <p class="hp-paid-plan">Paid tickets on Pro, {{ $hpProMonthlyText }} a month. Free registration on every plan.</p>
                                <div class="hp-actions">
                                    <a href="{{ app_url('/sign_up?intent=sell') }}" class="hp-btn hp-btn-primary is-small" data-claim-link><span data-claim-label="Start for free">Start for free</span> {!! $hpArrow !!}</a>
                                    <a href="#fees" class="hp-more">Compare the fees {!! $hpArrow !!}</a>
                                </div>
                            </div>
                            <div class="hp-objwrap"><div class="hp-obj hp-obj-sell" data-reveal="panel" aria-hidden="true">
                                <div class="hp-card hp-checkout">
                                    <div class="hp-checkout-head">
                                        <span class="hp-tile"><b>{{ $wkSat->format('M') }}</b><i>{{ $wkSat->format('j') }}</i></span>
                                        <div>
                                            <strong data-cast="event">Jazz Night</strong>
                                            <span>Sat <span data-cast="time">8:00 PM</span> · <span data-cast="venue">The Blue Note</span></span>
                                        </div>
                                    </div>
                                    <div class="hp-tt">
                                        <div><strong>General admission</strong><small>GA · 150 tickets</small></div>
                                        <span class="hp-tt-price">$25</span>
                                        <span class="hp-qty"><b>&minus;</b>2<b>+</b></span>
                                    </div>
                                    <div class="hp-tt">
                                        <div><strong data-cast="tier2">VIP</strong><small data-cast="tier2note">Early entry</small></div>
                                        <span class="hp-tt-price">$45</span>
                                        <span class="hp-qty"><b>&minus;</b>0<b>+</b></span>
                                    </div>
                                    <div class="hp-tt">
                                        <div><strong data-cast="addon">Parking</strong><small>Add-on</small></div>
                                        <span class="hp-tt-price">$8</span>
                                        <span class="hp-qty"><b>&minus;</b>1<b>+</b></span>
                                    </div>
                                    <div class="hp-code">Promo code <b></b></div>
                                    <div class="hp-sum"><span>Tickets and add-ons</span><b>$58</b></div>
                                    <div class="hp-sum is-zero"><span>Platform fee</span><b>0%</b></div>
                                    <div class="hp-pay">Checkout · $58</div>
                                </div>
                                <div class="hp-zero"><b>0%</b><span>platform<br>fees</span></div>
                                <p class="hp-payout">
                                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['lock'] !!}</svg>
                                    Payments land in your own Stripe or PayPal account, not ours
                                </p>
                            </div></div>
                        </article>

                    </div>
                </div>
            </div>
            </div>

            <!-- The night of the show, the full width of the window -->
            <div class="hp-night">
                <div class="hp-wrap is-hung">
                    <div class="hp-run">
                        <div class="hp-step" aria-hidden="true"><span class="hp-vbars"><i class="is-done"></i><i class="is-done"></i><i class="is-now"></i></span><i>Sell</i><b>03 / 03</b></div>
                        <div class="hp-beats">

                            <article id="doors" class="hp-beat">
                                <div class="hp-beat-copy">
                                    <h4 class="hp-h3"><span class="hp-kicker"><span class="hp-kicker-act" aria-hidden="true"><span class="hp-vbars"><i class="is-done"></i><i class="is-done"></i><i class="is-now"></i></span>Sell</span> QR Check-ins<span class="sr-only">: </span></span>Doors <span class="hp-ink-grad">open.</span></h4>
                                    <p>Every ticket carries a QR code you scan at the door, on any plan, with zero platform fees.</p>
                                    <p class="hp-doors" aria-hidden="true"><span><span data-cast="verb">Doors</span><b data-cast="time">8:00 PM</b></span><span>Checked in<b data-count-to="142">142</b></span><span>Tickets<b>150</b></span></p>
                                    <p style="margin-top: 1.5rem;">
                                        <a href="{{ marketing_url('/features/ticketing') }}" class="hp-more">More about ticketing {!! $hpArrow !!}</a>
                                    </p>
                                </div>
                                <div class="hp-objwrap"><div class="hp-obj hp-obj-door" data-reveal="panel" aria-hidden="true">
                                    <div class="hp-beams"></div>
                                    <div class="hp-ticket-wrap" data-tilt="12">
                                        <div class="hp-ticket es-tilt-inner">
                                            <div class="hp-ticket-head">
                                                <small>Event Schedule</small>
                                                <strong data-cast="event">Jazz Night</strong>
                                                <span>{{ $wkSat->format('D, M j') }} · <span data-cast="time">8:00 PM</span></span>
                                            </div>
                                            <div class="hp-ticket-body">
                                                <div class="hp-ticket-qr">
                                                    <svg viewBox="0 0 29 29" fill="currentColor"><path d="{{ $hpQr }}"/></svg>
                                                    <div class="es-laser"></div>
                                                </div>
                                                <div class="hp-ticket-foot"><span>GA x1</span><span>#0042</span></div>
                                            </div>
                                        </div>
                                    </div>
                                    <span class="hp-chip hp-chip-in" style="--i: 1;"><span class="hp-ok">{!! $hpCheck !!}</span>Checked in</span>
                                </div></div>
                            </article>

                        </div>
                    </div>
                </div>
                {{-- The room: one light for each of the 150 tickets, in rows that run the width of the
                     window and stand back from it, 142 of them coming on as the band arrives. Which
                     eight stay dark, and the order the rest come on in, are fixed sums, not chance:
                     the page is cached. --}}
                <div class="hp-room" data-reveal aria-hidden="true">
                    <p class="hp-room-cap"><b data-count-to="142">142</b> of 150 through the door</p>
                    <div class="hp-crowd">
                        @for ($row = 0; $row < 5; $row++)
                            <span>
                                @for ($seat = $row * 30; $seat < $row * 30 + 30; $seat++)
                                    <i @class(['is-in' => ! in_array($seat, [7, 23, 41, 58, 76, 97, 118, 139], true)]) style="--i: {{ ($seat * 37) % 150 }};"></i>
                                @endfor
                            </span>
                        @endfor
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. The numbers: free and open source                         -->
    <!-- ============================================================ -->
    <section id="open-source" class="hp-sec hp-alt">
        <div class="hp-wrap">
            <div class="hp-head is-center">
                <span class="hp-kicker" data-reveal>What it costs</span>
                {{-- Leads with the money, which is what this section is for. It said "Free and open
                     source. Forever." until 2026-10-22, three lines above a Pro price. Not "Free event
                     ticketing": a ticket that carries a price needs Pro (see the note above $homeFaqs). --}}
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">
                    Event ticketing with <span class="hp-ink-grad">zero platform fees.</span>
                </h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                    No hidden fees. No per-ticket charges. Past your payment provider's own fee, every sale is yours.
                </p>
            </div>

            <div class="hp-figs" data-reveal-group="140">
                <div class="hp-fig" data-reveal>
                    <div class="text-gradient hp-num">0%</div>
                    <strong>No platform fees</strong>
                    <p>Payments land in your own Stripe or PayPal account, not ours</p>
                </div>
                <div class="hp-fig" data-reveal>
                    <div class="text-gradient hp-num">{{ plan_price(0) }}</div>
                    <strong>Free forever</strong>
                    <p>Unlimited events, schedules and free registrations</p>
                </div>
                <div class="hp-fig" data-reveal>
                    <div class="text-gradient hp-num"><span data-count-to="100">100</span>%</div>
                    <strong>Open source</strong>
                    <p>AAL licensed. Selfhost it and every paid feature is included</p>
                </div>
            </div>

            {{-- The fee calculator from /compare, as it is (every figure is App\Services\Marketing\TicketFees),
                 opened on this page's own show: 150 tickets at $25. The two sliders are this
                 page's; they write into the calculator's own number fields, which do the sums. --}}
            {{-- The FAQ's own sentence, word for word. It stands between "Free forever" and a
                 calculator whose first card is a monthly price, so the two do not contradict
                 each other. --}}
            <p class="hp-figs-note" data-reveal>{{ $hpPricedTicketNote }}</p>

            <div id="fees" class="hp-keep" data-reveal>
                <div class="hp-keep-head">
                    <h3 class="hp-h3">Run the numbers <span class="hp-soft">on your own show</span></h3>
                    {{-- The label is tied to the slider by id: an <output> inside a wrapping label
                         would take the label for itself and leave the slider with no name. The
                         figure beside it is for the eye; the slider says its own value. --}}
                    <div class="hp-sliders">
                        <div class="hp-slider">
                            <span><label for="hp-range-tickets">Tickets sold</label> <output for="hp-range-tickets" data-fee-out="tickets" aria-hidden="true">{{ $hpShowTickets }}</output></span>
                            <input id="hp-range-tickets" type="range" min="10" max="1000" step="10" value="{{ $hpShowTickets }}" autocomplete="off" data-fee-range="tickets">
                        </div>
                        <div class="hp-slider">
                            <span><label for="hp-range-price">Ticket price</label> <output for="hp-range-price" data-fee-out="price" aria-hidden="true">{{ $hpShowPriceText }}</output></span>
                            <input id="hp-range-price" type="range" min="5" max="150" step="1" value="{{ $hpShowPrice }}" autocomplete="off" aria-valuetext="{{ $hpShowPriceText }}" data-fee-range="price">
                        </div>
                    </div>
                </div>
                {{-- Three competitors whose rates were read off their own pricing pages (TicketFees
                     says which were and which were not): the default set carries one that could
                     not be re-checked, and this is the most visited page on the site. --}}
                {{-- The show's own takings, as the slip a till prints: plain arithmetic on the two
                     sliders, and no claim of its own. What selling them costs is the
                     calculator's, drawn here as one bar to a platform. --}}
                <div class="hp-after">
                    <div class="hp-slip-wrap">
                        <div class="hp-slip">
                            <span class="hp-slip-cap">The morning after</span>
                            {{-- A space the eye never sees: without it the two run together when read out. --}}
                            <strong class="hp-slip-name" data-fee-who><span data-cast="event">Jazz Night</span></strong>
                            <span class="hp-slip-row"><i>Tickets sold</i> <b data-fee-n>{{ $hpShowTickets }}</b></span>
                            <span class="hp-slip-row"><i>Ticket price</i> <b data-fee-p>{{ $hpShowPriceText }}</b></span>
                            <span class="hp-slip-total"><i>Ticket sales</i> <b data-fee-gross>{{ $hpShowGrossText }}</b></span>
                        </div>
                    </div>
                    <div class="hp-after-main">
                        <p class="hp-after-cap">What selling them costs</p>
                        <x-marketing.fee-calculator :platforms="$hpFeePlatforms" :tickets="$hpShowTickets" :price="$hpShowPrice" id="hp-fee" class="hp-calc" />
                    </div>
                </div>
            </div>

            <div class="hp-figs-links" data-reveal style="--reveal-delay: 0.2s;">
                {{-- Right under the bars, where somebody has just seen what Eventbrite takes. The
                     import is Pro (docs/FEATURES.md), and the line says so. --}}
                <p class="hp-switch">
                    <span>Switching from Eventbrite?</span>
                    <a href="{{ route('marketing.switch_from_eventbrite') }}" class="hp-more">Bring your events over {!! $hpArrow !!}</a>
                    <small>Import on Pro</small>
                </p>
                <span class="hp-figs-more">
                    <a href="{{ marketing_url('/pricing') }}" class="hp-more">See the plans {!! $hpArrow !!}</a>
                    <a href="{{ marketing_url('/open-source') }}" class="hp-more">Read the licence and the code {!! $hpArrow !!}</a>
                    <a href="{{ marketing_url('/selfhost') }}" class="hp-more">Install it on your own server {!! $hpArrow !!}</a>
                </span>
                <nav class="hp-figs-compare" aria-label="Compare Event Schedule">
                    <span>Compare</span>
                    <a href="{{ route('marketing.compare_eventbrite') }}">Eventbrite alternative</a>
                    <a href="{{ route('marketing.compare_luma') }}">Luma alternative</a>
                    <a href="{{ route('marketing.compare') }}">All comparisons</a>
                </nav>
            </div>
        </div>
    </section>

    {{-- What schedules on the platform say, as the operator typed it in (App\Services\Marketing\HomeQuotes):
         each quote is the schedule's, under its own name, picture and page, so a reader can go and
         look. Nothing is printed until there is a quote. One is a pull quote, two stand side by
         side, three are a row. --}}
    @if (! empty($homeQuotes))
        <section id="quotes" class="hp-sec hp-quotes-sec" aria-labelledby="hp-quotes-title">
            <div class="hp-wrap">
                <div class="hp-head is-center">
                    <span class="hp-kicker" data-reveal>In their words</span>
                    <h2 class="hp-h2" id="hp-quotes-title" data-reveal style="--reveal-delay: 0.08s;">
                        Organizers on Event Schedule
                    </h2>
                </div>
                <div class="hp-quotes is-{{ count($homeQuotes) }}" data-reveal-group="120">
                    @foreach ($homeQuotes as $homeQuote)
                        {{-- Said by a person when the operator named one (their name first, then what
                             they do); otherwise by the schedule. A long quote is set smaller, so a
                             customer's whole paragraph reads as a quote and not as a wall. --}}
                        @php
                            $quoteBy = $homeQuote['person'] !== '' ? $homeQuote['person'] : $homeQuote['name'];
                            $quoteAs = $homeQuote['title'] !== '' ? $homeQuote['title'] : ($homeQuote['person'] !== '' ? $homeQuote['name'] : '');
                        @endphp
                        <figure @class(['hp-quote', 'is-long' => mb_strlen($homeQuote['quote']) > 240]) data-reveal>
                            <blockquote><p><bdi>&ldquo;{{ $homeQuote['quote'] }}&rdquo;</bdi></p></blockquote>
                            <figcaption>
                                @if ($homeQuote['image'])
                                    <img src="{{ $homeQuote['image'] }}" alt="" width="48" height="48" loading="lazy" decoding="async">
                                @else
                                    <span class="hp-quote-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($homeQuote['name'], 0, 1)) }}</span>
                                @endif
                                <span class="hp-quote-who">
                                    <b><bdi>{{ $quoteBy }}</bdi></b>
                                    @if ($quoteAs !== '')
                                        <i><bdi>{{ $quoteAs }}</bdi></i>
                                    @endif
                                </span>
                                <a href="{{ $homeQuote['url'] }}" class="hp-more">See their schedule<span class="sr-only">: {{ $homeQuote['name'] }}</span> {!! $hpArrow !!}</a>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <!-- ============================================================ -->
    <!-- 6. Everything else                                           -->
    <!-- ============================================================ -->
    @php
        $moreFeatures = [
            [
                'href' => marketing_url('/features/online-events'),
                'aria' => 'Learn more about online events',
                'title' => 'Online Events',
                // One event_url field, not an integration: we never host or read back the
                // stream, so name platforms only as examples of a link.
                'desc' => 'Paste the link people join on: Zoom, Meet, Twitch, your own page. Toggle between in person and online, and the link prints on every ticket.',
                'chip' => 'bg-sky-100 dark:bg-sky-500/20',
                'text' => 'text-sky-700 dark:text-sky-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />',
            ],
            [
                'href' => marketing_url('/features/polls'),
                'aria' => 'Learn more about event polls',
                'title' => 'Event Polls',
                // EventController::votePoll returns results + total_votes in the response to
                // your own vote, and they are hidden until then. Not a live ticker.
                'desc' => 'Add multiple choice polls. Signed-in guests pick one option and the count comes back with their vote.',
                'chip' => 'bg-blue-100 dark:bg-blue-500/20',
                'text' => 'text-blue-600 dark:text-blue-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />',
            ],
            [
                'href' => route('marketing.allocated_seating'),
                'aria' => 'Learn more about reserved seating',
                'title' => 'Reserved Seating',
                // SeatingPlanController: reusable plans with levels, sections, rows, tables,
                // standing areas and wheelchair spaces; guests pick their own seat.
                'desc' => 'Draw your room once, then let guests pick their own seat. Rows, tables, standing areas and a box office console for phone bookings.',
                'chip' => 'bg-blue-100 dark:bg-blue-500/20',
                'text' => 'text-blue-600 dark:text-blue-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 18v-6a2 2 0 012-2h12a2 2 0 012 2v6M4 18h16M4 18v2m16-2v2M7 10V6a2 2 0 012-2h6a2 2 0 012 2v4M8 14h.01M12 14h.01M16 14h.01" />',
            ],
            [
                'href' => marketing_url('/features/fan-videos'),
                'aria' => 'Learn more about fan videos and comments',
                'title' => 'Fan Videos & Comments',
                'desc' => 'Fans add YouTube videos and comments to your events, with your approval before anything goes live.',
                'chip' => 'bg-rose-100 dark:bg-rose-500/20',
                'text' => 'text-rose-700 dark:text-rose-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />',
            ],
            [
                'href' => marketing_url('/features/sub-schedules'),
                'aria' => 'Learn more about sub-schedules',
                'title' => 'Sub-schedules',
                // A Group is fillable on name, name_en, slug and color: it sorts and colour-codes.
                // Rooms are not a feature, so do not imply per-room scheduling.
                'desc' => 'Give a run of events a name, a colour and a link of its own. Perfect for a weekly series or a season of shows.',
                'chip' => 'bg-rose-100 dark:bg-rose-500/20',
                'text' => 'text-rose-700 dark:text-rose-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />',
            ],
            [
                'href' => marketing_url('/features/event-graphics'),
                'aria' => 'Learn more about event graphics',
                'title' => 'Event Graphics',
                'desc' => 'Auto-generate shareable images and formatted text for your upcoming events. Ready for Instagram, WhatsApp, email, and more.',
                'chip' => 'bg-orange-100 dark:bg-orange-500/20',
                'text' => 'text-orange-700 dark:text-orange-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />',
            ],
            [
                'href' => marketing_url('/features/custom-fields'),
                'aria' => 'Learn more about custom fields',
                'title' => 'Custom Fields',
                'desc' => 'Six field types, from a yes/no toggle to a multi-select. Ask at checkout, or put the question on your public event request form.',
                'chip' => 'bg-amber-100 dark:bg-amber-500/20',
                'text' => 'text-amber-700 dark:text-amber-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />',
            ],
            [
                'href' => route('marketing.private_events'),
                'aria' => 'Learn more about private events',
                'title' => 'Private Events',
                'desc' => 'Four levels of visibility, from a public listing to an unlisted page behind a password. Hide an event from your calendar and still send someone the link.',
                'chip' => 'bg-yellow-100 dark:bg-yellow-500/20',
                'text' => 'text-yellow-700 dark:text-yellow-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />',
            ],
            [
                'href' => marketing_url('/features/recurring-events'),
                'aria' => 'Learn more about recurring events',
                'title' => 'Recurring Events',
                // Event::matchesFrequency() cases: daily, weekly, every_n_weeks, monthly_date,
                // monthly_weekday, yearly; recurring_include/exclude_dates add or skip one date;
                // Ticket::soldCountFor($date) counts per occurrence date.
                'desc' => 'Repeat daily, weekly, every few weeks, monthly or yearly. Skip or add single dates, and each date sells its own tickets.',
                'chip' => 'bg-lime-100 dark:bg-lime-500/20',
                'text' => 'text-lime-700 dark:text-lime-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />',
            ],
            [
                'href' => route('marketing.white_label'),
                'aria' => 'Learn more about white-label branding',
                'title' => 'White-label Branding',
                'desc' => 'Take our name off every page, ticket and email, then bring your own colours, fonts, favicon and CSS.',
                'chip' => 'bg-emerald-100 dark:bg-emerald-500/20',
                'text' => 'text-emerald-700 dark:text-emerald-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" />',
            ],
            [
                'href' => marketing_url('/features/team-scheduling'),
                'aria' => 'Learn more about team scheduling',
                'title' => 'Team Scheduling',
                'desc' => 'Invite people instead of sharing a login. Admins run the schedule and see sales; viewers are read-only but can still scan tickets at the door.',
                'chip' => 'bg-cyan-100 dark:bg-cyan-500/20',
                'text' => 'text-cyan-700 dark:text-cyan-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />',
            ],
            [
                'href' => route('marketing.gift_cards'),
                'aria' => 'Learn more about gift cards and passes',
                'title' => 'Gift Cards & Passes',
                // GiftCardController (balance-tracked, emailed to a recipient) plus
                // PassBookingService (visit passes, memberships, season and festival passes).
                'desc' => 'Sell gift cards that arrive by email with a running balance, and passes that admit the same guest across a season or a whole festival.',
                'chip' => 'bg-teal-100 dark:bg-teal-500/20',
                'text' => 'text-teal-700 dark:text-teal-400',
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zM5 12h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7" />',
            ],
        ];
    @endphp
    <section id="more-features" class="hp-sec">
        <div class="hp-wrap">
            {{-- The twelve, set like the names at the foot of a festival bill. Each name is the link
                 it always was; its sentence stands under the bill while the name is pointed at or
                 focused, and under the name itself on a touch screen, where nothing can be
                 pointed at. --}}
            <div class="hp-bill" data-reveal="panel">
                <p class="hp-bill-top" aria-hidden="true"><span>Also on the bill</span><span>Twelve more</span></p>
                <h2 class="hp-h2">More event management features</h2>
                {{-- Where the names are a list (a phone, or no pointer), the first six stand and the
                     rest wait behind "Show all": twelve names with a sentence each ran to three
                     screens on a phone. The script folds the list, so without it all twelve show,
                     and folded or not every name is in the page. --}}
                <ul class="hp-bill-list" id="hp-bill-list" data-hint="Point at a name" data-bill>
                    @foreach ($moreFeatures as $feature)
                        <li @if ($loop->index >= 6) data-fold @endif>
                            <a href="{{ $feature['href'] }}">
                                <span class="hp-bill-name">{{ $feature['title'] }}</span>
                                <span class="hp-bill-desc">{{ $feature['desc'] }}</span>
                            </a>
                        </li>
                        {{-- Three sizes of name, as on a bill: three, then four, then five. --}}
                        @if (in_array($loop->index, [2, 6], true))
                            <li class="hp-bill-break" role="presentation"></li>
                        @endif
                    @endforeach
                </ul>
                <div class="hp-bill-foot">
                    <button type="button" class="hp-bill-more" data-bill-more aria-controls="hp-bill-list" aria-expanded="false" hidden>Show all {{ count($moreFeatures) }}</button>
                    <a href="{{ marketing_url('/features') }}" class="hp-more">See all features {!! $hpArrow !!}</a>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. Discover: upcoming events rail                            -->
    <!-- ============================================================ -->
    @php $discoverPinned = $classicEvents->count() >= 4; @endphp
    <section id="discover" class="hp-discover">
        {{-- A platform admin's note after a pill, put in by the script at the foot of the page. --}}
        <div data-discovery-notice hidden></div>
        <div @class([
            'hp-discover-band 2xl:mx-auto 2xl:max-w-[100rem]',
            'es-gallery' => $discoverPinned,
        ]) data-scene="gallery">
            <div class="es-gallery-pin">
            <div class="hp-head is-center hp-discover-head">
                <span class="hp-kicker" data-reveal>Discover</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">
                    Discover events across the community
                </h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                    Upcoming events from across the community. Live music, fitness classes, comedy nights, community meetups, and more.
                </p>
            </div>

            @if ($classicEvents->count() > 0)
                <div class="es-rail-clip w-full" tabindex="0" aria-label="Upcoming events across the community" data-clip-ok>
                    <div class="es-rail items-stretch gap-5 px-6 lg:gap-7 lg:px-[7vw]">
                        @foreach ($classicEvents->take(12) as $event)
                            @include('marketing.partials.event-poster-card', ['event' => $event])
                        @endforeach

                        <!-- Rail finale card -->
                        <div class="es-shot flex w-[72vw] shrink-0 sm:w-[320px]">
                            <div class="hp-rail-end">
                                <strong>Your events could be here</strong>
                                <p>Create your schedule and get discovered by the community.</p>
                                <a href="{{ app_url('/sign_up') }}" class="hp-btn hp-btn-primary" data-claim-link><span data-claim-label="Start for free">Start for free</span> {!! $hpArrow !!}</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="es-rail-progress-wrap mx-auto mt-8 w-48" aria-hidden="true">
                    <div class="h-1 overflow-hidden rounded-full bg-gray-200">
                        <div class="es-rail-progress h-full w-full rounded-full"></div>
                    </div>
                </div>

            @endif

            {{-- The button is the organizer's way in, and browsing is the quieter link: the strong
                 "Browse all events" button sent the people this page is for away to read other
                 people's events. --}}
            <div class="hp-discover-foot" style="padding-bottom: 0.5rem;">
                <p class="hp-discover-ask">Run events of your own? They can be on this list too.</p>
                <a href="{{ app_url('/sign_up') }}" class="hp-btn hp-btn-primary" data-claim-link><span data-claim-label="Get your events discovered">Get your events discovered</span> {!! $hpArrow !!}</a>
                <span class="hp-discover-browse">
                    <a href="{{ marketing_url('/browse') }}" class="hp-plain">Browse all events</a>
                    @if ($classicEvents->count() > 0)
                        <span aria-hidden="true">·</span>
                        <a href="{{ marketing_url('/search') }}" class="hp-plain">search for something specific</a>
                    @endif
                </span>
            </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. Integrations: the orbit                                   -->
    <!-- ============================================================ -->
    @php
        // The names and links in the two groups the sentence beside them speaks of: the calendars,
        // and where the money goes. PayPal joined Stripe on 2026-10-22: the sentence named both and
        // the diagram showed one.
        // Outlook is on the calendar side only where this install can sync with it
        // (outlook_sync_enabled(): an Azure app is set up). An odd count spans its last tile.
        $hpPlugs = [
            'in' => array_values(array_filter([
                ['name' => 'google', 'label' => 'Google Calendar', 'href' => marketing_url('/google-calendar')],
                outlook_sync_enabled() ? ['name' => 'outlook', 'label' => 'Outlook', 'href' => marketing_url('/features/calendar-sync')] : null,
                ['name' => 'apple', 'label' => 'Apple Calendar', 'href' => marketing_url('/features/calendar-sync')],
                ['name' => 'caldav', 'label' => 'CalDAV', 'href' => marketing_url('/caldav')],
            ])),
            'out' => [
                ['name' => 'stripe', 'label' => 'Stripe', 'href' => marketing_url('/stripe')],
                ['name' => 'paypal', 'label' => 'PayPal', 'href' => route('marketing.paypal')],
                ['name' => 'invoiceninja', 'label' => 'Invoice Ninja', 'href' => marketing_url('/invoiceninja')],
            ],
        ];
    @endphp
    <section id="integrations" class="hp-sec hp-alt">
        <div class="hp-wrap hp-plug-grid">
            <div class="hp-head">
                <span class="hp-kicker" data-reveal>Integrations: calendars and payments</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">
                    The tools you already use
                </h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.14s;">
                    Calendars sync both ways. Payments go straight to your own Stripe or
                    <a href="{{ route('marketing.paypal') }}" class="hp-inline">PayPal</a>
                    account. Existing events come across from
                    <a href="{{ route('marketing.switch_from_eventbrite') }}" class="hp-inline">Eventbrite</a>,
                    and a
                    <a href="{{ marketing_url('/docs/developer/api') }}" class="hp-inline">REST API and webhooks</a>
                    handle whatever is left.
                </p>
            </div>

            {{-- The six that used to circle in an orbit, and then stood in a row: same names, same
                 links, now drawn as what each is plugged into. The schedule in the middle is the
                 show's own (and the visitor's, once a name is typed). The two captions say only
                 what the sentence beside them says. --}}
            <div class="hp-wire" data-reveal="panel">
                <div class="hp-wire-side is-in">
                    <p class="hp-wire-cap" id="hp-wire-in"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['swap'] !!}</svg>Calendars <span>sync both ways</span></p>
                    <ul class="hp-plugs" aria-labelledby="hp-wire-in">
                        @foreach ($hpPlugs['in'] as $plug)
                            <li>
                                <a href="{{ $plug['href'] }}" class="hp-plug">
                                    @include('marketing.partials.integration-logo', ['name' => $plug['name'], 'class' => 'hp-plug-logo'])
                                    <span>{{ $plug['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="hp-hub" aria-hidden="true">
                    <span class="hp-wire-mark is-in"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['swap'] !!}</svg></span>
                    <span class="hp-avatar" data-cast="initial">B</span>
                    <strong data-cast="venue">The Blue Note</strong>
                    <span class="hp-hub-url"><span data-cast="slug">blue-note</span><wbr>{{ $claimSuffix }}</span>
                    <span class="hp-hub-row">
                        <span class="hp-tile"><b>{{ $wkSat->format('M') }}</b><i>{{ $wkSat->format('j') }}</i></span>
                        <span><b data-cast="event">Jazz Night</b><i data-cast="time">8:00 PM</i></span>
                    </span>
                    <span class="hp-wire-mark is-out"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor">{!! $hpIcon['arrow'] !!}</svg></span>
                </div>
                <div class="hp-wire-side is-out">
                    <p class="hp-wire-cap" id="hp-wire-out"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">{!! $hpIcon['arrow'] !!}</svg>Payments <span>straight to you</span></p>
                    <ul class="hp-plugs" aria-labelledby="hp-wire-out">
                        @foreach ($hpPlugs['out'] as $plug)
                            <li>
                                <a href="{{ $plug['href'] }}" class="hp-plug">
                                    @include('marketing.partials.integration-logo', ['name' => $plug['name'], 'class' => 'hp-plug-logo'])
                                    <span>{{ $plug['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 9. FAQ                                                       -->
    <!-- ============================================================ -->
    @php
        $homeFaqs = [
            // Tiers verified in code, not in FEATURES.md: a ticket that carries a price needs
            // Pro or Enterprise, so "ticketing" is a paid feature again. Free registration and
            // ticket types priced at zero stay unlimited on every tier, which is why the free
            // claims here are written about registration rather than about selling.
            // TicketController::scan()/scanned() have no plan check, so scanning at the door is
            // free too. Add-ons, promo codes and the ticket waitlist ARE Pro (EventRepo::saveEvent()
            // $ticketExtrasAllowed scrub, and the ticket branch of WaitlistController::join()),
            // so they are named as what Pro adds on top. The gateways and refunds are named as Pro
            // too, because Event::canSellPaidTickets() is what makes them reachable: on Free there
            // is nothing to settle and nothing to reverse. The payments layer itself carries no
            // isPro() (none under app/Services/Payments/, none in SaleRefundService), so a
            // downgraded schedule can still refund what it already took - see docs/FEATURES.md.
            // The interest list (EventInterestController) carries no plan check either. CalDAV has no inbound
            // delete sync - applyInboundDeletion() is called only by the Google and Microsoft
            // services - so the deletion choice is stated for those two only.
            ['q' => 'Is Event Schedule free?', 'a' => 'Yes, Event Schedule is free to use with unlimited events, unlimited schedules and unlimited free registration. Pro ('.$hpProMonthlyText.' a month) and Enterprise plans add paid ticket sales, event boosting, custom branding, and AI image generation.'],
            ['q' => 'Can I sell tickets with Event Schedule?', 'a' => 'Yes, with zero platform fees. '.$hpPricedTicketNote.' Create as many ticket types as you need and scan the QR code on every ticket at the door, on any plan. Pro also adds extras like parking or merchandise, promo codes and a waitlist for sold-out tickets.'],
            // Nothing is added at checkout: TicketFees and the calculator above work from the price
            // the organizer sets, with the processor's fee coming out of it.
            ['q' => 'Do my buyers pay extra fees?', 'a' => 'No. Event Schedule adds no fee at checkout, so your buyers pay the price you set. Your payment provider takes its own processing fee out of the payment, as it would anywhere, and the rest lands in your account.'],
            ['q' => 'Can people get notified when tickets go on sale?', 'a' => 'Yes, on every plan. Switch on the "Notify me" card and, until tickets go on sale, an event page offers "Tell me when tickets go on sale". A visitor leaves an email address, with no account, and gets one email when tickets go on sale, one if it is cancelled, a reminder shortly before it starts, and any notice you choose to send if the date or venue changes. Every email has a one-click unsubscribe, and the event editor shows you how many people are waiting.'],
            ['q' => 'How do I get paid?', 'a' => 'Straight into your own account. You connect your Stripe or PayPal account and payments land there directly, so we never hold your money and never take a cut. Payfast (for events priced in South African rand), Razorpay (for events priced in Indian rupees), Invoice Ninja, a payment link of your own and cash at the door work too. Taking money for a ticket is the Pro plan, and it opens all seven.'],
            // The Eventbrite import is Pro (EventbriteController, docs/FEATURES.md). No figure for
            // Eventbrite's own fee here: the calculator above prints it from TicketFees.
            ['q' => 'How is Event Schedule different from Eventbrite?', 'a' => 'Eventbrite adds its own fee to every paid ticket. Event Schedule takes no platform fee, and payments go straight to your own Stripe or PayPal account. Your events live on a calendar of your own that people can follow, with newsletters and appointment booking built in, and the code is open source, so you can run it on your own server. On Pro you can bring your events over from Eventbrite with the built-in import.'],
            ['q' => 'Can I refund a ticket?', 'a' => 'Yes, in full or in part, from the Sales page. Refunds come with paid ticketing on Pro, because that is where the money is taken in the first place. Refund a Stripe, PayPal or Razorpay sale and the money goes back to the buyer through that provider. A partial refund leaves the tickets valid, and a full refund puts them back on sale. A sale paid any other way, cash included, can be marked as refunded so your records match.'],
            ['q' => 'Does Event Schedule sync with my calendar?', 'a' => 'Yes. '.(outlook_sync_enabled() ? 'Google Calendar and Microsoft 365 both sync' : 'Google Calendar syncs').' two ways, with webhook updates so a change made in either place shows up in the other, and you choose whether an event deleted there is kept, marked cancelled or deleted here. Any CalDAV server works as well. Guests can add a single event to Apple, Google or Outlook from the event page, or subscribe to your whole schedule as a live calendar feed that updates itself when a date changes.'],
            ['q' => 'Can I use my own domain?', 'a' => 'Yes. Every schedule gets a free subdomain such as yourname.eventschedule.com, and Enterprise schedules can serve the whole guest portal from a domain you own, with the certificate issued automatically. Selfhosted installs run on your own domain from day one.'],
            // Backup & restore is on every plan; the sales CSV is Pro (docs/FEATURES.md).
            ['q' => 'Can I selfhost Event Schedule?', 'a' => 'Yes, Event Schedule is 100% open source. Selfhost it on your own server for full control over your data and every paid feature is included, or use the hosted platform at eventschedule.com. Either way your data stays yours: back up a schedule with its events and images on any plan, and restore it on another install.'],
            ['q' => 'Who is Event Schedule for?', 'a' => 'Anyone who keeps a schedule other people need to see: musicians, DJs, comedians, venues, bars, theaters, galleries, studios, markets, libraries and the curators who list them all in one place.'],
            // EventRepo::saveEvent() creates a Role for a typed-in act or venue; RoleController
            // renders it through role/show-guest-unclaimed (noindex) until AccountClaims::claimSchedule(),
            // which needs a verified email or phone matching the row (userHoldsContactFor()), and
            // preserveExistingListers() keeps the schedules that listed them.
            ['q' => 'Do the performers and venues I list need an account?', 'a' => 'No. Name a performer or venue who is not on Event Schedule and the event page still shows them, and they get a page of their own that says who created it and that they have not claimed it yet. It stays out of search engines until they claim it by signing in with the email address or phone number you entered for them, and the schedules that already list them keep listing them.'],
        ];
    @endphp
    <section class="hp-sec">
        <div class="hp-wrap">
            <div class="hp-faq-grid">
                <div class="hp-head">
                    <span class="hp-kicker" data-reveal>Before you ask</span>
                    <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">
                        Frequently asked questions
                    </h2>
                    <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                        Everything you need to know about sharing your events and selling tickets with Event Schedule.
                    </p>
                </div>
                <div data-reveal-group="60">
                    @foreach ($homeFaqs as $faq)
                        {{-- The one about selling stands open: it is the answer that says what a
                             priced ticket needs. --}}
                        <details name="faq" data-reveal class="hp-faq" @if ($loop->index === 1) open @endif>
                            <summary>
                                <h3>{{ $faq['q'] }}</h3>
                                <i aria-hidden="true"></i>
                            </summary>
                            <p class="faq-answer">{{ $faq['a'] }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    </div>

    <!-- ============================================================ -->
    <!-- 10. Finale: claim your name                                  -->
    <!-- ============================================================ -->
    <section id="claim" class="hp-sec" style="padding-top: 0;">
        <div class="hp-wrap">
            <div class="hp-finale" data-reveal="panel">
                <div class="hp-finale-wall">
                    @foreach (array_slice($wallCards, 0, 8) as $finaleCard)
                        <img src="{{ $finaleCard['img'] }}" alt="" width="208" height="277" loading="lazy" decoding="async">
                    @endforeach
                </div>
                <div class="hp-finale-poster">
                <div class="hp-mine is-large" data-claim-poster aria-hidden="true">
                    <span class="hp-mine-top"><i>On the wall</i><i>This week</i></span>
                    <strong data-claim-name="title">Your name</strong>
                    <span class="hp-mine-foot" data-claim-name="url">your-name{{ $claimSuffix }}</span>
                </div>
                </div>
                <div class="hp-finale-copy">
                {{-- The outcome, not the step: "Ready to share your schedule?" was the page's old
                     "share" headline. "Event", not "show": the line-up above names yoga studios
                     and food trucks too. --}}
                <h2 class="hp-h2">
                    Your next event, <span class="hp-ink-grad">on sale today.</span>
                </h2>
                <p class="hp-lead">
                    Create your event page, sell tickets with zero platform fees, and email your audience directly. All in one free platform.
                </p>

                <div class="hp-claimrow">
                    <label for="es-claim-input" class="sr-only">Your schedule name</label>
                    <div dir="ltr" class="es-claim hp-claim">
                        <input id="es-claim-input" type="text" placeholder="your-name" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="30">
                        <span class="hp-claim-suffix">{{ $claimSuffix }}</span>
                    </div>
                    <a href="{{ app_url('/sign_up') }}" class="hp-btn hp-btn-primary">Claim it free {!! $hpArrow !!}</a>
                </div>

                <p class="hp-finale-foot">No credit card. Zero platform fees.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- The phone's way in, wherever the reader is: a bar at the foot of the screen with the one
         button, from the moment the hero's claim box has scrolled away until the finale's comes
         into view. A button and no field: a field fixed to the foot of the screen jumps when a
         phone's keyboard opens. It carries data-claim-link, so a name typed in the hero rides
         along and the label becomes "Claim <name>". Signed-in visitors never see it (the page is
         edge-cached for them too, so the layout hides .es-auth-guest). --}}
    <div class="hp-dock es-auth-guest" data-hp-dock>
        <a href="{{ app_url('/sign_up') }}" class="hp-btn hp-btn-primary" data-claim-link><span data-claim-label="Claim it free">Claim it free</span> {!! $hpArrow !!}</a>
        <span class="hp-dock-note">No credit card.<br>Zero platform fees.</span>
    </div>

    {{-- Three more behaviours, on phones mostly.

         1. The dock above shows and hides. While it is up it lifts what shares the foot of the
            screen: the cookie notice (hp-dock-on), the accessibility widget (the layout's own
            es-a11y-cta-offset and --es-a11y-cta-clearance, as the event page's buy bar does) and
            the support chat launcher, which reads the same two. It steps aside while a field or
            a slider is in use, so it never sits over the thumb or a keyboard.
         2. "More event management features" folds its list to six where it is a list (a phone, or
            no pointer), with a button for the rest. Without this script all twelve show.
         3. The calculator's footnote folds to two lines on a phone, with a button that opens it.
            The component is shared with /compare and is not changed: its last paragraph is found
            by its place. --}}
    <script {!! nonce_attr() !!}>
        (function () {
            var root = document.documentElement;

            var dock = document.querySelector('[data-hp-dock]');
            var claim = document.querySelector('#top .hp-claimwrap');
            if (dock && claim && 'IntersectionObserver' in window) {
                var phone = window.matchMedia('(max-width: 767px)');
                var past = false;
                var ends = [];
                var field = null;
                var up = false;
                var measure = function () {
                    var h = Math.ceil(dock.getBoundingClientRect().height);
                    root.style.setProperty('--hp-dock-h', h + 'px');
                    root.style.setProperty('--es-a11y-cta-clearance', h + 'px');
                };
                {{-- A field counts while it is focused AND on screen: a phone's Back closes the
                     keyboard and leaves the focus where it was, and the dock must come back once
                     that field has scrolled away. --}}
                var inUse = function () {
                    if (!field || document.activeElement !== field) {
                        return false;
                    }
                    var r = field.getBoundingClientRect();
                    return r.bottom > 0 && r.top < window.innerHeight;
                };
                var update = function () {
                    var busy = inUse();
                    {{-- Signed-in visitors are served this page too, with the dock hidden by the
                         layout (.es-auth-guest): then nothing may be lifted for it. --}}
                    var on = phone.matches && past && ends.length === 0 && !busy && getComputedStyle(dock).display !== 'none';
                    if (on === up) {
                        return;
                    }
                    up = on;
                    dock.classList.toggle('is-on', on);
                    root.classList.toggle('hp-dock-on', on);
                    if (on) {
                        measure();
                        root.classList.add('es-a11y-cta-offset');
                    } else {
                        root.classList.remove('es-a11y-cta-offset');
                    }
                };
                new IntersectionObserver(function (entries) {
                    var e = entries[entries.length - 1];
                    past = !e.isIntersecting && e.boundingClientRect.top < 0;
                    update();
                }).observe(claim);
                var endObserver = new IntersectionObserver(function (entries) {
                    entries.forEach(function (e) {
                        var at = ends.indexOf(e.target);
                        if (e.isIntersecting && at === -1) {
                            ends.push(e.target);
                        } else if (!e.isIntersecting && at !== -1) {
                            ends.splice(at, 1);
                        }
                    });
                    update();
                });
                [document.getElementById('claim'), document.querySelector('footer')].forEach(function (el) {
                    if (el) {
                        endObserver.observe(el);
                    }
                });
                var focus = function () {
                    var el = document.activeElement;
                    field = el && el !== document.body && !dock.contains(el) && el.matches && el.matches('input, textarea, select') ? el : null;
                    update();
                };
                document.addEventListener('focusin', focus);
                document.addEventListener('focusout', function () { setTimeout(focus, 0); });
                var queued = false;
                window.addEventListener('scroll', function () {
                    if (!field || queued) {
                        return;
                    }
                    queued = true;
                    requestAnimationFrame(function () { queued = false; update(); });
                }, { passive: true });
                window.addEventListener('resize', function () {
                    update();
                    if (up) {
                        measure();
                    }
                });
                if (phone.addEventListener) {
                    phone.addEventListener('change', update);
                }
            }

            var bill = document.querySelector('[data-bill]');
            var more = document.querySelector('[data-bill-more]');
            if (bill && more) {
                bill.classList.add('is-folded');
                more.hidden = false;
                more.addEventListener('click', function () {
                    bill.classList.remove('is-folded');
                    more.setAttribute('aria-expanded', 'true');
                    more.hidden = true;
                    var next = bill.querySelector('li[data-fold] a');
                    if (next) {
                        next.focus({ preventScroll: true });
                    }
                });
            }

            var calc = document.querySelector('#hp .hp-calc > div:last-child');
            var paras = calc ? calc.querySelectorAll(':scope > p') : [];
            var note = paras.length > 1 ? paras[paras.length - 1] : null;
            if (note) {
                note.id = 'hp-calc-note';
                note.classList.add('hp-calc-note', 'is-folded');
                var open = document.createElement('button');
                open.type = 'button';
                open.className = 'hp-calc-note-open';
                open.textContent = 'How we worked these out';
                open.setAttribute('aria-controls', 'hp-calc-note');
                open.setAttribute('aria-expanded', 'false');
                open.addEventListener('click', function () {
                    note.classList.remove('is-folded');
                    open.setAttribute('aria-expanded', 'true');
                    open.hidden = true;
                });
                note.insertAdjacentElement('afterend', open);
            }
        })();
    </script>

    {{-- The page's own behaviours, each small.

         1. Two lights move over the poster wall, and the posters under them come up in colour
            (.is-lit). The lights keep to the part of the hero that is on screen, so there is
            always something lit while a wall can be seen, and a pointer takes them over for a
            couple of seconds whenever it moves: one light under it, its twin opposite on the
            other wall. The work is done a few times a second, never per frame, only while the
            wall is on screen (it is not drawn at all below a laptop's width) and the tab is in
            front, with every measurement read before anything is changed. With motion turned
            off the lights stand still and are placed once.
         2. A name typed in either claim box is seen to land: the browser bar of the showreel
            repeats it, the visitor's poster on the wall (and the large one in the finale) takes
            it, and so do the mock-ups that say whose schedule this is (data-cast="venue" and its
            address). Cleared, they go back to the cast that is showing.
         2b. The switch above the three acts re-casts the mock-ups (data-cast) from the list the server
            printed: a jazz club, a comedy night, a yoga studio, a street festival. Names, times
            and the poster's picture only.
         3. The two sliders above the fee calculator write into the calculator's own number
            fields, which do the sums.
         4. The cards of the pinned events rail grow a little as they pass the middle of the window.
         5. The finale throws confetti once. It is drawn without canvas-confetti's worker, which
            the worker-src policy refuses in silence. --}}
    <script {!! nonce_attr() !!}>
        (function () {
            var hero = document.getElementById('top');
            var wall = hero ? hero.querySelector('.es-wall') : null;
            if (wall && 'IntersectionObserver' in window) {
                var cards = Array.prototype.slice.call(wall.querySelectorAll('.es-wall-card'));
                var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                var pointer = null;
                var timer = null;
                var placed = false;
                if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
                    hero.addEventListener('pointermove', function (e) {
                        pointer = { x: e.clientX, y: e.clientY, at: Date.now() };
                    });
                }
                var light = function () {
                    var led = pointer && Date.now() - pointer.at < 2500;
                    if (document.hidden || (still && placed && !led)) {
                        return;
                    }
                    placed = true;
                    var box = hero.getBoundingClientRect();
                    var top = Math.max(box.top, 0);
                    var tall = Math.max(0, Math.min(box.bottom, window.innerHeight) - top);
                    var lights;
                    if (led) {
                        lights = [[pointer.x, pointer.y], [box.left + box.right - pointer.x, pointer.y]];
                    } else {
                        var t = still ? 0 : Date.now() / 1000;
                        lights = [
                            [box.left + box.width * (0.1 + 0.04 * Math.sin(t / 7)), top + tall * (0.42 + 0.3 * Math.sin(t / 5))],
                            [box.left + box.width * (0.9 - 0.04 * Math.cos(t / 6)), top + tall * (0.5 + 0.3 * Math.cos(t / 4.3))],
                        ];
                    }
                    var reach = 13 * (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16);
                    var lit = cards.map(function (card) {
                        var r = card.getBoundingClientRect();
                        return r.bottom > 0 && r.top < window.innerHeight && lights.some(function (at) {
                            var dx = Math.max(r.left - at[0], 0, at[0] - r.right);
                            var dy = Math.max(r.top - at[1], 0, at[1] - r.bottom);
                            return dx * dx + dy * dy < reach * reach;
                        });
                    });
                    cards.forEach(function (card, i) {
                        if (card.classList.contains('is-lit') !== lit[i]) {
                            card.classList.toggle('is-lit', lit[i]);
                        }
                    });
                };
                new IntersectionObserver(function (entries) {
                    var onScreen = entries[entries.length - 1].isIntersecting;
                    if (onScreen && !timer) {
                        light();
                        timer = setInterval(light, 160);
                    } else if (!onScreen && timer) {
                        clearInterval(timer);
                        timer = null;
                    }
                }).observe(wall);
            }

        })();
    </script>
    <script {!! nonce_attr() !!}>
        (function () {
            var echo = document.querySelector('[data-claim-echo]');
            var plain = echo ? echo.textContent : '';
            var posters = Array.prototype.slice.call(document.querySelectorAll('[data-claim-poster]'));
            var casts = @json($hpCasts);
            var castKey = 'jazz';
            var typed = '';
            var castEls = Array.prototype.slice.call(document.querySelectorAll('[data-cast]'));
            var castImgs = Array.prototype.slice.call(document.querySelectorAll('[data-cast-img]'));
            var castStage = document.querySelector('[data-cast-stage]');
            var castLabel = document.querySelector('[data-cast-label]');
            if (castLabel) {
                castLabel.parentElement.setAttribute('data-ready', '');
            }
            posters.forEach(function (poster) {
                poster.querySelectorAll('[data-claim-name]').forEach(function (el) { el.setAttribute('data-default', el.textContent); });
                // Pressing your poster puts the cursor in the box it is waiting on.
                poster.addEventListener('click', function () {
                    var box = document.getElementById(poster.getAttribute('data-claim-for') || (poster.closest('.hp-finale') ? 'es-claim-input' : 'es-claim-hero'));
                    if (box) {
                        box.focus();
                    }
                });
            });
            var titled = function (name) {
                return name.split('-').filter(Boolean).map(function (w) { return w.charAt(0).toUpperCase() + w.slice(1); }).join(' ');
            };
            var clip = function (text) {
                return text.length > 20 ? text.slice(0, 19) + '\u2026' : text;
            };
            var recast = function () {
                var cast = casts[castKey];
                var title = typed ? titled(typed) : cast.venue;
                // The mock-ups were drawn around a name the length of the cast's own.
                var shown = clip(title);
                castEls.forEach(function (el) {
                    var kind = el.getAttribute('data-cast');
                    var text = kind === 'venue' ? shown : (kind === 'slug' ? (typed ? clip(typed) : cast.slug) : (kind === 'initial' && typed ? title.charAt(0) : cast[kind]));
                    if (text !== undefined && el.textContent !== text) {
                        el.textContent = text;
                    }
                });
                if (castLabel) {
                    castLabel.textContent = typed ? 'See ' + title + ' as' : 'See it as';
                }
                castImgs.forEach(function (castImg) {
                    var plainPoster = !cast.img;
                    castImg.parentElement.classList.toggle('is-plain', plainPoster);
                    if (!plainPoster && castImg.getAttribute('src') !== cast.img) {
                        castImg.setAttribute('src', cast.img);
                    }
                });
            };
            document.addEventListener('click', function (e) {
                var pick = e.target && e.target.closest ? e.target.closest('[data-cast-pick]') : null;
                if (!pick) {
                    return;
                }
                castKey = pick.getAttribute('data-cast-pick');
                document.querySelectorAll('[data-cast-pick]').forEach(function (other) {
                    other.setAttribute('aria-pressed', other === pick ? 'true' : 'false');
                });
                recast();
                // The answer to the press, beside it: the show's poster is pasted up again.
                if (castStage) {
                    castStage.classList.remove('is-swap');
                    void castStage.offsetWidth;
                    castStage.classList.add('is-swap');
                }
            });
            document.addEventListener('input', function (e) {
                if (!e.target || !e.target.closest || !e.target.closest('.es-claim')) {
                    return;
                }
                // Cleaned as the shared script cleans it, which may not have started yet.
                var name = e.target.value.toLowerCase().replace(/['\u2019]/g, '').replace(/[^a-z0-9-]+/g, '-').replace(/-{2,}/g, '-').replace(/^-+|-+$/g, '').slice(0, 30);
                var words = name.split('-').filter(Boolean);
                var longest = words.reduce(function (n, w) { return Math.max(n, w.length); }, 0);
                typed = name;
                // A sign-up button away from the boxes says what it claims once there is a name to
                // say (beside a box the name is already on screen); a long one would break the
                // row, so past 20 letters the button keeps its own words.
                document.querySelectorAll('[data-claim-label]').forEach(function (label) {
                    label.textContent = name && name.length <= 20 ? 'Claim ' + name : label.getAttribute('data-claim-label');
                });
                if (echo) {
                    echo.textContent = name ? name + '.' + plain : plain;
                }
                posters.forEach(function (poster) {
                    poster.classList.toggle('is-named', !!name);
                    poster.style.setProperty('--fit', String(Math.max(0.45, Math.min(1, 6 / Math.max(longest, 1)))));
                    poster.querySelectorAll('[data-claim-name]').forEach(function (el) {
                        var kind = el.getAttribute('data-claim-name');
                        el.textContent = !name ? el.getAttribute('data-default') : (kind === 'title' ? titled(name) : name + '\u200B.' + plain);
                    });
                });
                recast();
            });

        })();
    </script>
    <script {!! nonce_attr() !!}>
        (function () {
            // The calculator is a shared component and its button is its own. Marked here, before
            // the shared script starts, so a name typed in a claim box rides it like the others.
            var calcStart = document.querySelector('.hp-calc a[href*="sign_up"]');
            if (calcStart) {
                calcStart.setAttribute('data-claim-link', '');
            }
            // The takings over the calculator: the two sliders multiplied, and nothing else.
            var feeCount = document.querySelector('[data-fee-n]');
            var feeEach = document.querySelector('[data-fee-p]');
            var feeGross = document.querySelector('[data-fee-gross]');
            var takings = function () {
                var sold = document.querySelector('[data-fee-range="tickets"]');
                var each = document.querySelector('[data-fee-range="price"]');
                if (!sold || !each || !feeCount || !feeEach || !feeGross) {
                    return;
                }
                var count = parseInt(sold.value, 10) || 0;
                var price = parseInt(each.value, 10) || 0;
                // Once a slider has been moved the numbers are no longer the jazz night's.
                var who = document.querySelector('[data-fee-who]');
                if (who && who.firstElementChild) {
                    who.textContent = 'Your show';
                }
                var grouped = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ','); };
                feeCount.textContent = grouped(count);
                feeEach.textContent = '$' + price;
                feeGross.textContent = '$' + grouped(count * price);
            };
            document.querySelectorAll('[data-fee-range]').forEach(function (range) {
                var kind = range.getAttribute('data-fee-range');
                var field = document.querySelector('.hp-calc [data-fee-input="' + kind + '"]');
                var out = document.querySelector('[data-fee-out="' + kind + '"]');
                if (!field) {
                    return;
                }
                // The sliders are shown only once they can do something.
                range.closest('.hp-keep').setAttribute('data-fee-ready', '');
                // A reload can hand the calculator's own field back a number the slider does not
                // show; the two start on the same one.
                field.value = range.value;
                range.addEventListener('input', function () {
                    field.value = range.value;
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                    takings();
                    if (out) {
                        out.textContent = (kind === 'price' ? '$' : '') + range.value;
                    }
                    if (kind === 'price') {
                        range.setAttribute('aria-valuetext', '$' + range.value);
                    }
                });
            });

            var rail = document.querySelector('.es-gallery .es-rail');
            var railPin = document.querySelector('.es-gallery .es-gallery-pin');
            if (rail && railPin && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                var shots = Array.prototype.slice.call(rail.querySelectorAll('.es-shot'));
                var turning = false;
                var railSeen = false;
                var turn = function () {
                    turning = false;
                    if (!railSeen || getComputedStyle(railPin).position !== 'sticky') {
                        return;
                    }
                    var mid = window.innerWidth / 2;
                    var places = shots.map(function (shot) {
                        var r = shot.getBoundingClientRect();
                        return Math.max(-1, Math.min(1, (r.left + r.width / 2 - mid) / mid));
                    });
                    shots.forEach(function (shot, i) {
                        shot.style.setProperty('--cs', (1.04 - Math.abs(places[i]) * 0.12).toFixed(3));
                    });
                };
                var askTurn = function () {
                    if (railSeen && !turning) {
                        turning = true;
                        requestAnimationFrame(turn);
                    }
                };
                new IntersectionObserver(function (entries) {
                    railSeen = entries[0].isIntersecting;
                    askTurn();
                }).observe(railPin);
                window.addEventListener('scroll', askTurn, { passive: true });
                window.addEventListener('resize', askTurn, { passive: true });
            }

            var finale = document.querySelector('.hp-finale');
            if (!finale || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }
            var seen = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting || !window.confetti || !window.confetti.create) {
                        return;
                    }
                    seen.disconnect();
                    var fire = window.confetti.create(null, { resize: true });
                    var colors = ['#4E81FA', '#0EA5E9', '#22D3EE', '#ffffff'];
                    fire({ particleCount: 80, angle: 60, spread: 60, startVelocity: 55, origin: { x: 0.06, y: 0.95 }, colors: colors, disableForReducedMotion: true });
                    fire({ particleCount: 80, angle: 120, spread: 60, startVelocity: 55, origin: { x: 0.94, y: 0.95 }, colors: colors, disableForReducedMotion: true });
                });
            }, { threshold: 0.5 });
            seen.observe(finale);
        })();
    </script>
    {{-- A platform admin's pills on the rail's cards, and the note left by the last one pressed.
         This page is the edge's one anonymous copy for everyone (docs/CACHING.md), so they are
         asked for after it loads, by a browser that holds es_signed_in (MarkSignedIn), from
         DiscoveryController::discoveryControls(), which answers an admin only. --}}
    <script {!! nonce_attr() !!}>
        (function () {
            if (!/(?:^|;\s*)es_signed_in=1(?:;|$)/.test(document.cookie) || !window.fetch) {
                return;
            }
            var cards = Array.prototype.slice.call(document.querySelectorAll('#discover [data-discovery-event]'));
            var ids = cards.map(function (card) { return card.getAttribute('data-discovery-event'); });
            fetch(@json(route('discovery.controls')) + '?events=' + encodeURIComponent(ids.join(',')), {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            }).then(function (response) {
                return response.status === 200 ? response.json() : null;
            }).then(function (data) {
                if (!data) {
                    return;
                }
                var slot = document.querySelector('#discover [data-discovery-notice]');
                if (slot && data.notice) {
                    slot.innerHTML = data.notice;
                    slot.hidden = false;
                }
                cards.forEach(function (card) {
                    var controls = data.cards && data.cards[card.getAttribute('data-discovery-event')];
                    if (!controls) {
                        return;
                    }
                    card.insertAdjacentHTML('beforeend', controls.html);
                    card.style.opacity = controls.dim ? '0.6' : '';
                });
            }).catch(function () {});
        })();
    </script>
    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
