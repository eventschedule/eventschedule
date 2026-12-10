<x-marketing-layout :hp="true">
    <x-slot name="title">Free Event Flyer Maker: Posters for Social Media and Print</x-slot>
    <x-slot name="description">Make an event flyer or poster in your browser: eight designs, your photo and logo, sizes for Instagram, stories, Facebook and print. Download a PNG or a PDF. Free.</x-slot>
    <x-slot name="breadcrumbTitle">Event Flyer Maker</x-slot>

    {{-- A free tool, like /event-agenda-maker: people searching for a flyer or poster maker want to
         MAKE one, which a search answer cannot do for them.

         The tool is resources/js/components/FlyerMaker.vue (entry resources/js/flyer-maker.js),
         drawing with resources/js/flyer-maker/render.js. It runs in the visitor's browser alone and
         keeps the work in localStorage, which the page says; the photo and logo are read from the
         visitor's disk. The one request it makes is "Publish as a live event" when pressed
         (PublishLiveEvent.vue with resources/js/flyer-maker/publish.js, posting to the address in
         data-publish-url), which hands the flyer's details and the flyer as a picture to the app's
         event form (App\Services\Events\FlyerHandoff); the page says that too. Nothing typed is
         ever server-rendered here, so there is no user text inside the Vue mount to guard. The fonts it
         draws with are this site's own copies (public/vendor/fonts), never a font host.

         The layout follows the agenda maker: the whole flyer is always in view, fitted to a sticky
         stage beside a panel of two tabs (Details, Design), and on a phone pinned small under the
         header with a bar at the foot of the screen; the pieces the two tools share are in
         resources/js/tools/.

         Printing: the maker draws the flyer at its full size into #fm-print-root, a child of
         <body>, and the print rules below hide everything else, so Print (or Ctrl+P after it)
         prints the flyer and not the page. The page size is set from script for A4 and Letter.

         No FAQPage markup on purpose (docs/SEO plan of 2026-12, item 7), and no HowTo: the
         questions are on the page for people and for AI answers, which read the page itself. --}}

    @php
        $tips = [
            ['One message, read in three seconds', 'People glance at a flyer on a wall or in a feed for a moment before deciding to look again. In that moment they should learn what the event is. Give the name the most space, cut the tagline to one line, and leave out anything that is not a reason to come.'],
            ['A clear order: name, then when, then where', 'Size tells the eye where to go. The name is the largest thing, the date and time come next, the place after that, and the small print (doors, age limits, who is presenting) is smallest. If two things are the same size, neither one stands out.'],
            ['The date, the time and the place, in full', 'Write the weekday with the date ("Friday, March 13"), the start time, and the venue with its street or the platform for an online event. A flyer is often seen weeks ahead and away from the place it is about, so nothing should have to be looked up.'],
            ['One picture, with room for the words', 'A photo of the performer, the room or the crowd works better than a collage. Choose one with a calm area for the text, or let the design put the words on a dark band; light text on a bright photo is the most common reason a flyer cannot be read.'],
            ['One next step: a link or a QR code', 'Tell people exactly where to go: a short web address, and on paper a QR code that opens the same page. Point it at a page that says everything the flyer could not, with the tickets or the sign-up on it. Scan the printed code with your own phone before you put up a hundred copies.'],
            ['The right size for where it goes', 'A square post for the Instagram feed, a tall story with the words kept away from the top and bottom edges, a wide image for a Facebook event cover, and A4 or US Letter at 300 dpi for print. This maker draws every design in all five, so you only type the details once.'],
        ];

        $faqs = [
            [
                'q' => 'Is the flyer maker free, and do I need an account?',
                'a' => 'It is free and needs no account. It runs in your browser: nothing you type and no picture you add is sent to us or anyone else unless you choose to publish it as a live event, which sends that flyer, as a picture, and its details to Event Schedule to make your new event. Your flyer is kept in this browser, so you can close the tab and come back to it; clearing your browser data, or using another device, starts you afresh. There is no watermark on what you download.',
            ],
            [
                'q' => 'Can I use my own photo and logo?',
                'a' => 'Yes. Add a photo and a logo from your computer or phone; they stay there and are never uploaded on their own. Press Adjust beside the photo and click the part that matters, like a face, or drag the flyer itself, and every design and size crops around it. A logo with a see-through background is placed straight on the design, with a small tile behind it when it would otherwise disappear into the color.',
            ],
            [
                'q' => 'How do I print the flyer or save it as a PDF?',
                'a' => 'Choose Print above the flyer, then press Download PDF and pick Save as PDF as the printer in the print window (in Safari on a Mac, use the PDF button at the bottom of it). Only the flyer prints, sized to fill the sheet; A4 or US Letter is under Design, Customize, Paper. Most home printers cannot print to the very edge, so leave the scale at 100% and expect a thin white border.',
            ],
            [
                'q' => 'Does it work for a flyer in Hebrew or Arabic?',
                'a' => 'Yes. Type the event name in Hebrew or Arabic and the whole flyer is laid out from right to left, with a typeface made for that script and the date written in that language. You can also choose the language of the date yourself, for a flyer in English with the date in Spanish, for example.',
            ],
        ];
    @endphp

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Flyer Maker"
        description="A free event flyer and poster maker that runs in the browser: eight designs, a photo and a logo, and sizes for an Instagram post, a story, a Facebook event cover, A4 and US Letter, downloaded as a PNG or printed to PDF."
        keywords="event flyer maker, flyer maker, poster maker, event poster, free flyer template, instagram flyer, printable flyer" />
    </x-slot>

    {{-- Motion gate: the hidden pre-reveal states only apply when this class is present, so
         no-JS visitors, crawlers and reduced-motion users always see the whole page. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .text-gradient-flyer {
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 55%, #0891b2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .dark .text-gradient-flyer,
        .es-finale-panel .text-gradient-flyer {
            background: linear-gradient(135deg, #60a5fa 0%, #38bdf8 55%, #22d3ee 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* The flyer that prints (FlyerMaker.vue draws it into this element, a child of <body>). */
        #fm-print-root { display: none; }
        @media print {
            body > *:not(#fm-print-root) { display: none !important; }
            html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
            #fm-print-root { display: block !important; }
            #fm-print-root img { display: block; max-width: 100%; }
        }

        /* On a phone the maker has a bar of its own at the foot of the screen (Details, Design and
           the download), so the support chat's launcher stays out of its way on this page. */
        @media (max-width: 1023.98px) {
            #es-support-chat-host { display: none !important; }
        }
        /* The phone's full-screen flyer: the page under it does not scroll. */
        html.fm-full-open, html.fm-full-open body { overflow: hidden; }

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
                        <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                    </svg>
                    <span class="text-sm font-medium tracking-wide text-gray-600 dark:text-gray-300">Free event flyer maker</span>
                </x-marketing.hero-eyebrow>
                <span class="es-mask"><span class="es-mask-line">Type the details once,</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="text-gradient-flyer">get a flyer in every size</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 mx-auto max-w-3xl text-base text-gray-500 dark:text-gray-400 sm:text-lg">
                Free, no account. Download it for Instagram or print it.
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
            <div id="event-flyer-maker" data-vue-root data-publish-url="{{ route('flyer_maker.publish') }}" data-font-base="{{ asset('vendor/fonts') }}" data-languages="{{ json_encode(array_keys(config('app.supported_languages'))) }}">
                <div class="rounded-3xl border border-gray-200 bg-gray-50 p-6 text-center text-gray-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-gray-300">
                    <p class="font-semibold text-gray-900 dark:text-white">The flyer maker is loading.</p>
                    <p class="mt-2 text-sm">It needs JavaScript. If it does not appear, turn JavaScript on for this site, or use the guide below to plan your flyer. It runs in your browser, and nothing you add leaves it unless you choose to publish it as a live event.</p>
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
                    What makes a flyer <span class="text-gradient-flyer">actually work</span>
                </h2>
                <p class="mt-4 text-lg text-gray-500 dark:text-gray-400" data-reveal style="--reveal-delay: 0.08s;">
                    A good event flyer is not the one with the most on it. It answers three questions at a glance (what is it, when is it, where is it) and then tells people what to do next. Six things make the difference, whether it is going on a lamppost or into a feed.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="70">
                @foreach ($tips as $i => [$tipTitle, $tipBody])
                    <article class="flex flex-col rounded-2xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-white/[0.04]" data-reveal="panel">
                        <p class="text-xs font-semibold uppercase tracking-wider text-sky-700 dark:text-sky-400">{{ $i + 1 }} of {{ count($tips) }}</p>
                        <h3 class="mt-1 text-lg font-bold text-gray-900 dark:text-white">{{ $tipTitle }}</h3>
                        <p class="mt-3 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ $tipBody }}</p>
                    </article>
                @endforeach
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
                    Flyer maker questions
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
                        Make the event page <span class="text-gradient-flyer">this flyer points to</span>
                    </h2>
                    <p class="mx-auto mb-10 max-w-2xl text-lg text-gray-300 sm:text-xl">
                        A flyer gets people to look. The page gets them in the door. On Event Schedule every event gets a free page with the date, a map, an add-to-calendar button and free registration with a guest limit if you need one, and this flyer can be the picture at the top of it. Press Publish it as a free event page under your flyer, and its details and the flyer itself are brought in for you. Put the page's link or QR code on the flyer. Selling paid tickets is part of the Pro plan, with no platform fee from us.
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
                    <p class="mt-6 text-sm text-gray-400">No credit card required. The flyer maker stays free either way.</p>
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
    @vite('resources/js/flyer-maker.js')
</x-marketing-layout>
