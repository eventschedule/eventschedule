<x-marketing-layout :hp="true">
    <x-slot name="title">Free Seating Chart Maker for Weddings, Galas and Events</x-slot>
    <x-slot name="description">Draw the room, add round tables, long tables or rows of chairs, and drag guests onto their seats. Print it, or save a PDF, PNG or CSV. Free, no account.</x-slot>
    <x-slot name="breadcrumbTitle">Seating Chart Maker</x-slot>

    {{-- A free tool, like /ticket-fee-calculator and /event-agenda-maker: people searching for a
         seating chart template want to MAKE one for a wedding, a gala or a classroom.

         The tool is resources/js/components/SeatingChartMaker.vue (entry
         resources/js/seating-chart-maker.js, model resources/js/seating-chart-maker/chart.js). It
         runs in the visitor's browser alone: there is no form, no request, and the work is kept in
         localStorage, which the page says. Nothing typed is ever server-rendered, so there is no
         user text inside the Vue mount to guard.

         Printing: the maker teleports a light copy of the chart and its two lists to <body> as
         #scm-print-root, and the print rules below hide everything else, so Print (or Ctrl+P)
         prints the chart and not the page. The PNG is drawn from the same copy.

         No FAQPage markup and no HowTo markup on purpose (docs/SEO plan of 2026-12, item 7): the
         questions and the steps are on the page for people and for AI answers, which read it. --}}

    @php
        $steps = [
            ['Start with the room, not the list', 'Measure the room and draw what cannot move: the doors, the stage or head table, the bar, pillars and the fire exits, which must stay clear. The venue can tell you its maximum capacity, which the local fire authority sets.'],
            ['Pick the shape of the tables', 'Round tables are best for talking: a 60-inch (152 cm) round seats 8, or 10 at a squeeze, and a 72-inch (183 cm) round seats 10. Long tables seat more people in less room and feel like a family meal. Rows of chairs are for a ceremony, a talk or a show, where everyone faces one way.'],
            ['Seat the people who matter first', 'The couple or the hosts, their families, the speakers. Then the guests who need a particular place: near the door and the restrooms for anyone who uses a wheelchair or a walker, away from the loudspeakers for older guests, near their parents for children.'],
            ['Fill the rest by group', 'Keep couples and families together, and put people who know one another, or have something in common, at the same table. Paste each party as a block with a blank line between parties, and Seat everyone keeps each one at a single table where there is room.'],
            ['Leave a few seats spare', 'A late yes, a plus-one nobody mentioned, a supplier who needs a meal. One or two empty chairs across the room are easier than a table of eleven.'],
            ['Print two lists as well as the chart', 'At the door, guests look for their name, not their table, so print the find-your-seat list in surname order. The caterer and the venue want the list by table, with the number of guests at each one.'],
        ];

        $spacing = [
            ['Dinner at round tables', '10 to 12 sq ft (about 1 m²) for each guest, aisles included.'],
            ['Dinner at long tables', '8 to 10 sq ft (0.75 to 0.9 m²) for each guest.'],
            ['Theater rows', '6 to 8 sq ft (0.6 to 0.75 m²) for each person, with 30 to 36 inches (75 to 90 cm) from one row of chair backs to the next.'],
            ['Classroom with tables', '15 to 20 sq ft (1.4 to 1.9 m²) for each person.'],
            ['Between tables', 'At least 5 ft (1.5 m) from one table edge to the next, so two chairs back to back still leave room to walk. For 60-inch rounds, that is about 10 to 12 ft (3 to 3.6 m) from centre to centre.'],
            ['Aisles', '4 to 6 ft (1.2 to 1.8 m) for the main ones, and never less than 36 inches (91 cm) of clear floor on the way to the door, the bar and the restrooms.'],
            ['Dance floor', 'About 4.5 sq ft (0.4 m²) for each dancer, and plan for half of the guests at once: a 15 by 15 ft (4.5 m square) floor suits about 100 guests.'],
        ];

        $faqs = [
            [
                'q' => 'Is the seating chart maker free, and do I need an account?',
                'a' => 'It is free and needs no account. It runs in your browser: the guest list and the room are not sent to us or anyone else. Your work is kept in this browser, so you can close the tab and come back to it; clearing your browser data, or using another device, starts you afresh.',
            ],
            [
                'q' => 'How do I print the seating chart or save it as a PDF?',
                'a' => 'Press Print or save as PDF and choose Save as PDF as the printer in the print window. The chart prints on the first page, then the find-your-seat list in alphabetical order, then the guests at each table. Download PNG gives you the chart as an image to send or post, and Download CSV gives you a spreadsheet of every guest with their table and seat, for place cards or the caterer.',
            ],
            [
                'q' => 'How does Seat everyone decide who sits where?',
                'a' => 'It fills the empty chairs in the order the tables were added, and leaves alone anyone you have already seated. Names pasted together, with no blank line between them, count as one party, and a party goes to the first table with room for all of them. A party too big for any table is split over the tables with room. Rows of chairs fill from the front.',
            ],
            [
                'q' => 'How big is each table on the chart?',
                'a' => 'Drawn to scale: one square of the grid is one foot (30 cm). A round table grows with its chairs, from a 42-inch round for four to a 72-inch round for ten, and a long table gives each chair two feet of edge, which is a standard 6-foot banquet table for six. Set the room to its real width and length and you can see whether the layout fits before the day.',
            ],
        ];
    @endphp

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Seating Chart Maker"
        description="A free seating chart maker that runs in the browser: draw the room with round tables, long tables and rows of chairs, drag guests onto seats or seat them all at once, and print the chart with a find-your-seat list or download it as a PNG or a CSV."
        keywords="seating chart maker, wedding seating chart, seating chart template, table plan, seating plan maker, reception seating chart, classroom seating chart" />
    </x-slot>

    {{-- Motion gate: the hidden pre-reveal states only apply when this class is present, so
         no-JS visitors, crawlers and reduced-motion users always see the whole page. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .text-gradient-seating {
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 55%, #0891b2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .dark .text-gradient-seating,
        .es-finale-panel .text-gradient-seating {
            background: linear-gradient(135deg, #60a5fa 0%, #38bdf8 55%, #22d3ee 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* The copy that prints (SeatingChartMaker.vue teleports it to <body>). Off screen rather
           than display: none, so the PNG can be drawn from it at any time. */
        #scm-print-root { position: absolute; left: -100000px; top: 0; width: 1000px; }
        #scm-print-root .scm-p-chart { display: block; width: 100%; height: auto; }
        @media print {
            @page { margin: 12mm; }
            body > *:not(#scm-print-root) { display: none !important; }
            html, body { background: #fff !important; }
            #scm-print-root { position: static; width: auto; display: block !important; color: #111827; font-size: 10.5pt; }
            #scm-print-root .scm-p-chart { max-height: 225mm; }
            #scm-print-root .scm-p-break { break-before: page; }
            #scm-print-root .scm-p-title { font-size: 18pt; font-weight: 700; margin: 0 0 2mm; }
            #scm-print-root .scm-p-sub { color: #4b5563; margin: 0 0 5mm; }
            #scm-print-root .scm-p-cols { columns: 3; column-gap: 8mm; list-style: none; margin: 0; padding: 0; }
            #scm-print-root .scm-p-row { display: flex; gap: 2mm; align-items: baseline; break-inside: avoid; padding: 0.6mm 0; }
            #scm-print-root .scm-p-name { font-weight: 600; }
            #scm-print-root .scm-p-dots { flex: 1; border-bottom: 1px dotted #9ca3af; }
            #scm-print-root .scm-p-where { white-space: nowrap; }
            #scm-print-root .scm-p-table { break-inside: avoid; margin: 0 0 5mm; }
            #scm-print-root .scm-p-table h3 { font-size: 11pt; font-weight: 700; margin: 0 0 1mm; border-bottom: 1px solid #d1d5db; }
            #scm-print-root .scm-p-table h3 span { font-weight: 400; color: #6b7280; }
            #scm-print-root .scm-p-table ol { list-style: none; margin: 0; padding: 0; }
            #scm-print-root .scm-p-seat { display: inline-block; min-width: 8mm; color: #6b7280; }
        }
    </style>

    <x-marketing.tool-breadcrumb />

    <!-- ============================================================ -->
    <!-- Hero                                                         -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero relative flex min-h-[calc(40svh-4rem)] items-center overflow-hidden bg-white py-14 dark:bg-[#0a0a0f] noise">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 25% 70%, rgba(37, 99, 235, 0.24), rgba(37, 99, 235, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 75% 32%, rgba(14, 165, 233, 0.22), rgba(14, 165, 233, 0) 65%);"></div>
            <div class="es-rays absolute inset-0"></div>
            <div class="absolute inset-0 grid-pattern"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-5xl px-4 text-center sm:px-6 lg:px-8">
            <h1 class="es-balance mb-5 text-[2.5rem] font-black leading-[1.05] tracking-tight text-gray-900 dark:text-white sm:text-6xl lg:text-7xl">
                <x-marketing.hero-eyebrow class="es-fade-up es-d-1 inline-flex items-center gap-3 rounded-full glass px-5 py-2.5 mb-6">
                    <svg aria-hidden="true" class="h-5 w-5 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <circle cx="12" cy="12" r="3.5" />
                        <circle cx="12" cy="4.5" r="1.5" />
                        <circle cx="12" cy="19.5" r="1.5" />
                        <circle cx="4.5" cy="12" r="1.5" />
                        <circle cx="19.5" cy="12" r="1.5" />
                    </svg>
                    <span class="text-sm font-medium tracking-wide text-gray-600 dark:text-gray-300">Free seating chart maker</span>
                </x-marketing.hero-eyebrow>
                <span class="es-mask"><span class="es-mask-line">Draw the room,</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="text-gradient-seating">seat every guest</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 mx-auto max-w-3xl text-lg text-gray-500 dark:text-gray-400 sm:text-xl">
                Lay out round tables, long tables, rows of chairs and a dance floor, then drag your guests onto their seats. Print the chart with a find-your-seat list, or save it as a PDF, a PNG or a CSV. No account, and nothing you type leaves your browser.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- The maker                                                    -->
    <!-- ============================================================ -->
    <section id="maker" class="relative scroll-mt-24 bg-white pb-16 pt-4 dark:bg-[#0a0a0f] lg:pb-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            {{-- The Vue mount. What is here is replaced when the maker starts, so it is only seen
                 with JavaScript off. --}}
            <div id="seating-chart-maker" data-vue-root>
                <div class="rounded-3xl border border-gray-200 bg-gray-50 p-6 text-center text-gray-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-gray-300">
                    <p class="font-semibold text-gray-900 dark:text-white">The seating chart maker is loading.</p>
                    <p class="mt-2 text-sm">It needs JavaScript. If it does not appear, turn JavaScript on for this site, or use the guide below to plan your seating on paper.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- The guide                                                    -->
    <!-- ============================================================ -->
    <section id="guide" class="scroll-mt-24 bg-gray-50 py-16 dark:bg-[#0f0f14] lg:py-24">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <h2 class="es-balance text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-5xl" data-reveal>
                    How to plan <span class="text-gradient-seating">a seating chart</span>
                </h2>
                <p class="mt-4 text-lg text-gray-500 dark:text-gray-400" data-reveal style="--reveal-delay: 0.08s;">
                    A good seating chart does two jobs: it gets everyone into the room comfortably, and it puts each guest beside people they will enjoy. Do them in that order.
                </p>
            </div>

            <ol class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="70">
                @foreach ($steps as $i => [$stepTitle, $stepBody])
                    <li class="flex flex-col rounded-2xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-white/[0.04]" data-reveal="panel">
                        <p class="text-xs font-semibold uppercase tracking-wider text-sky-700 dark:text-sky-400">Step {{ $i + 1 }}</p>
                        <h3 class="mt-1 text-lg font-bold text-gray-900 dark:text-white">{{ $stepTitle }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ $stepBody }}</p>
                    </li>
                @endforeach
            </ol>

            <div id="spacing" class="mt-12 scroll-mt-24 rounded-3xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-white/[0.04] sm:p-8" data-reveal="panel">
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Spacing rules of thumb</h2>
                <p class="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-400">Starting points, not regulations: the venue's own capacity for each layout, and the fire code behind it, come first.</p>
                <dl class="mt-6 grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2">
                    @foreach ($spacing as [$spaceTitle, $spaceBody])
                        <div>
                            <dt class="font-semibold text-gray-900 dark:text-white">{{ $spaceTitle }}</dt>
                            <dd class="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ $spaceBody }}</dd>
                        </div>
                    @endforeach
                    <div>
                        <dt class="font-semibold text-gray-900 dark:text-white">Check it on the chart</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-400">Set the room's real size and the maker shows the floor area for each seat, with a grid of one foot (30 cm) squares to measure gaps by eye.</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- FAQ                                                          -->
    <!-- ============================================================ -->
    <section id="faq" class="scroll-mt-24 bg-white py-16 dark:bg-[#0a0a0f] lg:py-24">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <h2 class="es-balance text-3xl font-black tracking-tight text-gray-900 dark:text-white md:text-4xl" data-reveal>
                    Seating chart questions
                </h2>
            </div>

            <div class="space-y-3" data-reveal-group="80">
                @foreach ($faqs as $faq)
                    <details name="faq" data-reveal class="group/faq overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm transition-colors hover:border-blue-300 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-blue-500/40">
                        <summary class="flex cursor-pointer items-center justify-between gap-4 p-6">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $faq['q'] }}</h3>
                            <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-gray-400 transition-transform duration-300 group-open/faq:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </summary>
                        <p class="faq-answer px-6 pb-6 text-gray-600 dark:text-gray-400">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- Finale                                                       -->
    <!-- ============================================================ -->
    <section id="sell-seats" class="relative scroll-mt-24 bg-white px-2 pb-16 dark:bg-[#0a0a0f] sm:px-4 lg:pb-24">
        <div class="mx-auto max-w-6xl">
            <div class="es-finale-panel noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl shadow-blue-500/20 sm:px-12 lg:py-24" data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 50% 20%, rgba(37, 99, 235, 0.3), rgba(37, 99, 235, 0) 60%); opacity: 0.7;"></div>
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>

                <div class="relative z-10">
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Selling the seats? <span class="text-gradient-seating">Let buyers pick their own</span>
                    </h2>
                    <p class="mx-auto mb-4 max-w-2xl text-lg text-gray-300 sm:text-xl">
                        For a ticketed show, dinner or gala, Event Schedule's allocated seating puts your room on the ticket page. You draw it once, with sections, rows, tables and wheelchair spaces, and each buyer chooses a seat from the map at checkout. A box office holds seats back and takes phone bookings, and a seating report prints for the door.
                    </p>
                    <p class="mx-auto mb-10 max-w-2xl text-base text-gray-400">
                        Allocated seating is on the Enterprise plan, and on every selfhosted install at no cost.
                    </p>

                    <div class="flex flex-col items-center justify-center gap-3 sm:flex-row">
                        <a href="{{ marketing_url('/features/allocated-seating') }}" class="group relative inline-flex items-center justify-center gap-2 overflow-hidden rounded-2xl bg-gradient-to-r from-blue-600 to-sky-600 px-8 py-4 text-lg font-semibold text-white shadow-xl shadow-blue-500/30 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:shadow-2xl hover:shadow-blue-500/40">
                            <span class="relative z-10 flex items-center gap-2">
                                See allocated seating
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                        <a href="{{ app_url('/sign_up') }}" class="inline-flex items-center justify-center rounded-2xl border border-white/20 bg-white/[0.06] px-8 py-4 text-lg font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:border-white/40 hover:bg-white/10">
                            Get Started Free
                        </a>
                    </div>
                    <p class="mt-6 text-sm text-gray-400">No credit card required. The seating chart maker stays free either way.</p>
                </div>
            </div>
        </div>
    </section>

    <x-marketing.more-tools />

    <x-marketing.related-pages />

    {{-- Load-bearing, not decoration: marketing.css hides every [data-reveal] element behind
         html.es-anim, so a page that sets that class and never loads the reveal observer renders
         completely blank below the nav. --}}
    @vite('resources/js/marketing-home.js')
    @vite('resources/js/seating-chart-maker.js')
</x-marketing-layout>
