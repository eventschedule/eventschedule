<x-marketing-layout :hp="true">
    <x-slot name="title">Fan Photos, Videos & Comments for Events - Event Schedule</x-slot>
    <x-slot name="description">How to collect fan photos and videos after an event, what to approve, consent, and a free approval queue for photos, YouTube clips and comments.</x-slot>
    <x-slot name="breadcrumbTitle">Fan Videos, Photos & Comments</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule Fan Videos, Photos & Comments"
        description="Let fans send photos, a YouTube link and a comment to your event pages for free. Every submission arrives unapproved, files itself against the part of the night and the date it came from, and only appears once you approve it." />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        /* Ink that only ever sits on a permanently dark band. These are real
           rules rather than `text-[#f3efe9]` utilities on purpose: an arbitrary
           Tailwind value that is not already in the built bundle cannot be
           generated without a build, so it paints NOTHING and the band inherits
           the page's dark ink. That is exactly how this page failed its first
           contrast pass, with fifteen dark-on-dark nodes. */
        .es-reel-onink { color: #f3efe9; }
        .es-reel-ondim { color: #b9b3ab; }
        .es-reel-micro { font-size: 0.62rem; }

        /* Hairlines, for the same reason. */
        .es-reel-edge { border-color: rgba(20, 18, 15, 0.09); }
        .dark .es-reel-edge { border-color: rgba(243, 239, 233, 0.09); }
        .es-reel-rule { border-color: rgba(20, 18, 15, 0.1); }
        .dark .es-reel-rule { border-color: rgba(243, 239, 233, 0.12); }

        /* --------------------------------------------------------------
           THE FILM. A fixed physical object: charcoal base, perforation
           rails top and bottom, frames in the channel between them.
           -------------------------------------------------------------- */
        .es-reel-film {
            position: relative;
            border-radius: 0.4rem;
            background-color: #1c1917;
            padding: 1.3rem 0.7rem;
            box-shadow: inset 0 0 0 1px rgba(243, 239, 233, 0.08), 0 14px 30px -18px rgba(0, 0, 0, 0.55);
        }
        .es-reel-film::before,
        .es-reel-film::after {
            content: "";
            position: absolute;
            left: 0.5rem;
            right: 0.5rem;
            height: 0.4rem;
            border-radius: 1px;
            background-image: repeating-linear-gradient(90deg, #6b625a 0 0.42rem, rgba(0, 0, 0, 0) 0.42rem 0.95rem);
            opacity: 0.8;
        }
        .es-reel-film::before { top: 0.42rem; }
        .es-reel-film::after { bottom: 0.42rem; }
        /* Shrink-to-fit, for the per-set reels. This is the whole point of that
           section: the strip must end where its footage ends, so four strips of
           different lengths sit under each other and the headline set visibly
           out-shoots the openers. A full-width base would flatten that. */
        .es-reel-film-fit { display: inline-block; }
        /* Ink that only ever sits on the film base, so it is pinned too. */
        .es-reel-film-ink { color: #f3efe9; }
        .es-reel-film-dim { color: #cfc8bf; }
        .es-reel-film-rule { border-color: rgba(243, 239, 233, 0.12); }

        /* --- Frames --- */
        .es-reel-frames {
            display: flex;
            align-items: stretch;
            gap: 0.24rem;
        }
        .es-reel-frame {
            flex: 0 0 auto;
            width: clamp(0.66rem, 1.9vw, 1.15rem);
            height: 2.5rem;
            border-radius: 0.16rem;
            background: rgba(243, 239, 233, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        /* A frame on the reel: approved, published, playing. */
        .es-reel-frame-in { background: #95b3ff; }
        /* A frame still waiting for a decision. */
        .es-reel-frame-wait {
            background: rgba(0, 0, 0, 0);
            border: 1px dashed rgba(243, 239, 233, 0.5);
            animation: es-reel-wait 2.8s ease-in-out infinite;
        }
        /* The seam left where a frame was cut out and the strip closed up.
           Drawn as a stitched line rather than a solid bar, so it reads as a
           splice and not as a gap between two frames. */
        .es-reel-splice {
            flex: 0 0 auto;
            width: 4px;
            border-radius: 1px;
            background-image: repeating-linear-gradient(180deg, #cfc8bf 0 4px, rgba(0, 0, 0, 0) 4px 7px);
        }
        /* Marks inside a frame. Abstract, functional, on a measured fill. */
        .es-reel-play {
            width: 0;
            height: 0;
            border-top: 0.24rem solid rgba(0, 0, 0, 0);
            border-bottom: 0.24rem solid rgba(0, 0, 0, 0);
            border-left: 0.38rem solid #1c1917;
        }
        .es-reel-lines {
            display: flex;
            flex-direction: column;
            gap: 2px;
            width: 60%;
        }
        .es-reel-lines span {
            display: block;
            height: 2px;
            border-radius: 1px;
            background: #1c1917;
        }
        .es-reel-lines span:last-child { width: 62%; }
        /* A hero strip reads better a little taller. */
        .es-reel-frames-lg .es-reel-frame {
            width: clamp(1.05rem, 3.6vw, 1.9rem);
            height: 3.3rem;
            border-radius: 0.2rem;
        }
        .es-reel-frames-lg .es-reel-play {
            border-top-width: 0.34rem;
            border-bottom-width: 0.34rem;
            border-left-width: 0.55rem;
        }
        /* Insurance: a long strip scrolls inside its own box rather than
           widening the page. */
        .es-reel-scroll { overflow-x: auto; }

        /* --- Night index above the reels --- */
        .es-reel-night {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.6rem;
            border-radius: 0.4rem;
            border: 1px solid rgba(20, 18, 15, 0.16);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: #55514a;
        }
        .dark .es-reel-night { border-color: rgba(243, 239, 233, 0.18); color: #a8a29a; }
        .es-reel-night-on {
            background: #1f50dc;
            border-color: #1f50dc;
            color: #ffffff;
        }
        .dark .es-reel-night-on {
            background: #95b3ff;
            border-color: #95b3ff;
            color: #1c1917;
        }

        /* --- Plan tags --- */
        .es-reel-plan {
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
        .dark .es-reel-plan { border-color: rgba(149, 179, 255, 0.45); color: #95b3ff; }
        .es-reel-plan-pro { border-color: rgba(20, 18, 15, 0.35); color: #14120f; }
        .dark .es-reel-plan-pro { border-color: rgba(243, 239, 233, 0.38); color: #f3efe9; }

        /* --- The bench: queue rows, pinned because the band is pinned --- */
        .es-reel-row {
            border: 1px solid rgba(243, 239, 233, 0.13);
            border-radius: 0.85rem;
            background: rgba(243, 239, 233, 0.045);
        }
        .es-reel-row-live {
            border-color: rgba(149, 179, 255, 0.38);
            background: rgba(149, 179, 255, 0.1);
        }
        .es-reel-kind {
            display: inline-flex;
            align-items: center;
            flex: none;
            padding: 0.12rem 0.5rem;
            border-radius: 0.3rem;
            border: 1px solid rgba(243, 239, 233, 0.2);
            color: #f3efe9;
            font-size: 0.62rem;
            font-weight: 800;
        }
        .es-reel-state {
            display: inline-flex;
            align-items: center;
            flex: none;
            padding: 0.12rem 0.5rem;
            border-radius: 999px;
            background: rgba(243, 239, 233, 0.12);
            color: #f3efe9;
            font-size: 0.62rem;
            font-weight: 700;
        }
        .es-reel-state-live { background: #95b3ff; color: #1c1917; }
        .es-reel-act {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.3rem 0.75rem;
            border-radius: 0.5rem;
            background: #95b3ff;
            color: #1c1917;
            font-size: 0.72rem;
            font-weight: 800;
        }
        .es-reel-act-cut { background: rgba(243, 239, 233, 0.14); color: #f3efe9; }
        .es-reel-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.25rem;
            height: 1.25rem;
            padding: 0 0.3rem;
            border-radius: 999px;
            background: #95b3ff;
            color: #1c1917;
            font-size: 0.68rem;
            font-weight: 800;
        }

        /* --- The switch panel --- */
        .es-reel-sw {
            position: relative;
            flex: none;
            width: 2.3rem;
            height: 1.25rem;
            border-radius: 999px;
            background: rgba(20, 18, 15, 0.18);
        }
        .dark .es-reel-sw { background: rgba(243, 239, 233, 0.18); }
        .es-reel-sw-on { background: #1f50dc; }
        .dark .es-reel-sw-on { background: #95b3ff; }
        .es-reel-sw-knob {
            position: absolute;
            top: 0.19rem;
            inset-inline-start: 0.19rem;
            width: 0.87rem;
            height: 0.87rem;
            border-radius: 999px;
            background: #ffffff;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
        }
        .es-reel-sw-on .es-reel-sw-knob { inset-inline-start: auto; inset-inline-end: 0.19rem; }
        .dark .es-reel-sw-on .es-reel-sw-knob { background: #1c1917; }

        /* --- The intake table --- */
        .es-reel-table { width: 100%; border-collapse: collapse; }
        .es-reel-table th,
        .es-reel-table td {
            text-align: start;
            padding: 0.8rem 0.9rem;
            vertical-align: top;
            border-top: 1px solid rgba(20, 18, 15, 0.1);
        }
        .dark .es-reel-table th,
        .dark .es-reel-table td { border-color: rgba(243, 239, 233, 0.1); }
        .es-reel-table thead th { border-top: 0; padding-bottom: 0.6rem; }

        /* --- Chips --- */
        .es-reel-chip {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.35rem 0.85rem;
            border-radius: 9999px;
            border: 1px solid rgba(20, 18, 15, 0.16);
            background: rgba(255, 255, 255, 0.7);
            color: #55514a;
            font-size: 0.76rem;
            font-weight: 600;
        }
        .dark .es-reel-chip {
            border-color: rgba(243, 239, 233, 0.16);
            background: rgba(243, 239, 233, 0.05);
            color: #b8b2aa;
        }

        /* --- Shared-system recolors (brand blue by default) --- */
        .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(31, 80, 220, 0.12), rgba(0, 0, 0, 0) 60%);
        }
        .dark .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(149, 179, 255, 0.1), rgba(0, 0, 0, 0) 60%);
        }

        /* --- Motion --- */
        @keyframes es-reel-wait {
            0%, 100% { opacity: 0.45; }
            50% { opacity: 1; }
        }
        @media (prefers-reduced-motion: reduce) {
            .es-reel-frame-wait { animation: none !important; opacity: 1; }
        }
    </style>

    @php
        // One night of a three-band bill. Frame counts are the real shape of
        // the data: photos, videos and comments land against an EventPart,
        // and anything sent without one belongs to the night as a whole.
        // Every frame is drawn, so a strip is exactly as long as its counts,
        // and the totals stay inside the free plan's 25-photo allowance.
        $reels = [
            ['Openers', 'The Wash', '8:00 to 8:40 PM', 3, 1, 4],
            ['Second', 'Kaya Nine', '8:55 to 9:40 PM', 5, 1, 6],
            ['Headline', 'Dust Radio', '10:00 to 11:20 PM', 6, 2, 7],
            ['No band', 'The night itself', 'Sent to the event, not a set', 2, 0, 3],
        ];

        // photo / video / comment / pending, plus one splice where a frame
        // was cut. Order is deliberately mixed: footage does not arrive tidy.
        $heroFrames = ['photo', 'comment', 'video', 'photo', 'splice', 'photo', 'comment', 'video', 'photo', 'wait', 'wait'];

        $intake = [
            [
                'Photo',
                'A file straight off their phone',
                'JPG, PNG, GIF or WebP, up to 5 MB. The file type is checked three ways before it is stored.',
                '10 an hour',
                'Fan Content › Photos',
            ],
            [
                'Video',
                'A YouTube link, pasted',
                'YouTube only, and only the canonical watch URL is kept. The same clip cannot be posted twice to the same set on the same night.',
                '10 an hour',
                'Fan Content › Videos',
            ],
            [
                'Comment',
                'Typed on the event page',
                'Up to 1,000 characters of plain text.',
                '20 an hour',
                'Fan Content › Comments',
            ],
        ];

        $switches = [
            ['Comments', true, 'On for a new schedule.'],
            ['Photos', true, 'On for a new schedule.'],
            ['Videos', true, 'On for a new schedule.'],
            ['Require an account', false, 'Off, so a guest can post with a name and an email.'],
        ];

        $faqs = [
            [
                'q' => 'Are fan photos, videos and comments moderated before they appear?',
                'a' => 'Yes. A fan submission is created unapproved and never reaches the public page on its own. You approve or reject each one from the Fan content row of the event\'s Engagement tab, and your dashboard counts what is waiting across every event and links straight there. Rejecting deletes the submission rather than hiding it, and a rejected photo takes its stored file with it.',
            ],
            [
                'q' => 'What video platforms are supported?',
                'a' => 'YouTube. A fan pastes a YouTube link, Event Schedule keeps the canonical watch URL, and the clip plays on the event page through youtube-nocookie.com. Links from anywhere else are turned away with an error rather than stored, and nothing is ever fetched from a social platform on its own.',
            ],
            [
                'q' => 'Do fans need an account?',
                'a' => 'Not by default. A fan can post with a name, an email address and a bot check. Turn on the require-an-account switch for your schedule if you would rather they sign in first. Either way the queue shows you who sent it, including the address a guest typed in, and that address is never shown on a public page.',
            ],
            [
                'q' => 'What does it cost?',
                'a' => 'Fan photos, videos and comments are on the free plan, approval queue and per-set galleries included. On eventschedule.com the free plan caps a schedule at 25 fan photos in total, and Pro removes the cap and adds a download of every approved photo on an event as a single zip. A selfhosted install has no photo cap at all.',
            ],
            [
                'q' => 'How do I collect photos and videos from attendees after an event?',
                'a' => 'Give them one place to send them, and ask at the moments they have their phones out. In Event Schedule that place is the event page: Add Photo, Add Video and Add Comment buttons sit under each part of the running order, on by default for a new schedule. Mention it in the event description, say it from the stage near the end of the night, and share the event page again the next morning. Photos are uploaded straight from a phone, videos arrive as YouTube links, and everything waits for your approval.',
            ],
        ];

    @endphp

    <div>

    <!-- ============================================================ -->
    <!-- 1. Hero: one night's reel                                    -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden py-16">
        <div class="absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 30% 30%, rgba(168, 58, 16, 0.2), rgba(168, 58, 16, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 70% 45%, rgba(251, 146, 60, 0.14), rgba(251, 146, 60, 0) 65%);"></div>
            <div class="es-spot absolute inset-0"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:60px_60px] [mask-image:radial-gradient(ellipse_75%_65%_at_50%_40%,black_25%,transparent_75%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-14 lg:grid-cols-[1.05fr_1fr]">
                <div>
                    <h1 class="es-balance hp-ink mb-8 text-[2.4rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="es-fade-up es-d-1 glass inline-flex items-center gap-3 rounded-full px-5 py-2.5 mb-8">
                            <svg aria-hidden="true" class="hp-accent h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            <span class="hp-muted text-sm font-medium tracking-wide">Fan photos, videos &amp; comments</span>
                        </x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">The audience already</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="hp-ink-grad">shot your show.</span></span></span>
                    </h1>

                    <p class="es-fade-up es-d-2 hp-muted mb-10 max-w-xl text-lg sm:text-xl">
                        Photos from the front, a YouTube link to the encore, a sentence about the night. Fans send it to the event page it belongs to, and nothing goes on the reel until you splice it in.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col items-start gap-4 sm:flex-row">
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-2xl px-7 py-4 text-base font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            Get started free
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                        <a href="{{ route('marketing.docs.creating_events') }}#fan-content" class="glass group inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-2xl px-6 py-4 text-base font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
                            Read the Fan Content guide
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>
                </div>

                <!-- The reel: what came in from one set, and what is still waiting. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="hp-tile p-5 sm:p-6">
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h2 class="hp-ink text-base font-bold">Dust Radio, headline set</h2>
                            <span class="hp-muted font-mono text-xs">Fri, Mar 13</span>
                        </div>

                        <div class="es-reel-scroll" aria-hidden="true">
                            <div class="es-reel-film">
                                <div class="es-reel-frames es-reel-frames-lg">
                                    @foreach ($heroFrames as $frame)
                                        @if ($frame === 'splice')
                                            <span class="es-reel-splice"></span>
                                        @else
                                            <span class="es-reel-frame @if ($frame === 'wait') es-reel-frame-wait @else es-reel-frame-in @endif">
                                                @if ($frame === 'video')
                                                    <span class="es-reel-play"></span>
                                                @elseif ($frame === 'comment')
                                                    <span class="es-reel-lines"><span></span><span></span></span>
                                                @endif
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                                <div class="es-reel-film-rule mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t pt-2.5 es-reel-micro font-mono">
                                    <span class="es-reel-film-ink font-bold">9 on the reel</span>
                                    <span class="es-reel-film-dim">2 waiting</span>
                                    <span class="es-reel-film-dim">1 cut</span>
                                </div>
                            </div>
                        </div>

                        <dl class="mt-5 grid grid-cols-2 gap-x-4 gap-y-2 text-xs sm:grid-cols-4">
                            <div>
                                <dt class="hp-muted">Solid</dt>
                                <dd class="hp-ink font-semibold">Approved</dd>
                            </div>
                            <div>
                                <dt class="hp-muted">Play mark</dt>
                                <dd class="hp-ink font-semibold">A YouTube link</dd>
                            </div>
                            <div>
                                <dt class="hp-muted">Dashed</dt>
                                <dd class="hp-ink font-semibold">Waiting on you</dd>
                            </div>
                            <div>
                                <dt class="hp-muted">Seam</dt>
                                <dd class="hp-ink font-semibold">Cut, and gone</dd>
                            </div>
                        </dl>

                        <p class="hp-muted mt-5 es-reel-rule border-t pt-4 text-xs">
                            Every frame carries the set it was shot at, and on a recurring show the date it was shot on too, so the encore does not end up filed under the openers.
                        </p>
                    </div>
                </div>
            </div>

            <div class="es-fade-up es-d-4 mx-auto mt-14 max-w-3xl">
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($chipCopy = 0; $chipCopy < 2; $chipCopy++)
                                @foreach (['Photos', 'YouTube links', 'Comments', 'Per set', 'Per night', 'Approval queue', 'Guest or signed in', 'Free plan'] as $chip)
                                    <span @if ($chipCopy === 1) aria-hidden="true" @endif class="es-reel-chip">{{ $chip }}</span>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. The cut (fixed-dark band): the approval queue             -->
    <!-- ============================================================ -->
    <section id="cut" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-6xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The cut</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        A reel is <span class="hp-lit">cut</span>, not collected.
                    </h2>
                    <p class="mt-5 es-reel-ondim text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        Nothing a fan sends is live when it arrives. It waits in the Fan content row of the event's Engagement tab until you decide, which is the whole difference between a comments section and an edit.
                    </p>
                </div>

                <div class="mb-10 grid gap-6 md:grid-cols-3" data-reveal-group="110">
                    <div class="hp-tile p-6" data-reveal="panel">
                        <p class="hp-label mb-3">Arrives</p>
                        <h3 class="mb-2 es-reel-onink text-lg font-bold">Unapproved</h3>
                        <p class="es-reel-ondim text-sm">A fan's photo, link or comment is stored with its approval flag off. The public page does not show it. If the fan was signed in they can see their own while it waits, so nobody wonders whether it sent.</p>
                    </div>
                    <div class="hp-tile p-6" data-reveal="panel">
                        <p class="hp-label mb-3">Approve</p>
                        <h3 class="mb-2 es-reel-onink text-lg font-bold">One button, one frame</h3>
                        <p class="es-reel-ondim text-sm">Approving publishes that one submission, in the set and on the night it came from. Your own team's uploads skip the queue: anyone who can edit the event is approved on arrival.</p>
                    </div>
                    <div class="hp-tile p-6" data-reveal="panel">
                        <p class="hp-label mb-3">Reject</p>
                        <h3 class="mb-2 es-reel-onink text-lg font-bold">Cut, and gone</h3>
                        <p class="es-reel-ondim text-sm">Rejecting deletes the submission instead of hiding it, and a rejected photo's file is deleted with it. There is no shadow archive of things you turned down.</p>
                    </div>
                </div>

                <!-- The bench: the queue as the event page's Fan Content tab shows it. -->
                <div class="hp-tile mx-auto max-w-3xl p-5 sm:p-7" data-reveal="panel">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <span class="es-reel-onink text-sm font-bold">Fan Content</span>
                        <span class="hp-label">Approval queue</span>
                    </div>

                    <div class="space-y-3">
                        <div class="es-reel-row p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="mb-1.5 flex flex-wrap items-center gap-2">
                                        <span class="es-reel-kind">Photo</span>
                                        <span class="es-reel-state">Pending</span>
                                    </div>
                                    <p class="es-reel-ondim font-mono text-xs">Headline &middot; Mar 13 &middot; Submitted by Sarah M.</p>
                                </div>
                                <div class="flex flex-none gap-2" aria-hidden="true">
                                    <span class="es-reel-act">Approve</span>
                                    <span class="es-reel-act es-reel-act-cut">Reject</span>
                                </div>
                            </div>
                        </div>

                        <div class="es-reel-row p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="mb-1.5 flex flex-wrap items-center gap-2">
                                        <span class="es-reel-kind">Video</span>
                                        <span class="es-reel-state">Pending</span>
                                        <span class="es-reel-state">Guest</span>
                                    </div>
                                    <p class="break-words es-reel-ondim font-mono text-xs">Encore &middot; Mar 13 &middot; Submitted by Marcus R. (marcus@example.com)</p>
                                </div>
                                <div class="flex flex-none gap-2" aria-hidden="true">
                                    <span class="es-reel-act">Approve</span>
                                    <span class="es-reel-act es-reel-act-cut">Reject</span>
                                </div>
                            </div>
                        </div>

                        <div class="es-reel-row es-reel-row-live p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="mb-1.5 flex flex-wrap items-center gap-2">
                                        <span class="es-reel-kind">Comment</span>
                                        <span class="es-reel-state es-reel-state-live">On the page</span>
                                    </div>
                                    <p class="mb-1 es-reel-onink text-sm">&ldquo;Best set I have seen there all year.&rdquo;</p>
                                    <p class="es-reel-ondim font-mono text-xs">Second &middot; Mar 13 &middot; Submitted by Dana K.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 flex items-start gap-3">
                        <span class="es-reel-count mt-px" aria-hidden="true">2</span>
                        <p class="es-reel-ondim text-xs leading-relaxed">
                            Your dashboard counts what is waiting across every event and links straight to this row, and you can switch on an email for the moment new fan content lands.
                        </p>
                    </div>

                    <p class="mt-3 es-reel-ondim text-xs leading-relaxed">
                        The queue names the set, the date and the sender, and shows you the email address a guest typed in. That address stays here: it is never printed on a public page.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. Three channels: the intake spec, as a record              -->
    <!-- ============================================================ -->
    <section id="intake" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Three channels</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Three things a fan can <span class="hp-ink-grad">send you.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    No app, no account needed, no upload of a two-gigabyte video. A file, a link, or a sentence.
                </p>
            </div>

            <div class="hp-tile p-4 sm:p-7" data-reveal="panel">
                <div class="overflow-x-auto">
                    <table class="es-reel-table">
                        <caption class="sr-only">What a fan can submit to an event, how it arrives, its limits, its rate limit, and the switch that controls it</caption>
                        <thead>
                            <tr class="hp-label">
                                <th scope="col">Channel</th>
                                <th scope="col">How it arrives</th>
                                <th scope="col">Limits</th>
                                <th scope="col" class="whitespace-nowrap">Per visitor</th>
                                <th scope="col">Switch</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($intake as [$inKind, $inHow, $inLimit, $inRate, $inSwitch])
                                <tr>
                                    <th scope="row" class="hp-ink whitespace-nowrap text-sm font-bold">{{ $inKind }}</th>
                                    <td class="hp-muted text-sm">{{ $inHow }}</td>
                                    <td class="hp-muted text-sm">{{ $inLimit }}</td>
                                    <td class="hp-muted whitespace-nowrap font-mono text-xs">{{ $inRate }}</td>
                                    <td class="hp-muted whitespace-nowrap text-sm">{{ $inSwitch }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="hp-muted mt-4 px-2 text-xs sm:px-0">
                    All three are on the free plan. The rate limits are per visitor per hour and exist so one bad night cannot become a thousand rows.
                </p>
            </div>

            <div class="mt-8 grid gap-4 md:grid-cols-3" data-reveal-group="90">
                <div class="hp-tile p-6" data-reveal="panel">
                    <h3 class="hp-ink mb-2 text-base font-bold">A link, not an upload</h3>
                    <p class="hp-muted text-sm">Video comes in as a YouTube URL, so a nine-minute clip costs your schedule nothing and plays through youtube-nocookie.com when it goes live.</p>
                </div>
                <div class="hp-tile p-6" data-reveal="panel">
                    <h3 class="hp-ink mb-2 text-base font-bold">No duplicate clip</h3>
                    <p class="hp-muted text-sm">Links are compared by video id, not by text, so the long form of a URL and its short form are recognised as the same clip on the same set and night.</p>
                </div>
                <div class="hp-tile p-6" data-reveal="panel">
                    <h3 class="hp-ink mb-2 text-base font-bold">Photos are checked</h3>
                    <p class="hp-muted text-sm">An upload has to pass its extension, its reported type and an actual image read before it is stored, so a renamed file does not get in.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. Three reels: length carries the information               -->
    <!-- ============================================================ -->
    <section id="reels" class="scroll-mt-24 es-reel-edge border-y py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Three reels</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                    A three-band bill makes <span class="hp-ink-grad">three reels.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Fan content hangs off a part of the agenda, not off the evening. Put the running order on the event and every set gets its own gallery, with a fourth for the night as a whole.
                </p>
            </div>

            <div class="hp-tile p-5 sm:p-8" data-reveal="panel">
                <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2" aria-hidden="true">
                        <span class="es-reel-night">Feb 27</span>
                        <span class="es-reel-night">Mar 6</span>
                        <span class="es-reel-night es-reel-night-on">Mar 13</span>
                    </div>
                    <span class="hp-label">One night of a weekly show</span>
                </div>

                <div class="space-y-6">
                    @foreach ($reels as [$slot, $act, $when, $nPhoto, $nVideo, $nComment])
                        <div>
                            <div class="mb-2 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                <h3 class="hp-ink text-sm font-bold">
                                    {{ $act }}
                                    <span class="hp-muted font-normal">&middot; {{ $slot }}</span>
                                </h3>
                                <span class="hp-muted font-mono text-xs">{{ $when }}</span>
                            </div>

                            <div class="es-reel-scroll" aria-hidden="true">
                                <div class="es-reel-film es-reel-film-fit">
                                    <div class="es-reel-frames">
                                        @for ($f = 0; $f < $nPhoto; $f++)
                                            <span class="es-reel-frame es-reel-frame-in"></span>
                                        @endfor
                                        @for ($f = 0; $f < $nVideo; $f++)
                                            <span class="es-reel-frame es-reel-frame-in"><span class="es-reel-play"></span></span>
                                        @endfor
                                        @for ($f = 0; $f < $nComment; $f++)
                                            <span class="es-reel-frame es-reel-frame-in"><span class="es-reel-lines"><span></span><span></span></span></span>
                                        @endfor
                                    </div>
                                </div>
                            </div>

                            <p class="hp-muted mt-2 font-mono text-xs">
                                {{ $nPhoto }} photos &middot; {{ $nVideo }} {{ $nVideo === 1 ? 'video' : 'videos' }} &middot; {{ $nComment }} comments
                            </p>
                        </div>
                    @endforeach
                </div>

                <p class="hp-muted mt-7 es-reel-rule border-t pt-5 text-sm">
                    Every frame is drawn, so each strip is exactly as long as what landed on it. That is the headline set out-shooting the openers close to two to one, and it is the kind of thing you only see once the footage files itself.
                </p>
            </div>

            <div class="mt-6 grid gap-4 md:grid-cols-2" data-reveal-group="90">
                <div class="hp-tile p-6" data-reveal="panel">
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">The night is part of the filing</h3>
                        <span class="es-reel-plan">Free</span>
                    </div>
                    <p class="hp-muted text-sm">A weekly show is one recurring event, so a submission stores the date it was sent for. Last Friday's reel stays last Friday's, and the page you are looking at shows that night's.</p>
                </div>
                <div class="hp-tile p-6" data-reveal="panel">
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">No running order? One reel</h3>
                        <span class="es-reel-plan">Free</span>
                    </div>
                    <p class="hp-muted text-sm">An event without an agenda takes everything against the event itself, which is the fourth strip above. Add sets later and new submissions start landing on them.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. Where it plays                                            -->
    <!-- ============================================================ -->
    <section id="plays" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Where it plays</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Once it is on the reel, it <span class="hp-ink-grad">plays everywhere.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    On the event page, in its own photo gallery, and on a wider screen in your schedule's list view, where each event's card shows up to three fan videos, four photos and two comments.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="80">
                <div class="hp-tile flex flex-col p-6" data-reveal="panel">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">In the set it belongs to</h3>
                        <span class="es-reel-plan">Free</span>
                    </div>
                    <p class="hp-muted text-sm">Approved photos, videos and comments render inside their part of the agenda on the event page, so the encore clip sits under the encore.</p>
                </div>

                <div class="hp-tile flex flex-col p-6" data-reveal="panel">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">A gallery of its own</h3>
                        <span class="es-reel-plan">Free</span>
                    </div>
                    <p class="hp-muted text-sm">Every event with fan photos gets a photo gallery page at its URL followed by /photos, with a lightbox that names who sent each shot and when it arrived, and a share button.</p>
                </div>

                <div class="hp-tile flex flex-col p-6" data-reveal="panel">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">Their own, while it waits</h3>
                        <span class="es-reel-plan">Free</span>
                    </div>
                    <p class="hp-muted text-sm">A signed-in fan sees their pending submission on the event page and nobody else does, which saves you the message asking whether it went through.</p>
                </div>

                <div class="hp-tile flex flex-col p-6" data-reveal="panel">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">Embeds that behave</h3>
                        <span class="es-reel-plan">Free</span>
                    </div>
                    <p class="hp-muted text-sm">A fan video plays through youtube-nocookie.com with a strict referrer policy, and only the canonical watch URL is stored, so nothing a fan pasted onto the end of a link is kept.</p>
                </div>

                <div class="hp-tile flex flex-col p-6" data-reveal="panel">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">The whole night as a zip</h3>
                        <span class="es-reel-plan es-reel-plan-pro">Pro</span>
                    </div>
                    <p class="hp-muted text-sm">Download every approved photo on an event in one archive, for the poster, the grant report or the band who asked. Pro also lifts the free plan's photo cap.</p>
                </div>

                <div class="hp-tile flex flex-col p-6" data-reveal="panel">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3 class="hp-ink text-base font-bold">One feed for your own site</h3>
                        <span class="es-reel-plan">Any plan</span>
                    </div>
                    <p class="hp-muted text-sm">The REST API returns comments, photos and videos as one list, filtered by event, night or type. Approved rows by default, or the pending queue if you ask for it. It reads your own schedules on any plan.</p>
                </div>
            </div>

            {{-- Not fan content: the organizer's own gallery, which the six above never mention.
                 It stands under them because it is where an approved fan photo can end up. --}}
            <div id="gallery" class="hp-tile mt-4 scroll-mt-24 p-6 sm:p-8" data-reveal="panel">
                <div class="grid gap-6 lg:grid-cols-2 lg:gap-12">
                    <div>
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <h3 class="hp-ink text-xl font-bold">And a gallery that is yours</h3>
                            <span class="es-reel-plan es-reel-plan-pro">Pro</span>
                        </div>
                        <p class="hp-muted">An event shows one flyer. The Gallery row of its Page content tab adds your own photos beside it, up to {{ \App\Services\Media\GalleryUtils::maxImages() }} of them: past editions, the room, the lineup. Guests swipe through them on the event page and open any one full screen.</p>
                    </div>
                    <ul class="hp-muted space-y-3 text-sm">
                        <li>Drag the photos into order, and give each a caption and a photographer credit. The first one leads and is shown largest.</li>
                        <li>Add from fan photos copies the approved ones you pick into the gallery, credited to whoever took them.</li>
                        <li>The location a phone stores in a photo is removed before it is published.</li>
                        <li>With no flyer, the gallery takes the flyer's place at the top of the event page.</li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 6. Asking for it: before, on the night, the morning after    -->
    <!-- ============================================================ -->
    @php
        $askMoments = [
            [
                'A week out',
                'Before',
                'Tell people where it goes',
                [
                    'Put one line in the event description: took a photo or a clip? Add it to this page after the show. The buttons sit on the event page itself, so the page people opened for the tickets is the page they post to.',
                    'Add the running order. Each part of the agenda gets its own Add Photo, Add Video and Add Comment buttons, so a fan files the encore under the encore without being told how.',
                    'Decide whether guests may post with a name and an email, or must sign in first. Fewer steps means more footage; an account means fewer strangers in the queue.',
                ],
            ],
            [
                'Doors to encore',
                'On the night',
                'Ask once, when phones are out',
                [
                    'Say it from the stage near the end, when half the room is already filming: name the page and the button. Once is enough; at the start nobody has anything to send yet.',
                    'Put the event page address on the screen between sets, or on a card at the bar as a short link or a QR code.',
                    'Ask for what you want to keep: landscape video, one clip per song rather than the whole set, and photos of the stage rather than of strangers.',
                    'Your own photographer can skip the queue: anyone signed in who can edit the event (you, or a team member, which on eventschedule.com is Enterprise) is approved on arrival, so their shots are up before the room empties.',
                ],
            ],
            [
                'Next 48 hours',
                'The morning after',
                'Ask again while they are scrolling',
                [
                    'The morning after is when people go through their camera roll. Post the event page link on your own channels with one line asking for the best shot of the night.',
                    'On Pro, the post-event feedback email (off until you switch it on, and sent through your own email settings on eventschedule.com) carries a note, Were you at the event? Share your content!, that links straight to the event page, and the thank-you page after a rating repeats it.',
                    'Write to your followers with a newsletter whose button opens the event page. Newsletters are free; the allowance counts recipients.',
                ],
            ],
        ];
    @endphp
    <section id="ask" class="scroll-mt-24 es-reel-edge border-t py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">How to collect fan photos and videos</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Footage arrives when you <span class="hp-ink-grad">ask for it by name.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Most of what an audience shoots is never posted anywhere. People will send it when they know where it goes, which part of the night it belongs to, and that somebody will actually look at it. Ask three times: before, during and after.
                </p>
            </div>

            <div class="grid gap-4 lg:grid-cols-3" data-reveal-group="90">
                @foreach ($askMoments as [$askWhen, $askLabel, $askTitle, $askPoints])
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <span class="hp-label">{{ $askLabel }}</span>
                            <span class="es-reel-night @if ($loop->index === 1) es-reel-night-on @endif">{{ $askWhen }}</span>
                        </div>
                        <h3 class="hp-ink mb-4 text-lg font-bold">{{ $askTitle }}</h3>
                        <ul class="hp-muted space-y-3 text-sm leading-relaxed">
                            @foreach ($askPoints as $askPoint)
                                <li class="flex gap-2.5">
                                    <span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span>
                                    <span>{{ $askPoint }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>

            <div class="hp-tile mt-4 p-6 sm:p-7" data-reveal="panel">
                <h3 class="hp-ink mb-4 text-base font-bold">Three things to tell people before they try</h3>
                <dl class="grid gap-5 text-sm md:grid-cols-3">
                    <div>
                        <dt class="hp-ink font-semibold">Photos: 5 MB, from a phone</dt>
                        <dd class="hp-muted mt-1 leading-relaxed">JPG, PNG, GIF or WebP up to 5 MB. A phone photo fits; a full-size file straight off a camera is often several times that, so ask camera people for an exported copy.</dd>
                    </div>
                    <div>
                        <dt class="hp-ink font-semibold">Video: YouTube first</dt>
                        <dd class="hp-muted mt-1 leading-relaxed">A clip is sent as a YouTube link, so the fan uploads it there and pastes the address. A fan who does not want it on their public channel can upload it as Unlisted, which anyone with the link can still watch.</dd>
                    </div>
                    <div>
                        <dt class="hp-ink font-semibold">Free plan: 25 photos in all</dt>
                        <dd class="hp-muted mt-1 leading-relaxed">On eventschedule.com a free schedule holds 25 fan photos across every event, pending ones included. When it is full the Add Photo button leaves your pages, so on a busy night ask for the best shot, not every shot.</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. The house rules (fixed-dark band): what makes the cut     -->
    <!-- ============================================================ -->
    @php
        $keepList = [
            'The stage, the act, and the crowd from behind or from far off.',
            'Short clips of one song or one moment, which is what an event page is for.',
            'Comments about the night, the critical ones included, as long as they are about the night and not about a person.',
            'The one sharp shot of a moment, out of the five that came in.',
        ];
        $cutList = [
            'A close-up of somebody who is not on stage and may not know a camera was on them.',
            'Any picture in which a child can be recognised, unless you know a parent agreed.',
            'A whole set filmed from the front row, unless the act has said yes. Plenty of performers do not want full recordings out.',
            'A comment that names or describes another guest, or carries a phone number, an email address, an advert or an insult.',
            'Near-duplicates. On the free plan every pending photo counts toward the 25, and rejecting one gives its place back.',
        ];
        $queueFacts = [
            ['Reject cannot be undone', 'It deletes the submission, and a photo\'s file with it. Not sure yet? Leave it pending and come back.'],
            ['Approved is not final', 'The Approved list on the same Fan content row has its own Reject button. Pull something down the moment you see a problem.'],
            ['Nobody is told', 'A fan is not emailed when you approve or reject. A signed-in fan sees their own pending item on the page until you decide.'],
        ];
    @endphp
    <section id="rules" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-6xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Moderating fan content</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Write the house rules <span class="hp-lit">before the queue fills.</span>
                    </h2>
                    <p class="mt-5 es-reel-ondim text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        Moderating takes seconds when the rules were decided beforehand, and turns awkward when every photo is a fresh judgment call at midnight. This set fits most live events. Change it to suit your room, then share it with whoever else approves.
                    </p>
                </div>

                <div class="mb-6 grid gap-4 md:grid-cols-2" data-reveal-group="110">
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                        <div class="mb-4 flex items-center gap-2">
                            <span class="es-reel-act" aria-hidden="true">Approve</span>
                            <h3 class="es-reel-onink text-lg font-bold">Splice it in</h3>
                        </div>
                        <ul class="space-y-3 text-sm leading-relaxed">
                            @foreach ($keepList as $keepItem)
                                <li class="flex gap-2.5">
                                    <span class="hp-lit mt-px flex-none font-bold" aria-hidden="true">+</span>
                                    <span class="es-reel-ondim">{{ $keepItem }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="hp-tile flex flex-col p-6 sm:p-7" data-reveal="panel">
                        <div class="mb-4 flex items-center gap-2">
                            <span class="es-reel-act es-reel-act-cut" aria-hidden="true">Reject</span>
                            <h3 class="es-reel-onink text-lg font-bold">Cut it</h3>
                        </div>
                        <ul class="space-y-3 text-sm leading-relaxed">
                            @foreach ($cutList as $cutItem)
                                <li class="flex gap-2.5">
                                    <span class="hp-lit mt-px flex-none font-bold" aria-hidden="true">&minus;</span>
                                    <span class="es-reel-ondim">{{ $cutItem }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3" data-reveal-group="90">
                    @foreach ($queueFacts as [$qfTitle, $qfBody])
                        <div class="es-reel-row p-5" data-reveal="panel">
                            <h3 class="es-reel-onink mb-1.5 text-sm font-bold">{{ $qfTitle }}</h3>
                            <p class="es-reel-ondim text-sm leading-relaxed">{{ $qfBody }}</p>
                        </div>
                    @endforeach
                </div>

                <p class="mx-auto mt-8 max-w-3xl text-center es-reel-ondim text-sm leading-relaxed" data-reveal>
                    How often to check: your dashboard lists what is waiting across every event and links straight to it, and the New fan content email in your schedule's notification settings, off until you switch it on, tells you when something lands. On the night after a show, look twice: once before bed, once the next afternoon.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. People in the frame: consent and privacy                  -->
    <!-- ============================================================ -->
    @php
        $consentCards = [
            ['Say it before they arrive', 'A line on the event page and a sign at the entrance: photos and video are taken here and may appear on this event\'s page. People decide differently when they know, and nobody can say they were not told.'],
            ['Give an easy way out', 'A coloured wristband or a sticker for anyone who would rather not appear, and a word to your own photographer. In the queue, anything showing that wristband is a cut.'],
            ['Be stricter where there are children', 'At a school concert or a family day, approve only shots where no child can be recognised. Or turn Photos off: per schedule on any plan, or for that one event on Pro, while comments stay open.'],
            ['Answer a take-down the same day', 'Open the event\'s Fan content row, find it under Approved and press Reject: the photo and its file are deleted. A copy you added to the event\'s gallery is a separate file, so remove it from the Gallery row too.'],
        ];
    @endphp
    <section id="consent" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Consent and privacy</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Every photo has people in it <span class="hp-ink-grad">who did not post it.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The fan who sent a photo chose to share it. The twenty people behind them did not. What follows is common practice, not legal advice: the rules on photographing people differ from country to country, and a school, a church or a venue may have rules of its own.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2" data-reveal-group="90">
                @foreach ($consentCards as $consentIndex => [$consentTitle, $consentBody])
                    <div class="hp-tile flex gap-4 p-6" data-reveal="panel">
                        <span class="hp-accent flex-none font-mono text-lg font-black" aria-hidden="true">{{ str_pad($consentIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                        <div>
                            <h3 class="hp-ink text-base font-bold">{{ $consentTitle }}</h3>
                            <p class="hp-muted mt-1.5 text-sm leading-relaxed">{{ $consentBody }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hp-tile mt-4 p-6 sm:p-7" data-reveal="panel">
                <h3 class="hp-ink mb-3 text-base font-bold">What the public sees about the sender</h3>
                <ul class="hp-muted space-y-2.5 text-sm leading-relaxed">
                    <li class="flex gap-2.5"><span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span><span>The name they gave appears beside what they sent: their account name, or the name a guest typed. Tell people that before they post under their full name.</span></li>
                    <li class="flex gap-2.5"><span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span><span>The email address a guest typed is shown in your queue and nowhere public, and it is not added to any mailing list.</span></li>
                    <li class="flex gap-2.5"><span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span><span>A phone can store where a photo was taken inside the file. A fan photo on your event page is published as it was uploaded; a JPEG or WebP copy you add to your gallery has that location removed before it is published.</span></li>
                    <li class="flex gap-2.5"><span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span><span>Approval on your event page is not permission to use a photo anywhere else. Ask the sender before it goes into an advert or onto your social accounts, and credit them when it does.</span></li>
                </ul>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 9. After the night: what to do with the reel                 -->
    <!-- ============================================================ -->
    @php
        $recapCards = [
            ['Free', false, 'Send each act their set', 'With a running order, every set has its own photos, clips and comments under its name on the event page. Send each act the link the next day: it is the thank-you that gets shared.'],
            ['Free', false, 'A recap newsletter', 'A Video block takes a fan\'s YouTube link and shows its thumbnail with a play badge, and a Quote block takes a fan\'s comment with their name as the author. Uploading an image into a newsletter is Pro; on Free an Image block takes an image address instead.'],
            ['Free', false, 'Sell the next one with it', 'The event\'s photo page, its address followed by /photos, keeps working after the night. Link last edition\'s from the next one\'s description, where a doubtful buyer can see the room full.'],
            ['Pro', true, 'Curate the best into the gallery', 'Add from fan photos, in the event\'s Gallery row, copies the approved shots you pick into the event\'s own gallery, credited to whoever sent them. Put the strongest first: it leads and is shown largest.'],
            ['Pro', true, 'Keep the whole night', 'Download all photos zips every approved photo on the event, for the poster, the sponsor report, the grant application or the band that asked.'],
            ['Tip', false, 'Ask before you repost', 'For your own social accounts, message the sender first and tag them. Most say yes, and a credited repost brings the next person to the event page with their own photos.'],
        ];
    @endphp
    <section id="recap" class="scroll-mt-24 es-reel-edge border-t py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">After the night</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    An approved reel is <span class="hp-ink-grad">the next poster.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Approved photos and clips are already on the event page. Six more steps turn them into the reason somebody buys a ticket for the next one.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="80">
                @foreach ($recapCards as [$recapPlan, $recapIsPro, $recapTitle, $recapBody])
                    <div class="hp-tile flex flex-col p-6" data-reveal="panel">
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <h3 class="hp-ink text-base font-bold">{{ $recapTitle }}</h3>
                            <span class="es-reel-plan @if ($recapIsPro) es-reel-plan-pro @endif">{{ $recapPlan }}</span>
                        </div>
                        <p class="hp-muted text-sm leading-relaxed">{{ $recapBody }}</p>
                    </div>
                @endforeach
            </div>

            <p class="hp-muted mx-auto mt-8 max-w-3xl text-center text-sm" data-reveal>
                Building the newsletter: <x-link href="{{ route('marketing.docs.newsletters') }}#block-types">newsletter block types</x-link>. Moderating and the Pro per-event switches: <x-link href="{{ route('marketing.docs.creating_events') }}#fan-content">the Fan Content guide</x-link>.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 10. The switches                                             -->
    <!-- ============================================================ -->
    <section id="control" class="scroll-mt-24 es-reel-edge border-t py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-start gap-12 lg:grid-cols-[1fr_1.05fr]">
                <div>
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The switches</p>
                    <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                        Four switches, and the <span class="hp-ink-grad">defaults are sane.</span>
                    </h2>
                    <p class="hp-muted mb-6 text-lg leading-relaxed" data-reveal style="--reveal-delay: 0.15s;">
                        Comments, photos and videos each have their own switch on the schedule's Engagement settings, so you can take photos and leave video out. Pro adds a per-event override, so one night can differ from the rest.
                    </p>
                    <ul class="hp-muted space-y-3 text-sm" data-reveal style="--reveal-delay: 0.2s;">
                        <li class="flex gap-2.5">
                            <span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span>
                            <span>A guest submission needs a name, a valid email address and a bot check before it is accepted.</span>
                        </li>
                        <li class="flex gap-2.5">
                            <span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span>
                            <span>Turn on require-an-account and a fan is sent to sign in first, with what they were sending held and posted for them afterwards.</span>
                        </li>
                        <li class="flex gap-2.5">
                            <span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span>
                            <span>Draft and internal events take nothing from the public, and an unlisted event only takes submissions from your own team.</span>
                        </li>
                        <li class="flex gap-2.5">
                            <span class="hp-accent mt-px flex-none font-bold" aria-hidden="true">&rarr;</span>
                            <span>Posting does not sign a fan up for anything: they hear from you only if they choose Follow or subscribe to your updates.</span>
                        </li>
                    </ul>
                </div>

                <div class="space-y-4">
                    <div class="hp-tile p-5 sm:p-7" data-reveal="panel">
                        <p class="hp-label mb-4">Engagement &rsaquo; Fan content</p>
                        <div class="space-y-3">
                            @foreach ($switches as [$swName, $swOn, $swNote])
                                <div class="flex items-start gap-3.5">
                                    <span class="es-reel-sw mt-0.5 @if ($swOn) es-reel-sw-on @endif" aria-hidden="true"><span class="es-reel-sw-knob"></span></span>
                                    <div class="min-w-0">
                                        <p class="hp-ink text-sm font-semibold">{{ $swName }}</p>
                                        <p class="hp-muted text-xs">{{ $swNote }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="hp-muted mt-5 es-reel-rule border-t pt-4 text-xs">
                            Every schedule type has this tab: event schedule, venue and curator alike.
                        </p>
                    </div>

                    <div class="hp-tile p-5 sm:p-7" data-reveal="panel">
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <h3 class="hp-ink text-base font-bold">The photo allowance, plainly</h3>
                        </div>
                        <dl class="space-y-3 text-sm">
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="hp-muted">Free, on eventschedule.com</dt>
                                <dd class="hp-ink flex-none font-mono font-bold">25 photos</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="hp-muted">Pro, plus the zip download</dt>
                                <dd class="hp-ink flex-none font-mono font-bold">No cap</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="hp-muted">Selfhosted</dt>
                                <dd class="hp-ink flex-none font-mono font-bold">No cap</dd>
                            </div>
                        </dl>
                        <p class="hp-muted mt-4 text-xs">
                            The free cap counts photos across the whole schedule, not per event, and it only applies to photos. Videos are links and comments are text, so neither is capped.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 11. Keep exploring                                           -->
    <!-- ============================================================ -->
    <section id="more" class="scroll-mt-24 es-reel-edge border-t py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <h2 class="es-balance hp-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Keep <span class="hp-ink-grad">exploring</span>
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    See what else runs on your event pages.
                </p>
            </div>

            <div class="mb-10 grid gap-4 md:grid-cols-3" data-reveal-group="90">
                <a href="{{ marketing_url('/open-source') }}" class="hp-lift hp-tile group flex flex-col p-7 transition-all duration-200 hover:shadow-md" data-reveal>
                    <h3 class="hp-lift-title hp-ink mb-3 text-xl font-bold transition-colors">Open Source &amp; API</h3>
                    <p class="hp-muted mb-4 text-sm">100% open source. Selfhost on your own server, where the fan photo cap does not apply, or read the fan-content feed over the REST API.</p>
                    <span class="hp-lift-arrow hp-link mt-auto inline-flex items-center gap-2 text-sm font-semibold transition-all group-hover:gap-3">
                        Learn more
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </span>
                </a>

                <a href="{{ marketing_url('/features') }}" class="hp-lift hp-tile group flex flex-col p-7 transition-all duration-200 hover:shadow-md" data-reveal>
                    <h3 class="hp-lift-title hp-ink mb-3 text-xl font-bold transition-colors">View all features</h3>
                    <p class="hp-muted mb-4 text-sm">Calendar sync, embeds, recurring events and RSVPs are free alongside this, and so is unlimited free registration, scanning every ticket at the door included. Pro adds paid ticket sales and the live check-in dashboard, with zero platform fees on every plan.</p>
                    <span class="hp-lift-arrow hp-link mt-auto inline-flex items-center gap-2 text-sm font-semibold transition-all group-hover:gap-3">
                        See features
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </span>
                </a>

                <div class="hp-tile flex flex-col p-7" data-reveal>
                    <h3 class="hp-ink mb-4 text-xl font-bold">Popular with</h3>
                    <div class="space-y-2.5">
                        <a href="{{ marketing_url('/for-djs') }}" class="hp-lift hp-tile group/link flex items-center justify-between p-3 transition-all">
                            <span class="hp-lift-title hp-ink text-sm font-semibold transition-colors">DJs</span>
                            <svg aria-hidden="true" class="hp-lift-arrow hp-muted h-4 w-4 transition-colors rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                        </a>
                        <a href="{{ marketing_url('/for-comedians') }}" class="hp-lift hp-tile group/link flex items-center justify-between p-3 transition-all">
                            <span class="hp-lift-title hp-ink text-sm font-semibold transition-colors">Comedians</span>
                            <svg aria-hidden="true" class="hp-lift-arrow hp-muted h-4 w-4 transition-colors rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                        </a>
                        <a href="{{ marketing_url('/for-theaters') }}" class="hp-lift hp-tile group/link flex items-center justify-between p-3 transition-all">
                            <span class="hp-lift-title hp-ink text-sm font-semibold transition-colors">Theaters</span>
                            <svg aria-hidden="true" class="hp-lift-arrow hp-muted h-4 w-4 transition-colors rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                        </a>
                    </div>
                </div>
            </div>

            <div class="mx-auto max-w-3xl">
                <h3 class="hp-ink mb-6 text-center text-lg font-bold" data-reveal>Related features</h3>
                <div class="space-y-3" data-reveal-group="80">
                    <div data-reveal>
                        <x-feature-link-card
                            name="Newsletters"
                            description="Write to the people who chose to follow your schedule, with open rates"
                            :url="marketing_url('/features/newsletters')"
                            icon-color="orange"
                        >
                            <x-slot:icon>
                                <svg aria-hidden="true" class="w-5 h-5 text-orange-700 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            </x-slot:icon>
                        </x-feature-link-card>
                    </div>
                    <div data-reveal>
                        <x-feature-link-card
                            name="Online Events"
                            description="One link on the event, for the nights the room is a stream"
                            :url="marketing_url('/features/online-events')"
                            icon-color="sky"
                        >
                            <x-slot:icon>
                                <svg aria-hidden="true" class="w-5 h-5 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                </svg>
                            </x-slot:icon>
                        </x-feature-link-card>
                    </div>
                    <div data-reveal>
                        <x-feature-link-card
                            name="Embed Calendar"
                            description="Put your schedule on the website you already have"
                            :url="marketing_url('/features/embed-calendar')"
                            icon-color="teal"
                        >
                            <x-slot:icon>
                                <svg aria-hidden="true" class="w-5 h-5 text-teal-600 dark:text-teal-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                                </svg>
                            </x-slot:icon>
                        </x-feature-link-card>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 12. FAQ                                                      -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="scroll-mt-24 es-reel-edge border-t py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <h2 class="es-balance hp-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Frequently asked questions
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    Everything you need to know about fan videos, photos and comments.
                </p>
            </div>

            <div class="space-y-3" data-reveal-group="80">
                @foreach ($faqs as $faqIndex => $faq)
                    <details name="faq" class="hp-lift hp-tile group p-6 transition-all duration-200" data-reveal>
                        <summary class="hp-ink flex cursor-pointer items-start gap-3 font-semibold">
                            <span class="hp-accent flex-none font-mono text-sm font-bold" aria-hidden="true">{{ str_pad($faqIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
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
    <!-- 13. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="hp-night hp-last noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>

                <div class="relative z-10">
                    <p class="hp-label mb-4">Free forever</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Give the audience somewhere to <span class="hp-lit">send it.</span>
                    </h2>
                    <p class="mx-auto mb-10 max-w-2xl hp-muted text-lg">
                        Photos, a YouTube link and a comment, filed against the set and the night they came from, live only once you say so. No credit card required.
                    </p>

                    <div class="mx-auto mb-10 max-w-md" aria-hidden="true">
                        <div class="es-reel-scroll">
                            <div class="es-reel-film">
                                <div class="es-reel-frames es-reel-frames-lg justify-center">
                                    <span class="es-reel-frame es-reel-frame-in"></span>
                                    <span class="es-reel-frame es-reel-frame-in"><span class="es-reel-play"></span></span>
                                    <span class="es-reel-frame es-reel-frame-in"></span>
                                    <span class="es-reel-frame es-reel-frame-in"><span class="es-reel-lines"><span></span><span></span></span></span>
                                    <span class="es-reel-splice"></span>
                                    <span class="es-reel-frame es-reel-frame-in"></span>
                                    <span class="es-reel-frame es-reel-frame-wait"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="shrink-0 select-none font-mono text-sm hp-muted sm:text-base">.eventschedule.com</span>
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

                    <p class="mt-6 hp-muted text-sm">No credit card required</p>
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
