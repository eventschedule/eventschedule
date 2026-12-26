<x-marketing-layout :hp="true">
    <x-slot name="title">White Label: Remove Branding From Event Pages and Tickets</x-slot>
    <x-slot name="description">Remove Event Schedule branding from your event pages, ticket widget, embeds and newsletters on Pro. Ticket emails carry your brand on every plan, free included.</x-slot>
    <x-slot name="breadcrumbTitle">White Label</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule - White Label"
        description="On Pro, Event Schedule branding comes off seven surfaces at once, from the foot of your page to both embeds and your newsletters, with nothing to switch on." />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .es-slate2-sub {
            background-color: #e3e6e8;
            border-radius: 0.35rem;
        }
        .dark .es-slate2-sub { background-color: #24282b; }
        /* Hairline section separator, used with border-t / border-y. */
        .es-slate2-rule { border-color: rgba(20, 23, 26, 0.1); }
        .dark .es-slate2-rule { border-color: rgba(238, 241, 243, 0.1); }
        .es-slate2-num {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
            font-variant-numeric: tabular-nums;
        }
        .es-slate2-ghost {
            border: 1px solid rgba(20, 23, 26, 0.22);
            color: #14171a;
            transition: border-color 0.2s ease, background-color 0.2s ease;
        }
        .es-slate2-ghost:hover { border-color: rgba(31, 80, 220, 0.55); background-color: rgba(31, 80, 220, 0.07); }
        .dark .es-slate2-ghost { border-color: rgba(238, 241, 243, 0.24); color: #eef1f3; }
        .dark .es-slate2-ghost:hover { border-color: rgba(149, 179, 255, 0.45); background-color: rgba(149, 179, 255, 0.09); }

        /* --- Plan tags. Tiers ONLY, never a state. ---------------- */
        .es-slate2-plan {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            border: 1px solid transparent;
            padding: 0.1rem 0.5rem;
            font-size: 0.6rem;
            font-weight: 700;
        }
        .es-slate2-plan-free { border-color: rgba(20, 23, 26, 0.24); color: #4c5257; }
        .dark .es-slate2-plan-free { border-color: rgba(238, 241, 243, 0.26); color: #a3aab0; }
        .es-slate2-plan-pro { border-color: rgba(31, 80, 220, 0.5); color: #1f50dc; background-color: rgba(31, 80, 220, 0.08); }
        .dark .es-slate2-plan-pro { border-color: rgba(149, 179, 255, 0.42); color: #95b3ff; background-color: rgba(149, 179, 255, 0.1); }
        .es-slate2-plan-enterprise { border-color: rgba(20, 23, 26, 0.5); color: #14171a; background-color: rgba(20, 23, 26, 0.06); }
        .dark .es-slate2-plan-enterprise { border-color: rgba(238, 241, 243, 0.42); color: #eef1f3; background-color: rgba(238, 241, 243, 0.08); }

        /* --- Register outcome pills ------------------------------- */
        .es-slate2-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            border-radius: 999px;
            border: 1px solid transparent;
            padding: 0.15rem 0.55rem;
            font-size: 0.62rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .es-slate2-pill-off { border-color: rgba(31, 80, 220, 0.5); color: #1f50dc; background-color: rgba(31, 80, 220, 0.08); }
        .dark .es-slate2-pill-off { border-color: rgba(149, 179, 255, 0.42); color: #95b3ff; background-color: rgba(149, 179, 255, 0.1); }
        .es-slate2-pill-keep { border-color: rgba(20, 23, 26, 0.28); color: #4c5257; }
        .dark .es-slate2-pill-keep { border-color: rgba(238, 241, 243, 0.28); color: #a3aab0; }

        /* The register table needs a floor width to stay legible; the
           wrapper scrolls rather than the page body. */
        .es-slate2-reg { min-width: 40rem; }

        /* --- THE PLATE -------------------------------------------
           A piece of slate. The same physical object with .dark on and
           off, so nothing inside it may carry a colour-mode variant. */
        .es-slate2-plate {
            position: relative;
            overflow: hidden;
            border-radius: 0.55rem;
            background-color: #22262a;
            background-image: linear-gradient(180deg, #272c31 0%, #1f2327 58%, #191c20 100%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.07),
                inset 0 0 0 1px rgba(0, 0, 0, 0.55),
                0 0 0 1px rgba(255, 255, 255, 0.07),
                0 22px 46px -26px rgba(20, 23, 26, 0.75);
        }
        /* Cleavage grain: slate splits along fine parallel planes. */
        .es-slate2-plate::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image: repeating-linear-gradient(103deg, rgba(255, 255, 255, 0.022) 0 1px, rgba(255, 255, 255, 0) 1px 7px);
            pointer-events: none;
        }
        .es-slate2-plate-cap {
            border-bottom: 1px solid rgba(0, 0, 0, 0.45);
            box-shadow: 0 1px 0 rgba(255, 255, 255, 0.05);
        }
        .es-slate2-row {
            border-top: 1px solid rgba(255, 255, 255, 0.055);
        }
        .es-slate2-engraved {
            color: #dfe4e8;
            text-shadow: 0 1px 0 rgba(0, 0, 0, 0.75), 0 -1px 0 rgba(255, 255, 255, 0.05);
        }
        .es-slate2-etch { color: #b0b8bf; text-shadow: 0 1px 0 rgba(0, 0, 0, 0.6); }

        /* The foot: a recess cut into the plate. On a free schedule our
           credit sits in its corner; with white-label on that corner holds
           nothing, at the same height, which is the whole point of the page. */
        .es-slate2-foot {
            display: flex;
            align-items: center;
            min-height: 4.75rem;
            background-color: #1a1d20;
            box-shadow: inset 0 2px 5px rgba(0, 0, 0, 0.6), inset 0 -1px 0 rgba(255, 255, 255, 0.04);
        }
        .es-slate2-blank { background-image: linear-gradient(180deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0)); }
        /* The same recess, standing on its own in the finale rather than cut
           into a plate, so it needs its own rounded edge and outer ring. */
        .es-slate2-recess {
            border-radius: 0.55rem;
            box-shadow:
                inset 0 2px 6px rgba(0, 0, 0, 0.7),
                inset 0 -1px 0 rgba(255, 255, 255, 0.04),
                0 0 0 1px rgba(255, 255, 255, 0.06);
        }
        /* The date column in the plate rows. Set here rather than as an
           arbitrary Tailwind width, which is not in the built bundle. */
        .es-slate2-when { width: 5.5rem; }
        /* The event title in a plate row. `min-w-0 flex-1 truncate` is NOT
           enough: Chrome still counts the nowrap text into the flex row's
           min-content, which pushed the plate's own min-content to 347px and
           clipped its right edge inside the hero's overflow at 360px wide.
           A zero SPECIFIED width plus flex-grow gives a real 0 floor, so the
           ellipsis does its job and the plate edge stays intact. */
        .es-slate2-title {
            flex: 1 1 0%;
            width: 0;
            min-width: 0;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        /* The real foot of a guest page (.es-foot in partials/guest-stage-styles), in its dark
           inks: a hairline, the privacy policy at its start and, where it is owed, the credit at
           its end - on the hero's plates, and the credit alone in section 03. The mark keeps its
           own white disc and blue E; it is a logo, not a page accent. */
        .es-slate2-footrow {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin: 0 1.25rem;
            min-height: 3.5rem;
            border-top: 1px solid rgba(255, 255, 255, 0.14);
            font-size: 0.78rem;
            color: #c3cad0;
            white-space: nowrap;
        }
        /* Where a plate is too narrow for the row, the two stand on lines of their own, centred,
           as on a phone's guest page. Both plates keep one height. */
        @media (max-width: 47.99rem) {
            .es-slate2-foot:has(.es-slate2-footrow) { min-height: 6.25rem; align-items: flex-start; padding-top: 0.625rem; }
            .es-slate2-footrow { flex-direction: column; justify-content: flex-start; gap: 0.75rem; padding: 1rem 0; }
        }
        .es-slate2-credit { display: inline-flex; align-items: center; gap: 0.5rem; font-size: 0.78rem; color: #c3cad0; white-space: nowrap; }
        .es-slate2-credit > span > b { font-weight: 600; color: #f4f6f8; }
        .es-slate2-credit-mark {
            display: inline-flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 1.375rem;
            height: 1.375rem;
            border-radius: 999px;
            background-color: #fff;
            font-size: 0.5625rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #1f2937;
        }
        .es-slate2-credit-mark b { font-weight: inherit; color: #2563eb; }

        /* Browser tab mock, for the one string that does not come off. */
        .es-slate2-tabbar {
            display: flex;
            align-items: flex-end;
            gap: 0.4rem;
            padding: 0.5rem 0.5rem 0;
            background-color: #171a1d;
            border-radius: 0.45rem 0.45rem 0 0;
            box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.5);
        }
        .es-slate2-tab {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            max-width: 100%;
            border-radius: 0.4rem 0.4rem 0 0;
            background-color: #24282b;
            padding: 0.45rem 0.7rem;
            font-size: 0.72rem;
        }
        /* The tab icon: on Pro this is the schedule's own logo, so it
           stands in for the reader's mark, not ours. */
        .es-slate2-tabicon {
            display: inline-block;
            flex: 0 0 auto;
            width: 0.85rem;
            height: 0.85rem;
            border-radius: 0.2rem;
            background-color: #b45309;
        }

        /* Always-dark code specimen. */
        .es-slate2-code {
            background-color: #1a1d20;
            border-radius: 0.35rem;
            box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.07);
            color: #dfe4e8;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }

        /* Accent swatches: the colour is the reader's, not the page's. */
        .es-slate2-swatch {
            display: inline-block;
            width: 1.35rem;
            height: 1.35rem;
            border-radius: 0.3rem;
            box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.25);
        }

        /* A slow polish sweeping across the slate. */
        .es-slate2-sheen {
            position: absolute;
            inset: -50% -15%;
            pointer-events: none;
            background-image: linear-gradient(100deg, rgba(255, 255, 255, 0) 42%, rgba(255, 255, 255, 0.055) 50%, rgba(255, 255, 255, 0) 58%);
            animation: es-slate2-sheen 11s ease-in-out infinite;
        }
        @keyframes es-slate2-sheen {
            0%, 100% { transform: translateX(-26%); opacity: 0; }
            40% { opacity: 0.9; }
            55% { transform: translateX(26%); opacity: 0; }
        }
        .hp-night .es-slate2-pill-keep { border-color: rgba(238, 241, 243, 0.28); color: #a3aab0; }

        /* Shared dot nav is hard-coded brand blue. */

        @media (prefers-reduced-motion: reduce) {
            .es-slate2-sheen { animation: none !important; opacity: 0; }
        }
    </style>

    @php
        // Whether this install can issue a Google Wallet pass at all. The
        // pass-logo fallback is one of the things that stay only when it
        // can, so section 03's card, its count and the "Is anything left?"
        // answer all read this. Same predicate as the button itself.
        $walletLive = \App\Services\Wallet\GoogleWalletService::isConfigured();

        // One mock schedule, used by both plates so the only difference
        // between them is the foot.
        $plateName = 'Northgate Hall';
        $plateRows = [
            ['FRI 12 SEP', 'Bell and Vine', '8:00pm'],
            ['SAT 13 SEP', 'The Long Room Quartet', '7:30pm'],
            ['THU 18 SEP', 'Late Session', '9:00pm'],
        ];

        // The plate pair. Full class strings live here rather than as
        // ternaries in the markup, so nothing is interpolated into a
        // class attribute.
        $plates = [
            [
                'branded'   => true,
                'label'     => 'Free plan',
                'plan'      => 'Free',
                'planClass' => 'es-slate2-plan es-slate2-plan-free',
                'note'      => 'The credit at the foot is ours. The schedule above it is already yours.',
            ],
            [
                'branded'   => false,
                'label'     => 'White-label on',
                'plan'      => 'Pro',
                'planClass' => 'es-slate2-plan es-slate2-plan-pro',
                'note'      => 'The same foot without it. Nothing replaces it and nothing takes its place.',
            ],
        ];

        // The register. Every row is a real surface with a real gate;
        // see the header comment for the file each one lives in.
        $register = [
            [
                'surface' => 'The foot of your public pages',
                'free'    => 'A small "Made with Event Schedule" credit beside the privacy link, linking to eventschedule.com.',
                'pill'    => 'Removed',
                'after'   => 'The credit goes and the privacy link stays.',
            ],
            [
                'surface' => 'The card on your event pages',
                'free'    => 'A "Running an event of your own?" panel with a Create schedule button.',
                'pill'    => 'Removed',
                'after'   => 'Not rendered, and nothing takes its place.',
            ],
            [
                'surface' => 'The calendar embed on your site',
                'free'    => 'A "Powered by Event Schedule" line under the iframe, and the credit on an event opened from it.',
                'pill'    => 'Not in the snippet',
                'after'   => 'Copy the snippet again and the line is not in it.',
            ],
            [
                'surface' => 'The ticket widget on your site',
                'free'    => 'A "Powered by" line under the form inside the widget, and another under the iframe.',
                'pill'    => 'Both removed',
                'after'   => 'The inner one goes on its own; the outer one with a fresh snippet.',
            ],
            [
                'surface' => 'Your newsletters',
                'free'    => 'A "Powered by Event Schedule" line in the email footer.',
                'pill'    => 'Removed',
                'after'   => 'Your footer text and unsubscribe link stay.',
            ],
            [
                'surface' => 'The browser tab icon',
                'free'    => 'The Event Schedule mark.',
                'pill'    => 'Becomes yours',
                'after'   => 'Your uploaded logo becomes the tab and home-screen icon.',
            ],
            [
                'surface' => 'Ads and promotions',
                'free'    => 'Only on an install whose operator has switched ads on.',
                'pill'    => 'Never',
                'after'   => 'Nothing above the free tier is monetized, on any install.',
            ],
        ];

        $faqs = [
            [
                'q' => 'Can I remove Event Schedule branding on the free plan?',
                'a' => 'Not on eventschedule.com. A free schedule carries a small "Made with Event Schedule" credit at the foot of its pages and a "Powered by" line under its embeds and in its newsletters. Pro, at '.plan_price($proMonthly).' a month, removes all of them at once, and so does Enterprise. The free route is to selfhost the open source software, where only the credit at the foot stays.',
            ],
            [
                'q' => 'Do my tickets and ticket emails mention Event Schedule?',
                'a' => 'Not in the body, on any plan. Ticket confirmations and the ticket page carry your schedule\'s name, logo and accent colour, free plan included. Until you add your own email settings, which any plan can do, the From line is the platform\'s sending address. The ticket widget you embed on your own site carries a "Powered by" line on the free plan, which Pro removes.',
            ],
            [
                'q' => 'Is anything left after I upgrade?',
                'a' => 'Very little: the breadcrumb data in the page head names eventschedule.com until you add a custom domain, the Privacy Policy link opens our policy because we host the page, and a plan granted by hand keeps the credit. '.($walletLive ? 'Off the page, event graphics made here carry a small credit, and a Google Wallet pass shows our logo if you have not uploaded one.' : 'Off the page, event graphics made here carry a small credit.'),
            ],
            [
                'q' => 'Is white labeling available on selfhosted installations?',
                'a' => 'Yes, with one small exception. Every schedule on a selfhosted install behaves like a paid one: no card on your event pages, no line in the embeds or newsletters, and no ads. The small "Made with Event Schedule" credit at the foot of the public pages stays, because the Attribution Assurance License the software is given away under asks for it.',
            ],
            [
                'q' => 'What is a white-label event platform?',
                'a' => 'Event management and ticketing software you run under your own brand and sell to other organizers, with your own sign-up page, prices and billing. Event Schedule can run that way on your own servers; the white-label ticketing platform page explains how. If the events are your own, Pro is all you need, or Enterprise for your own domain as well.',
            ],
        ];

    @endphp

    <div>

    <!-- ============================================================ -->
    <!-- 1. Hero: the plate pair                                      -->
    <!-- ============================================================ -->
    {{-- The nav overlays the top of the page, so the hero carries extra
         top padding rather than letting the plates sit under it. --}}
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden pb-16 pt-28">
        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-3xl text-center">
                <h1 class="es-balance mb-7 text-[2.6rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                    <x-marketing.hero-eyebrow class="block hp-label es-fade-up es-d-1 mb-5">Remove Event Schedule branding</x-marketing.hero-eyebrow>
                    <span class="es-mask"><span class="es-mask-line">White label your event pages</span></span>
                    <span class="es-mask es-mask-2"><span class="es-mask-line">and <span class="hp-ink-grad">tickets</span>.</span></span>
                </h1>

                <p class="hp-muted es-fade-up es-d-2 mx-auto mb-9 max-w-2xl text-lg sm:text-xl">
                    Can you remove branding on the free plan? No: a free schedule carries a small
                    "Made with Event Schedule" credit at the foot of its pages. Pro removes it, with every
                    other mention of us on your pages, embeds, ticket widget and newsletters, the moment
                    the plan is active. Ticket emails carry your name, logo and colour on every plan.
                </p>

                <div class="es-fade-up es-d-3 flex flex-col items-center justify-center gap-3 sm:flex-row">
                    <a href="{{ app_url('/sign_up') }}" class="hp-cta inline-flex items-center justify-center gap-2 rounded-lg px-7 py-4 text-base font-semibold">
                        Get started free
                        <svg aria-hidden="true" class="h-5 w-5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </a>
                    <a href="#register" class="es-slate2-ghost inline-flex items-center justify-center gap-2 rounded-lg px-7 py-4 text-base font-semibold">
                        See what comes off
                        <svg aria-hidden="true" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                    </a>
                </div>
            </div>

            <!-- The plate pair. Identical slate, identical content,
                 identical foot height. One foot carries our credit in its
                 corner and the other leaves that corner empty. -->
            <div class="es-fade-up es-d-4 mt-14 grid gap-5 sm:grid-cols-2" data-reveal>
                @foreach ($plates as $plate)
                    @php $branded = $plate['branded']; @endphp
                    <div>
                        <div class="mb-3 flex items-baseline justify-between gap-3">
                            <p class="hp-label">{{ $plate['label'] }}</p>
                            <span class="{{ $plate['planClass'] }}">{{ $plate['plan'] }}</span>
                        </div>

                        <div class="es-slate2-plate">
                            @if (! $branded)
                                <div class="es-slate2-sheen" aria-hidden="true"></div>
                            @endif

                            <div class="es-slate2-plate-cap relative flex items-center justify-between gap-3 px-5 py-3.5">
                                <p class="es-slate2-engraved text-sm font-bold">{{ $plateName }}</p>
                                <p class="es-slate2-etch es-slate2-num text-[0.65rem] uppercase tracking-widest">September</p>
                            </div>

                            <div class="relative">
                                @foreach ($plateRows as $row)
                                    <div class="es-slate2-row flex items-baseline gap-3 px-5 py-3">
                                        <span class="es-slate2-etch es-slate2-num es-slate2-when shrink-0 text-[0.65rem] font-bold tracking-wide">{{ $row[0] }}</span>
                                        <span class="es-slate2-engraved es-slate2-title text-sm">{{ $row[1] }}</span>
                                        <span class="es-slate2-etch es-slate2-num shrink-0 text-[0.7rem]">{{ $row[2] }}</span>
                                    </div>
                                @endforeach
                            </div>

                            <div @class(['es-slate2-foot', 'relative', 'es-slate2-blank' => ! $branded])>
                                {{-- The real foot as layouts/app-guest.blade.php renders it: the
                                     privacy link on every plan, and on a free schedule here
                                     ('free_plan') the credit in the page's end corner. --}}
                                <div class="es-slate2-footrow">
                                    <span>Privacy Policy</span>
                                    @if ($branded)
                                        <span class="es-slate2-credit">
                                            <span class="es-slate2-credit-mark" aria-hidden="true"><span><b>E</b>S</span></span>
                                            <span>Made with <b>Event Schedule</b></span>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <p class="hp-muted mt-3 text-xs">{{ $plate['note'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. The register (01)                                         -->
    <!-- ============================================================ -->
    <section id="register" class="es-slate2-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The register</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    What Pro removes: <span class="hp-ink-grad">seven places</span> our name appears.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Every place the Event Schedule name appears on a free schedule, and what happens to
                    it on Pro or Enterprise. All seven read one fact, the schedule's plan, so they change
                    together. A plan belongs to a schedule, not to your account, so a second public
                    schedule is upgraded on its own.
                </p>
            </div>

            <div class="hp-tile overflow-hidden p-5 sm:p-7" data-reveal="panel">
                <div class="overflow-x-auto">
                    <table class="es-slate2-reg w-full border-collapse text-left">
                        <caption class="sr-only">Each surface that can carry Event Schedule branding, what it shows on the free plan, and what white-label does to it</caption>
                        <thead>
                            <tr class="hp-label">
                                <th scope="col" class="pb-3 pe-4 font-bold">Surface</th>
                                <th scope="col" class="pb-3 pe-4 font-bold">On the free plan</th>
                                <th scope="col" class="pb-3 font-bold">With white-label on</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($register as $reg)
                                <tr class="es-slate2-rule border-t">
                                    <th scope="row" class="hp-ink w-1/4 py-4 pe-4 align-top text-sm font-bold">{{ $reg['surface'] }}</th>
                                    <td class="hp-muted w-2/5 py-4 pe-4 align-top text-sm">{{ $reg['free'] }}</td>
                                    <td class="py-4 align-top">
                                        <span class="es-slate2-pill es-slate2-pill-off">
                                            <svg aria-hidden="true" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                            {{ $reg['pill'] }}
                                        </span>
                                        <span class="hp-muted mt-1.5 block text-sm">{{ $reg['after'] }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="hp-muted mt-4 text-xs sm:hidden">Scroll the table sideways to see the third column.</p>
            </div>

            <p class="hp-muted mt-6 text-sm" data-reveal>
                eventschedule.com runs no ads on any schedule, so the last row matters only on a
                selfhosted install or an operator's own platform with ads switched on. Event Schedule is
                <a href="{{ marketing_url('/open-source') }}" class="hp-accent font-medium underline">open source</a>,
                so you can read the checks rather than take our word for them.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. No switch (02)                                            -->
    <!-- ============================================================ -->
    <section id="switch" class="es-slate2-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-14 lg:grid-cols-2 lg:gap-16">
                <div>
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">No switch</p>
                    <h2 class="es-balance hp-ink mb-6 text-3xl font-black leading-tight tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        How to remove <span class="hp-ink-grad">the branding</span>.
                    </h2>
                    <p class="hp-muted mb-8 max-w-xl text-lg leading-relaxed" data-reveal style="--reveal-delay: 0.15s;">
                        Upgrade the schedule to Pro or Enterprise. There is no setting to find
                        afterwards: the check reads your plan, so the branding is gone on the next page
                        load, everywhere at once. The only thing left to do is on your own site.
                    </p>

                    <ul class="space-y-4" data-reveal-group="90">
                        @foreach ([
                            ['Upgrade the schedule', 'Pro or Enterprise, from the schedule\'s plan page. Each schedule has its own plan.'],
                            ['Copy your embed snippets again', 'Only if you pasted one on the free plan, because that copy lives on your site.'],
                            ['It follows the plan both ways', 'Let a plan lapse and the credit comes back. Renew and it goes again.'],
                        ] as [$t, $d])
                            <li class="flex items-start gap-3" data-reveal>
                                <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                <span><span class="hp-ink font-semibold">{{ $t }}</span> <span class="hp-muted">- {{ $d }}</span></span>
                            </li>
                        @endforeach
                    </ul>

                    <p class="mt-7" data-reveal>
                        <span class="es-slate2-plan es-slate2-plan-pro">Pro</span>
                        <span class="hp-muted ms-2 text-sm">Included on Pro at {{ plan_price($proMonthly) }} a month, and on Enterprise.</span>
                    </p>
                </div>

                <!-- The one thing you do have to do. Which copy of the name
                     lives where decides whether we can take it off for you. -->
                <div class="es-bento group relative" data-tilt="3" data-reveal="panel">
                    <div class="es-tilt-inner hp-tile overflow-hidden p-6 sm:p-7">
                        <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="hp-ink text-lg font-bold">The one thing to redo</h3>
                            <span class="es-slate2-pill es-slate2-pill-keep">Your side</span>
                        </div>
                        <p class="hp-muted mb-5 text-sm">
                            Both embed snippets put the "Powered by" line in the HTML you copy, which
                            lives on your site, so we cannot reach it. Copy each one again.
                        </p>

                        <div class="es-slate2-code overflow-x-auto p-4 text-xs leading-relaxed hp-on-dark" aria-hidden="true">
                            <p class="es-slate2-etch mb-2 text-[0.65rem] uppercase tracking-widest">What you paste, on Pro</p>
                            <p class="hp-lit">&lt;iframe src="northgate.eventschedule.com?embed=true"&gt;</p>
                            <p class="hp-lit">&lt;/iframe&gt;</p>
                        </div>

                        {{-- Where each copy of our name actually lives. This is the
                             whole reason one of them needs your hands and one does
                             not, and the ticket widget carries both. --}}
                        <dl class="mt-4 space-y-2">
                            <div class="es-slate2-sub flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 p-4">
                                <dt class="hp-ink text-xs font-semibold">Inside the frame</dt>
                                <dd><span class="es-slate2-pill es-slate2-pill-off">Goes on its own</span></dd>
                                <dd class="hp-muted w-full text-xs">Rendered by us on every load, so the ticket widget's own footer disappears with nothing for you to do.</dd>
                            </div>
                            <div class="es-slate2-sub flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 p-4">
                                <dt class="hp-ink text-xs font-semibold">Outside it, in your HTML</dt>
                                <dd><span class="es-slate2-pill es-slate2-pill-keep">Re-copy</span></dd>
                                <dd class="hp-muted w-full text-xs">One extra paragraph under the iframe, in both snippets. It stays until you paste the new snippet over it.</dd>
                            </div>
                        </dl>

                        <div class="es-slate2-rule mt-5 border-t pt-4">
                            <p class="hp-muted text-xs">
                                Both embeds:
                                <a href="{{ marketing_url('/features/embed-calendar') }}" class="hp-accent font-medium underline">calendar</a>
                                and
                                <a href="{{ marketing_url('/features/embed-tickets') }}" class="hp-accent font-medium underline">tickets</a>.
                            </p>
                        </div>

                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3b. Tickets (03)                                             -->
    <!-- ============================================================ -->
    <section id="tickets" class="es-slate2-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Tickets</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Removing branding <span class="hp-ink-grad">from your tickets</span>.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Most of what a ticket buyer sees is already yours on the free plan. The one ticketing
                    surface that names us is the widget you embed on your own site.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-3" data-reveal-group="90">
                @foreach ([
                    ['Ticket emails and the ticket page', 'Every plan', 'es-slate2-plan es-slate2-plan-free', 'The confirmation, the ticket a buyer opens and the reminders carry your schedule\'s name, logo and accent colour, and never our name, free plan included.'],
                    ['The From line', 'Any plan', 'es-slate2-plan es-slate2-plan-free', 'Guest mail goes out from the platform\'s sending address until you add your own SMTP settings under Integrations. Then the From Address and From Name are yours too.'],
                    ['The embedded ticket widget', 'Pro', 'es-slate2-plan es-slate2-plan-pro', 'On the free plan a "Powered by Event Schedule" line sits under the form and another under the frame. Pro removes both; copy the snippet again for the second.'],
                ] as [$t, $plan, $planClass, $d])
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal>
                        <div class="mb-4"><span class="{{ $planClass }}">{{ $plan }}</span></div>
                        <h3 class="hp-ink mb-2 text-lg font-bold">{{ $t }}</h3>
                        <p class="hp-muted text-sm">{{ $d }}</p>
                    </div>
                @endforeach
            </div>

            <p class="hp-muted mt-8 text-center text-sm" data-reveal>
                More on selling: <a href="{{ marketing_url('/features/ticketing') }}" class="hp-accent font-medium underline">event ticketing</a>
                and <a href="{{ marketing_url('/features/embed-tickets') }}" class="hp-accent font-medium underline">embedded tickets</a>.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. What stays (03, fixed dark band)                          -->
    <!-- ============================================================ -->
    <section id="stays" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative overflow-hidden rounded-[2rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-14 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">What stays</p>
                    <h2 class="es-balance mb-5 text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        What we <span class="hp-ink-grad">do not take off</span>.
                    </h2>
                    <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        On a schedule you run here, one line of metadata stays in the page head, and
                        one kind of plan keeps the credit at the foot. {{ $walletLive ? 'Two more are' : 'One more is' }} not on your page at all.
                        Here are all {{ $walletLive ? 'four' : 'three' }}.
                    </p>
                </div>

                <div class="grid gap-5 md:grid-cols-2" data-reveal-group="100">

                    <!-- The head metadata: the breadcrumb root is the one string left. -->
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal>
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-lg font-bold text-white">The metadata in the page head</h3>
                            <span class="es-slate2-pill es-slate2-pill-keep">One line</span>
                        </div>

                        <div class="es-slate2-tabbar mb-5" aria-hidden="true">
                            <span class="es-slate2-tab">
                                <span class="es-slate2-tabicon"></span>
                                <span class="es-slate2-engraved truncate">{{ $plateName }}</span>
                            </span>
                        </div>

                        <p class="hp-muted mt-auto text-sm">
                            The tab title and a shared link's preview carry your schedule's name and
                            your pictures on every plan. One string is left, in the page source: the
                            breadcrumb data names <span class="hp-lit">eventschedule.com</span>
                            as the site root, until you point a custom domain at the schedule.
                        </p>
                    </div>

                    <!-- The granted-plan credit -->
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal>
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-lg font-bold text-white">A plan somebody handed you</h3>
                            <span class="es-slate2-pill es-slate2-pill-keep">One case</span>
                        </div>

                        <div class="mb-5 flex justify-end" aria-hidden="true">
                            <span class="es-slate2-credit">
                                <span class="es-slate2-credit-mark" aria-hidden="true"><span><b>E</b>S</span></span>
                                <span>Made with <b>Event Schedule</b></span>
                            </span>
                        </div>

                        <p class="hp-muted mt-auto text-sm">
                            A Pro or Enterprise plan an admin granted by hand keeps the credit at the foot.
                            Plans paid through Stripe lose it, and so do plans earned through the
                            referral programme.
                        </p>
                    </div>

                    <!-- The graphic credit: not on your page, on your post. -->
                    {{-- Spans both columns when the wallet card below is gated off ($walletLive), so the 2-column grid still closes its bottom row. --}}
                    <div class="hp-tile flex flex-col p-6 sm:p-7{{ $walletLive ? '' : ' md:col-span-2' }}" data-reveal>
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-lg font-bold text-white">The graphics you generate</h3>
                            <span class="es-slate2-pill es-slate2-pill-keep">One mark</span>
                        </div>

                        <div class="es-slate2-code mb-5 p-4 hp-on-dark" aria-hidden="true">
                            <div class="flex gap-2">
                                @foreach (['#b45309', '#0f766e', '#7f1d1d'] as $sw)
                                    <span class="es-slate2-swatch" style="background-color: {{ $sw }};"></span>
                                @endforeach
                            </div>
                            <div class="mt-3 flex justify-end">
                                <span class="es-slate2-etch es-slate2-num text-[0.65rem]">eventschedule.com</span>
                            </div>
                        </div>

                        <p class="hp-muted mt-auto text-sm">
                            <a href="{{ marketing_url('/features/event-graphics') }}" class="hp-lit font-medium underline">Event graphics</a>
                            made here carry a small eventschedule.com credit in the corner, whatever
                            the plan. A selfhosted install draws none.
                        </p>
                    </div>

                    @if ($walletLive)
                    <!-- The Wallet pass: your name and logo, ours only as a fallback. -->
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal>
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-lg font-bold text-white">A ticket in Google Wallet</h3>
                            <span class="es-slate2-pill es-slate2-pill-keep">A fallback</span>
                        </div>

                        <div class="es-slate2-code mb-5 flex items-center gap-3 p-4 hp-on-dark" aria-hidden="true">
                            <span class="es-slate2-tabicon"></span>
                            <span class="es-slate2-engraved truncate text-sm font-bold">{{ $plateName }}</span>
                        </div>

                        <p class="hp-muted mt-auto text-sm">
                            A Google Wallet pass carries your schedule's name and logo on every plan,
                            and falls back to ours only if you have not uploaded a logo.
                        </p>
                    </div>
                    @endif
                </div>

                <p class="hp-muted mx-auto mt-8 max-w-2xl text-center text-sm" data-reveal>
                    That is the whole list for a schedule hosted here, beside the Privacy Policy link at
                    the foot of every page, which opens our policy because we host the page. On a
                    selfhosted install the credit at the foot stays on every page, because the licence
                    asks for it. If any of it matters for your case,
                    <a href="{{ marketing_url('/contact') }}" class="hp-lit font-medium underline">ask us</a>
                    before you pay rather than after.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. Your space (04) - bento                                   -->
    <!-- ============================================================ -->
    <section id="yours" class="es-slate2-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Your brand</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Then put <span class="hp-ink-grad">your own brand</span> in.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Taking our name off is half the job. Most of the other half costs nothing.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-3" data-reveal-group="90">
                <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal>
                    <div class="mb-4"><span class="es-slate2-plan es-slate2-plan-free">Free</span></div>
                    <h3 class="hp-ink mb-2 text-lg font-bold">Your logo, colour and type</h3>
                    <p class="hp-muted text-sm">A profile image, a header image, an accent colour, a font, and an Aurora, solid, gradient or image background. Your logo heads every email your guests receive.</p>
                </div>
                <div id="banner" class="hp-tile flex flex-col scroll-mt-24 p-6 sm:p-7" data-reveal>
                    <div class="mb-4"><span class="es-slate2-plan es-slate2-plan-pro">Pro</span></div>
                    <h3 class="hp-ink mb-2 text-lg font-bold">Your words, banner and CSS</h3>
                    <p class="hp-muted text-sm">
                        <a href="{{ marketing_url('/features/custom-labels') }}" class="hp-accent font-medium underline">Custom labels</a> rename "Events" to Classes or Sessions, a banner of your own runs across the top of your guest pages, and
                        <a href="{{ marketing_url('/features/custom-css') }}" class="hp-accent font-medium underline">Custom CSS</a> reaches what the settings cannot.
                    </p>
                </div>
                <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal>
                    <div class="mb-4"><span class="es-slate2-plan es-slate2-plan-enterprise">Enterprise</span></div>
                    <h3 class="hp-ink mb-2 text-lg font-bold">Your own address</h3>
                    <p class="hp-muted text-sm">
                        Removing branding does not change the address. A
                        <a href="{{ marketing_url('/features/custom-domain') }}" class="hp-accent font-medium underline">custom domain</a>
                        serves the schedule from one you own, such as whatson.northgatehall.com.
                    </p>
                </div>
            </div>

            <p class="hp-muted mt-8 text-center text-sm" data-reveal>
                Step by step in the user guide:
                <x-link href="{{ route('marketing.docs.schedule_styling') }}#remove-branding" class="hp-accent font-medium underline">removing branding</x-link>,
                <x-link href="{{ route('marketing.docs.schedule_styling') }}#profile-image" class="hp-accent font-medium underline">images</x-link>
                and
                <x-link href="{{ route('marketing.docs.creating_schedules') }}#integrations-email" class="hp-accent font-medium underline">email settings</x-link>.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. Related features                                          -->
    <!-- ============================================================ -->
    <section class="es-slate2-rule scroll-mt-24 border-t py-20">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 class="hp-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Related features</h2>
            <div class="space-y-3" data-reveal-group="80">
                <div data-reveal>
                    <x-feature-link-card
                        name="Custom CSS"
                        description="Write your own CSS for pixel-perfect schedule styling"
                        :url="marketing_url('/features/custom-css')"
                        icon-color="blue"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Custom Domain"
                        description="Use your own domain for your schedule URL"
                        :url="marketing_url('/features/custom-domain')"
                        icon-color="cyan"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-cyan-600 dark:text-cyan-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Event Graphics"
                        description="Generate shareable images for social media"
                        :url="marketing_url('/features/event-graphics')"
                        icon-color="orange"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
            </div>
            <div class="mt-6 text-center">
                <a href="{{ marketing_url('/features') }}" class="hp-accent inline-flex items-center font-medium hover:underline">
                    See all features
                    <svg aria-hidden="true" class="ms-1 h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 9. Popular with                                              -->
    <!-- ============================================================ -->
    <section class="es-slate2-rule scroll-mt-24 border-t py-16">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 class="hp-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Popular with</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3" data-reveal-group="70">
                @foreach ([
                    ['/for-venues', 'Venues'],
                    ['/for-restaurants', 'Restaurants'],
                    ['/for-hotels-and-resorts', 'Hotels and Resorts'],
                ] as [$relHref, $relName])
                    <a href="{{ marketing_url($relHref) }}" data-reveal class="hp-tile hp-lift group flex items-center justify-between p-5">
                        <div>
                            <div class="hp-muted text-xs">Event Schedule for</div>
                            <div class="hp-ink text-base font-semibold">{{ $relName }}</div>
                        </div>
                        <svg aria-hidden="true" class="hp-accent h-5 w-5 shrink-0 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <x-marketing.related-pages />

    <!-- ============================================================ -->
    <!-- 10. FAQ (09)                                                 -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="es-slate2-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Questions</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Asked before <span class="hp-ink-grad">upgrading</span>.
                </h2>
            </div>

            <div class="space-y-4" data-reveal-group="80">
                @foreach ($faqs as $faq)
                    <details name="faq" data-reveal class="hp-tile group/faq overflow-hidden">
                        <summary class="flex cursor-pointer items-center justify-between gap-4 p-6">
                            <h3 class="hp-ink text-lg font-semibold">{{ $faq['q'] }}</h3>
                            <svg aria-hidden="true" class="hp-muted h-5 w-5 shrink-0 transition-transform duration-300 group-open/faq:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </summary>
                        <p class="hp-muted faq-answer px-6 pb-6">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 11. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="hp-night hp-last noise relative overflow-hidden rounded-[2rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-25"></div>
                </div>

                <div class="relative z-10">
                    <p class="hp-label mb-6">Free to start</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black leading-tight tracking-tight text-white md:text-5xl">
                        Take the name off <span class="hp-ink-grad">and put yours on</span>.
                    </h2>
                    <p class="hp-muted mx-auto mb-10 max-w-xl text-lg sm:text-xl">
                        Claim the schedule for nothing, style it for nothing, and pay {{ plan_price($proMonthly) }} a
                        month when you want the credit at the foot gone.
                    </p>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-lg border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="shrink-0 select-none font-mono text-sm hp-muted sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-lg px-8 py-4 text-lg font-semibold">
                            <span class="relative z-10 flex items-center gap-2">
                                Get started free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="hp-muted mt-6 text-sm">No credit card required</p>

                    {{-- The finale closes the loop the hero opened: the last
                         object on the page is the recess itself, at the same
                         height as the hero's, with nothing cut into it. --}}
                    <div class="mx-auto mt-12 max-w-md">
                        <div class="es-slate2-foot es-slate2-blank es-slate2-recess" aria-hidden="true"></div>
                        <p class="hp-muted mt-3 text-xs">Where our name would have been.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Section dot navigation -->
    </div>

    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
