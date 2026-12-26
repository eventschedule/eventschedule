<x-marketing-layout :hp="true">
    <x-slot name="title">Promote Events with Facebook and Instagram Ads | Boost</x-slot>
    <x-slot name="description">How to run Facebook and Instagram ads for an event: budget, timing, targeting and the flyer. Then boost it from the event, prepaid from $10, no Ads Manager.</x-slot>
    <x-slot name="breadcrumbTitle">Boost</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule Boost"
        description="Turn your event details into live Facebook and Instagram ads. Automated targeting, a prepaid budget, and campaign numbers while it runs, with no ad manager experience required." />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .es-launch-onband { color: #f4ece6; }
        .es-launch-onband-muted { color: #b0a29a; }
        .es-launch-inset {
            border: 1px solid rgba(26, 21, 18, 0.1);
            border-radius: 0.75rem;
            background: #f4efeb;
        }
        .dark .es-launch-inset {
            border-color: rgba(242, 234, 228, 0.1);
            background: #14100e;
        }
        .hp-night .es-launch-inset {
            border-color: rgba(242, 234, 228, 0.1);
            background: #14100e;
        }
        .es-launch-hr { border-top: 1px solid rgba(26, 21, 18, 0.1); }
        .dark .es-launch-hr { border-top-color: rgba(242, 234, 228, 0.1); }
        /* Pinned: the pad is dark in both modes, so its rules must be light in both. */
        .hp-night .es-launch-hr { border-top-color: rgba(242, 234, 228, 0.1); }
        .es-launch-edge { border-top: 1px solid rgba(26, 21, 18, 0.08); }
        .dark .es-launch-edge { border-top-color: rgba(242, 234, 228, 0.08); }
        .hp-night .es-aurora { opacity: 0.5; }

        .es-launch-mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
        }
        .es-launch-fine { font-size: 0.7rem; line-height: 1.5; }

        .es-launch-chip {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.35rem 0.85rem;
            border-radius: 9999px;
            border: 1px solid rgba(26, 21, 18, 0.16);
            background: rgba(255, 255, 255, 0.75);
            color: #5b5148;
            font-size: 0.74rem;
            font-weight: 600;
        }
        .dark .es-launch-chip {
            border-color: rgba(242, 234, 228, 0.16);
            background: rgba(242, 234, 228, 0.05);
            color: #b0a29a;
        }

        .es-launch-plan {
            display: inline-flex;
            align-items: center;
            flex: none;
            padding: 0.1rem 0.45rem;
            border-radius: 0.25rem;
            font-size: 0.6rem;
            font-weight: 800;
            border: 1px solid rgba(31, 80, 220, 0.45);
            color: #1f50dc;
        }
        .dark .es-launch-plan { border-color: rgba(149, 179, 255, 0.45); color: #95b3ff; }
        .hp-night .es-launch-plan { border-color: rgba(149, 179, 255, 0.45); color: #95b3ff; }
        .es-launch-plan-free { border-color: rgba(26, 21, 18, 0.35); color: #1a1512; }
        .dark .es-launch-plan-free { border-color: rgba(242, 234, 228, 0.38); color: #f2eae4; }

        /* --- Clearance rows: the pre-launch card --- */
        .es-launch-row {
            display: flex;
            align-items: flex-start;
            gap: 0.7rem;
            padding: 0.6rem 0;
        }
        .es-launch-row + .es-launch-row { border-top: 1px solid rgba(26, 21, 18, 0.08); }
        .dark .es-launch-row + .es-launch-row { border-top-color: rgba(242, 234, 228, 0.08); }
        .es-launch-check {
            flex: none;
            margin-top: 0.32rem;
            width: 0.6rem;
            height: 0.6rem;
            border-radius: 2px;
            background: #1f50dc;
        }
        .dark .es-launch-check { background: #95b3ff; }
        .es-launch-check-open {
            background: transparent;
            border: 1px solid rgba(26, 21, 18, 0.35);
        }
        .dark .es-launch-check-open { border-color: rgba(242, 234, 228, 0.35); }

        .es-launch-led {
            display: inline-block;
            width: 0.5rem;
            height: 0.5rem;
            border-radius: 9999px;
            background: #1f50dc;
            box-shadow: 0 0 0 3px rgba(31, 80, 220, 0.18);
            animation: es-launch-blink 2.8s ease-in-out infinite;
        }
        .dark .es-launch-led { background: #95b3ff; box-shadow: 0 0 0 3px rgba(149, 179, 255, 0.2); }
        @keyframes es-launch-blink {
            0%, 100% { opacity: 1; }
            55% { opacity: 0.35; }
        }

        /* --- The window strip: three campaigns on one 30-day axis --- */
        .es-launch-track {
            position: relative;
            height: 1.4rem;
            border-radius: 0.3rem;
            background: rgba(26, 21, 18, 0.07);
        }
        .dark .es-launch-track { background: rgba(242, 234, 228, 0.08); }
        .es-launch-span {
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            border-radius: 0.3rem;
            background: #1f50dc;
        }
        .dark .es-launch-span { background: #95b3ff; }
        .es-launch-mark {
            position: absolute;
            top: -0.3rem;
            bottom: -0.3rem;
            width: 2px;
            border-radius: 1px;
            background: #1a1512;
        }
        .dark .es-launch-mark { background: #f2eae4; }
        .es-launch-rule {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.6rem;
            font-weight: 700;
            color: #5b5148;
        }
        .dark .es-launch-rule { color: #a99c92; }

        /* --- The burn bar: charged, delivered, returned --- */
        .es-launch-burn {
            display: flex;
            height: 2.4rem;
            overflow: hidden;
            border-radius: 0.5rem;
            border: 1px solid rgba(26, 21, 18, 0.12);
        }
        .dark .es-launch-burn { border-color: rgba(242, 234, 228, 0.12); }
        .es-launch-burn-spent {
            background: #1f50dc;
            color: #ffffff;
        }
        .dark .es-launch-burn-spent { background: #95b3ff; color: #1a1512; }
        .es-launch-burn-back {
            background: rgba(26, 21, 18, 0.07);
            color: #4f463e;
        }
        .dark .es-launch-burn-back { background: rgba(242, 234, 228, 0.08); color: #b0a29a; }
        .es-launch-burn-seg {
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            white-space: nowrap;
            overflow: hidden;
        }

        /* Segments and bars draw themselves in when the panel reveals, and rest
           finished for no-JS, crawler and reduced-motion visitors. */
        .es-launch-grow {
            transform: scaleX(0.02);
            transform-origin: left;
            transition: transform 1.15s cubic-bezier(0.22, 1, 0.36, 1);
            transition-delay: var(--bd, 0.25s);
        }
        [data-reveal].is-revealed .es-launch-grow,
        html:not(.es-anim) .es-launch-grow { transform: none; }

        /* --- The downlink chart --- */
        .es-launch-bar {
            border-radius: 0.15rem 0.15rem 0 0;
            background: #1f50dc;
        }
        .dark .es-launch-bar { background: #95b3ff; }
        .hp-night .es-launch-bar { background: #95b3ff; }

        /* --- The envelope table --- */
        .es-launch-table { width: 100%; border-collapse: collapse; text-align: left; }
        .es-launch-table th,
        .es-launch-table td {
            padding: 0.65rem 0.5rem;
            font-size: 0.9rem;
            vertical-align: middle;
        }
        .es-launch-table thead th {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.66rem;
            font-weight: 700;
            color: #5b5148;
        }
        .dark .es-launch-table thead th { color: #a99c92; }
        .es-launch-table tbody tr { border-top: 1px solid rgba(26, 21, 18, 0.08); }
        .dark .es-launch-table tbody tr { border-top-color: rgba(242, 234, 228, 0.08); }
        .es-launch-table tbody th { font-weight: 700; color: #1a1512; }
        .dark .es-launch-table tbody th { color: #f2eae4; }
        .es-launch-table tbody td { color: #5b5148; }
        .dark .es-launch-table tbody td { color: #a99c92; }
        .es-launch-scroll { overflow-x: auto; }

        /* --- Spec rows in the two pad panels --- */
        .es-launch-spec { display: grid; gap: 0.15rem; padding: 0.55rem 0; }
        .es-launch-spec + .es-launch-spec { border-top: 1px solid rgba(242, 234, 228, 0.08); }
        .es-launch-spec dt {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.62rem;
            font-weight: 700;
            color: #95b3ff;
        }
        .es-launch-spec dd { font-size: 0.9rem; line-height: 1.55; color: #d8cec7; }

        .es-launch-ghost {
            border: 1px solid rgba(26, 21, 18, 0.18);
            background: rgba(255, 255, 255, 0.7);
            color: #1a1512;
        }
        .es-launch-ghost:hover { border-color: rgba(31, 80, 220, 0.5); }
        .dark .es-launch-ghost {
            border-color: rgba(242, 234, 228, 0.18);
            background: rgba(242, 234, 228, 0.05);
            color: #f2eae4;
        }
        .dark .es-launch-ghost:hover { border-color: rgba(149, 179, 255, 0.5); }

        /* --- Shared-system recolours (brand blue by default) --- */
        .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(31, 80, 220, 0.13), transparent 60%);
        }
        .dark .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(149, 179, 255, 0.12), transparent 60%);
        }

        @media (prefers-reduced-motion: reduce) {
            .es-launch-led { animation: none !important; }
            .es-launch-grow { transform: none !important; transition: none !important; }
        }
    </style>

    @php
        // On-network promotions are described only where the install runs the promotions
        // network: the env master switch for monetization and the engine's own env default
        // (config/ads.php; env only, so safe in edge-cached HTML). Without it the page is
        // about the Meta channel alone.
        $promotionsLive = config('ads.enabled') && config('ads.native_enabled');

        // The pre-launch clearance card. Everything here is a real gate in
        // BoostController::create(): the Pro check, the hosted phone check, the
        // draft check, and the trust-based budget ceiling.
        $clearance = [
            ['Schedule on Pro', 'Boost is a Pro feature. Publishing the event it advertises is free.', true],
            ['Phone verified', 'A verified phone number on the account, on eventschedule.com. It is a spend gate, not a marketing list.', true],
            ['Event published', 'A draft cannot be boosted: the ad needs somewhere real to land.'.($promotionsLive ? ' An on-network promotion needs the event to be fully public, so unlisted is out too.' : ''), true],
            ['Budget inside your ceiling', 'Every schedule has a per-campaign ceiling. A brand new one starts at $10.', false],
            ['Card or boost credit', 'One prepayment covers the whole campaign. Nothing is billed later.', false],
        ];

        // Three campaigns on one 30-day axis. The default window opens at launch
        // and closes at the event, clamped to at least 3 and at most 14 days
        // (MetaAdsService::calculateDuration).
        $windows = [
            ['Event in 2 days', 2, 3, 'Clamped up to the 3-day minimum, so it runs past the door.'],
            ['Event in 10 days', 10, 10, 'The ordinary case: the window is the run-up to the event.'],
            ['Event in 30 days', 30, 14, 'Clamped down to the 14-day maximum, so it stops well before.'],
        ];

        // ScheduleLimits::calculateBoostLimitForCompletedCount() and
        // ScheduleLimits::calculateBoostMaxConcurrentForCompletedCount(), on the hosted site.
        $envelope = [
            ['0', 'New schedule', '$10', '1'],
            ['1', 'One landed', '$25', '1'],
            ['3', 'Three landed', '$50', '2'],
            ['5', 'Five landed', '$100', '2'],
            ['10', 'Ten landed', '$250', '3'],
            ['20', 'Twenty landed', '$500', '3'],
            ['50+', 'Fifty and up', '$1,000', '3'],
        ];

        // A daily impression series, drawn as a shape rather than a claim.
        $series = [26, 44, 61, 58, 79, 96, 88, 71, 54, 33];

        $faqs = [
            [
                'q' => 'Does Boost guarantee ticket sales or attendance?',
                'a' => 'No. Boost buys distribution: it puts your event in front of people who are not looking for it, on Facebook and Instagram'.($promotionsLive ? ' or on other schedules\' pages' : '').'. What happens next depends on the event, the image, the copy, the audience and the budget. Anyone promising a number is guessing.',
            ],
            [
                'q' => 'Do I need a paid plan to boost an event?',
                'a' => 'Yes. Boost is a Pro feature, and on eventschedule.com the account also needs a verified phone number before it can spend. Publishing the event, sharing the link, taking RSVPs and emailing your own followers are all free.',
            ],
            [
                'q' => 'How much does Boost cost?',
                'a' => 'You choose the ad budget, starting at $10, and Event Schedule adds a 20% service fee on top. The full breakdown is on screen before you launch. Your per-campaign ceiling starts at $10 for a brand new schedule and rises to $1,000 as campaigns complete, so the first one is deliberately small.',
            ],
            [
                'q' => 'Which platforms do Boost ads run on?',
                'a' => 'Facebook and Instagram, and you can restrict a campaign to just one of them. Which surface it appears on inside a platform, whether that is the feed, Stories or Reels, is Meta\'s delivery decision rather than a setting here.'.($promotionsLive ? ' Separately, where the Event Schedule site you are on runs a promotions network, your event can also run as a promoted card on other schedules\' pages on that same site.' : ''),
            ],
            [
                'q' => 'How much should I spend on Facebook and Instagram ads for an event?',
                'a' => 'Work backwards from the tickets the ad has to sell. Multiply them by what you keep from each ticket, and on eventschedule.com divide by 1.2, because a 20% service fee is added on top of the ad budget: twelve $20 tickets bring in $240, which covers a $200 budget and its $40 fee. That is the most the campaign can cost and still break even, so spend less while you learn how your events respond. On eventschedule.com the first campaign is capped at $10 anyway, the cap rises to $25 once one has completed and up to $1,000 with a longer record, and whatever a campaign does not spend is refunded.',
            ],
        ];

    @endphp

    <div>

    <!-- ============================================================ -->
    <!-- 1. Hero: clearance before ignition                           -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden py-16">
        <div class="absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 30% 30%, rgba(194, 65, 12, 0.26), rgba(194, 65, 12, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 70% 40%, rgba(251, 146, 60, 0.18), rgba(251, 146, 60, 0) 65%);"></div>
            <div class="es-spot absolute inset-0"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:60px_60px] [mask-image:radial-gradient(ellipse_75%_65%_at_50%_40%,black_25%,transparent_75%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-14 lg:grid-cols-[1.05fr_1fr]">
                <div>
                    <h1 class="es-balance hp-ink mb-8 text-4xl font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="es-fade-up es-d-1 glass inline-flex items-center gap-3 rounded-full px-5 py-2.5 mb-8">
                            <svg aria-hidden="true" class="hp-accent h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 20l4-1 1-4 8-8a2.83 2.83 0 10-4-4l-8 8-4 1-1 4z" />
                            </svg>
                            <span class="hp-muted text-sm font-medium tracking-wide">Boost: Facebook and Instagram ads</span>
                        </x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">Newsletters reach your list.</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line">Boost reaches <span class="hp-ink-grad">everyone else.</span></span></span>
                    </h1>

                    <p class="es-fade-up es-d-2 hp-muted mb-8 max-w-xl text-lg sm:text-xl">
                        Take an event you have already published and put money behind it: a Facebook and Instagram campaign through Meta{{ $promotionsLive ? ', or a promoted card on other schedules\' pages where the site runs a promotions network' : '' }}. You prepay a fixed budget, you can stop it at any point, and whatever it never spends is returned.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col items-start gap-4 sm:flex-row">
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group inline-flex items-center justify-center gap-2 rounded-2xl px-8 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            Get started free
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                        <a href="{{ route('marketing.docs.boost') }}" class="es-launch-ghost group inline-flex items-center justify-center gap-2 rounded-2xl px-7 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
                            Read the Boost guide
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- The clearance card: the real gates, before any of the sell. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="hp-tile p-6 sm:p-7">
                        <div class="mb-4 flex items-center justify-between gap-3">
                            <p class="hp-label">Pre-launch</p>
                            <span class="hp-muted es-launch-mono inline-flex items-center gap-2 text-xs">
                                <span class="es-launch-led" aria-hidden="true"></span>
                                4 checks, 1 payment
                            </span>
                        </div>

                        <div>
                            @foreach ($clearance as [$cTitle, $cBody, $cDone])
                                <div class="es-launch-row">
                                    <span class="es-launch-check @if (! $cDone) es-launch-check-open @endif" aria-hidden="true"></span>
                                    <div class="min-w-0">
                                        <p class="hp-ink text-sm font-bold">{{ $cTitle }}</p>
                                        <p class="hp-muted es-launch-fine">{{ $cBody }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <p class="hp-muted es-launch-hr mt-4 pt-4 text-xs">
                            Filled squares are standing facts about your account; hollow ones you settle at the moment you buy. Clear all five and the campaign is built and submitted as soon as the payment goes through. Meta still reviews the ad before it delivers anything, and a rejection is refunded in full.
                        </p>
                    </div>
                </div>
            </div>

            <div class="es-fade-up es-d-4 mx-auto mt-14 max-w-3xl">
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($chipCopy = 0; $chipCopy < 2; $chipCopy++)
                                @foreach (['Facebook', 'Instagram', 'Feeds', 'Stories', 'Reels', ...($promotionsLive ? ['On-network cards'] : []), 'CPM', 'CPC', 'Radius targeting', 'Interests', 'Pixel conversions'] as $chip)
                                    <span @if ($chipCopy === 1) aria-hidden="true" @endif class="es-launch-chip">{{ $chip }}</span>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. Who it reaches: the list you have vs the room you do not  -->
    <!-- ============================================================ -->
    <section id="audience" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Who it reaches</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    You already have two audiences. <span class="hp-ink-grad">Only one is free.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The people who follow your schedule cost nothing to reach and are yours to email. Everyone else has to be paid for. Boost is only ever about the second group.
                </p>
            </div>

            <div class="grid gap-6 md:grid-cols-2" data-reveal-group="110">
                <div class="hp-tile flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-xl font-bold">People who already found you</h3>
                        <span class="es-launch-plan es-launch-plan-free">Free</span>
                    </div>
                    <p class="hp-muted mb-4">
                        Followers, ticket buyers and anyone you have shared the link with. You reach them with a newsletter you write and send: 10 emails a month on Free, 100 on Pro and 1,000 on Enterprise, counted per recipient.
                    </p>
                    <p class="hp-muted mb-4 text-sm">
                        Worth being precise about: people who gave you their email on your schedule page and confirmed it are sent a short digest automatically when you publish new events, at most one every 72 hours. Everything beyond that is a newsletter you compose and hit send on, and account followers who never left an address are only ever reached that way.
                    </p>
                    <a href="{{ marketing_url('/features/newsletters') }}" class="hp-link mt-auto inline-flex items-center gap-1 text-sm font-semibold">
                        How newsletters work
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                    </a>
                </div>

                <div class="hp-tile flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-xl font-bold">People who have never heard of you</h3>
                        <span class="es-launch-plan">Pro</span>
                    </div>
                    <p class="hp-muted mb-4">
                        No relationship, no list, no reason to be looking. Reaching them means buying attention: an ad in a Facebook or Instagram feed{{ $promotionsLive ? ', or a promoted card on a schedule page somebody else built an audience for' : '' }}.
                    </p>
                    <p class="hp-muted mb-4 text-sm">
                        That is the whole job of this page. A first campaign is small on purpose, and the money you do not use comes back, so the honest way to find out whether it works for your event is to spend $10 finding out.
                    </p>
                    <a href="#pads" class="hp-link mt-auto inline-flex items-center gap-1 text-sm font-semibold">
                        {{ $promotionsLive ? 'See both channels' : 'See the channel' }}
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. Two channels (fixed-dark band)                            -->
    <!-- ============================================================ -->
    <section id="pads" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 28% 20%, rgba(251, 146, 60, 0.16), rgba(251, 146, 60, 0) 60%);"></div>
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-6xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    @if ($promotionsLive)
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Ad channels: Meta and on-network</p>
                    <h2 class="es-balance es-launch-onband text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Off the platform, or <span class="hp-lit">across it.</span>
                    </h2>
                    <p class="es-launch-onband-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        Same campaign screen, same wallet, two completely different rooms. One rents space from Meta. The other rents space from other people's schedules on the site you are already on.
                    </p>
                    @else
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Ad channel: Meta</p>
                    <h2 class="es-balance es-launch-onband text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Bought here, <span class="hp-lit">run by Meta.</span>
                    </h2>
                    <p class="es-launch-onband-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        One campaign screen and one prepayment. The ad runs on Facebook and Instagram through Event Schedule's own ad account, so there is nothing of yours to set up.
                    </p>
                    @endif
                </div>

                {{-- Without the promotions network the Meta card stands alone, centred, rather than
                     beside an empty column. --}}
                <div class="{{ $promotionsLive ? 'grid gap-6 lg:grid-cols-2' : 'mx-auto max-w-3xl' }}" data-reveal-group="120">
                    <div class="hp-tile flex flex-col p-7 sm:p-8" data-reveal="panel">
                        <div class="mb-5 flex flex-wrap items-center gap-2">
                            @if ($promotionsLive)
                            <p class="hp-label">Channel A</p>
                            @endif
                            <span class="es-launch-plan">Pro</span>
                        </div>
                        <h3 class="es-launch-onband mb-2 text-2xl font-bold">Meta ads</h3>
                        <p class="es-launch-onband-muted mb-5 text-sm">Facebook and Instagram, bought through Event Schedule's ad account.</p>
                        <dl class="mb-6">
                            <div class="es-launch-spec">
                                <dt>Placements</dt>
                                <dd>Facebook, Instagram, or only one of the two if you say so. Which surface it lands on inside them, feed, Stories or Reels, is Meta's own delivery decision.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Audience</dt>
                                <dd>Built from the event: a 25-mile radius around the venue whenever there is one, hybrid included, falling back to the venue's country if it has no coordinates. Online only targets countries instead. Ages 18 to 65 to start, interests inferred from the event's category.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Price</dt>
                                <dd>Your ad budget from $10 up to your ceiling, plus a 20% service fee. One prepayment.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Account</dt>
                                <dd>Not yours to set up. No Ads Manager, no Business Manager, no Page connection.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Review</dt>
                                <dd>Meta reviews every ad. A rejection comes back with Meta's reason and a full refund.</dd>
                            </div>
                        </dl>
                        <a href="{{ route('marketing.docs.boost') }}#quick-mode" class="hp-link mt-auto inline-flex items-center gap-1 text-sm font-semibold">
                            Quick and Advanced mode
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </a>
                    </div>

                    @if ($promotionsLive)
                    <div class="hp-tile flex flex-col p-7 sm:p-8" data-reveal="panel">
                        <div class="mb-5 flex flex-wrap items-center gap-2">
                            <p class="hp-label">Channel B</p>
                            <span class="es-launch-plan">Pro</span>
                        </div>
                        <h3 class="es-launch-onband mb-2 text-2xl font-bold">On-network promotions</h3>
                        <p class="es-launch-onband-muted mb-5 text-sm">A promoted card on other schedules' public pages, on the same site.</p>
                        <dl class="mb-6">
                            <div class="es-launch-spec">
                                <dt>Placements</dt>
                                <dd>The schedule and event pages of that site's free-plan schedules, in front of people already browsing events. Paid plans never display a promotion, so the inventory is exactly the site's free schedules.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Audience</dt>
                                <dd>Optional filters only: visitor country, and the type of schedule it runs on (event schedule, venue or curator). Leaving both empty reaches the most pages.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Price</dt>
                                <dd>Prepaid, with no service fee on top. CPM bills per thousand impressions; CPC makes impressions free and bills per click.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Review</dt>
                                <dd>Because it runs on other people's pages, your first campaigns wait for the site operator to approve them. A rejection is refunded in full, and a clean record removes the wait.</dd>
                            </div>
                            <div class="es-launch-spec">
                                <dt>Availability</dt>
                                <dd>Per site. You will only see it where the operator runs a promotions network, and eventschedule.com itself does not carry one.</dd>
                            </div>
                        </dl>
                        <a href="{{ route('marketing.docs.boost') }}#on-network" class="hp-link mt-auto inline-flex items-center gap-1 text-sm font-semibold">
                            How promotions are reviewed
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </a>
                    </div>
                    @endif
                </div>

                @if ($promotionsLive)
                <p class="es-launch-onband-muted mx-auto mt-10 max-w-3xl text-center text-sm" data-reveal>
                    Worth knowing which side of that you are on. Only free-plan pages carry promotions, and Boost needs Pro, so a schedule big enough to buy one is never hosting anyone else's. A free schedule that would rather stay clear has one toggle in its Advanced settings, free on every plan, and switching it on does not stop it buying promotions later. The same toggle covers ads where the site runs those too.
                </p>
                @endif
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. The flight plan: budget, timing, audience                 -->
    <!-- ============================================================ -->
    @php
        // Advice for any Facebook and Instagram event ad, tied to what Boost really does:
        // the 3-14 day window (MetaAdsService::calculateDuration), the 24-hour and 90-day
        // warnings, the 25-mile venue radius, the 18-65 default ages and the one category
        // interest (docs/boost #smart-defaults), and the $10 first ceiling.
        $flightPlan = [
            [
                'Budget', 'Work backwards from the seats',
                'Decide how many extra tickets the ad has to sell to be worth running. Multiply by what you keep from each ticket, and on eventschedule.com divide by 1.2 for the service fee. That is the most the campaign can cost and still pay for itself. Spend well under it the first time.',
                ['On eventschedule.com, a new schedule is capped at $10 a campaign', 'One completed campaign lifts it to $25', '$10 over 14 days is about 70 cents a day: on a small budget, a shorter window puts more behind each day'],
            ],
            [
                'Timing', 'Start one to two weeks out',
                'Quick mode runs from the day you pay until the event, held between 3 and 14 days. Boost a month ahead and it runs the first fortnight, then stops sixteen days before the door, just when people decide. For a date far off, boost in the last two weeks, or set your own start and end in Advanced mode.',
                ['Boost warns you under 24 hours out: Meta reviews every ad first', 'It warns again past 90 days out', 'A weekly night needs its own dates in Advanced mode'],
            ],
            [
                'Audience', 'Let the event do the targeting',
                'An event with a venue reaches a 25-mile radius around it, so the address is the targeting: fill it in properly. Leave the ages at 18 to 65 unless the door has a rule, and keep the one interest Boost picks from the category, adding one or two that describe who really comes.',
                ['An over-21 night: set Min Age to 21', 'Online only: countries, not a radius', 'Every filter shrinks the pool, and a small pool spends slowly'],
            ],
        ];
    @endphp
    <section id="plan" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Planning a Facebook and Instagram ad</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Three numbers to settle <span class="hp-ink-grad">before you pay.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    How much, when, and for whom. These hold for any event ad on Facebook and Instagram, bought here or anywhere else. Get them right and the picture has a fair chance; get one wrong and no picture will save it.
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-3" data-reveal-group="100">
                @foreach ($flightPlan as [$fpTag, $fpTitle, $fpBody, $fpNotes])
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                        <p class="hp-label mb-3">{{ $fpTag }}</p>
                        <h3 class="hp-ink mb-3 text-xl font-bold">{{ $fpTitle }}</h3>
                        <p class="hp-muted mb-5 text-sm leading-relaxed">{{ $fpBody }}</p>
                        <div class="es-launch-inset mt-auto p-4">
                            @foreach ($fpNotes as $fpNote)
                                <div class="es-launch-row">
                                    <span class="es-launch-check" aria-hidden="true"></span>
                                    <p class="hp-muted text-sm">{{ $fpNote }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hp-tile mt-6 p-6 sm:p-8" data-reveal="panel">
                <div class="grid items-start gap-8 lg:grid-cols-2">
                    <div>
                        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="hp-ink text-xl font-bold">Will it pay for itself?</h3>
                            <span class="hp-muted es-launch-mono text-xs">worked example</span>
                        </div>
                        <p class="hp-muted text-sm leading-relaxed">
                            A 120-seat room, 80 sold two weeks out, tickets at $20. An empty seat earns nothing, so a ticket the ad sells is worth nearly its whole price. You decide the ad has to sell 12 more to be worth the effort. Twelve tickets bring in $240, and $240 charged is a $200 ad budget plus its 20% service fee.
                        </p>
                        <p class="hp-muted mt-4 text-sm leading-relaxed">
                            So the line to beat is one ticket for every $20 charged, which is $16.67 of ad spend. The Boost funnel on the Revenue tab of Analytics prints the cost per sale when the campaign ends, and it counts the ad spend only, without the service fee, so set it against $16.67, not $20. It counts only sales that followed a click on the ad; a buyer who saw the ad and came back another way is not in it.
                        </p>
                        <p class="hp-muted mt-4 text-sm leading-relaxed">
                            The first campaign on a new schedule cannot be $200: it is capped at $10, then $25 once one has completed. Treat those as cheap tests of the picture and the words, not as the campaign that fills the room.
                        </p>
                    </div>
                    <dl class="es-launch-inset es-launch-mono p-4 text-sm">
                        <div class="flex items-baseline justify-between gap-3 py-1">
                            <dt class="hp-muted">Empty seats</dt>
                            <dd class="hp-ink font-bold">40</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 py-1">
                            <dt class="hp-muted">Tickets the ad must sell</dt>
                            <dd class="hp-ink font-bold">12</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 py-1">
                            <dt class="hp-muted">12 &times; $20</dt>
                            <dd class="hp-ink font-bold">$240</dd>
                        </div>
                        <div class="es-launch-hr mt-2 flex items-baseline justify-between gap-3 pt-2">
                            <dt class="hp-muted">$240 &divide; 1.2</dt>
                            <dd class="hp-ink font-bold">$200 ad budget</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 py-1">
                            <dt class="hp-muted">Service fee, 20%</dt>
                            <dd class="hp-ink font-bold">$40</dd>
                        </div>
                        <div class="es-launch-hr mt-2 flex items-baseline justify-between gap-3 pt-2">
                            <dt class="hp-accent font-bold">Break-even, charged per ticket</dt>
                            <dd class="hp-accent font-bold">$20</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 py-1">
                            <dt class="hp-muted">Of which ad spend, the funnel's cost per sale</dt>
                            <dd class="hp-ink font-bold">$16.67</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. The creative: the flyer is the ad                         -->
    <!-- ============================================================ -->
    @php
        $pictureRules = [
            ['One picture, not a collage', 'A photo of the act, the room or the poster\'s main image, readable on a phone at arm\'s length. Four small photos read as none.'],
            ['Few words on the image', 'The name, and the date if it fits. Times, prices and line-ups belong in the ad\'s text, which Facebook and Instagram print at full size.'],
            ['Keep the subject in the middle', 'Feeds, Stories and Reels frame the same picture differently, and the edges are the first thing cut.'],
            ['Use a picture you may use', 'Your own photo, the artist\'s press shot with permission, or a design you paid for. An ad is a public use.'],
        ];
        $copyFields = [
            ['Headline', 40, 'What it is, with the day. Quick mode writes it from the event\'s name, venue and city; rewrite it when the name alone does not say what the night is.'],
            ['Primary text', 125, 'The one reason to come, then when and where. One sentence of each is plenty.'],
            ['Description', 30, 'The neighbourhood, the door time or the price. Whatever a person deciding needs next.'],
        ];
    @endphp
    <section id="creative" class="es-launch-edge scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Ad creative</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    The flyer <span class="hp-ink-grad">is the ad.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Boost builds the ad from the event: its flyer becomes the picture, and its name, venue and city become the words. Most of the work of a good ad is the work of a good event page, done before you open Boost.
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-2" data-reveal-group="100">
                <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                    <p class="hp-label mb-3">The picture</p>
                    <h3 class="hp-ink mb-4 text-xl font-bold">Made to be seen small, and fast</h3>
                    <div>
                        @foreach ($pictureRules as [$prTitle, $prBody])
                            <div class="es-launch-row">
                                <span class="es-launch-check" aria-hidden="true"></span>
                                <div class="min-w-0">
                                    <p class="hp-ink text-sm font-bold">{{ $prTitle }}</p>
                                    <p class="hp-muted text-sm">{{ $prBody }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="hp-muted es-launch-hr mt-auto pt-4 text-sm">
                        Not sure which picture works? Run the first small campaign with one and the next with the other, and compare the click-through rate on each campaign's page.
                    </p>
                </div>

                <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                    <p class="hp-label mb-3">The words</p>
                    <h3 class="hp-ink mb-4 text-xl font-bold">Three fields, three jobs</h3>
                    <div>
                        @foreach ($copyFields as [$cfName, $cfLimit, $cfBody])
                            <div class="es-launch-row">
                                <span class="hp-accent es-launch-mono w-10 flex-none text-sm font-bold">{{ $cfLimit }}</span>
                                <div class="min-w-0">
                                    <p class="hp-ink text-sm font-bold">{{ $cfName }}</p>
                                    <p class="hp-muted text-sm">{{ $cfBody }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="es-launch-inset mt-5 p-4">
                        <p class="hp-label mb-2">One example</p>
                        <p class="hp-ink text-sm font-bold">Jazz in the Courtyard, Friday 8pm</p>
                        <p class="hp-muted mt-1 text-sm">A live quartet under the lights, with the bar open from 7. Last tickets for this Friday.</p>
                        <p class="hp-muted es-launch-mono mt-1 text-xs">Old Town, doors at 7</p>
                    </div>
                    <p class="hp-muted es-launch-hr mt-auto pt-4 text-sm">
                        The button follows the event: Get Tickets once it has tickets set up (Sign Up when it is online only), Learn More while it has none. No tickets yet? Switch on the "Notify me" card, so a visitor the ad brings to a public event can leave an email and hear when they go on sale.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 6. The window: proportional, clamped to 3 to 14 days         -->
    <!-- ============================================================ -->
    <section id="window" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Campaign dates</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                    A campaign has an <span class="hp-ink-grad">end built into it.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    For a dated event the default window opens the moment you pay and closes at the event itself, held between three days and fourteen. Nothing here keeps running because somebody forgot to switch it off.
                </p>
            </div>

            <div class="hp-tile p-6 sm:p-8" data-reveal="panel">
                <div class="es-launch-rule mb-3" aria-hidden="true">
                    <span>The day you pay</span>
                    <span>Thirty days out</span>
                </div>

                <div class="space-y-6">
                    @foreach ($windows as $wi => [$wLabel, $wEvent, $wDays, $wNote])
                        <div>
                            <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                                <p class="hp-ink text-sm font-bold">{{ $wLabel }}</p>
                                <p class="hp-muted es-launch-mono text-xs">{{ $wDays }}-day window</p>
                            </div>
                            <div class="es-launch-track" aria-hidden="true">
                                <div class="es-launch-span es-launch-grow" style="width: {{ round($wDays / 30 * 100, 2) }}%; --bd: {{ 0.2 + $wi * 0.15 }}s;"></div>
                                <div class="es-launch-mark" style="left: {{ round($wEvent / 30 * 100, 2) }}%;"></div>
                            </div>
                            <p class="hp-muted es-launch-fine mt-1.5">{{ $wNote }}</p>
                        </div>
                    @endforeach
                </div>

                <p class="hp-muted es-launch-fine mt-4">Each bar is one campaign against the same thirty days. The upright rule is the event.</p>

                <div class="es-launch-hr mt-6 grid gap-5 pt-5 sm:grid-cols-2">
                    <div>
                        <p class="hp-ink mb-1 text-sm font-bold">Set your own instead</p>
                        <p class="hp-muted text-sm">Advanced mode takes an explicit start and end date, and a budget that is either daily or spread across the whole run.</p>
                    </div>
                    <div>
                        <p class="hp-ink mb-1 text-sm font-bold">Two ways it ends</p>
                        <p class="hp-muted text-sm">The end date arrives, or the budget runs out. Whichever comes first, the campaign completes, and it settles up about a day later.</p>
                    </div>
                    <div>
                        <p class="hp-ink mb-1 text-sm font-bold">A repeating night is different</p>
                        <p class="hp-muted text-sm">The default aims at a single date, so a series that started weeks ago has nothing ahead to aim at and gets a flat three-day window. For those, set the dates yourself in Advanced mode.</p>
                    </div>
                    <div>
                        <p class="hp-ink mb-1 text-sm font-bold">Nothing renews</p>
                        <p class="hp-muted text-sm">There is no subscription and no rollover. A finished campaign stays finished until you deliberately start another one.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. The burn: charged, delivered, returned                    -->
    <!-- ============================================================ -->
    <section id="burn" class="es-launch-edge scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-start gap-12 lg:grid-cols-[1fr_1.05fr]">
                <div>
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Budget and refunds</p>
                    <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                        You pay once. <span class="hp-ink-grad">Unburnt fuel comes back.</span>
                    </h2>
                    <p class="hp-muted mb-6 text-lg leading-relaxed" data-reveal style="--reveal-delay: 0.15s;">
                        The charge is your ad budget plus a 20% service fee, taken as a single prepayment from your card or from the schedule's boost credit. There is no second invoice, and no way for a campaign to overspend what you handed it.
                    </p>
                    <ul class="hp-muted space-y-3" data-reveal-group="70">
                        <li class="flex gap-3" data-reveal>
                            <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span><span class="hp-ink font-semibold">Rejected by Meta.</span> The full amount is refunded, fee included.</span>
                        </li>
                        <li class="flex gap-3" data-reveal>
                            <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span><span class="hp-ink font-semibold">Cancelled before anything ran.</span> Also the full amount.</span>
                        </li>
                        <li class="flex gap-3" data-reveal>
                            <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span><span class="hp-ink font-semibold">Finished with budget left.</span> The remainder and its share of the fee are refunded automatically, to the card or back into boost credit.</span>
                        </li>
                    </ul>
                    <p class="hp-muted mt-6 text-sm">
                        Three emails mark the run: one when the campaign is created, one when 75% of the budget has gone, and one at the end with the final numbers and any refund.
                    </p>
                </div>

                <div data-reveal="panel">
                    <div class="hp-tile p-6 sm:p-7">
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="hp-ink text-lg font-bold">One campaign, settled</h3>
                            <span class="hp-muted es-launch-mono text-xs">worked example</span>
                        </div>

                        <div class="es-launch-burn mb-2" aria-hidden="true">
                            <div class="es-launch-burn-seg es-launch-burn-spent" style="width: 55%;">$49.44 delivered</div>
                            <div class="es-launch-burn-seg es-launch-burn-back" style="width: 45%;">$40.56 returned</div>
                        </div>
                        <p class="hp-muted es-launch-fine mb-5">The bar is the $90.00 that was charged. It only ever splits two ways.</p>

                        <dl class="es-launch-inset es-launch-mono p-4 text-sm">
                            <div class="flex items-baseline justify-between gap-3 py-1">
                                <dt class="hp-muted">Ad budget</dt>
                                <dd class="hp-ink font-bold">$75.00</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3 py-1">
                                <dt class="hp-muted">Service fee, 20%</dt>
                                <dd class="hp-ink font-bold">$15.00</dd>
                            </div>
                            <div class="es-launch-hr mt-2 flex items-baseline justify-between gap-3 pt-2">
                                <dt class="hp-ink font-bold">Charged up front</dt>
                                <dd class="hp-ink font-bold">$90.00</dd>
                            </div>
                            <div class="es-launch-hr mt-2 flex items-baseline justify-between gap-3 pt-2">
                                <dt class="hp-muted">Ad spend Meta delivered</dt>
                                <dd class="hp-ink font-bold">$41.20</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3 py-1">
                                <dt class="hp-muted">Never delivered</dt>
                                <dd class="hp-ink font-bold">$33.80</dd>
                            </div>
                            <div class="es-launch-hr mt-2 flex items-baseline justify-between gap-3 pt-2">
                                <dt class="hp-accent font-bold">Refunded</dt>
                                <dd class="hp-accent font-bold">$40.56</dd>
                            </div>
                        </dl>
                        <p class="hp-muted es-launch-fine mt-3">
                            The refund is the undelivered $33.80 grossed back up by the same 20%, because you are not charged a fee on spend that never happened.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. The envelope: the ceiling that grows                      -->
    <!-- ============================================================ -->
    <section id="envelope" class="es-launch-edge scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Spending limits</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                    Your first campaign is <span class="hp-ink-grad">capped at ten dollars.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Not a plan tier, a track record. Every schedule starts with a small per-campaign ceiling and one campaign at a time; both rise on their own as campaigns complete. It protects you from a first-day mistake and the site from someone else's.
                </p>
            </div>

            <div class="hp-tile p-5 sm:p-7" data-reveal="panel">
                <div class="es-launch-scroll">
                    <table class="es-launch-table">
                        <caption class="sr-only">Boost spending limits by number of completed campaigns, on the hosted site</caption>
                        <thead>
                            <tr>
                                <th scope="col">Completed</th>
                                <th scope="col">Standing</th>
                                <th scope="col">Budget ceiling</th>
                                <th scope="col">At once</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($envelope as [$eCount, $eStanding, $eBudget, $eConc])
                                <tr>
                                    <th scope="row" class="es-launch-mono">{{ $eCount }}</th>
                                    <td>{{ $eStanding }}</td>
                                    <td class="es-launch-mono">{{ $eBudget }}</td>
                                    <td class="es-launch-mono">{{ $eConc }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="hp-muted es-launch-hr mt-5 pt-4 text-sm">
                    These are the hosted numbers, and only completed Meta campaigns move a schedule down the table.{{ $promotionsLive ? ' The same per-campaign ceiling caps an on-network promotion too, but promotions carry their own concurrency limit and never ratchet the ceiling up, so a run of cheap network buys cannot unlock a bigger Facebook spend.' : '' }} A selfhosted install uses whatever limits its operator configured instead.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 9. Downlink: what comes back (fixed-dark band)               -->
    <!-- ============================================================ -->
    <section id="downlink" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 72% 70%, rgba(194, 65, 12, 0.2), rgba(194, 65, 12, 0) 60%);"></div>
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Campaign analytics</p>
                    <h2 class="es-balance es-launch-onband text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Numbers, <span class="hp-lit">while it is still flying.</span>
                    </h2>
                    <p class="es-launch-onband-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        The campaign page fills in as the campaign runs, so you can stop a bad one on day two instead of reading about it afterwards.
                    </p>
                </div>

                <div class="grid gap-6 lg:grid-cols-[1.1fr_1fr]" data-reveal-group="110">
                    <div class="hp-tile p-6 sm:p-7" data-reveal="panel">
                        <p class="hp-label mb-4">Reported</p>
                        <div class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                            @foreach ([['Impressions', 'times the ad was shown'], ['Reach', 'people it reached'], ['Clicks', 'taps through to the event'], ['CTR', 'clicks over impressions'], ['CPC', 'what a click cost'], ['CPM', 'what a thousand cost'], ['Conversions', 'tracked with the Meta Pixel'], ['Budget used', 'delivered against what you prepaid']] as [$mName, $mNote])
                                <div>
                                    <p class="es-launch-onband es-launch-mono text-sm font-bold">{{ $mName }}</p>
                                    <p class="es-launch-onband-muted es-launch-fine">{{ $mNote }}</p>
                                </div>
                            @endforeach
                        </div>
                        @if ($promotionsLive)
                        <p class="es-launch-onband-muted es-launch-hr mt-5 pt-4 text-sm">
                            An on-network promotion reports impressions, clicks, CTR, the countries it reached, the types of schedule it ran on and the ticket sales attributed to it. Individual host pages are never named.
                        </p>
                        @endif
                    </div>

                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                        <p class="hp-label mb-4">Day by day</p>
                        <div class="es-launch-inset p-4" aria-hidden="true">
                            <div class="flex h-24 items-end justify-between gap-1.5">
                                @foreach ($series as $si => $sh)
                                    <div class="es-launch-bar es-bar w-full" style="height: {{ $sh }}%; --bd: {{ 0.15 + $si * 0.05 }}s;"></div>
                                @endforeach
                            </div>
                            <p class="es-launch-onband-muted es-launch-fine mt-2">Impressions per day across one ten-day window</p>
                        </div>
                        <p class="es-launch-onband-muted mt-5 text-sm">
                            The link the ad points at is your own event page with campaign tags attached, so the visit is recorded as paid traffic in your analytics and a ticket sale that follows carries the same tags.
                        </p>
                        <a href="{{ marketing_url('/features/analytics') }}" class="hp-link mt-auto inline-flex items-center gap-1 pt-5 text-sm font-semibold">
                            What analytics measures
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 10. Measuring results, and the mistakes that waste a budget  -->
    <!-- ============================================================ -->
    @php
        // The chain is the Boost funnel on the Revenue tab of /analytics (docs/analytics
        // #revenue-funnels) and the campaign page (docs/boost #analytics).
        $chain = [
            ['Impressions', 'Shown', 'Spending slowly against the days left usually means the audience is too small. Widen it next time, starting with the interests.'],
            ['Clicks', 'Click-through rate', 'Shown plenty, clicked little: the picture and the headline are not stopping anyone. The page cannot fix that; the creative can.'],
            ['Page views', 'The share that landed', 'Clicked, then gone before the page opened. Open the event page on a phone, on mobile data, and time it.'],
            ['Sales', 'The share that bought', 'They arrived and did not buy: the page, the price or the date. The same reading as any event page\'s conversion rate.'],
        ];
        $boostMistakes = [
            ['Boosting the night before', 'Meta reviews every ad before it delivers, and the window is at least three days, so most of the money lands after the door has shut.'],
            ['Boosting a month out in Quick mode', 'The window stops after 14 days, two weeks before the event. Boost later, or set the dates yourself.'],
            ['A flyer full of small print', 'Line-up, prices and three logos in a picture the size of a thumb. Move the words into the text.'],
            ['Narrowing to a sliver', 'A tight age band, one platform, and an interest so specific few people share it. The campaign spends slowly, if at all, and the fortnight goes.'],
            ['Judging it on day one', 'Delivery is uneven in the first day or two. Look at the trend after three days; stop it early only when nothing is moving at all.'],
            ['Counting likes', 'Reactions are not ticket sales. The only number that says whether to do it again is the cost per ticket, against what a ticket brings in.'],
        ];
    @endphp
    <section id="results" class="es-launch-edge scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Measuring results</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Read the cost per ticket, <span class="hp-ink-grad">not the likes.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    An event ad is a chain of four links: shown, clicked, landed, bought. When the result disappoints, the link where the numbers fall off tells you what to change, and it is rarely the budget.
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-[1.1fr_1fr]" data-reveal-group="100">
                <div class="hp-tile p-6 sm:p-7" data-reveal="panel">
                    <p class="hp-label mb-4">Where the chain breaks</p>
                    @foreach ($chain as $chainIndex => [$chName, $chRate, $chBody])
                        <div class="es-launch-row">
                            <span class="hp-accent es-launch-mono w-6 flex-none text-sm font-bold">{{ $chainIndex + 1 }}</span>
                            <div class="min-w-0">
                                <p class="hp-ink text-sm font-bold">{{ $chName }} <span class="hp-muted es-launch-mono text-xs font-normal">{{ $chRate }}</span></p>
                                <p class="hp-muted text-sm">{{ $chBody }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                    <p class="hp-label mb-4">Where to read it</p>
                    <h3 class="hp-ink mb-2 text-lg font-bold">While it runs: the campaign page</h3>
                    <p class="hp-muted text-sm leading-relaxed">
                        Impressions, reach, clicks, click-through rate, cost per click and cost per thousand, pulled from Meta every 15 minutes, with a daily chart once it has run more than a day.
                    </p>
                    <h3 class="hp-ink mb-2 mt-5 text-lg font-bold">After it: the Boost funnel</h3>
                    <p class="hp-muted text-sm leading-relaxed">
                        On the Revenue tab of Analytics, one step to a tile from impressions to clicks, page views and sales, with spend, cost per click, cost per view, cost per sale and a return on ad spend. It works because every link in a boosted ad carries tags, so the visits and the sales find their way back to the campaign.
                    </p>
                    <a href="{{ route('marketing.docs.analytics') }}#revenue-funnels" class="hp-link mt-auto inline-flex items-center gap-1 pt-5 text-sm font-semibold">
                        The Boost funnel in the guide
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                    </a>
                </div>
            </div>

            <h3 class="es-balance hp-ink mb-6 mt-16 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Six ways to waste an ad budget</h3>
            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="70">
                @foreach ($boostMistakes as $mIndex => [$mTitle, $mBody])
                    <div class="hp-tile flex gap-4 p-6" data-reveal="panel">
                        <span class="hp-accent es-launch-mono shrink-0 text-lg font-black" aria-hidden="true">{{ str_pad($mIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                        <div>
                            <h4 class="hp-ink text-base font-bold">{{ $mTitle }}</h4>
                            <p class="hp-muted mt-1.5 text-sm leading-relaxed">{{ $mBody }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 11. The controls: bento                                      -->
    <!-- ============================================================ -->
    <section id="control" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Quick and advanced mode</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Two hands on it, or <span class="hp-ink-grad">none.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Quick mode writes the campaign from the event and asks you for a budget. Advanced mode hands over every dial. Both end up in the same place.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="110">
                <!-- 1 -->
                <div class="es-bento group relative md:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Quick mode reads the event</h3>
                                <span class="es-launch-plan">Pro</span>
                            </div>
                            <p class="hp-muted mb-4">Title, date, venue and image become the ad. The format is worked out from what the event actually is: a venue and no link makes it in-person, a link and no venue makes it online, both makes it hybrid, and the targeting and the copy follow from there.</p>
                            <p class="hp-muted text-sm">The button on the ad follows too. An event with tickets set up gets Get tickets, or Sign up when it is online only; an event without them gets Learn more.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 2 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Pick the objective</h3>
                                <span class="es-launch-plan">Pro</span>
                            </div>
                            <p class="hp-muted">Awareness, traffic or engagement. It is the one setting that changes what Meta optimises the whole campaign towards, so it is worth choosing on purpose.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 3 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Pick the platform</h3>
                                <span class="es-launch-plan">Pro</span>
                            </div>
                            <p class="hp-muted">Facebook, Instagram, or both. Inside whichever you keep, Meta spreads the ad across its own surfaces: feeds, Stories, Reels.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 4 -->
                <div class="es-bento group relative md:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Write it yourself</h3>
                                <span class="es-launch-plan">Pro</span>
                            </div>
                            <p class="hp-muted mb-4">Headline, primary text, link description and call to action are all editable, inside the lengths Meta accepts: 40 characters for the headline, 125 for the body, 30 for the description. If your schedule works in another language, one checkbox swaps in an English version of all three, and clearing it puts yours straight back.</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach (['Headline 40', 'Primary text 125', 'Description 30', 'Call to action', 'English version'] as $limitChip)
                                    <span class="es-launch-chip">{{ $limitChip }}</span>
                                @endforeach
                            </div>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 5 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Stop it whenever</h3>
                                <span class="es-launch-plan">Pro</span>
                            </div>
                            <p class="hp-muted">Pause and resume as often as you like, or cancel outright. Cancelling settles the money the same day rather than at the end of the window.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 6 -->
                <div class="es-bento group relative lg:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">It lands on your own page</h3>
                                <span class="es-launch-plan es-launch-plan-free">Free</span>
                            </div>
                            <p class="hp-muted mb-4">Every click goes to your event page on your schedule, not to a rented landing page and not to a third-party listing. The people who arrive can follow you, RSVP or buy a ticket, and the ones who follow are yours to email long after the campaign has finished. Switch on the free "Notify me" card and, on a public event, anyone not ready to buy can join its <a href="{{ route('marketing.docs.tickets') }}#interest-list" class="hp-link font-semibold">interest list</a> with just an email address, and hear when tickets go on sale or if anything changes.</p>
                            <p class="hp-muted text-sm">
                                That is the part worth planning for. A campaign is a fortnight; a follower is not.
                                <a href="{{ marketing_url('/features/newsletters') }}" class="hp-link font-semibold">Newsletters take it from there</a>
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
    <!-- 12. What it is not                                           -->
    <!-- ============================================================ -->
    <section id="honest" class="es-launch-edge scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">What it is not</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                    The things a boost <span class="hp-ink-grad">cannot do for you.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Every square at the top of this page fills in eventually. These three never do, whatever you spend.
                </p>
            </div>

            <div class="grid gap-6 md:grid-cols-3" data-reveal-group="100">
                <div class="hp-tile p-7" data-reveal="panel">
                    <div class="mb-4 flex items-start gap-2.5">
                        <span class="es-launch-check es-launch-check-open" aria-hidden="true"></span>
                        <p class="hp-label">Never clears</p>
                    </div>
                    <h3 class="hp-ink mb-2 text-lg font-bold">It is not a sales promise</h3>
                    <p class="hp-muted text-sm">You are buying impressions and clicks. Nobody, here or anywhere, can sell you attendance. A weak event with a strong campaign is still a weak event.</p>
                </div>
                <div class="hp-tile p-7" data-reveal="panel">
                    <div class="mb-4 flex items-start gap-2.5">
                        <span class="es-launch-check es-launch-check-open" aria-hidden="true"></span>
                        <p class="hp-label">Never clears</p>
                    </div>
                    <h3 class="hp-ink mb-2 text-lg font-bold">It is not exempt from review</h3>
                    <p class="hp-muted text-sm">Meta reviews every ad and can refuse one for reasons of its own. You get the reason it gave and the whole payment back, but you do not get an override.</p>
                </div>
                <div class="hp-tile p-7" data-reveal="panel">
                    <div class="mb-4 flex items-start gap-2.5">
                        <span class="es-launch-check es-launch-check-open" aria-hidden="true"></span>
                        <p class="hp-label">Never clears</p>
                    </div>
                    <h3 class="hp-ink mb-2 text-lg font-bold">It is not helped by narrowing</h3>
                    <p class="hp-muted text-sm">Every filter you add cuts the pool. Target hard enough and the campaign spends slowly or not at all. The money is not lost, but the fortnight is.</p>
                </div>
            </div>

            <p class="hp-muted mx-auto mt-8 max-w-2xl text-center text-sm" data-reveal>
                The best preparation is unglamorous: a real image on the event, a description worth reading, and enough days before the door for the campaign to find anyone.
            </p>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 13. Keep exploring                                           -->
    <!-- ============================================================ -->
    <section class="es-launch-edge scroll-mt-24 py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2 class="hp-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Keep exploring</h2>
            <div class="grid grid-cols-1 gap-6 md:grid-cols-3" data-reveal-group="90">
                <a href="{{ marketing_url('/features/newsletters') }}" data-reveal class="hp-tile hp-lift group flex flex-col p-7 transition-all duration-200 hover:-translate-y-1 hover:shadow-md">
                    <h3 class="hp-lift-title hp-ink mb-3 text-xl font-bold transition-colors">Newsletters</h3>
                    <p class="hp-muted mb-5">Email the followers a campaign brought you, with open and click rates afterwards. Free for 10 emails a month, each recipient counting as one.</p>
                    <span class="hp-lift-arrow hp-muted mt-auto inline-flex items-center gap-2 text-sm font-semibold transition-all group-hover:gap-3">
                        Learn more
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                    </span>
                </a>

                <a href="{{ marketing_url('/features/analytics') }}" data-reveal class="hp-tile hp-lift group flex flex-col p-7 transition-all duration-200 hover:-translate-y-1 hover:shadow-md">
                    <h3 class="hp-lift-title hp-ink mb-3 text-xl font-bold transition-colors">Analytics</h3>
                    <p class="hp-muted mb-5">Page views, sources and devices for your schedule and its events, so paid traffic can be told apart from the rest.</p>
                    <span class="hp-lift-arrow hp-muted mt-auto inline-flex items-center gap-2 text-sm font-semibold transition-all group-hover:gap-3">
                        Learn more
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                    </span>
                </a>

                <div data-reveal class="hp-tile flex flex-col p-7">
                    <h3 class="hp-ink mb-4 text-xl font-bold">Popular with</h3>
                    <div class="space-y-3">
                        @foreach ([['/for-venues', 'Venues'], ['/for-live-concerts', 'Live Concerts'], ['/for-bars', 'Bars']] as [$popHref, $popName])
                            <a href="{{ marketing_url($popHref) }}" class="es-launch-inset hp-lift group/link flex items-center justify-between p-3 transition-all">
                                <span class="hp-lift-title hp-ink text-sm font-semibold transition-colors">{{ $popName }}</span>
                                <svg aria-hidden="true" class="hp-lift-arrow hp-muted h-4 w-4 transition-colors rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                </svg>
                            </a>
                        @endforeach
                    </div>
                    <a href="{{ marketing_url('/use-cases') }}" class="hp-link mt-auto inline-flex items-center gap-1 pt-5 text-sm font-semibold">
                        All use cases
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                    </a>
                </div>
            </div>
            <div class="mt-8 text-center">
                <a href="{{ marketing_url('/features') }}" class="hp-link inline-flex items-center font-medium hover:underline">
                    See all features
                    <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 14. FAQ                                                      -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="es-launch-edge scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <h2 class="es-balance hp-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Frequently asked questions
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    What people ask before they spend the first ten dollars.
                </p>
            </div>

            <div class="space-y-3" data-reveal-group="80">
                @foreach ($faqs as $faqIndex => $faq)
                    <details name="faq" class="hp-tile hp-lift group p-6 transition-all duration-200" data-reveal>
                        <summary class="hp-ink flex cursor-pointer items-start gap-3 font-semibold">
                            <span class="hp-accent es-launch-mono flex-none text-sm font-bold" aria-hidden="true">{{ str_pad($faqIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="hp-lift-title flex-1 transition-colors">{{ $faq['q'] }}</span>
                            <svg aria-hidden="true" class="hp-muted mt-0.5 h-5 w-5 flex-none transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                        </summary>
                        <p class="faq-answer hp-muted mt-4 leading-relaxed ps-9">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 15. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="hp-last noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 50% 15%, rgba(251, 146, 60, 0.24), rgba(251, 146, 60, 0) 60%);"></div>
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>

                <div class="relative z-10">
                    <p class="hp-label mb-4">Ignition</p>
                    <h2 class="es-balance es-launch-onband mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight md:text-5xl">
                        Put one event in front of <span class="hp-lit">people who have never heard of you.</span>
                    </h2>
                    <p class="hp-muted mx-auto mb-10 max-w-2xl text-lg sm:text-xl">
                        Claim your schedule and publish for free. When you have something worth spending on, ten dollars is enough to find out whether a campaign works for your event.
                    </p>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-400 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="hp-muted shrink-0 select-none font-mono text-sm sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-2xl px-8 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            <span class="relative z-10 flex items-center gap-2">
                                Start for free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="hp-muted mt-6 text-sm">No credit card to sign up. Boost is on the Pro plan, and every campaign is prepaid.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Desktop dot nav -->
    </div>

    <x-marketing.related-pages />

    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
