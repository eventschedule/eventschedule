<x-marketing-layout :hp="true">
    <x-slot name="title">Free Event Agenda Maker: Printable Schedule or Itinerary</x-slot>
    <x-slot name="description">Make an event agenda, a day-by-day itinerary or a run of show in your browser, then print it, save a PDF, copy it as text or add it to a calendar. Free.</x-slot>
    <x-slot name="breadcrumbTitle">Event Agenda Maker</x-slot>

    {{-- A free tool, like /ticket-fee-calculator: people searching for an agenda, itinerary or
         event schedule template want to MAKE one, which a search answer cannot do for them.

         The tool is resources/js/components/AgendaMaker.vue (entry resources/js/agenda-maker.js).
         It runs in the visitor's browser alone and keeps the work in localStorage, which the page
         says. The one request it makes is "Publish as a live event" when pressed
         (AgendaPublish.vue, posting to the address in data-publish-url), which hands the agenda to
         the app's event form (App\Services\Events\AgendaHandoff); the page says that too. Nothing
         typed is ever server-rendered here, so there is no user text inside the Vue mount to guard.

         Printing: the maker teleports a second, light-only copy of the preview to <body> as
         #am-print-root, and the print rules below hide everything else, so Print (or Ctrl+P)
         prints the agenda and not the page.

         No FAQPage markup on purpose (docs/SEO plan of 2026-12, item 7): the questions are on the
         page for people and for AI answers, which read the page itself. --}}

    @php
        $examples = [
            [
                'id' => 'agenda',
                'name' => 'Agenda',
                'reader' => 'For the people attending',
                'body' => 'An agenda tells guests what happens and when, so they can plan their day around the parts they came for. It lists start times, the name of each session, who leads it and which room it is in. Keep it to what a guest needs: the tech checks, the catering delivery and the speaker who might run late belong in the run of show.',
                'example' => "Spring Members' Meeting, Saturday, May 9\n9:30 AM   Coffee and sign-in\n10:00 AM  Welcome from the chair, Dana Lee\n10:15 AM  Treasurer's report\n10:45 AM  Vote on the new bylaws\n11:30 AM  Open questions, then lunch",
            ],
            [
                'id' => 'itinerary',
                'name' => 'Itinerary',
                'reader' => 'For people traveling together',
                'body' => 'An itinerary is an agenda for something that moves: a wedding weekend, a team offsite, a school trip or a tour. It is organized by day, and every line says where to be as well as when, with an address or a meeting point wherever people have to find their own way. Say how long it takes to get from one place to the next, and give the times people must not miss, like a bus or a check-in.',
                'example' => "Day 1, Friday\n3:00 PM   Check in at Lakeside Lodge, 12 Shore Road\n6:30 PM   Welcome dinner at the boathouse, a 5-minute walk\nDay 2, Saturday\n8:45 AM   Bus to the trailhead leaves from the lodge door\n1:00 PM   Picnic lunch at the north lookout",
            ],
            [
                'id' => 'run-of-show',
                'name' => 'Run of show',
                'reader' => 'For the crew and the people on stage',
                'body' => 'A run of show is the running order the team works from, minute by minute. Every item is numbered, has a length, and says who is on and what has to happen: a microphone switched on, slides up, lights down, music in. Nobody in the audience sees it, so it can hold everything the agenda leaves out, and it is the document to update first when something moves.',
                'example' => "1. 7:00 PM (5 min)   Host walks on. Cue: house lights down\n2. 7:05 PM (20 min)  First act, Alex Moreno. Cue: handheld mic\n3. 7:25 PM (3 min)   Changeover. Cue: walk-in music\n4. 7:28 PM (25 min)  Panel, four chairs. Cue: slides on screen",
            ],
        ];

        $tips = [
            ['Write every time the same way', 'Pick 12-hour or 24-hour and use it everywhere, with the start time at the start of each line, where the eye looks for it. An end time is worth adding to anything people might want to leave early from.'],
            ['Leave room between items', 'Changeovers, questions and walking between rooms all take longer than planned. Five to ten minutes between sessions, and a proper break every ninety minutes or so, keeps the last item on time.'],
            ['Say where, not only when', 'A room name on an agenda, an address on an itinerary. If people have to find a door, a car park or a meeting point, that is part of the plan.'],
            ['Keep one current version', 'When a time changes, the agenda people already printed is wrong. Date each version, send the change to everyone who has the old one, and update the run of show before the agenda.'],
        ];

        $faqs = [
            [
                'q' => 'Is the agenda maker free, and do I need an account?',
                'a' => 'It is free and needs no account. It runs in your browser: nothing you type is sent to us or anyone else unless you press Publish as a live event, which sends that agenda to Event Schedule to copy into your new event. Your work is kept in this browser, so you can close the tab and come back to it; clearing your browser data, or using another device, starts you afresh.',
            ],
            [
                'q' => 'How do I save my agenda as a PDF?',
                'a' => 'Press Download PDF and choose Save as PDF as the printer in the print window (in Safari on a Mac, use the PDF button at the bottom of it). Only the agenda prints, on a white page, in the style you picked. More, beside it, also saves it as a picture for printing or sharing.',
            ],
            [
                'q' => 'Can I add the agenda to Google Calendar, Outlook or Apple Calendar?',
                'a' => 'Yes. Pick the date and give the first item a start time, then choose Add to calendar under More to download a calendar file with one entry for each item. Apple Calendar and Outlook open it directly; in Google Calendar, use Settings, then Import & export. Each entry keeps the time you typed, whatever time zone the calendar is in.',
            ],
            [
                'q' => 'What is the difference between an agenda, an itinerary and a run of show?',
                'a' => 'An agenda is for guests and says what happens when. An itinerary is an agenda over several days and places, so it is organized by day and says where to be. A run of show is for the team running the event: numbered, timed to the minute and full of cues the audience never sees.',
            ],
        ];
    @endphp

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Agenda Maker"
        description="A free event agenda maker that runs in the browser: type the times and sessions once and print an agenda, a day-by-day itinerary or a run of show, copy it as text or download it as a calendar file."
        keywords="event agenda maker, agenda maker, event agenda template, itinerary maker, run of show template, event schedule template, printable agenda" />
    </x-slot>

    {{-- Motion gate: the hidden pre-reveal states only apply when this class is present, so
         no-JS visitors, crawlers and reduced-motion users always see the whole page. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .text-gradient-agenda {
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 55%, #0891b2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .dark .text-gradient-agenda,
        .es-finale-panel .text-gradient-agenda {
            background: linear-gradient(135deg, #60a5fa 0%, #38bdf8 55%, #22d3ee 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* The copy of the agenda that prints (AgendaMaker.vue teleports it to <body>). */
        #am-print-root { display: none; }
        @media print {
            @page { margin: 14mm; }
            body > *:not(#am-print-root) { display: none !important; }
            html, body { background: #fff !important; }
            #am-print-root { display: block !important; color: #111827; font-size: 11pt; }
            #am-print-root .am-break { break-inside: avoid; }
            #am-print-root h4 { break-after: avoid; }
        }

        /* On a phone the maker has a bar of its own at the foot of the screen (Write, Style and
           Download PDF), so the support chat's launcher stays out of its way on this page. */
        @media (max-width: 1023.98px) {
            #es-support-chat-host { display: none !important; }
        }
        /* The phone's full-screen preview: the page under it does not scroll. */
        html.am-full-open, html.am-full-open body { overflow: hidden; }

        /* The date picker on a dark page. */
        .dark .flatpickr-calendar { background: #16161d; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.08); }
        .dark .flatpickr-calendar.arrowTop:after { border-bottom-color: #16161d; }
        .dark .flatpickr-calendar.arrowBottom:after { border-top-color: #16161d; }
        .dark .flatpickr-months .flatpickr-month,
        .dark .flatpickr-months .flatpickr-prev-month,
        .dark .flatpickr-months .flatpickr-next-month { color: #e5e7eb; fill: #e5e7eb; }
        .dark .flatpickr-current-month .flatpickr-monthDropdown-months { background: #16161d; color: #e5e7eb; }
        .dark span.flatpickr-weekday { color: #9ca3af; }
        .dark .flatpickr-day { color: #e5e7eb; }
        .dark .flatpickr-day:hover, .dark .flatpickr-day:focus { background: rgba(255, 255, 255, 0.08); border-color: transparent; }
        .dark .flatpickr-day.prevMonthDay, .dark .flatpickr-day.nextMonthDay, .dark .flatpickr-day.flatpickr-disabled { color: #6b7280; }
        .dark .flatpickr-day.today { border-color: #4E81FA; }
        .flatpickr-day.selected, .flatpickr-day.selected:hover { background: #2f5fd0; border-color: #2f5fd0; color: #fff; }
    </style>

    <x-marketing.tool-breadcrumb />

    <!-- ============================================================ -->
    <!-- Hero                                                         -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero relative flex items-center overflow-hidden bg-white pb-5 pt-6 dark:bg-[#0a0a0f] noise sm:pb-8 sm:pt-10 lg:pb-6 lg:pt-8">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 25% 70%, rgba(37, 99, 235, 0.24), rgba(37, 99, 235, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 75% 32%, rgba(14, 165, 233, 0.22), rgba(14, 165, 233, 0) 65%);"></div>
            <div class="es-rays absolute inset-0"></div>
            <div class="absolute inset-0 grid-pattern"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-5xl px-4 text-center sm:px-6 lg:px-8">
            <h1 class="es-balance mb-3 text-[1.9rem] font-black leading-[1.08] tracking-tight text-gray-900 dark:text-white sm:text-5xl">
                <x-marketing.hero-eyebrow class="es-fade-up es-d-1 mb-3 inline-flex items-center gap-2 rounded-full glass px-4 py-1.5 sm:mb-4">
                    <svg aria-hidden="true" class="h-5 w-5 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm-.375 5.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                    </svg>
                    <span class="text-sm font-medium tracking-wide text-gray-600 dark:text-gray-300">Free event agenda maker</span>
                </x-marketing.hero-eyebrow>
                <span class="es-mask"><span class="es-mask-line">Type the times once,</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="text-gradient-agenda">print the agenda</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 mx-auto max-w-3xl text-base text-gray-500 dark:text-gray-400 sm:text-lg">
                Free, no account. Print it, save a PDF or share it.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- The maker                                                    -->
    <!-- ============================================================ -->
    <section id="maker" class="relative scroll-mt-16 bg-white pb-16 pt-0 dark:bg-[#0a0a0f] lg:pb-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            {{-- The Vue mount. What is here is replaced when the maker starts, so it is only seen
                 with JavaScript off. --}}
            <div id="event-agenda-maker" data-vue-root data-publish-url="{{ route('agenda_maker.publish') }}" data-site-url="{{ marketing_url('/event-agenda-maker') }}">
                <div class="rounded-3xl border border-gray-200 bg-gray-50 p-6 text-center text-gray-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-gray-300">
                    <p class="font-semibold text-gray-900 dark:text-white">The agenda maker is loading.</p>
                    <p class="mt-2 text-sm">It needs JavaScript. If it does not appear, turn JavaScript on for this site, or use the guide below to write your agenda by hand.</p>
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
                    Agenda, itinerary <span class="text-gradient-agenda">or run of show?</span>
                </h2>
                <p class="mt-4 text-lg text-gray-500 dark:text-gray-400" data-reveal style="--reveal-delay: 0.08s;">
                    All three are a list of times, and people use the words loosely. The difference is who reads it, and so what it has to say. Many events need two of them: an agenda for the guests and a run of show for the team. Each one can be set in any of ten styles, from a classic serif to a bold poster, in your own color and with your logo, and saved as a PDF or a picture to share.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3" data-reveal-group="70">
                @foreach ($examples as $example)
                    <article id="{{ $example['id'] }}" class="flex scroll-mt-24 flex-col rounded-2xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-white/[0.04]" data-reveal="panel">
                        <p class="text-xs font-semibold uppercase tracking-wider text-sky-700 dark:text-sky-400">{{ $example['reader'] }}</p>
                        <h3 class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ $example['name'] }}</h3>
                        <p class="mt-3 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ $example['body'] }}</p>
                        <figure class="mt-auto pt-5">
                            <figcaption class="mb-2 text-xs font-semibold text-gray-500 dark:text-gray-400">Example</figcaption>
                            <pre dir="ltr" class="whitespace-pre-wrap break-words rounded-xl border border-gray-200 bg-gray-50 p-4 text-start font-mono text-xs leading-relaxed text-gray-800 dark:border-white/10 dark:bg-black/30 dark:text-gray-200">{{ $example['example'] }}</pre>
                        </figure>
                    </article>
                @endforeach
            </div>

            <div class="mt-12 rounded-3xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-white/[0.04] sm:p-8" data-reveal="panel">
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Four things that make an agenda easy to follow</h2>
                <div class="mt-6 grid grid-cols-1 gap-x-8 gap-y-6 md:grid-cols-2">
                    @foreach ($tips as [$tipTitle, $tipBody])
                        <div>
                            <h3 class="font-semibold text-gray-900 dark:text-white">{{ $tipTitle }}</h3>
                            <p class="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ $tipBody }}</p>
                        </div>
                    @endforeach
                </div>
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
                    Agenda maker questions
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
    <section id="claim" class="relative scroll-mt-24 bg-white px-2 pb-16 dark:bg-[#0a0a0f] sm:px-4 lg:pb-24">
        <div class="mx-auto max-w-6xl">
            <div class="es-finale-panel noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl shadow-blue-500/20 sm:px-12 lg:py-24" data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 50% 20%, rgba(37, 99, 235, 0.3), rgba(37, 99, 235, 0) 60%); opacity: 0.7;"></div>
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>

                <div class="relative z-10">
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Publish this as a live schedule <span class="text-gradient-agenda">people can follow</span>
                    </h2>
                    <p class="mx-auto mb-10 max-w-2xl text-lg text-gray-300 sm:text-xl">
                        A printed agenda is out of date the moment a time moves. On Event Schedule your event gets a page of its own with the agenda on it, which guests open on their phones, add to their calendars and follow for what comes next. When plans change, you change it in one place. Press Publish as a live event beside your agenda, and it is copied in for you.
                    </p>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="shrink-0 select-none font-mono text-sm text-gray-400 sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-2xl bg-gradient-to-r from-blue-600 to-sky-600 px-8 py-4 text-lg font-semibold text-white shadow-xl shadow-blue-500/30 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:shadow-2xl hover:shadow-blue-500/40">
                            <span class="relative z-10 flex items-center gap-2">
                                Get Started Free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>
                    <p class="mt-6 text-sm text-gray-400">No credit card required. The agenda maker stays free either way.</p>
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
    @vite('resources/js/agenda-maker.js')
</x-marketing-layout>
