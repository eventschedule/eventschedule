<x-marketing-layout :hp="true">
    <x-slot name="title">Free Add to Calendar Link Generator: Google, Outlook, Apple</x-slot>
    <x-slot name="description">Make add to calendar links for Google, Outlook, Office 365 and Yahoo, an .ics file for Apple Calendar, and a button for your site or email. Free.</x-slot>
    <x-slot name="breadcrumbTitle">Add to Calendar Link Generator</x-slot>

    {{-- A free tool, like /event-agenda-maker: people searching for an add to calendar link or
         button generator want to MAKE one, which a search answer cannot do for them.

         The tool is resources/js/components/AddToCalendarGenerator.vue (entry
         resources/js/add-to-calendar.js), and every link, the .ics file and the button's code come
         from resources/js/add-to-calendar/calendar-links.js. It runs in the visitor's browser
         alone: there is no form, no request, and the work is kept in localStorage, which the page
         says. Nothing typed is ever server-rendered, so there is no user text inside the Vue mount
         to guard. The button's preview is an iframe with srcdoc and a sandbox without scripts.

         What the finale says our event pages do is FeedController::downloadIcal() (?to=google and
         ?to=outlook build the entry from the event when pressed), the Add to Calendar menu of
         event/show-guest, the calendar links <x-email.event> puts in ticket mail, and the live
         feed of docs/sharing#calendar-feeds. Check those before changing a word of it.

         No FAQPage markup on purpose (docs/SEO plan of 2026-12, item 7): the questions are on the
         page for people and for AI answers, which read the page itself. --}}

    @php
        $services = [
            [
                'name' => 'Google Calendar',
                'body' => 'The link opens Google Calendar\'s new event screen with the title, dates, description and place filled in. The times are written in UTC, ending in Z, so they land on the right hour whatever time zone the guest\'s calendar is set to, and the ctz value tells Google which zone the event belongs to. An all-day event gets dates alone, and its end is the day after the last day.',
                'example' => "calendar.google.com/calendar/render\n?action=TEMPLATE&text=Open%20House\n&dates=20261211T230000Z/20261212T010000Z\n&ctz=America/New_York",
            ],
            [
                'name' => 'Outlook.com and Office 365',
                'body' => 'One link on two hosts: outlook.live.com for personal Microsoft accounts and outlook.office.com for work and school accounts. Someone signed in to the other kind lands on a sign-in page, which is why a good button offers both. The start and end go in startdt and enddt, and allday=true takes dates instead of times.',
                'example' => "outlook.office.com/calendar/0/action/compose\n?subject=Open%20House\n&startdt=2026-12-11T23:00:00Z\n&enddt=2026-12-12T01:00:00Z&allday=false",
            ],
            [
                'name' => 'Yahoo Calendar',
                'body' => 'Yahoo takes the title, a start (st) and an end (et), the description as desc and the place as in_loc. It is the odd one out for all-day events: it wants dur=allday, and the end is the last day itself rather than the day after it.',
                'example' => "calendar.yahoo.com/?v=60\n&title=Open%20House\n&st=20261211T230000Z\n&et=20261212T010000Z",
            ],
            [
                'name' => 'Apple Calendar',
                'body' => 'Apple Calendar has no link at all. It adds events from an .ics file, a short text file in the iCalendar format (RFC 5545). Opened on a Mac, an iPhone or an iPad, the file offers to add the event, and Outlook on the desktop, Thunderbird and most other calendar apps read the same file. Put it on your site, attach it to an email, or let an event page serve it.',
                'example' => "BEGIN:VEVENT\nDTSTART;TZID=America/New_York:20261211T180000\nDTEND;TZID=America/New_York:20261211T200000\nSUMMARY:Open House\nEND:VEVENT",
            ],
        ];

        $mistakes = [
            ['A time with no time zone', '"7 PM" in a link with no zone is read in the zone of whoever opens it, so a guest in another city gets the wrong hour. Name the zone the event happens in, or write the time in UTC, as the links above do.'],
            ['A fixed offset instead of a zone', 'New York is five hours behind UTC in winter and four in summer, so a link built with -05:00 is an hour out for half the year. Work the offset out for the date of the event from the zone\'s name, America/New_York rather than EST.'],
            ['An all-day event that ends on its last day', 'Google, Outlook and the .ics format all take the end of an all-day event as the day after it, so a one-day event on May 9 ends on May 10. Give May 9 as the end and some calendars show nothing at all.'],
            ['An .ics file that bends the format', 'Commas, semicolons and line breaks in the text have to be escaped, lines longer than 75 bytes folded, and every line ended with a carriage return and a line feed. Apple Calendar and Outlook forgive a lot; other calendars drop a file that gets these wrong without a word.'],
            ['A description that makes the link too long', 'Everything rides inside the address, and some email and chat apps cut a link off at around 2,000 characters. Keep the description to a line or two and put the rest on your event page.'],
        ];

        $faqs = [
            [
                'q' => 'Is the generator free, and is my event stored anywhere?',
                'a' => 'It is free and needs no account. The links, the .ics file and the button are made in your browser, and nothing you type is sent to us or anyone else. Your last event is kept in this browser so you can come back to it; clearing your browser data, or using another device, starts you afresh.',
            ],
            [
                'q' => 'Why is there no Apple Calendar link?',
                'a' => 'Apple Calendar has no web address for adding an event: it adds events from .ics files. Download the .ics here and attach it to an email, or upload it to your website and paste its address into the button builder, so the button links Apple Calendar to it. On an iPhone or iPad, opening an .ics file from a web page offers to add the event to Calendar.',
            ],
            [
                'q' => 'Does the add to calendar button work in emails?',
                'a' => 'Use the Email or Plain text version for that. The website button opens a menu built from an HTML details element and a stylesheet, which most email apps remove, and email apps also block links that carry a file inside them. The email version is a row of links with every style written inline, and it links Apple Calendar only to an .ics file at a web address.',
            ],
            [
                'q' => 'Can I change the event after I have shared the links?',
                'a' => 'Not through the same links. Each one carries the details as they were when you made it, and people who already added the event keep the entry they saved. Make new links and send them again, and say what changed. On an Event Schedule event page, the Add to calendar button reads the event as it is when someone presses it, and people who subscribe to your schedule\'s calendar feed see the change on their own.',
            ],
        ];
    @endphp

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Add to Calendar Link Generator"
        description="A free add to calendar link generator that runs in the browser: type an event once and get links for Google Calendar, Outlook.com, Office 365 and Yahoo, an .ics file for Apple Calendar, and a copy-paste add to calendar button for a website or an email."
        keywords="add to calendar link generator, add to calendar button generator, add to calendar link, google calendar link generator, ics file generator, outlook calendar link, add to calendar html" />
    </x-slot>

    {{-- Motion gate: the hidden pre-reveal states only apply when this class is present, so
         no-JS visitors, crawlers and reduced-motion users always see the whole page. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .text-gradient-atc {
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 55%, #0891b2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .dark .text-gradient-atc,
        .es-finale-panel .text-gradient-atc {
            background: linear-gradient(135deg, #60a5fa 0%, #38bdf8 55%, #22d3ee 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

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
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-3.75h.008v.008H12V15Zm0-3h-.008v-.008H12V12Zm0 0v3m0-3h3m-3 0H9" />
                    </svg>
                    <span class="text-sm font-medium tracking-wide text-gray-600 dark:text-gray-300">Free add to calendar link generator</span>
                </x-marketing.hero-eyebrow>
                <span class="es-mask"><span class="es-mask-line">Type the event once,</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="text-gradient-atc">add it to any calendar</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 mx-auto max-w-3xl text-lg text-gray-500 dark:text-gray-400 sm:text-xl">
                Make add to calendar links for Google Calendar, Outlook, Office 365 and Yahoo, an .ics file for Apple Calendar, and a button to paste into your website or your email. No account, and nothing you type leaves your browser.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- The generator                                                -->
    <!-- ============================================================ -->
    <section id="generator" class="relative scroll-mt-24 bg-white pb-16 pt-4 dark:bg-[#0a0a0f] lg:pb-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            {{-- The Vue mount. What is here is replaced when the generator starts, so it is only
                 seen with JavaScript off. --}}
            <div id="add-to-calendar-generator" data-vue-root>
                <div class="rounded-3xl border border-gray-200 bg-gray-50 p-6 text-center text-gray-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-gray-300">
                    <p class="font-semibold text-gray-900 dark:text-white">The add to calendar generator is loading.</p>
                    <p class="mt-2 text-sm">It needs JavaScript. If it does not appear, turn JavaScript on for this site, or use the guide below to build the links by hand.</p>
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
                    How add to calendar links <span class="text-gradient-atc">work</span>
                </h2>
                <p class="mt-4 text-lg text-gray-500 dark:text-gray-400" data-reveal style="--reveal-delay: 0.08s;">
                    An add to calendar link is a web address that opens a calendar's new event screen with the details already in it. Nothing is added until the guest presses Save, and the event is stored nowhere but in the link itself. Each calendar spells the address its own way.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2" data-reveal-group="70">
                @foreach ($services as $service)
                    <article class="flex flex-col rounded-2xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-white/[0.04]" data-reveal="panel">
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">{{ $service['name'] }}</h3>
                        <p class="mt-3 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ $service['body'] }}</p>
                        <figure class="mt-auto pt-5">
                            <figcaption class="mb-2 text-xs font-semibold text-gray-500 dark:text-gray-400">Example</figcaption>
                            <pre dir="ltr" class="whitespace-pre-wrap break-all rounded-xl border border-gray-200 bg-gray-50 p-4 text-start font-mono text-xs leading-relaxed text-gray-800 dark:border-white/10 dark:bg-black/30 dark:text-gray-200">{{ $service['example'] }}</pre>
                        </figure>
                    </article>
                @endforeach
            </div>

            <div class="mt-12 rounded-3xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-white/[0.04] sm:p-8" data-reveal="panel">
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Common mistakes, and how the links above avoid them</h2>
                <div class="mt-6 grid grid-cols-1 gap-x-8 gap-y-6 md:grid-cols-2">
                    @foreach ($mistakes as [$mistakeTitle, $mistakeBody])
                        <div>
                            <h3 class="font-semibold text-gray-900 dark:text-white">{{ $mistakeTitle }}</h3>
                            <p class="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ $mistakeBody }}</p>
                        </div>
                    @endforeach
                    <div>
                        <h3 class="font-semibold text-gray-900 dark:text-white">Expecting a link to change with the event</h3>
                        <p class="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-400">A link or a file is a copy of the details on the day it was made. If the event might move, link people to a page that always has the current details, and let that page make the calendar links.</p>
                    </div>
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
                    Add to calendar questions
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
                        Add to calendar links that <span class="text-gradient-atc">keep up with your event</span>
                    </h2>
                    <p class="mx-auto mb-10 max-w-2xl text-lg text-gray-300 sm:text-xl">
                        On Event Schedule every event gets a free page with an Add to calendar button for Google Calendar, Apple Calendar and Outlook. It reads the event as it is when someone presses it, so a time you move is the time the next guest adds, and the ticket emails carry the same links. Guests can also subscribe to your whole schedule as a calendar that updates itself when a date changes.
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
                    <p class="mt-6 text-sm text-gray-400">No credit card required. The generator stays free either way.</p>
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
    @vite('resources/js/add-to-calendar.js')
</x-marketing-layout>
