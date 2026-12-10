<x-marketing-layout :hp="true">
    <x-slot name="title">Free Event Planning Tools: Agendas, Ticket Fees and More</x-slot>
    <x-slot name="description">Free event planning tools that run in your browser: make an agenda, an itinerary or a run of show, and see what ticket fees cost. No account needed.</x-slot>
    <x-slot name="breadcrumbTitle">Free Tools</x-slot>

    {{-- The hub of the free tools. The list is config/marketing_tools.php through
         App\Services\Marketing\FreeTools::available(), which keeps only the tools whose route
         exists: a tool still being built is written there ahead of time and appears here the day
         its page does. Each card's picture is marketing/partials/tool-preview.

         What the page promises of every tool (free, no account, nothing typed leaves the browser)
         is the condition for being on the list; see the note at the top of the config. --}}

    @php
        $tools = \App\Services\Marketing\FreeTools::available();
        $grid = \App\Services\Marketing\FreeTools::grid(count($tools));
        $arrow = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>';

        $promises = [
            [
                'title' => 'Free, with no account',
                'body' => 'No sign-up and no trial that runs out. The tools are how people find Event Schedule, and the useful ones are the ones they come back to.',
                'icon' => 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
            ],
            [
                'title' => 'Nothing leaves your browser',
                'body' => 'Every tool does its work on your own device. What you type is not sent to us or to anyone else unless you choose to publish it as an event, and where a tool keeps your work for next time, it keeps it in this browser only.',
                'icon' => 'M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z',
            ],
            [
                'title' => 'Made by the Event Schedule team',
                'body' => 'The same people who build the event calendar and ticketing platform, so each tool knows how events are really run. Its code is in the same public repository as the rest of the app.',
                'icon' => 'M17.25 6.75 22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3-4.5 16.5',
            ],
        ];

        $structuredData = array_merge(
            \App\Services\Marketing\SeoUtils::webPage(
                'Free Event Planning Tools',
                'Free tools from Event Schedule for planning an event, which run in the browser with no account.',
                null,
                'free event planning tools, event planning tools, free event tools, event agenda maker, ticket fee calculator'
            ),
            [
                '@type' => 'CollectionPage',
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'name' => 'Free event planning tools',
                    'numberOfItems' => count($tools),
                    'itemListElement' => array_map(fn ($tool, $index) => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $tool['title'],
                        'description' => $tool['description'],
                        'url' => $tool['url'],
                    ], $tools, array_keys($tools)),
                ],
            ]
        );
    @endphp

    <x-slot name="structuredData">
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {!! \App\Services\Marketing\SeoUtils::jsonLd($structuredData) !!}
    </script>
    </x-slot>

    <style {!! nonce_attr() !!}>
        {{-- ==============================================================
           The grid. Its column counts come from FreeTools::grid(), which
           also says how many cards at the front span two columns, so the
           last row is always full at every width.
           ============================================================== --}}
        .tl-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; grid-auto-flow: row dense; }
        @media (min-width: 640px) {
            .tl-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .tl-grid[data-lg="1"] { grid-template-columns: minmax(0, 1fr); }
            .tl-grid .is-wide-sm { grid-column: span 2; }
        }
        @media (min-width: 1024px) {
            .tl-grid[data-lg="3"] { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .tl-grid .is-wide-sm { grid-column: auto; }
            .tl-grid .is-wide-lg { grid-column: span 2; }
        }

        .tl-card { display: flex; flex-direction: column; padding: 0.75rem; transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease; }
        .tl-card:hover { transform: translateY(-3px); box-shadow: var(--hp-pop-shadow); border-color: var(--hp-line-2); }
        .tl-card-body { display: flex; flex: 1; flex-direction: column; padding: 1.25rem 0.75rem 0.75rem; }
        .tl-card-name { display: flex; align-items: center; gap: 0.6rem; }
        .tl-card-name svg { width: 1.5rem; height: 1.5rem; flex: none; color: var(--hp-blue); }
        #hp .tl-card .hp-h3 { font-size: clamp(1.3rem, 0.6vw + 1.1rem, 1.6rem); }
        .tl-card-desc { margin-top: 0.6rem; color: var(--hp-ink-2); line-height: 1.55; text-wrap: pretty; }
        .tl-card .hp-more { margin-top: auto; padding-top: 1.1rem; }
        .tl-card .hp-more::after { content: ""; position: absolute; inset: 0; border-radius: inherit; }
        .tl-card .hp-more:focus-visible { outline: none; }
        .tl-card:has(.hp-more:focus-visible) { outline: 2px solid var(--hp-blue); outline-offset: 3px; }

        #hp .tl-tools { padding-top: clamp(0.5rem, 2vw, 1.5rem); }
        .tl-empty { padding: 2.5rem 1.5rem; text-align: center; color: var(--hp-ink-2); }

        {{-- ==============================================================
           The pictures (marketing/partials/tool-preview). A tinted stage
           with one white "sheet" on it, in both modes: what the tools make
           is printed, shared or pasted, so it is drawn light.
           ============================================================== --}}
        .tl-shot {
            position: relative; display: flex; align-items: center; justify-content: center;
            height: 15rem; overflow: hidden; border-radius: 0.9rem; padding: 1.25rem;
            background:
                radial-gradient(circle at 20% 15%, rgba(78, 129, 250, 0.22), rgba(78, 129, 250, 0) 55%),
                radial-gradient(circle at 85% 90%, rgba(34, 211, 238, 0.2), rgba(34, 211, 238, 0) 55%),
                var(--hp-bg-3);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            color: #0a1020;
            user-select: none;
        }
        .dark .tl-shot {
            background:
                radial-gradient(circle at 20% 15%, rgba(78, 129, 250, 0.3), rgba(78, 129, 250, 0) 55%),
                radial-gradient(circle at 85% 90%, rgba(34, 211, 238, 0.18), rgba(34, 211, 238, 0) 55%),
                #0b1122;
        }
        .tl-paper {
            width: 100%; max-width: 20rem; border-radius: 0.75rem; background: #fff; padding: 0.9rem 1rem;
            box-shadow: 0 1px 2px rgba(10, 16, 32, 0.08), 0 16px 32px -18px rgba(10, 16, 32, 0.45);
            transition: transform 0.3s ease;
        }
        .tl-card:hover .tl-paper, .tl-card:hover .tl-flyer { transform: translateY(-4px) rotate(-0.6deg); }
        .tl-paper-title { font-size: 0.8rem; font-weight: 700; letter-spacing: -0.01em; color: #0a1020; }
        .tl-paper-sub { margin-top: 0.1rem; font-size: 0.68rem; color: #56617c; }

        .tl-seg { display: inline-flex; gap: 0.15rem; margin-bottom: 0.65rem; padding: 0.15rem; border-radius: 0.5rem; background: #eef1f8; font-size: 0.6rem; font-weight: 600; color: #56617c; }
        .tl-seg span { padding: 0.15rem 0.45rem; border-radius: 0.35rem; }
        .tl-seg .is-on { background: #fff; color: #1d4ed8; box-shadow: 0 1px 2px rgba(10, 16, 32, 0.12); }
        .tl-rows { margin-top: 0.6rem; display: grid; gap: 0.1rem; }
        .tl-rows li { display: flex; gap: 0.6rem; padding: 0.3rem 0; border-top: 1px solid #edf0f6; font-size: 0.7rem; }
        .tl-time { width: 3.6rem; flex: none; font-family: ui-monospace, 'SF Mono', Menlo, monospace; font-size: 0.64rem; font-weight: 600; color: #1d4ed8; }
        .tl-item { color: #26304a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .tl-bars { margin-top: 0.7rem; display: grid; gap: 0.55rem; }
        .tl-bars li { display: grid; grid-template-columns: 5.6rem minmax(0, 1fr) 2.6rem; align-items: center; gap: 0.5rem; font-size: 0.66rem; color: #36405a; }
        .tl-bar-name { display: flex; flex-direction: column; line-height: 1.2; font-weight: 600; }
        .tl-bar-name em { font-style: normal; font-weight: 600; font-size: 0.56rem; color: #047857; }
        .tl-bar-track { height: 0.55rem; border-radius: 99px; background: #eef1f8; overflow: hidden; }
        .tl-bar { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #fb7185, #e11d48); }
        .tl-bars .is-ours .tl-bar { background: linear-gradient(90deg, #4e81fa, #0ea5e9); }
        .tl-bar-sum { text-align: end; font-weight: 700; font-variant-numeric: tabular-nums; color: #0a1020; }

        .tl-seating { max-width: 19rem; }
        .tl-stage { margin: 0 auto 0.7rem; width: 60%; padding: 0.2rem 0; border-radius: 0.35rem; background: #1e293b; color: #fff; text-align: center; font-size: 0.56rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; }
        .tl-tables { display: flex; justify-content: space-around; padding: 0.55rem 0.2rem 0.65rem; }
        .tl-table { position: relative; width: 2.1rem; height: 2.1rem; }
        .tl-table-top { position: absolute; inset: 0.45rem; display: grid; place-items: center; border-radius: 50%; background: #e0e8ff; color: #1d4ed8; font-size: 0.55rem; font-weight: 700; }
        .tl-chair { position: absolute; left: 50%; top: 50%; width: 0.42rem; height: 0.42rem; margin: -0.21rem; border-radius: 50%; border: 1.5px solid #93a4c8; background: #fff; transform: rotate(var(--a)) translateY(-1.05rem); }
        .tl-chair.is-taken, .tl-seatrows i.is-taken { border-color: #2f66ea; background: #2f66ea; }
        .tl-seatrows { display: grid; gap: 0.3rem; justify-items: center; padding-top: 0.55rem; border-top: 1px dashed #d5dbe8; }
        .tl-seatrows div { display: flex; gap: 0.3rem; }
        .tl-seatrows i { width: 0.55rem; height: 0.55rem; border-radius: 0.15rem; border: 1.5px solid #93a4c8; background: #fff; }

        .tl-flyer {
            display: flex; flex-direction: column; width: 9.5rem; height: 12.6rem; padding: 0.9rem 0.85rem 0.75rem; border-radius: 0.5rem;
            background: radial-gradient(circle at 80% 10%, rgba(103, 232, 249, 0.55), rgba(103, 232, 249, 0) 45%), linear-gradient(160deg, #0b1f5c 0%, #1d4ed8 55%, #0ea5e9 100%);
            color: #fff; box-shadow: 0 1px 2px rgba(10, 16, 32, 0.1), 0 20px 36px -16px rgba(10, 16, 32, 0.55);
            transform: rotate(-2deg); transition: transform 0.3s ease;
        }
        .tl-flyer-kicker { font-size: 0.5rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #a5f3fc; }
        .tl-flyer-title { margin-top: 0.45rem; font-family: var(--hp-display); font-size: 1.45rem; font-weight: 900; line-height: 0.95; letter-spacing: -0.03em; }
        .tl-flyer-when { margin-top: 0.55rem; font-size: 0.6rem; font-weight: 700; }
        .tl-flyer-foot { display: flex; align-items: flex-end; justify-content: space-between; margin-top: auto; font-size: 0.5rem; color: #dbeafe; }
        .tl-flyer-foot i { width: 1.4rem; height: 1.4rem; border-radius: 0.15rem; background: #fff; background-image: repeating-linear-gradient(90deg, #0b1f5c 0 2px, transparent 2px 4px), repeating-linear-gradient(0deg, #0b1f5c 0 2px, transparent 2px 5px); background-blend-mode: multiply; border: 2px solid #fff; }

        .tl-cal { max-width: 17rem; }
        .tl-cal-event { display: flex; align-items: center; gap: 0.6rem; }
        .tl-cal-day { display: grid; width: 2.3rem; flex: none; place-items: center; padding: 0.2rem 0; border-radius: 0.45rem; background: #e0e8ff; color: #1d4ed8; font-size: 0.52rem; font-weight: 700; text-transform: uppercase; line-height: 1.1; }
        .tl-cal-day b { font-size: 0.95rem; }
        .tl-cal-event strong { display: block; font-size: 0.78rem; color: #0a1020; }
        .tl-cal-event small { display: block; font-size: 0.62rem; color: #56617c; }
        .tl-cal-btn { display: inline-flex; align-items: center; gap: 0.25rem; margin-top: 0.75rem; padding: 0.35rem 0.65rem; border-radius: 0.45rem; background: #2f66ea; color: #fff; font-size: 0.66rem; font-weight: 700; }
        .tl-cal-btn svg { width: 0.8rem; height: 0.8rem; }
        .tl-cal-menu { margin-top: 0.3rem; width: 9.5rem; padding: 0.25rem; border-radius: 0.5rem; border: 1px solid #e3e8f2; background: #fff; box-shadow: 0 10px 24px -14px rgba(10, 16, 32, 0.45); font-size: 0.64rem; color: #26304a; }
        .tl-cal-menu li { padding: 0.25rem 0.45rem; border-radius: 0.3rem; }
        .tl-cal-menu li:first-child { background: #eef3ff; color: #1d4ed8; font-weight: 600; }

        .tl-qr { display: flex; align-items: center; gap: 1rem; max-width: 17rem; }
        .tl-qr-code { display: grid; grid-template-columns: repeat(var(--n), 1fr); width: 6.5rem; height: 6.5rem; flex: none; padding: 0.35rem; background: #fff; }
        .tl-qr-code i.is-on { background: #0a1020; }
        .tl-qr-caption { font-size: 0.66rem; color: #56617c; }
        .tl-qr-caption strong { display: block; margin-bottom: 0.15rem; font-size: 0.85rem; color: #0a1020; }

        .tl-icon-only { display: grid; place-items: center; max-width: 8rem; aspect-ratio: 1; color: #2f66ea; }
        .tl-icon-only svg { width: 3rem; height: 3rem; }

        {{-- The three promises. --}}
        .tl-promises { display: grid; gap: 1rem; margin-top: clamp(2rem, 4vw, 3rem); }
        @media (min-width: 768px) { .tl-promises { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .tl-promise { padding: 1.6rem 1.5rem; }
        .tl-promise svg { width: 1.6rem; height: 1.6rem; color: var(--hp-blue); }
        .tl-promise h3 { margin-top: 0.9rem; font-size: 1.15rem; font-weight: 750; font-variation-settings: 'wght' 750; letter-spacing: -0.02em; color: var(--hp-ink); }
        .tl-promise p { margin-top: 0.5rem; color: var(--hp-ink-2); line-height: 1.55; }

        @media (prefers-reduced-motion: reduce) {
            .tl-card, .tl-paper, .tl-flyer { transition: none; }
            .tl-card:hover, .tl-card:hover .tl-paper { transform: none; }
            .tl-card:hover .tl-flyer { transform: rotate(-2deg); }
        }
    </style>

    {{-- ============================================================
         Hero: the headline and nothing else.
         ============================================================ --}}
    <section id="top" class="es-hero hp-hero is-short">
        <div class="hp-hero-sky" aria-hidden="true"></div>

        <div class="hp-hero-copy">
            <h1 class="hp-h1">
                <x-marketing.hero-eyebrow class="es-fade-up es-d-1 hp-eyebrow">
                    <span class="hp-live" aria-hidden="true"><i></i></span>
                    Free event planning tools
                </x-marketing.hero-eyebrow>
                <span class="es-mask"><span class="es-mask-line">The small jobs before an event,</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="hp-ink-grad">done in your browser</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 hp-sub">
                Free tools for the planning that comes before the doors open. No account, nothing to install, and nothing you type leaves your browser unless you choose to publish it.
            </p>
        </div>
    </section>

    {{-- ============================================================
         The tools.
         ============================================================ --}}
    <section id="tools" class="hp-sec is-tight tl-tools">
        <div class="hp-wrap">
            @if ($tools)
                <ul class="tl-grid" data-lg="{{ $grid['lg'] }}" data-reveal-group="70">
                    @foreach ($tools as $index => $tool)
                        <li id="{{ $tool['key'] }}" @class([
                            'hp-card tl-card scroll-mt-24',
                            'is-wide-sm' => $index < $grid['spanSm'],
                            'is-wide-lg' => $index < $grid['spanLg'],
                        ]) data-reveal="panel">
                            @include('marketing.partials.tool-preview', ['tool' => $tool])
                            <div class="tl-card-body">
                                <h2 class="hp-h3 tl-card-name">
                                    <svg fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $tool['icon'] }}" /></svg>
                                    {{ $tool['title'] }}
                                </h2>
                                <p class="tl-card-desc">{{ $tool['description'] }}</p>
                                <a href="{{ $tool['url'] }}" class="hp-more">Use it free<span class="sr-only">: {{ $tool['title'] }}</span> {!! $arrow !!}</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="hp-card tl-empty">The tools are on their way. In the meantime, everything Event Schedule does is on the <a href="{{ marketing_url('/features') }}" class="hp-inline">features page</a>.</p>
            @endif
        </div>
    </section>

    {{-- ============================================================
         Why they are free, and why that is safe.
         ============================================================ --}}
    <section id="why-free" class="hp-sec hp-alt">
        <div class="hp-wrap">
            <div class="hp-head" data-reveal>
                <span class="hp-kicker">Why they are free</span>
                <h2 class="hp-h2">Useful on their own, <span class="hp-ink-grad">private by design.</span></h2>
                <p class="hp-lead">Each tool does one job well enough that you would use it even if you never heard of Event Schedule. There is no catch to find and no data to collect, because nothing you type is sent anywhere unless you choose to publish it.</p>
            </div>

            <div class="tl-promises" data-reveal-group="70">
                @foreach ($promises as $promise)
                    <div class="hp-card tl-promise" data-reveal="panel">
                        <svg fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $promise['icon'] }}" /></svg>
                        <h3>{{ $promise['title'] }}</h3>
                        <p>{{ $promise['body'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <x-marketing.hp-finale lead="A printed agenda or flyer is out of date the moment something moves. Event Schedule gives your events a page of their own that people follow, add to their calendars and buy tickets from, with zero platform fees. When plans change, you change them in one place." placeholder="your-schedule" foot="No credit card required. The tools stay free either way.">
        When the plan is ready, <span class="hp-ink-grad">put it where people can follow it</span>
    </x-marketing.hp-finale>

    <x-marketing.related-pages />

    {{-- The shared reveals (the finale brings its own confetti). --}}
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
