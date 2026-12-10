<x-marketing-layout :hp="true">
    {{-- Written for the searches this page lost after the July 2026 redesign (Search Console,
         May-July against September-December 2026): "luma vs meetup", "eventbrite vs meetup",
         "eventzilla vs eventbrite", "luma events pricing", "eventbrite vs dice", "ticketleap vs
         ticket tailor". Until July every platform stood on the page as a visible card with its
         fee beside its name, and Meetup was in the title; the redesign moved them into a tab
         picker that showed one at a time. The fee table under the hero puts every name and fee
         back in view, and the match-ups answer the pairs people search for. It keeps its keyword
         (config/marketing_keywords.php) and the two pairs it still ranks for ("luma vs
         eventbrite", "eventbrite vs ticket tailor"). --}}
    <x-slot name="title">Compare Event Platforms: Luma vs Eventbrite vs Meetup & More</x-slot>
    <x-slot name="description">Luma vs Eventbrite, Eventbrite vs Ticket Tailor, Meetup, DICE and Eventzilla: every event platform's fees and pricing per ticket, side by side.</x-slot>
    <x-slot name="breadcrumbTitle">Compare</x-slot>

    @php
        // The two match-ups between OTHER platforms that people search this page for ("luma vs
        // eventbrite", "eventbrite vs ticket tailor"). Every figure is worked from TicketFees, the
        // same rates /ticket-fee-calculator reads, per ticket, one ticket per order, fees absorbed.
        // Ticket prices avoid our own plan amounts so no line reads like a plan price.
        $stripeRate = $rates['stripe'];
        $lumaFree = array_merge(['name' => 'Luma'], $rates['luma']['plans'][0]);
        $lumaPlusMonthly = (float) $rates['luma']['plans'][1]['monthly'];
        $usd = fn (float $amount) => '$'.number_format($amount, 2);
        $usdWhole = fn (float $amount) => '$'.number_format($amount, 0);
        // What a platform's own fee is on one ticket, without the card processing.
        $platformFee = fn (array $rate, float $price) => \App\Services\Marketing\TicketFees::costOf(
            array_merge($rate, ['stripe' => false, 'processing' => 0]), $stripeRate, 1, $price
        );
        // Everything taken from one ticket: the platform's fee plus processing (its own, or Stripe's).
        $allIn = fn (array $rate, float $price) => \App\Services\Marketing\TicketFees::costOf($rate, $stripeRate, 1, $price);
        $matchupPrices = [10, 25, 75];
        $esPerTicket = fn (float $price) => \App\Services\Marketing\TicketFees::costOf(['name' => 'Event Schedule'], $stripeRate, 1, $price);

        // Where Luma's free plan (a share of the price, plus Stripe) stops being cheaper per ticket
        // than Eventbrite (a share plus a fixed fee, plus its own processing). Null if the rates
        // ever change so that one is cheaper at every price.
        $eb = $rates['eventbrite'];
        $lumaSlope = (float) $lumaFree['percent'] + (float) $stripeRate['percent'];
        $ebSlope = (float) $eb['percent'] + (float) ($eb['processing'] ?? 0);
        $lumaEbCrossover = $lumaSlope > $ebSlope
            ? ((float) $eb['fixed'] - (float) $stripeRate['fixed']) / ($lumaSlope - $ebSlope)
            : null;
        // Monthly paid-ticket revenue above which Luma Plus costs less than the free plan's share.
        $lumaPlusBreakEven = $lumaPlusMonthly / (float) $lumaFree['percent'];

        $tt = $rates['ticket-tailor'];
        $ttBand = trim(str_replace(['per ticket', '(not re-checked)'], '', $tt['label']));

        $matchupTables = [
            'luma-vs-eventbrite' => [
                ['name' => 'Luma, free plan', 'note' => (int) round($lumaFree['percent'] * 100).'% of the price, plus Stripe', 'fee' => $lumaFree],
                ['name' => 'Luma Plus', 'note' => 'No per-ticket fee, '.$usdWhole($lumaPlusMonthly).' a month billed annually, plus Stripe', 'fee' => ['name' => 'Luma Plus'], 'monthly' => $lumaPlusMonthly],
                ['name' => 'Eventbrite', 'note' => $eb['label'], 'fee' => $eb],
            ],
            'eventbrite-vs-ticket-tailor' => [
                ['name' => 'Eventbrite', 'note' => $eb['label'], 'fee' => $eb],
                ['name' => 'Ticket Tailor', 'note' => 'The middle of '.$ttBand.' per ticket, plus Stripe', 'fee' => $tt],
            ],
        ];

        // TicketLeap set beside Ticket Tailor, for "ticketleap vs ticket tailor".
        $tl = $rates['ticketleap'];
        $matchupTables['eventbrite-vs-ticket-tailor'][] = ['name' => 'TicketLeap', 'note' => $tl['label'], 'fee' => $tl];

        // One competitor's line from the head-to-head data (ComparisonData, re-checked against each
        // platform's own pages), so a sentence here never restates a fee of its own.
        $fact = fn (string $slug, string $feature) => collect($headToHead[$slug]['rows'] ?? [])->firstWhere('feature', $feature)['theirs'] ?? null;

        // Both the visible FAQ and its JSON-LD read this one array, so the two
        // can no longer drift. Questions the match-up sections do not already
        // answer, from the same rates as the tables.
        $compareFaqs = [
            [
                'q' => 'Is Luma free, and what are Luma\'s ticket fees?',
                'a' => 'Luma is free to use, and free events cost nothing. On paid tickets its free plan takes '.(int) round($lumaFree['percent'] * 100).'% of each one, and Stripe\'s card fee comes on top. Luma Plus costs '.$usdWhole($lumaPlusMonthly).' a month, billed annually, and takes no share of tickets, so it comes out cheaper than the free plan when your ticket sales pass about '.$usdWhole($lumaPlusBreakEven).' of tickets a month. On a '.$usdWhole(25).' ticket, Luma\'s free plan and Stripe take '.$usd($allIn($lumaFree, 25)).' between them, and Eventbrite takes '.$usd($allIn($eb, 25)).' including its own processing.'
                    .($lumaEbCrossover ? ' Eventbrite\'s fee is partly fixed, so above about '.$usdWhole(ceil($lumaEbCrossover)).' a ticket it becomes the cheaper of the two.' : ''),
            ],
            [
                'q' => 'Does Luma or another event platform work better for paid ticketed events?',
                'a' => 'Luma sells tickets, but its free plan takes '.(int) round($lumaFree['percent'] * 100).'% of each one, and removing that costs '.$usdWhole($lumaPlusMonthly).' a month on Plus, billed annually. A platform priced for ticketing usually costs less: Ticket Tailor charges a flat fee per ticket, and Event Schedule takes no platform fee on any plan, so the only deduction is Stripe\'s or PayPal\'s own ('.$usd($esPerTicket(25)).' on a '.$usdWhole(25).' ticket with Stripe) and a priced ticket needs Pro at '.plan_price($rates['eventschedule']['monthly']).'/mo. Eventbrite costs the most at ordinary prices, and is the one that brings buyers through its marketplace.',
            ],
            [
                'q' => 'Does Event Schedule really charge no platform fees?',
                'a' => 'Correct. We never take a percentage of your ticket sales on any plan. You pay your payment processor directly, and on Stripe that is '.str_replace(' per ticket', ' a payment', $rates['stripe']['label']).' in the US. Money from ticket sales goes straight to your own Stripe or PayPal account, not through us.',
            ],
        ];
    @endphp

    <x-slot name="structuredData">
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {
        "@context": "https://schema.org",
        "@type": "CollectionPage",
        "@id": "{{ config('app.url') }}/compare#page",
        "name": "Compare Event Schedule with {{ count($headToHead) }} event platforms",
        "url": "{{ config('app.url') }}/compare",
        "description": {!! \App\Services\Marketing\SeoUtils::jsonLd('Feature-by-feature comparisons of Event Schedule against '.count($headToHead).' event and ticketing platforms, with a fee calculator using published rates.') !!},
        "mainEntity": {
            "@type": "ItemList",
            "name": "Event platform comparisons",
            "numberOfItems": {{ count($headToHead) }},
            "itemListElement": [
                @foreach ($headToHead as $slug => $c)
                {
                    "@type": "ListItem",
                    "position": {{ $loop->iteration }},
                    "name": {!! \App\Services\Marketing\SeoUtils::jsonLd('Event Schedule vs '.$c['name']) !!},
                    "url": "{{ $c['route'] ? route($c['route']) : route('marketing.compare').'#vs-'.$slug }}"
                }@if (! $loop->last),@endif
                @endforeach
            ]
        },
        "about": {
            "@id": "{{ \App\Services\Marketing\SeoUtils::siteUrl() }}/#software"
        }
    }
    </script>
    </x-slot>
    <x-seo.faq-schema :items="$compareFaqs" />

    <style {!! nonce_attr() !!}>
        /* ==============================================================
           /compare page theme: "Head to Head".

           There are no competitor logos in this repo and none will be
           added (trademarks, and the no-new-asset rule), so the page's
           identity is typographic: the `vs` mark, set in the accent
           gradient, in the hero and between the two names of every
           match-up. A type device, not decoration - nothing
           here animates on its own.

           Colour rules:
             blue/sky/cyan = the page accent, and our side of every
                             comparison.
             rose          = money that leaves your pocket, and NOTHING
                             else. Only competitor fees are rose, so the
                             cost argument reads at a glance instead of
                             hiding inside neutral table cells.
             emerald       = what you keep, matching /pricing.

           The matrix's emerald tick / grey cross verdict glyphs are
           semantic data and are left alone.

           Shared es-* primitives live in marketing.css; everything below
           is page-exclusive.
           ============================================================== */

        /* Page accent gradient (blue to sky to cyan). The light-mode stops are the
           darkened set .text-gradient-docs already uses: the old #0ea5e9/#06b6d4
           end measured 2.77 and 2.43 on white and failed AA for large text, which
           needs 3:1. Dark mode keeps the bright stops, which measure 7.5 and up on
           the near-black ground. */
        .text-gradient-compare {
            background: linear-gradient(135deg, #2563eb 0%, #0284c7 50%, #0e7490 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .dark .text-gradient-compare,
        .es-finale-panel .text-gradient-compare,
        .es-band-dark .text-gradient-compare {
            background: linear-gradient(135deg, #60a5fa 0%, #38bdf8 50%, #22d3ee 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Money rule: every figure that leaves your pocket is rose */
        .es-cost { color: #e11d48; }
        .dark .es-cost, .es-band-dark .es-cost { color: #fb7185; }
        .es-keep { color: #047857; }
        .dark .es-keep, .es-band-dark .es-keep { color: #6ee7b7; }

        /* The savings odometer is a "what you keep" figure, so its digits are
           emerald. The shared es-od strip hardcodes the brand-blue gradient on
           each digit, and background-image (not the `background` shorthand) is
           required here: the shorthand resets background-clip to border-box,
           which un-clips the digits while -webkit-text-fill-color: transparent
           stays set, rendering each one as a solid block. */
        .es-od-strip span {
            background-image: linear-gradient(135deg, #059669 0%, #10b981 50%, #0d9488 100%);
        }
        .dark .es-od-strip span {
            background-image: linear-gradient(135deg, #6ee7b7 0%, #34d399 50%, #2dd4bf 100%);
        }

        /* The signature: a typographic vs mark. It also appears at 14px inside the
           "full comparison" link, so every light-mode stop has to clear 4.5:1 on
           white, not the 3:1 large-text bar - hence a darker middle stop than the
           heading gradient above. */
        .es-vs {
            font-weight: 900;
            font-style: italic;
            letter-spacing: -0.03em;
            background: linear-gradient(135deg, #2563eb 0%, #0369a1 50%, #0e7490 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .dark .es-vs, .es-band-dark .es-vs {
            background: linear-gradient(135deg, #60a5fa 0%, #38bdf8 50%, #22d3ee 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        {{-- The full matrix --}}
        .compare-table-wrapper {
            /* Containing block for the .sr-only cell labels inside the table:
               absolutely positioned, they otherwise escape to the page and
               widen it by however far right their static position fell. */
            position: relative;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .compare-table-wrapper::-webkit-scrollbar { height: 6px; }
        .compare-table-wrapper::-webkit-scrollbar-track { background: transparent; }
        .compare-table-wrapper::-webkit-scrollbar-thumb {
            background: rgba(156, 163, 175, 0.5);
            border-radius: 3px;
        }
        .compare-table th:first-child,
        .compare-table td:first-child {
            position: sticky;
            left: 0;
            z-index: 10;
            background: white;
        }
        .dark .compare-table th:first-child,
        .dark .compare-table td:first-child { background: #0f0f14; }
        .compare-table .section-header td { background: rgb(249 250 251); }
        .dark .compare-table .section-header td { background: #17171c; }

        @media (max-width: 1279px) {
            /* Below xl the table cannot fit, so it scrolls inside its wrapper
               and the header sticks to the wrapper. */
            .compare-table-wrapper { max-height: 75vh; overflow: auto; }
            .compare-table thead th {
                position: sticky;
                top: 0;
                z-index: 20;
                background: white;
            }
            .dark .compare-table thead th { background: #0f0f14; }
            .compare-table thead th:nth-child(2),
            .compare-table td:nth-child(2) { background: #eff6ff; }
            .dark .compare-table thead th:nth-child(2),
            .dark .compare-table td:nth-child(2) { background: #12121a; }
            .compare-table thead th:first-child { z-index: 30; }
        }

        @media (min-width: 1280px) {
            /* At xl the table fits inside max-w-7xl, so the scroll container
               is dropped entirely. That matters: `overflow-x: auto` makes an
               element a scroll container on BOTH axes, so a sticky thead
               inside it would anchor to a box that never scrolls vertically
               and would never actually stick. With the container gone the
               header sticks to the page instead, below the site header. */
            .compare-table-wrapper { overflow: visible; max-height: none; }
            .compare-table thead th {
                position: sticky;
                top: 4rem;
                z-index: 20;
                background: white;
            }
            .dark .compare-table thead th { background: #0f0f14; }
            .compare-table thead th:nth-child(2) { background: #eff6ff; }
            .dark .compare-table thead th:nth-child(2) { background: #12121a; }
        }

        /* The hero used to carry a pulsing row of check/cross verdict marks
           along its bottom edge. Removed by request - the pulsing read as
           distracting. Do not reintroduce it. */
    </style>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <!-- ============================================================ -->
    <!-- Hero                                                        -->
    <!-- ============================================================ -->
    {{-- Deliberately short. /pricing runs a 46svh hero because "on a pricing
         page the cards are the CTA"; the same holds here - someone arriving
         from a search for "eventbrite alternative" wants the comparison, not
         a screenful of hero. --}}
    <section id="top" class="es-hero relative flex min-h-[calc(58svh-4rem)] items-center overflow-hidden bg-white py-16 dark:bg-[#0a0a0f] noise">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 25% 70%, rgba(37, 99, 235, 0.3), rgba(37, 99, 235, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 75% 32%, rgba(14, 165, 233, 0.26), rgba(14, 165, 233, 0) 65%);"></div>
            <div class="es-aurora es-aurora-3" style="background: radial-gradient(circle at 50% 50%, rgba(6, 182, 212, 0.14), rgba(6, 182, 212, 0) 60%);"></div>
            <div class="es-rays absolute inset-0"></div>
            <div class="absolute inset-0 grid-pattern"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-5xl px-4 text-center sm:px-6 lg:px-8">
            <h1 class="es-balance mb-6 text-[2.6rem] font-black leading-[1.05] tracking-tight text-gray-900 dark:text-white sm:text-6xl lg:text-7xl">
                <x-marketing.hero-eyebrow class="es-fade-up es-d-1 inline-flex items-center gap-3 rounded-full glass px-5 py-2.5 mb-6">
                    <svg aria-hidden="true" class="h-5 w-5 text-blue-500 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    <span class="text-sm font-medium tracking-wide text-gray-600 dark:text-gray-300">Compare event platforms, all {{ count($headToHead) }}</span>
                </x-marketing.hero-eyebrow>
                <span class="es-mask"><span class="es-mask-line">Luma <span class="es-vs">vs</span> Eventbrite <span class="es-vs">vs</span> Meetup</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="text-gradient-compare">and {{ count($headToHead) - 3 }} more, fees included</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 mx-auto mb-8 max-w-3xl text-lg text-gray-500 dark:text-gray-400 sm:text-xl">
                No platform is the best for everyone. Eventbrite, Meetup and DICE come with an audience of their own and charge for it in fees or a subscription; Luma suits a community that already follows you; Ticket Tailor, Eventzilla and TicketLeap sell tickets without a marketplace. Here is what each one charges, the match-ups people ask about, and where Event Schedule fits: no platform fee on any plan.
            </p>

            <div class="es-fade-up es-d-3 flex flex-col items-center justify-center gap-4 sm:flex-row">
                <a href="#head-to-head" class="group inline-flex items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-blue-600 to-sky-600 px-8 py-4 text-lg font-semibold text-white shadow-lg shadow-blue-500/25 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:shadow-2xl hover:shadow-blue-500/40">
                    Compare your platform
                    <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-y-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </a>
                <a href="{{ app_url('/sign_up?intent=sell') }}" class="inline-flex items-center justify-center gap-2 rounded-2xl glass px-7 py-4 text-lg font-semibold text-gray-800 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg dark:text-white">
                    Start for free
                </a>
            </div>

            {{-- For the visitor who searched a match-up between two other platforms: the answer is
                 lower down, and this says so before they decide the page is not for them. --}}
            <nav class="es-fade-up es-d-3 mt-8 flex flex-wrap items-center justify-center gap-x-2 gap-y-2 text-sm" aria-label="Platform match-ups on this page">
                <span class="text-gray-500 dark:text-gray-400">Comparing two others?</span>
                @foreach ([['luma-vs-eventbrite', 'Luma vs Eventbrite'], ['eventbrite-vs-ticket-tailor', 'Eventbrite vs Ticket Tailor'], ['meetup-vs-eventbrite', 'Meetup vs Eventbrite vs Luma'], ['eventbrite-vs-dice', 'Eventbrite vs DICE'], ['eventzilla-vs-eventbrite', 'Eventzilla vs Eventbrite']] as [$jump, $jumpLabel])
                    <a href="#{{ $jump }}" class="rounded-lg border border-gray-200 bg-white/70 px-3 py-1.5 font-semibold text-gray-700 transition-colors hover:border-blue-300 hover:text-blue-700 dark:border-white/10 dark:bg-white/[0.04] dark:text-gray-200 dark:hover:border-blue-400/40 dark:hover:text-blue-300">{{ $jumpLabel }}</a>
                @endforeach
            </nav>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- Every platform's fees, in one visible table                 -->
    <!-- ============================================================ -->
    {{-- Until July 2026 every platform was a visible card with its fee beside its name, and the
         page ranked for searches that name two of them ("luma vs meetup", "eventbrite vs
         eventzilla"). The redesign put them in a tab picker that showed one at a time, and those
         searches went. This is one table again, read from the same head-to-head rows the
         comparison pages use (ComparisonHub::headToHead()), so no fee is written twice. Event
         Schedule is the last row, not the first: this is a list of fees, not a ranking. --}}
    @php
        $ourPlan = $headToHead['eventbrite']['rows'][1]['ours'] ?? null;
    @endphp
    <section id="head-to-head" class="relative scroll-mt-24 overflow-hidden bg-gray-50 py-16 dark:bg-[#0f0f14] lg:py-24">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mb-8 text-center">
                <h2 class="es-balance text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-5xl" data-reveal>
                    Event platform fees and pricing, <span class="text-gradient-compare">side by side</span>
                </h2>
                <p class="mx-auto mt-4 max-w-2xl text-lg text-gray-500 dark:text-gray-400" data-reveal style="--reveal-delay: 0.1s;">
                    What each platform takes from a ticket, and what it charges by the month, from its own published pricing. Every name opens a full comparison.
                </p>
            </div>

            <div class="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/[0.04]" data-reveal="panel">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[40rem] text-sm">
                        <caption class="sr-only">Platform fees and paid plan prices of {{ count($headToHead) }} event platforms, and Event Schedule's</caption>
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase tracking-wider text-gray-500 dark:border-white/10 dark:text-gray-400">
                                <th scope="col" class="px-6 py-3 text-start font-semibold">Platform</th>
                                <th scope="col" class="px-4 py-3 text-start font-semibold">Fee on a paid ticket</th>
                                <th scope="col" class="px-4 py-3 text-start font-semibold">Plan price</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($headToHead as $slug => $c)
                                <tr>
                                    <th scope="row" class="px-6 py-3 text-start font-normal">
                                        @if ($c['route'])
                                            <a href="{{ route($c['route']) }}" class="font-semibold text-gray-900 hover:text-blue-700 hover:underline dark:text-white dark:hover:text-blue-300">{{ $c['name'] }}</a>
                                        @else
                                            <span id="vs-{{ $slug }}" class="font-semibold text-gray-900 dark:text-white">{{ $c['name'] }}</span>
                                        @endif
                                    </th>
                                    <td class="es-cost px-4 py-3">{{ $fact($slug, 'Platform fees') ?? 'See the comparison' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ $fact($slug, 'Paid plan price') ?? $fact($slug, 'Free plan') ?? 'See the comparison' }}</td>
                                </tr>
                            @endforeach
                            <tr class="bg-blue-50/60 dark:bg-blue-500/[0.06]">
                                <th scope="row" class="px-6 py-3 text-start font-semibold text-gray-900 dark:text-white">Event Schedule</th>
                                <td class="es-keep px-4 py-3 font-semibold">0% on every plan</td>
                                <td class="px-4 py-3 text-gray-700 dark:text-gray-300">Free forever; {{ $ourPlan }} for paid tickets</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-gray-200 px-6 py-4 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
                    Published US rates. Card processing (Stripe's {{ $stripeRate['label'] }}) is added on top wherever the platform does not process the payment itself. The fee calculator below works a whole event out from the same rates.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- Match-ups between two other platforms                       -->
    <!-- ============================================================ -->
    {{-- People reach this page searching "luma vs eventbrite" and "eventbrite vs ticket tailor",
         a question about two platforms that are not us. Each section answers it fairly first, from
         the facts in each platform's comparison entry and TicketFees, and says where Event Schedule
         fits only at the end. The fee tables are worked out at the top of this view. --}}
    @php
        $matchups = [
            [
                'id' => 'luma-vs-eventbrite',
                'left' => 'Luma',
                'right' => 'Eventbrite',
                'bg' => 'bg-white dark:bg-[#0a0a0f]',
                'lead' => 'Luma is built for communities that run their own events: polished pages, a stream it can host for online sessions, and a tech and startup crowd already on it. Eventbrite is built for selling to strangers: a marketplace that sends its own buyers to your listing, with the card payment handled for you. Luma takes less per ticket at ordinary prices'
                    .($lumaEbCrossover ? ', and Eventbrite only becomes the cheaper of the two above about '.$usdWhole(ceil($lumaEbCrossover)).' a ticket.' : '.'),
                'cards' => [
                    [
                        'name' => 'Luma',
                        'picks' => [
                            'Your audience already knows you, and you need good-looking pages and RSVPs more than discovery.',
                            'You run online sessions and want the stream hosted for you rather than a link to a room somewhere else.',
                            'Several people run the calendar: three admins on the free plan, five on Plus.',
                        ],
                        'lacks' => 'a repeating series (each date is a copy of the last), password-protected events (unlisted is as private as it gets), and a custom domain, the API or webhooks without Plus.',
                        'route' => 'marketing.compare_luma',
                    ],
                    [
                        'name' => 'Eventbrite',
                        'picks' => [
                            'You need buyers who have never heard of you: the marketplace and its promotion tools, paid ads included, bring them.',
                            'You would rather not open a payment account: Eventbrite takes the card payment itself.',
                            'You want recurring events, password-protected events and a team on one account, all of which it has.',
                        ],
                        'lacks' => 'your own domain, or a page without Eventbrite\'s branding, at any price; two-way calendar sync; and fees that are the highest of the two at ordinary prices, which buyers pay by default unless you absorb them.',
                        'route' => 'marketing.compare_eventbrite',
                    ],
                ],
                'aside' => null,
                'caption' => 'Luma vs Eventbrite fees on one ticket',
                'fit' => 'Event Schedule sits between the two. Like Luma, the audience is yours to bring, because there is no marketplace sending buyers in. Unlike either, there is no platform fee on any plan: the buyer pays through your own Stripe or PayPal account, and a priced ticket needs Pro at '.plan_price($rates['eventschedule']['monthly']).'/mo. Events repeat as a real series on every plan.',
            ],
            [
                'id' => 'eventbrite-vs-ticket-tailor',
                'left' => 'Eventbrite',
                'right' => 'Ticket Tailor',
                'bg' => 'bg-gray-50 dark:bg-[#0f0f14]',
                'lead' => 'Both are built for selling tickets, and they charge in opposite ways. Eventbrite takes a share of every ticket plus a fixed fee, and processes the payment itself. Ticket Tailor charges a flat fee per ticket whatever it costs, and you connect your own Stripe, PayPal or Square account, which charges its own processing. Per ticket, Ticket Tailor costs less at every price we can work out, and the gap grows with the price. TicketLeap, the other seller often set beside Ticket Tailor, charges the way Eventbrite does: '.$tl['label'].', with a flat fee on the cheapest tickets and a cap on the per-ticket fee.',
                'caption' => 'Ticket Tailor vs Eventbrite fees on one ticket, with TicketLeap',
                'cards' => [
                    [
                        'name' => 'Eventbrite',
                        'picks' => [
                            'Discovery matters: the marketplace brings buyers who were not looking for you, from a brand buyers already recognise.',
                            'You want the payment handled for you, with no processor account to open or connect.',
                            'You want promotion tools, paid ads included, in the same place you sell.',
                        ],
                        'lacks' => 'your own domain or unbranded pages at any price, and two-way calendar sync. Its fee rises with the ticket price and has no cap.',
                        'route' => 'marketing.compare_eventbrite',
                    ],
                    [
                        'name' => 'Ticket Tailor',
                        'picks' => [
                            'You want a cost you can predict: the same flat fee on a cheap ticket and an expensive one.',
                            'You already take payments through Stripe, PayPal or Square and want to keep that account.',
                            'You need box office tools, a custom domain or unbranded pages, the last two as paid options.',
                        ],
                        'lacks' => 'built-in newsletters and calendar sync. It sells tickets and not much else, so your mailing list and your calendar live somewhere else.',
                        'route' => 'marketing.compare_ticket_tailor',
                    ],
                ],
                'aside' => null,
                'fit' => 'Event Schedule takes Ticket Tailor\'s side of the argument one step further: no fee per ticket at all, only the processor\'s rate on your own account and a flat '.plan_price($rates['eventschedule']['monthly']).'/mo for Pro, whether you sell ten tickets or ten thousand, with newsletters and two-way calendar sync on every plan. It does not take Square.',
            ],
        ];
    @endphp

    @foreach ($matchups as $m)
        <section id="{{ $m['id'] }}" class="relative scroll-mt-24 overflow-hidden {{ $m['bg'] }} py-16 lg:py-24">
            <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                <div class="mb-10 text-center">
                    <h2 class="es-balance text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-5xl" data-reveal>
                        {{ $m['left'] }} <span class="es-vs">vs</span> <span class="text-gradient-compare">{{ $m['right'] }}</span>
                    </h2>
                    <p class="mx-auto mt-4 max-w-3xl text-lg text-gray-600 dark:text-gray-400" data-reveal style="--reveal-delay: 0.1s;">
                        {{ $m['lead'] }}
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2" data-reveal="panel">
                    @foreach ($m['cards'] as $card)
                        <div class="flex flex-col rounded-3xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-8">
                            <h3 class="mb-4 text-xl font-bold text-gray-900 dark:text-white">Pick {{ $card['name'] }} if</h3>
                            <ul class="mb-6 space-y-3">
                                @foreach ($card['picks'] as $pick)
                                    <li class="flex gap-3 text-gray-700 dark:text-gray-300">
                                        <svg aria-hidden="true" class="mt-1 h-4 w-4 shrink-0 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                        <span>{{ $pick }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="mb-6 rounded-2xl bg-gray-50 p-4 text-sm text-gray-600 dark:bg-white/[0.03] dark:text-gray-400">
                                <span class="font-semibold text-gray-800 dark:text-gray-200">What it lacks:</span> {{ $card['lacks'] }}
                            </div>
                            <a href="{{ route($card['route']) }}" class="group mt-auto inline-flex items-center gap-2 text-sm font-semibold text-blue-600 transition-all hover:gap-3 dark:text-blue-400">
                                {{ $card['name'] }} compared with Event Schedule
                                <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                            </a>
                        </div>
                    @endforeach
                </div>

                {{-- Per ticket, one ticket per order, the organizer absorbing the fees: the model
                     every calculator on the site uses (App\Services\Marketing\TicketFees). --}}
                <div class="mt-4 overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/[0.04]" data-reveal="panel">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[34rem] text-sm">
                            <caption class="px-6 pt-5 text-start text-base font-bold text-gray-900 dark:text-white">{{ $m['caption'] }}</caption>
                            <thead>
                                <tr class="border-b border-gray-200 text-xs uppercase tracking-wider text-gray-500 dark:border-white/10 dark:text-gray-400">
                                    <th scope="col" class="px-6 py-3 text-start font-semibold">Platform</th>
                                    @foreach ($matchupPrices as $price)
                                        <th scope="col" class="px-4 py-3 text-end font-semibold">{{ $usdWhole($price) }} ticket</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach ($matchupTables[$m['id']] as $row)
                                    <tr>
                                        <th scope="row" class="px-6 py-3.5 text-start font-normal">
                                            <span class="block font-semibold text-gray-900 dark:text-white">{{ $row['name'] }}</span>
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $row['note'] }}</span>
                                        </th>
                                        @foreach ($matchupPrices as $price)
                                            <td class="px-4 py-3.5 text-end tabular-nums text-gray-800 dark:text-gray-200">
                                                <span class="font-semibold">{{ $usd($allIn($row['fee'], $price)) }}</span>
                                                @php $ownFee = $platformFee($row['fee'], $price); @endphp
                                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $ownFee > 0 ? $usd($ownFee) : '0%' }} platform</span>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                <tr class="bg-gray-50/70 dark:bg-white/[0.02]">
                                    <th scope="row" class="px-6 py-3.5 text-start font-normal">
                                        <span class="block font-semibold text-gray-900 dark:text-white">Event Schedule</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">0% platform fee, plus Stripe, and Pro at {{ plan_price($rates['eventschedule']['monthly']) }}/mo</span>
                                    </th>
                                    @foreach ($matchupPrices as $price)
                                        <td class="px-4 py-3.5 text-end tabular-nums text-gray-800 dark:text-gray-200">
                                            <span class="es-keep font-semibold">{{ $usd($esPerTicket($price)) }}</span>
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">0% platform</span>
                                        </td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="border-t border-gray-200 px-6 py-4 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
                        Large: everything taken from one ticket, fee and card processing together. Small: the platform's own fee. Published US rates, one ticket per order, fees absorbed, with Stripe's {{ $stripeRate['label'] }} added where the platform does not process the payment itself.
                        @if ($m['id'] === 'luma-vs-eventbrite')
                            Luma Plus's monthly charge is not in the per-ticket figure.
                        @else
                            Ticket Tailor is shown at the middle of its {{ $ttBand }} range.
                        @endif
                        The <x-link href="{{ marketing_url('/ticket-fee-calculator') }}">ticket fee calculator</x-link> works out a whole event from the same rates.
                    </p>
                </div>

                <div class="mt-4 grid gap-4 {{ $m['aside'] ? 'md:grid-cols-2' : '' }}" data-reveal="panel">
                    <div class="flex flex-col rounded-3xl border border-blue-200 bg-blue-50/60 p-6 dark:border-blue-400/20 dark:bg-blue-500/[0.06] sm:p-8">
                        <h3 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">Where Event Schedule fits</h3>
                        <p class="mb-6 text-gray-700 dark:text-gray-300">{{ $m['fit'] }}</p>
                        <a href="{{ app_url('/sign_up?intent=sell') }}" class="group mt-auto inline-flex items-center gap-2 text-sm font-semibold text-blue-600 transition-all hover:gap-3 dark:text-blue-400">
                            Start for free
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>
                    @if ($m['aside'])
                        <div class="flex flex-col rounded-3xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-8">
                            <h3 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">{{ $m['aside']['title'] }}</h3>
                            <p class="mb-6 text-gray-700 dark:text-gray-300">{{ $m['aside']['text'] }}</p>
                            @if ($m['aside']['route'])
                                <a href="{{ route($m['aside']['route']) }}" class="group mt-auto inline-flex items-center gap-2 text-sm font-semibold text-blue-600 transition-all hover:gap-3 dark:text-blue-400">
                                    {{ $m['aside']['link'] }}
                                    <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endforeach

    <!-- ============================================================ -->
    <!-- Meetup, DICE and Eventzilla                                 -->
    <!-- ============================================================ -->
    {{-- The other pairs people search ("eventbrite vs meetup", "luma vs meetup", "eventbrite vs
         dice", "eventzilla vs eventbrite"), each answered from that platform's comparison entry.
         Every fee is read from the head-to-head rows, never typed here. --}}
    @php
        $moreMatchups = [
            [
                'id' => 'meetup-vs-eventbrite',
                'title' => 'Meetup vs Eventbrite vs Luma',
                'text' => 'Meetup is a network of local groups: people discover new groups through Meetup itself, with member profiles, RSVPs and group discussions, and that audience is what organizers pay for. Eventbrite sells tickets through a marketplace to people who have never heard of you, and Luma gives a community it already has polished pages and RSVPs. Pick Meetup for a group that wants strangers to find it and join, Eventbrite to sell tickets to a wide public, and Luma when the people are already yours.',
                'fees' => [['Meetup', 'meetup', 'marketing.compare_meetup'], ['Eventbrite', 'eventbrite', 'marketing.compare_eventbrite'], ['Luma', 'luma', 'marketing.compare_luma']],
            ],
            [
                'id' => 'eventbrite-vs-dice',
                'title' => 'Eventbrite vs DICE',
                'text' => 'DICE is mobile-first ticketing for live music and nightlife: fans find shows in its app, and each ticket is tied to the fan\'s phone to stop scalping. It costs organizers nothing and charges its service fee to the buyer. Eventbrite covers every kind of event, takes the card payment itself and charges per ticket, which buyers pay by default unless you absorb it. Pick DICE for gigs and club nights whose fans already use the app, and Eventbrite when the event is not a show.',
                'fees' => [['DICE', 'dice', 'marketing.compare_dice'], ['Eventbrite', 'eventbrite', 'marketing.compare_eventbrite']],
            ],
            [
                'id' => 'eventzilla-vs-eventbrite',
                'title' => 'Eventzilla vs Eventbrite',
                'text' => 'Eventzilla is registration and ticketing built for conferences: badge printing with QR codes, speaker and session management, and integrations with Zapier, HubSpot and Salesforce. It is free for free events and charges per registration on paid ones, on a choice of plans. Eventbrite has the marketplace and the brand buyers recognise; Eventzilla has the conference tools. Pick Eventzilla for a conference with badges and sessions, and Eventbrite when the audience still has to find you.',
                'fees' => [['Eventzilla', 'eventzilla', 'marketing.compare_eventzilla'], ['Eventbrite', 'eventbrite', 'marketing.compare_eventbrite']],
            ],
        ];
    @endphp
    <section id="more-matchups" class="relative scroll-mt-24 overflow-hidden bg-white py-16 dark:bg-[#0a0a0f] lg:py-24">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mb-10 text-center">
                <h2 class="es-balance text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-5xl" data-reveal>
                    Meetup, DICE <span class="es-vs">and</span> <span class="text-gradient-compare">Eventzilla</span>
                </h2>
                <p class="mx-auto mt-4 max-w-3xl text-lg text-gray-600 dark:text-gray-400" data-reveal style="--reveal-delay: 0.1s;">
                    Three more platforms people weigh against Eventbrite and Luma, and what each one is for.
                </p>
            </div>

            <div class="grid gap-4 lg:grid-cols-3" data-reveal-group="90">
                @foreach ($moreMatchups as $mm)
                    <div id="{{ $mm['id'] }}" class="flex scroll-mt-24 flex-col rounded-3xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-8" data-reveal="panel">
                        <h3 class="mb-3 text-xl font-bold text-gray-900 dark:text-white">{{ $mm['title'] }}</h3>
                        <p class="mb-5 text-gray-700 dark:text-gray-300">{{ $mm['text'] }}</p>
                        <dl class="mb-6 space-y-2 rounded-2xl bg-gray-50 p-4 text-sm dark:bg-white/[0.03]">
                            @foreach ($mm['fees'] as [$feeName, $feeSlug, $feeRoute])
                                <div>
                                    <dt class="inline font-semibold text-gray-800 dark:text-gray-200">{{ $feeName }}:</dt>
                                    <dd class="inline text-gray-600 dark:text-gray-400">{{ $fact($feeSlug, 'Platform fees') }}; {{ lcfirst($fact($feeSlug, 'Paid plan price') ?? '') }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <a href="{{ route($mm['fees'][0][2]) }}" class="group mt-auto inline-flex items-center gap-2 text-sm font-semibold text-blue-600 transition-all hover:gap-3 dark:text-blue-400">
                            {{ $mm['fees'][0][0] }} compared with Event Schedule
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 rounded-3xl border border-blue-200 bg-blue-50/60 p-6 dark:border-blue-400/20 dark:bg-blue-500/[0.06] sm:p-8" data-reveal="panel">
                <h3 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">Where Event Schedule fits</h3>
                <p class="text-gray-700 dark:text-gray-300">Event Schedule has no marketplace or app audience, so like Luma it suits people you can reach yourself: through your schedule's page, its followers, newsletters and a calendar embedded on your own site, and its events sync both ways with {{ outlook_sync_enabled() ? 'Google Calendar, Outlook and any CalDAV server' : 'Google Calendar and any CalDAV server' }}, free on every plan. In return there is no platform fee on any plan, the money goes to your own Stripe or PayPal account, and a priced ticket needs Pro at {{ plan_price($rates['eventschedule']['monthly']) }}/mo. Moving over is not a retype: on Pro, events come across from Eventbrite with their venues, tickets and images, and from anywhere else you paste the listing or drop in a flyer.</p>
                <p class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                    <x-link href="{{ route('marketing.switch_from_eventbrite') }}">Leaving Eventbrite: what the import brings across</x-link>
                    <x-link href="{{ route('marketing.replace') }}">Replacing a workaround rather than a platform</x-link>
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- What it actually costs                                      -->
    <!-- ============================================================ -->
    {{-- Not a duplicate of /pricing's calculator: that one compares us with
         "a typical platform" at Eventbrite's rates, this one names real platforms
         at their published rates. Both read App\Services\Marketing\TicketFees, so the two
         cannot disagree. --}}
    <section id="fees" class="relative scroll-mt-24 overflow-hidden bg-gray-50 py-16 dark:bg-[#0f0f14] lg:py-24">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mb-10 text-center">
                <h2 class="es-balance text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-5xl" data-reveal>
                    What one event <span class="text-gradient-compare">actually costs</span>
                </h2>
                <p class="mx-auto mt-4 max-w-2xl text-lg text-gray-500 dark:text-gray-400" data-reveal style="--reveal-delay: 0.1s;">
                    Published rates, same event, run the numbers yourself.
                </p>
            </div>

            <x-marketing.fee-calculator :tickets="100" :price="10" data-reveal="panel" />

            <p class="mx-auto mt-8 max-w-2xl text-center text-gray-600 dark:text-gray-400" data-reveal>
                The <x-link href="{{ marketing_url('/ticket-fee-calculator') }}">ticket fee calculator</x-link> sets more platforms side by side, and explains how each one charges.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- The full matrix, in a disclosure                            -->
    <!-- ============================================================ -->
    @php
        $matrixColumns = ['Event Schedule', 'Eventbrite', 'Luma', 'Ticket Tailor', 'Google Calendar'];

        // Feature rows only. COUNT_RECURSIVE was used here and counted every cell
        // as well as every row, so the button offered "294 rows" of a 42-row table.
        $matrixRowCount = array_sum(array_map('count', $sections));
    @endphp
    <section id="matrix" class="scroll-mt-24 bg-white py-16 dark:bg-[#0a0a0f] lg:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            {{-- Ships open, and the script closes it below md. It must not start
                 closed on desktop: a closed <details> has zero-size boxes, which
                 defeats getBoundingClientRect and any reveal measurement inside. --}}
            <details class="matrix-disc group/matrix" open>
                <summary class="mb-8 flex cursor-pointer flex-col items-center text-center">
                    <h2 class="es-balance text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-5xl">
                        The <span class="text-gradient-compare">whole grid</span>
                    </h2>
                    <span class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-blue-600 dark:text-blue-400">
                        <span class="group-open/matrix:hidden">Show all {{ $matrixRowCount }} rows</span>
                        <span class="hidden group-open/matrix:inline">Hide the full grid</span>
                        <svg aria-hidden="true" class="h-4 w-4 transition-transform duration-300 group-open/matrix:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                    </span>
                </summary>

                <div class="compare-table-wrapper rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/5"
                     tabindex="0" role="region" aria-label="Full feature comparison, scrollable">
                    <table class="compare-table w-full text-left">
                        <caption class="sr-only">Event Schedule compared with Eventbrite, Luma, Ticket Tailor and Google Calendar across {{ count($sections) }} feature groups</caption>
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-white/10">
                                <th scope="col" class="min-w-[180px] bg-white px-6 py-5 text-sm font-semibold text-gray-900 dark:bg-[#0f0f14] dark:text-white">Feature</th>
                                @foreach ($matrixColumns as $col)
                                    <th scope="col" class="min-w-[160px] px-6 py-5 text-sm font-semibold {{ $loop->first ? 'bg-blue-50/50 text-blue-600 dark:bg-blue-500/5 dark:text-blue-400' : 'text-gray-900 dark:text-white' }}">{{ $col }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($sections as $sectionName => $rows)
                                <tr class="section-header">
                                    <th scope="colgroup" class="bg-gray-50 px-6 py-3 text-start text-xs font-semibold uppercase tracking-wider text-gray-500 dark:bg-white/[0.03] dark:text-gray-400">
                                        {{ $sectionName }}
                                    </th>
                                    {{-- Empty cells rather than a colspan: a colspan breaks the
                                         sticky first column. aria-hidden keeps screen readers
                                         from announcing five blank cells per group. --}}
                                    @foreach ($matrixColumns as $col)
                                        <td class="bg-gray-50 dark:bg-white/[0.03]" aria-hidden="true"></td>
                                    @endforeach
                                </tr>
                                @foreach ($rows as $row)
                                    <tr>
                                        <th scope="row" class="bg-white px-6 py-4 text-start text-sm font-medium text-gray-900 dark:bg-[#0f0f14] dark:text-white">{{ $row[0] }}</th>
                                        @for ($i = 1; $i <= count($matrixColumns); $i++)
                                            <td class="px-6 py-4 text-sm {{ $i === 1 ? 'bg-blue-50/50 dark:bg-blue-500/5' : '' }}">
                                                @if (str_starts_with($row[$i], 'Yes'))
                                                    <span class="inline-flex items-center gap-1.5 {{ $i === 1 ? 'font-medium' : '' }}">
                                                        <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                        <span class="sr-only">Yes.</span>
                                                        @if (strlen($row[$i]) > 3)
                                                            <span class="text-xs text-gray-600 dark:text-gray-400">{{ substr($row[$i], 4) }}</span>
                                                        @endif
                                                    </span>
                                                @elseif (str_starts_with($row[$i], 'No'))
                                                    <span class="inline-flex items-center gap-1.5">
                                                        <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-gray-300 dark:text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                                        </svg>
                                                        <span class="sr-only">No.</span>
                                                        @if (strlen($row[$i]) > 2)
                                                            <span class="text-xs text-gray-600 dark:text-gray-400">{{ trim(substr($row[$i], 2)) }}</span>
                                                        @endif
                                                    </span>
                                                @else
                                                    <span class="text-gray-700 dark:text-gray-300">{{ $row[$i] }}</span>
                                                @endif
                                            </td>
                                        @endfor
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- FAQ                                                         -->
    <!-- ============================================================ -->
    <section id="faq" class="scroll-mt-24 bg-white py-16 dark:bg-[#0a0a0f] lg:py-24">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-10 text-center">
                <h2 class="es-balance mb-4 text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-5xl" data-reveal>
                    Frequently asked <span class="text-gradient-compare">questions</span>
                </h2>
            </div>
            <div class="rounded-3xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/[0.04] sm:p-6" data-reveal="panel">
                <div class="space-y-3">
                    @foreach ($compareFaqs as $faq)
                        <details name="faq" class="group/faq overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm transition-colors hover:border-blue-300 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-blue-400/40">
                            <summary class="flex cursor-pointer items-center justify-between gap-4 p-5 sm:p-6">
                                <h3 class="text-base font-semibold text-gray-900 dark:text-white sm:text-lg">{{ $faq['q'] }}</h3>
                                <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-gray-500 transition-transform duration-300 group-open/faq:rotate-180 dark:text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </summary>
                            <p class="faq-answer px-5 pb-5 text-gray-600 dark:text-gray-400 sm:px-6 sm:pb-6">{{ $faq['a'] }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <x-marketing.related-pages />

    <!-- ============================================================ -->
    <!-- Finale                                                      -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 bg-white px-2 py-16 dark:bg-[#0a0a0f] sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="es-finale-panel noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl shadow-blue-500/20 sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 50% 20%, rgba(37, 99, 235, 0.3), rgba(37, 99, 235, 0) 60%); opacity: 0.7;"></div>
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>

                <div class="relative z-10">
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Ready to <span class="text-gradient-compare">switch?</span>
                    </h2>
                    <p class="mx-auto mb-10 max-w-2xl text-lg text-gray-300 sm:text-xl">
                        Free forever on the free plan, and no platform fees on any of them.
                    </p>
                    <div class="flex flex-col flex-wrap items-center justify-center gap-4 sm:flex-row">
                        <a href="{{ app_url('/sign_up?intent=sell') }}" class="group relative inline-flex items-center justify-center gap-2 overflow-hidden rounded-2xl bg-gradient-to-r from-blue-600 to-sky-600 px-8 py-4 text-lg font-semibold text-white shadow-xl shadow-blue-500/30 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:shadow-2xl hover:shadow-blue-500/40">
                            <span class="relative z-10 flex items-center gap-2">
                                Start for free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                        <a href="{{ marketing_url('/pricing') }}" class="inline-flex items-center justify-center rounded-2xl border-2 border-white/30 px-8 py-4 text-lg font-semibold text-white transition-all hover:bg-white/10">
                            See the plans
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Section dot navigation (desktop) -->
    @php
        $dotSections = [
            ['top', 'Top'],
            ['head-to-head', 'Fees side by side'],
            ['luma-vs-eventbrite', 'Luma vs Eventbrite'],
            ['eventbrite-vs-ticket-tailor', 'Eventbrite vs Ticket Tailor'],
            ['more-matchups', 'Meetup, DICE and Eventzilla'],
            ['fees', 'What it costs'],
            ['matrix', 'The whole grid'],
            ['faq', 'FAQ'],
            ['claim', 'Get started'],
        ];
    @endphp
    <nav class="es-dotnav fixed top-1/2 z-40 hidden -translate-y-1/2 lg:block ltr:right-5 rtl:left-5" aria-label="Page sections">
        <ul class="glass flex flex-col items-center gap-1.5 rounded-full px-2 py-3">
            @foreach ($dotSections as [$sectionId, $sectionLabel])
                <li class="relative">
                    <a href="#{{ $sectionId }}" class="es-dot group block rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" aria-label="{{ $sectionLabel }}">
                        <span class="es-dot-pip block h-2 w-2 rounded-full bg-gray-400/60 dark:bg-white/30"></span>
                        <span class="pointer-events-none absolute top-1/2 -translate-y-1/2 whitespace-nowrap rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-700 opacity-0 shadow-lg transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100 ltr:right-full ltr:mr-3 rtl:left-full rtl:ml-3 dark:border-white/10 dark:bg-[#15151c] dark:text-gray-300">{{ $sectionLabel }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <!-- Matrix disclosure (no inline handlers); the fee calculator carries its own script -->
    <script {!! nonce_attr() !!}>
        (function () {
            // The full grid ships open so its boxes are measurable; collapse it
            // on small screens, where the whole grid is not a reasonable default.
            var disc = document.querySelector('details.matrix-disc');
            if (!disc || !window.matchMedia) return;
            var mq = window.matchMedia('(max-width: 767px)');
            function sync() {
                if (mq.matches) { disc.removeAttribute('open'); } else { disc.setAttribute('open', ''); }
            }
            if (mq.addEventListener) { mq.addEventListener('change', sync); }
            sync();
        })();
    </script>

    <!-- Local confetti (no CDN) + motion engines -->
    <script {!! nonce_attr() !!} src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
