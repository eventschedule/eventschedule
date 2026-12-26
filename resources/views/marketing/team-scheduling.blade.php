<x-marketing-layout :hp="true">
    <x-slot name="title">Team Scheduling: Share Your Event Schedule With Your Team</x-slot>
    <x-slot name="description">Team event scheduling with permissions: invite your team or crew to one shared schedule. Admins run events, viewers see the calendar and scan tickets.</x-slot>
    <x-slot name="breadcrumbTitle">Team Scheduling</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule - Team Scheduling"
        description="Invite colleagues onto one schedule with a named position. Admins create and edit events, open the settings page and see the schedule's ticket sales, viewers get read-only access to the schedule and can still scan tickets, and the owner alone changes levels, removes members, holds billing and can hand the schedule to another account." />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        /* --- Hairline rule ------------------------------------------- */
        .es-line-rule { border-top: 1px solid rgba(15, 22, 25, 0.12); }
        .dark .es-line-rule { border-top-color: rgba(230, 238, 241, 0.13); }

        /* --- THE LINEUP CARD ----------------------------------------
           Card stock: a ruled sheet with a printed header band, a
           narrow numeral gutter, and one boxed slot per line. Filled
           slots carry a name; open slots are hollow, which is the free
           plan drawn rather than footnoted. ------------------------- */
        .es-line-sheet {
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(15, 22, 25, 0.16);
            border-radius: 0.9rem;
            background: #ffffff;
            background-image: linear-gradient(180deg, rgba(31, 80, 220, 0.05) 0%, rgba(31, 80, 220, 0) 42%);
            box-shadow: 0 22px 44px -28px rgba(15, 22, 25, 0.4);
        }
        .dark .es-line-sheet {
            border-color: rgba(230, 238, 241, 0.16);
            background: #0d1417;
            background-image: linear-gradient(180deg, rgba(149, 179, 255, 0.07) 0%, rgba(149, 179, 255, 0) 42%);
            box-shadow: 0 22px 44px -28px rgba(0, 0, 0, 0.8);
        }
        .es-line-sheet-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.85rem 1.1rem;
            border-bottom: 1px solid rgba(15, 22, 25, 0.14);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.66rem;
            font-weight: 700;
            color: #1f50dc;
        }
        .dark .es-line-sheet-head { border-bottom-color: rgba(230, 238, 241, 0.14); color: #95b3ff; }

        /* One line of the card. */
        .es-line-slot {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            padding: 0.7rem 1.1rem;
            border-bottom: 1px solid rgba(15, 22, 25, 0.09);
        }
        .dark .es-line-slot { border-bottom-color: rgba(230, 238, 241, 0.09); }
        .es-line-slot:last-child { border-bottom: 0; }
        /* An empty slot: hollow, ruled, waiting for a name. */
        .es-line-slot-open .es-line-name {
            border-bottom: 1px dashed rgba(15, 22, 25, 0.3);
            color: #4a5257;
        }
        .dark .es-line-slot-open .es-line-name {
            border-bottom-color: rgba(230, 238, 241, 0.28);
            color: #93a3a9;
        }

        /* The numeral gutter: tabular, so the column never shifts. */
        .es-line-no {
            flex: none;
            width: 1.5rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            font-size: 0.72rem;
            font-weight: 800;
            color: #4a5257;
        }
        .dark .es-line-no { color: #93a3a9; }

        .es-line-name {
            flex: 1 1 auto;
            min-width: 0;
            font-size: 0.9rem;
            font-weight: 700;
            color: #0f1619;
            padding-bottom: 0.1rem;
        }
        .dark .es-line-name { color: #e6eef1; }
        .es-line-sub {
            display: block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.62rem;
            font-weight: 600;
            color: #4a5257;
        }
        .dark .es-line-sub { color: #93a3a9; }

        /* The position code: a two-letter plate, like a position number
           written next to a name on a real card. */
        .es-line-code {
            flex: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.6rem;
            padding: 0.2rem 0.45rem;
            border-radius: 0.3rem;
            border: 1px solid rgba(31, 80, 220, 0.45);
            background: rgba(31, 80, 220, 0.08);
            color: #1f50dc;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.66rem;
            font-weight: 800;
        }
        .dark .es-line-code {
            border-color: rgba(149, 179, 255, 0.42);
            background: rgba(149, 179, 255, 0.09);
            color: #95b3ff;
        }
        .es-line-code-ad {
            border-color: rgba(14, 107, 98, 0.5);
            background: rgba(14, 107, 98, 0.09);
            color: #0d5f57;
        }
        .dark .es-line-code-ad {
            border-color: rgba(94, 234, 212, 0.4);
            background: rgba(94, 234, 212, 0.09);
            color: #5eead4;
        }
        .es-line-code-vw {
            border-color: rgba(15, 22, 25, 0.3);
            background: rgba(15, 22, 25, 0.05);
            color: #35404a;
        }
        .dark .es-line-code-vw {
            border-color: rgba(230, 238, 241, 0.3);
            background: rgba(230, 238, 241, 0.06);
            color: #c3ced4;
        }

        /* A slow sheen across the sheet, the way light moves over a
           laminated card. Gated: it only runs behind html.es-anim and
           dies entirely under prefers-reduced-motion. */
        .es-line-sheet::after {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(105deg, transparent 38%, rgba(31, 80, 220, 0.07) 50%, transparent 62%);
            transform: translateX(-30%);
            opacity: 0;
        }
        .dark .es-line-sheet::after {
            background: linear-gradient(105deg, transparent 38%, rgba(149, 179, 255, 0.08) 50%, transparent 62%);
        }
        html.es-anim .es-line-sheet::after {
            opacity: 1;
            animation: es-line-sheen 9s ease-in-out infinite;
        }
        @keyframes es-line-sheen {
            0%, 62% { transform: translateX(-40%); }
            88%, 100% { transform: translateX(40%); }
        }

        /* --- The access table --------------------------------------- */
        .es-line-matrix { width: 100%; border-collapse: collapse; }
        .es-line-matrix th,
        .es-line-matrix td { padding: 0.7rem 0.4rem; vertical-align: middle; }
        .es-line-matrix tbody tr { border-top: 1px solid rgba(15, 22, 25, 0.09); }
        .dark .es-line-matrix tbody tr { border-top-color: rgba(230, 238, 241, 0.09); }
        .es-line-matrix tbody th {
            text-align: start;
            font-size: 0.86rem;
            font-weight: 600;
            color: #0f1619;
        }
        .dark .es-line-matrix tbody th { color: #e6eef1; }
        .es-line-matrix td { text-align: center; width: 4.5rem; }

        /* A slot is either marked or it is not: a filled pip or a
           hollow ring, read the way a scorecard is read. */
        .es-line-pip {
            display: inline-block;
            width: 0.72rem;
            height: 0.72rem;
            border-radius: 9999px;
            background: #1f50dc;
        }
        .dark .es-line-pip { background: #95b3ff; }
        .es-line-pip-off {
            display: inline-block;
            width: 0.72rem;
            height: 0.72rem;
            border-radius: 9999px;
            border: 1.5px solid rgba(15, 22, 25, 0.28);
        }
        .dark .es-line-pip-off { border-color: rgba(230, 238, 241, 0.3); }

        /* --- The log strip ------------------------------------------- */
        .es-line-log {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            width: 100%;
            border-collapse: collapse;
        }
        .es-line-log-row { border-top: 1px solid rgba(15, 22, 25, 0.08); }
        .dark .es-line-log-row { border-top-color: rgba(230, 238, 241, 0.08); }
        .es-line-log-time {
            white-space: nowrap;
            padding: 0.55rem 0.7rem 0.55rem 0;
            font-size: 0.68rem;
            color: #4a5257;
        }
        .dark .es-line-log-time { color: #93a3a9; }
        .es-line-log-who {
            white-space: nowrap;
            padding: 0.55rem 0.7rem;
            font-size: 0.72rem;
            font-weight: 700;
            color: #0f1619;
        }
        .dark .es-line-log-who { color: #e6eef1; }
        .es-line-act {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.1rem 0.5rem;
            border-radius: 0.25rem;
            border: 1px solid rgba(15, 22, 25, 0.2);
            font-size: 0.63rem;
            font-weight: 700;
            color: #35404a;
        }
        .dark .es-line-act { border-color: rgba(230, 238, 241, 0.22); color: #c3ced4; }
        .es-line-act-ev { border-color: rgba(31, 80, 220, 0.45); color: #1f50dc; }
        .dark .es-line-act-ev { border-color: rgba(149, 179, 255, 0.42); color: #95b3ff; }
        .es-line-act-sc { border-color: rgba(14, 107, 98, 0.5); color: #0d5f57; }
        .dark .es-line-act-sc { border-color: rgba(94, 234, 212, 0.4); color: #5eead4; }

        .es-line-plan {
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
        .dark .es-line-plan { border-color: rgba(149, 179, 255, 0.42); color: #95b3ff; }
        .es-line-plan-ent { border-color: rgba(15, 22, 25, 0.35); color: #0f1619; }
        .dark .es-line-plan-ent { border-color: rgba(230, 238, 241, 0.38); color: #e6eef1; }

        /* --- Step marker --------------------------------------------- */
        .es-line-step {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            font-size: 1.5rem;
            font-weight: 900;
            line-height: 1;
            color: #1f50dc;
        }
        .dark .es-line-step { color: #95b3ff; }

        /* --- Chips (marquee) ----------------------------------------- */
        .es-line-chip {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.35rem 0.85rem;
            border-radius: 9999px;
            border: 1px solid rgba(15, 22, 25, 0.16);
            background: rgba(255, 255, 255, 0.7);
            color: #4a5257;
            font-size: 0.76rem;
            font-weight: 600;
        }
        .dark .es-line-chip {
            border-color: rgba(230, 238, 241, 0.16);
            background: rgba(230, 238, 241, 0.05);
            color: #aab7bd;
        }

        /* --- Shared-system recolours (brand blue by default) --------- */
        .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(31, 80, 220, 0.13), transparent 60%);
        }
        .dark .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(149, 179, 255, 0.1), transparent 60%);
        }
        .hp-night .es-line-plan { border-color: rgba(149, 179, 255, 0.45); color: #95b3ff; }
        .hp-night .es-line-plan-ent { border-color: rgba(230, 238, 241, 0.38); color: #e6eef1; }
        /* The card reappears in the finale, so the whole sheet is pinned too:
           surface #111a1e (ink 15.01, muted 6.93, lit accent 11.59). */
        .hp-night .es-line-sheet {
            border-color: rgba(230, 238, 241, 0.16);
            background: #111a1e;
            background-image: linear-gradient(180deg, rgba(149, 179, 255, 0.07) 0%, rgba(149, 179, 255, 0) 42%);
            box-shadow: 0 22px 44px -28px rgba(0, 0, 0, 0.8);
        }
        .hp-night .es-line-sheet::after {
            background: linear-gradient(105deg, transparent 38%, rgba(149, 179, 255, 0.08) 50%, transparent 62%);
        }
        .hp-night .es-line-sheet-head { border-bottom-color: rgba(230, 238, 241, 0.14); color: #95b3ff; }
        .hp-night .es-line-slot { border-bottom-color: rgba(230, 238, 241, 0.09); }
        .hp-night .es-line-name { color: #e6eef1; }
        .hp-night .es-line-slot-open .es-line-name {
            border-bottom-color: rgba(230, 238, 241, 0.28);
            color: #95a5ab;
        }
        .hp-night .es-line-no { color: #95a5ab; }
        .hp-night .es-line-code {
            border-color: rgba(149, 179, 255, 0.45);
            background: rgba(149, 179, 255, 0.09);
            color: #95b3ff;
        }

        @media (prefers-reduced-motion: reduce) {
            html.es-anim .es-line-sheet::after { animation: none !important; transform: none !important; opacity: 0 !important; }
        }
    </style>

    @php
        // The card itself. Slot 1 is always filled: every schedule has an owner
        // (RoleController stores level 'owner' for the creator). Slots 2 to 5
        // are the hosted Enterprise allowance, capped at 5 in
        // RoleController::storeMember when config('app.hosted') is true.
        $slots = [
            ['You', 'the person who created the schedule', 'OW', ''],
            ['', '', '', 'open'],
            ['', '', '', 'open'],
            ['', '', '', 'open'],
            ['', '', '', 'open'],
        ];

        // Each row is a surface in the admin panel; each column is a level.
        // true = the level can do it, false = it cannot.
        $matrix = [
            ['Open the schedule in the admin panel', true, true, true],
            ['Create, edit and delete events', true, true, false],
            ['Accept or decline event requests', true, true, false],
            ['Open the settings page, and change branding', true, true, false],
            ['Scan tickets at the door', true, true, true],
            ['Mark their own unavailable days, on an event schedule', true, true, true],
            ['See ticket sales, the waitlist and the check-in dashboard', true, true, false],
            ['Refund a sale', true, true, false],
            ['Read the audit log', true, true, false],
            ['Write and send newsletters to followers', true, true, false],
            ['Invite a new member', true, true, false],
            ['Change a member\'s level, or remove somebody', true, false, false],
            ['Change the plan or billing', true, false, false],
            ['Delete the schedule', true, false, false],
        ];

        // An illustration of the audit log: it really does record time,
        // member, action and detail, and really is filterable.
        // 'ev' = an event action, 'sc' = a schedule action, '' = a sale action.
        // These are the real prefixes the audit log groups by.
        $logRows = [
            ['09:12:04', 'Dana R.', 'Event created', 'ev', 'Friday Session'],
            ['09:15:41', 'Dana R.', 'Event published', 'ev', 'Friday Session'],
            ['11:02:19', 'You', 'Member added', 'sc', 'Priya N.'],
            ['14:47:52', 'Priya N.', 'Event updated', 'ev', 'Sunday Matinee'],
            ['19:30:08', 'Sam O.', 'Checked in', '', 'Friday Session'],
        ];

        $faqs = [
            [
                'q' => 'How many team members can share a schedule?',
                'a' => 'One on the free plan, which is you. The Enterprise plan, at '.plan_price($entMonthly).' a month, allows up to five people in total, owner included. A selfhosted install has no member cap.',
            ],
            [
                'q' => 'What can admins and viewers do?',
                'a' => 'An admin creates and edits events, answers event requests, changes settings, invites members and sees ticket sales. A viewer sees the calendar, marks their own unavailable days and scans tickets at the door, but sees no sales and cannot open the settings. Billing, deleting the schedule and changing or removing members are the owner\'s alone.',
            ],
            [
                'q' => 'How do I invite somebody to my schedule?',
                'a' => 'Open the Team tab, choose Add Member, enter their name and email address, and pick Admin or Viewer. The email sets a password for somebody new, or takes an existing account straight to your schedule.',
            ],
            [
                'q' => 'Who gets paid when a team member creates an event?',
                'a' => 'On eventschedule.com, online payments go to the account of whoever created the event, so an event an admin creates pays the admin. To keep every sale on the owner\'s account, switch on Team members pick from these presets: admins then choose from the owner\'s ticket presets, and their events are on the owner\'s account. A selfhosted install sets Stripe up once for the whole install.',
            ],
            [
                'q' => 'What happens when somebody leaves the team?',
                'a' => 'A member can leave at any time, and the owner can remove anybody else. The events they created pass to the owner, except one that already has sales or sign-ups, which stays on their account so its refunds reach the right payment account. The owner cannot be removed; to hand a schedule over, use Transfer ownership.',
            ],
        ];

    @endphp

    <div>

    <!-- ============================================================ -->
    <!-- 1. Hero: the lineup card                                     -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden py-16">
        <div class="absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 28% 30%, rgba(11, 95, 115, 0.2), rgba(11, 95, 115, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 74% 42%, rgba(14, 107, 98, 0.16), rgba(14, 107, 98, 0) 65%);"></div>
            <div class="es-spot absolute inset-0"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:60px_60px] [mask-image:radial-gradient(ellipse_75%_65%_at_50%_40%,black_25%,transparent_75%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-14 lg:grid-cols-[1.05fr_1fr]">
                <div>
                    <h1 class="es-balance hp-ink mb-8 text-[2.4rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="es-fade-up es-d-1 glass inline-flex items-center gap-3 rounded-full px-5 py-2.5 mb-8">
                            <svg aria-hidden="true" class="hp-accent h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75h10.5M9 12h10.5M9 17.25h10.5M4.5 6.75h.008v.008H4.5V6.75Zm0 5.25h.008v.008H4.5V12Zm0 5.25h.008v.008H4.5v-.008Z" />
                            </svg>
                            <span class="hp-muted text-sm font-medium tracking-wide">Team scheduling and permissions</span>
                        </x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">Share your event schedule</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line">with <span class="hp-accent">your team.</span></span></span>
                    </h1>

                    <p class="es-fade-up es-d-2 hp-muted mb-8 max-w-xl text-lg sm:text-xl">
                        Invite your team or crew onto one shared schedule and give each person a level. Admins add and edit events, answer requests and see ticket sales. Viewers see the calendar, mark the days they cannot do and scan tickets at the door. The owner keeps billing and decides who does what.
                    </p>

                    <p class="es-fade-up es-d-2 hp-muted mb-10 max-w-xl text-base">
                        The free plan is one member, you. A team of up to five people is the Enterprise plan.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col items-start gap-4 sm:flex-row">
                        <a href="#positions" class="glass group inline-flex items-center justify-center gap-2 rounded-2xl px-7 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
                            See the three positions
                            <svg aria-hidden="true" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                        </a>
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group inline-flex items-center justify-center gap-2 rounded-2xl px-8 py-4 text-lg font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            Start for free
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- The lineup card. Five slots, one filled. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="es-line-sheet">
                        <div class="es-line-sheet-head">
                            <span>Team</span>
                            <span>5 slots</span>
                        </div>
                        @foreach ($slots as $slotIndex => [$slotName, $slotSub, $slotCode, $slotState])
                            <div class="es-line-slot @if ($slotState === 'open') es-line-slot-open @endif">
                                <span class="es-line-no" aria-hidden="true">{{ str_pad($slotIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                @if ($slotState === 'open')
                                    <span class="es-line-name">&nbsp;</span>
                                    <span class="es-line-plan es-line-plan-ent">Enterprise</span>
                                @else
                                    <span class="es-line-name">
                                        {{ $slotName }}
                                        <span class="es-line-sub">{{ $slotSub }}</span>
                                    </span>
                                    <span class="es-line-code">{{ $slotCode }}</span>
                                @endif
                            </div>
                        @endforeach
                        <p class="hp-muted es-line-rule px-4 py-3 text-xs">
                            OW is owner. Slots 2 to 5 take an AD (admin) or a VW (viewer). A selfhosted install has no cap on the number of slots.
                        </p>
                    </div>
                </div>
            </div>

            <div class="es-fade-up es-d-4 mx-auto mt-14 max-w-3xl">
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($chipCopy = 0; $chipCopy < 2; $chipCopy++)
                                @foreach (['Venues', 'Curators', 'Bands', 'Festivals', 'Community groups', 'Agencies', 'Theaters', 'Clubs', 'Choirs', 'Schools'] as $chip)
                                    <span @if ($chipCopy === 1) aria-hidden="true" @endif class="es-line-chip">{{ $chip }}</span>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. How many names fit on the card (fixed-dark band)          -->
    <!-- ============================================================ -->
    <section id="seats" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The count</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        How many people <span class="hp-lit">can share a schedule</span>
                    </h2>
                    <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        It decides whether the rest of this page applies to you, so it comes first.
                    </p>
                </div>

                <div class="grid gap-6 md:grid-cols-3" data-reveal-group="110">
                    <div class="hp-tile p-7" data-reveal="panel">
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <span class="es-line-plan">Free</span>
                        </div>
                        <p class="hp-ink mb-2 text-4xl font-black" aria-hidden="true">1</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">One member</h3>
                        <p class="hp-muted text-sm">You. Unlimited events, calendar sync and analytics, but no second member.</p>
                    </div>
                    <div class="hp-tile p-7" data-reveal="panel">
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <span class="es-line-plan es-line-plan-ent">Enterprise</span>
                        </div>
                        <p class="hp-ink mb-2 text-4xl font-black" aria-hidden="true">5</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">Up to five, in total</h3>
                        <p class="hp-muted text-sm">{{ plan_price($entMonthly) }} a month, or {{ plan_price($entYearly) }} a year. Five people in total, owner included, so four others. Per-member availability comes with it.</p>
                    </div>
                    <div class="hp-tile p-7" data-reveal="panel">
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <span class="es-line-plan es-line-plan-ent">Selfhost</span>
                        </div>
                        <p class="hp-ink mb-2 text-4xl font-black" aria-hidden="true">&infin;</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">No cap at all</h3>
                        <p class="hp-muted text-sm">A selfhosted install gets Enterprise features and no member limit, because the limit applies only on the hosted service.</p>
                    </div>
                </div>

                <p class="hp-muted mt-10 text-center" data-reveal>
                    Not sure which plan you are on?
                    <a href="{{ marketing_url('/pricing') }}" class="hp-lit inline-flex items-center gap-1 font-semibold transition-all hover:gap-2">
                        Compare the plans
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </a>
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. The three positions                                       -->
    <!-- ============================================================ -->
    <section id="positions" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Permission levels</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Owner, admin <span class="hp-accent">or viewer</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    You pick one of three levels when you invite somebody, and the owner can change it afterwards. There are no custom levels to configure.
                </p>
            </div>

            <div class="grid gap-6 md:grid-cols-3" data-reveal-group="100">
                <div class="hp-tile p-7" data-reveal="panel">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="es-line-code">OW</span>
                        <h3 class="hp-ink text-lg font-bold">Owner</h3>
                    </div>
                    <p class="hp-muted mb-4 text-sm">Whoever created the schedule. There is exactly one, and it can be handed to somebody else: Transfer ownership sits on the same Team tab, on every plan including Free.</p>
                    <ul class="hp-muted space-y-2 text-sm">
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Everything an admin can do</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Changes any member's position</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Removes any member</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Holds the plan and billing</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Deletes the schedule, and cannot be removed from it</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Hands the whole schedule to another account, ticket revenue included</span></li>
                    </ul>
                </div>

                <div class="hp-tile p-7" data-reveal="panel">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="es-line-code es-line-code-ad">AD</span>
                        <h3 class="hp-ink text-lg font-bold">Admin</h3>
                    </div>
                    <p class="hp-muted mb-4 text-sm">The working position. An admin runs the calendar day to day and needs nothing from you to do it.</p>
                    <ul class="hp-muted space-y-2 text-sm">
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Creates, edits and deletes events</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Accepts or declines event requests</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Changes settings, branding and sub-schedules</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Invites another member</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Sees ticket sales, the waitlist and the check-in dashboard, and can refund a sale</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Reads the audit log</span></li>
                    </ul>
                </div>

                <div class="hp-tile p-7" data-reveal="panel">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="es-line-code es-line-code-vw">VW</span>
                        <h3 class="hp-ink text-lg font-bold">Viewer</h3>
                    </div>
                    <p class="hp-muted mb-4 text-sm">Read-only across the tabs it can reach, with two deliberate exceptions: their own days away, and the door.</p>
                    <ul class="hp-muted space-y-2 text-sm">
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Sees the Schedule tab's calendar</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Marks their own unavailable days, on an event schedule</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Scans tickets and checks people in</span></li>
                        <li class="flex gap-2"><span class="hp-muted flex-none font-bold" aria-hidden="true">&minus;</span><span>Sees none of the schedule's ticket sales</span></li>
                        <li class="flex gap-2"><span class="hp-muted flex-none font-bold" aria-hidden="true">&minus;</span><span>Cannot add or change an event</span></li>
                        <li class="flex gap-2"><span class="hp-muted flex-none font-bold" aria-hidden="true">&minus;</span><span>Cannot open requests, bookings, followers or the team</span></li>
                        <li class="flex gap-2"><span class="hp-muted flex-none font-bold" aria-hidden="true">&minus;</span><span>Cannot open the settings page at all</span></li>
                    </ul>
                </div>
            </div>

            {{-- The handover: what the Owner card's last line means, spelled out. /features links here by name. --}}
            <div id="transfer" class="hp-tile mt-8 scroll-mt-24 p-6 sm:p-8" data-reveal="panel">
                <div class="grid gap-8 md:grid-cols-2">
                    <div>
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <h3 class="hp-ink text-xl font-bold">The owner's seat can change hands</h3>
                            <span class="es-line-plan">Free</span>
                        </div>
                        <p class="hp-muted mb-4">
                            A venue is sold or an organizer moves on. From your own row on the Team tab, choose Transfer ownership and enter the new owner's email address.
                        </p>
                        <p class="hp-muted text-sm">
                            Nothing moves until they accept by signing in with the address you sent it to. A request nobody answers lapses after seven days.
                        </p>
                    </div>
                    <ul class="hp-muted space-y-3 text-sm">
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Every event, follower, image and setting goes with the schedule.</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>Ticket money for its events settles into the new owner's payment account.</span></li>
                        <li class="flex gap-2"><span class="hp-accent flex-none font-bold" aria-hidden="true">+</span><span>On Enterprise and on a selfhosted install you can stay on as an admin.</span></li>
                    </ul>
                </div>
            </div>

        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. The access table                                          -->
    <!-- ============================================================ -->
    <section id="matrix" class="es-line-rule scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Permissions</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                    What each team member <span class="hp-accent">can do</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Owner, admin and viewer, across everything a schedule holds.
                </p>
            </div>

            <div class="hp-tile p-5 sm:p-8" data-reveal="panel">
                <div class="overflow-x-auto">
                    <table class="es-line-matrix">
                        <caption class="sr-only">What the owner, admin and viewer positions can each do on a schedule</caption>
                        <thead>
                            <tr class="hp-label">
                                <th scope="col" class="pb-3 text-start font-bold">Surface</th>
                                <th scope="col" class="pb-3 font-bold">OW</th>
                                <th scope="col" class="pb-3 font-bold">AD</th>
                                <th scope="col" class="pb-3 font-bold">VW</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($matrix as [$rowLabel, $canOwner, $canAdmin, $canViewer])
                                <tr>
                                    <th scope="row">{{ $rowLabel }}</th>
                                    @foreach ([[$canOwner, 'owner'], [$canAdmin, 'admin'], [$canViewer, 'viewer']] as [$cellOn, $cellWho])
                                        <td>
                                            @if ($cellOn)
                                                <span class="es-line-pip" aria-hidden="true"></span>
                                                <span class="sr-only">{{ $cellWho }} can</span>
                                            @else
                                                <span class="es-line-pip-off" aria-hidden="true"></span>
                                                <span class="sr-only">{{ $cellWho }} cannot</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="hp-muted es-line-rule mt-5 pt-4 text-xs">
                    A filled dot is yes, a hollow ring is no. The ticket <a href="{{ route('marketing.waitlist') }}" class="hp-link font-medium hover:underline">waitlist</a> and the <a href="{{ route('marketing.check_in') }}" class="hp-link font-medium hover:underline">check-in dashboard</a> are Pro features whoever opens them.
                </p>
            </div>

            <p class="hp-muted mx-auto mt-8 max-w-2xl text-center text-sm" data-reveal>
                Worth saying plainly: there is no conflict detection between events, so nothing warns an admin that two events overlap. The shared schedule gives you one calendar instead of several, and a log of who changed it.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. Writing a name in                                         -->
    <!-- ============================================================ -->
    <section id="invite" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The invitation</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                    How to invite <span class="hp-accent">your team</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    They do not need an Event Schedule account first. If they have one, the invitation attaches to it.
                </p>
            </div>

            <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-4" data-reveal-group="100">
                @foreach ([
                    ['01', 'Open the Team tab', 'Every schedule has one. Choose Add Member and you get a short form rather than a settings maze.'],
                    ['02', 'Name and email', 'Both required. A phone number is optional and is only used to reach them; nothing else on the form is mandatory.'],
                    ['03', 'Pick Admin or Viewer', 'A single dropdown with two entries, defaulting to Admin. Owner is not in the list, because there is already one.'],
                    ['04', 'They get an email', 'New to Event Schedule? The link sets their password. Already have an account? It takes them straight into your schedule.'],
                ] as [$stepNum, $stepTitle, $stepBody])
                    <div class="hp-tile flex flex-col p-7" data-reveal="panel">
                        <div class="es-line-step mb-3">{{ $stepNum }}</div>
                        <h3 class="hp-ink mb-2 text-lg font-bold">{{ $stepTitle }}</h3>
                        <p class="hp-muted text-sm leading-relaxed">{{ $stepBody }}</p>
                    </div>
                @endforeach
            </div>

            <div class="hp-tile mt-8 p-6 sm:p-8" data-reveal="panel">
                <div class="grid gap-8 md:grid-cols-2 md:items-center">
                    <div>
                        <h3 class="hp-ink mb-3 text-xl font-bold">Their place is held while you wait</h3>
                        <p class="hp-muted mb-4">
                            An invited person appears on the Team tab straight away. Until they finish signing up, their row carries a Resend invite button, so a lost email costs one click.
                        </p>
                        <p class="hp-muted text-sm">
                            Step by step in the
                            <a href="{{ route('marketing.docs.creating_schedules') }}" class="hp-link font-medium hover:underline">schedules guide</a>.
                        </p>
                    </div>

                    <!-- The card, mid-invitation. -->
                    <div class="es-line-sheet" aria-hidden="true">
                        <div class="es-line-sheet-head">
                            <span>Team</span>
                            <span>3 of 5</span>
                        </div>
                        <div class="es-line-slot">
                            <span class="es-line-no">01</span>
                            <span class="es-line-name">You<span class="es-line-sub">owner</span></span>
                            <span class="es-line-code">OW</span>
                        </div>
                        <div class="es-line-slot">
                            <span class="es-line-no">02</span>
                            <span class="es-line-name">Dana R.<span class="es-line-sub">dana@example.com</span></span>
                            <span class="es-line-code es-line-code-ad">AD</span>
                        </div>
                        <div class="es-line-slot es-line-slot-open">
                            <span class="es-line-no">03</span>
                            <span class="es-line-name">Priya N.<span class="es-line-sub">invited, not signed up yet</span></span>
                            <span class="es-line-plan">Resend</span>
                        </div>
                        <div class="es-line-slot es-line-slot-open">
                            <span class="es-line-no">04</span>
                            <span class="es-line-name">&nbsp;</span>
                        </div>
                        <div class="es-line-slot es-line-slot-open">
                            <span class="es-line-no">05</span>
                            <span class="es-line-name">&nbsp;</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 6. One schedule, separate settings                           -->
    <!-- ============================================================ -->
    <section id="kit" class="es-line-rule scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Shared, not merged</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    One schedule. <span class="hp-accent">Separate settings.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Sharing a calendar should not mean sharing an inbox, so these are kept per member.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="90">

                <div class="es-bento group relative lg:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7 lg:p-9">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Each editor picks their own alerts</h3>
                                <span class="es-line-plan">Free</span>
                            </div>
                            <p class="hp-muted mb-5">
                                The person who handles bookings can take the request emails and nobody else has to. Alerts go to the owner and admins, never to a viewer.
                            </p>
                            <div>
                                @foreach ([
                                    ['A new event request lands', 'free, on by default'],
                                    ['Fan photos or video need approving', 'free'],
                                    ['A ticket sells', 'Pro'],
                                    ['Post-event feedback arrives', 'Pro'],
                                    ['Somebody adds a poll option', 'Pro'],
                                    ['Installments come due, or one fails', 'Pro, on by default'],
                                ] as [$alertName, $alertNote])
                                    <div class="es-line-rule flex items-baseline justify-between gap-3 py-2">
                                        <span class="hp-ink text-sm font-semibold">{{ $alertName }}</span>
                                        <span class="es-line-sub">{{ $alertNote }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <p class="hp-muted es-line-rule mt-4 pt-3 text-xs">
                                On eventschedule.com the ticket, feedback and poll alerts email only once the schedule has its own email settings{{ \App\Services\Messaging\OneSignalService::isConfigured() ? ', unless push notifications are set up, which keeps the ticket and feedback ones usable as a push' : '' }}.
                            </p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Their calendar, not yours</h3>
                                <span class="es-line-plan">Free</span>
                            </div>
                            <p class="hp-muted">
                                An admin opens the schedule's Google Calendar settings and turns on Sync to My Calendar, and the events land in the Google Calendar they already look at. The schedule-wide sync, {{ outlook_sync_enabled() ? 'Outlook and CalDAV' : 'CalDAV' }} included, runs from the owner's account.
                            </p>
                        </div>
                        <p class="hp-muted relative z-10 mt-auto pt-4 text-sm">
                            <a href="{{ marketing_url('/features/calendar-sync') }}" class="hp-link font-medium hover:underline">How calendar sync works</a>
                        </p>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <div class="es-bento group relative md:col-span-2 lg:col-span-3" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">Days they cannot do</h3>
                                <span class="es-line-plan es-line-plan-ent">Enterprise</span>
                            </div>
                            <p class="hp-muted">
                                An event schedule carries an Availability tab, where each member marks their own unavailable dates. Those days are tinted amber on the shared Schedule tab, with a mark that names who is out when you point at it, so nobody pencils in a date the sound engineer already blocked.
                            </p>
                        </div>
                        <p class="hp-muted relative z-10 mt-auto pt-4 text-sm">
                            <a href="{{ marketing_url('/features/availability') }}" class="hp-link font-medium hover:underline">More on availability</a>
                        </p>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>


            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. The log                                                   -->
    <!-- ============================================================ -->
    <section id="log" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-12 lg:grid-cols-2">
                <div>
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The audit log</p>
                    <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.1s;">
                        See who changed what <span class="hp-accent">in the audit log</span>
                    </h2>
                    <p class="hp-muted mb-6 text-lg leading-relaxed" data-reveal style="--reveal-delay: 0.15s;">
                        Every schedule keeps an audit log: when it happened, which team member did it, what the action was, and which event or member it touched.
                    </p>
                    <ul class="hp-muted space-y-3" data-reveal-group="70">
                        <li class="flex gap-3" data-reveal>
                            <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span>Events created, updated, published, cancelled and deleted, plus requests accepted or declined.</span>
                        </li>
                        <li class="flex gap-3" data-reveal>
                            <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span>Members added and removed, settings changed, and plan changes.</span>
                        </li>
                        <li class="flex gap-3" data-reveal>
                            <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span>Ticket checkouts, payments, refunds and check-ins, so a door shift is legible afterwards.</span>
                        </li>
                        <li class="flex gap-3" data-reveal>
                            <svg aria-hidden="true" class="hp-accent mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span>Filter by category, narrow to a date range, or search the text. Free on every plan, and open to the owner and admins.</span>
                        </li>
                    </ul>
                </div>

                <div data-reveal="panel">
                    <div class="hp-tile p-6 sm:p-7">
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="hp-ink text-lg font-bold">Audit log</h3>
                            <span class="es-line-sub">Fri 12 Jun</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="es-line-log">
                                <caption class="sr-only">An example day in a schedule's audit log</caption>
                                <thead>
                                    <tr class="hp-label">
                                        <th scope="col" class="pb-2 pe-3 text-start font-bold">Time</th>
                                        <th scope="col" class="pb-2 pe-3 text-start font-bold">Member</th>
                                        <th scope="col" class="pb-2 text-start font-bold">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($logRows as [$logTime, $logWho, $logAction, $logKind, $logDetail])
                                        <tr class="es-line-log-row">
                                            <td class="es-line-log-time">{{ $logTime }}</td>
                                            <td class="es-line-log-who">{{ $logWho }}</td>
                                            <td class="py-2">
                                                <span class="es-line-act @if ($logKind === 'ev') es-line-act-ev @elseif ($logKind === 'sc') es-line-act-sc @endif">{{ $logAction }}</span>
                                                <span class="es-line-sub mt-1">{{ $logDetail }}</span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="hp-muted es-line-rule mt-4 pt-4 text-xs">
                            Illustrative rows. The real log carries every action on the schedule, newest first, fifty to a page.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 9. Key features                                              -->
    <!-- ============================================================ -->
    <section class="es-line-rule py-20">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 class="hp-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Related features</h2>
            <div class="space-y-3" data-reveal-group="70">
                <div data-reveal>
                    <x-feature-link-card
                        name="Availability"
                        description="Each member marks the dates they cannot do, shared on one calendar"
                        :url="marketing_url('/features/availability')"
                        icon-color="teal"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-teal-600 dark:text-teal-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Sub-schedules"
                        description="Group events into strands within one schedule"
                        :url="marketing_url('/features/sub-schedules')"
                        icon-color="sky"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Calendar Sync"
                        description="Each member can sync the shared schedule into their own Google Calendar"
                        :url="marketing_url('/features/calendar-sync')"
                        icon-color="emerald"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Ticketing"
                        description="QR check-in that a viewer on the door can run"
                        :url="marketing_url('/features/ticketing')"
                        icon-color="green"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Custom Fields"
                        description="Extra questions on the event request form, answered before an admin sees the row"
                        :url="marketing_url('/features/custom-fields')"
                        icon-color="amber"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Online Events"
                        description="One link field on the event, which any admin on the card can update"
                        :url="marketing_url('/features/online-events')"
                        icon-color="rose"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
            </div>
            <div class="mt-6 text-center">
                <a href="{{ marketing_url('/features') }}" class="hp-link inline-flex items-center font-medium hover:underline">
                    See all features
                    <svg aria-hidden="true" class="ml-1 w-4 h-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 10. FAQ                                                      -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="es-line-rule scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <h2 class="es-balance hp-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Frequently asked questions
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    Everything people ask before they hand somebody else the calendar.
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

            <p class="hp-muted mt-8 text-center text-sm" data-reveal>
                Step-by-step instructions live in the guide:
                <a href="{{ route('marketing.docs.managing_schedules') }}#team" class="hp-link font-medium hover:underline">managing your team</a>.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 11. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="hp-night hp-last noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>
                <div class="relative z-10">
                    <p class="hp-label mb-4">Slot one is free</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Start the card with <span class="hp-lit">your own name.</span>
                    </h2>
                    <p class="hp-muted mx-auto mb-10 max-w-2xl text-lg">
                        Build the schedule first. The other four slots are there when the job outgrows one person, and nothing about the calendar changes when you add them.
                    </p>

                    {{-- The card one last time, empty: slot 01 is the name you are about to
                         write, and 02 is what the plan opens. Pinned to the band's fixed
                         dark surface by the .hp-night overrides at the foot of the
                         style block, so it renders identically in both colour modes. --}}
                    <div class="mx-auto mb-10 max-w-xs text-start">
                        <div class="es-line-sheet" aria-hidden="true">
                            <div class="es-line-sheet-head">
                                <span>Team</span>
                                <span>0 of 5</span>
                            </div>
                            <div class="es-line-slot es-line-slot-open">
                                <span class="es-line-no">01</span>
                                <span class="es-line-name">&nbsp;</span>
                                <span class="es-line-code">OW</span>
                            </div>
                            <div class="es-line-slot es-line-slot-open">
                                <span class="es-line-no">02</span>
                                <span class="es-line-name">&nbsp;</span>
                                <span class="es-line-plan es-line-plan-ent">Enterprise</span>
                            </div>
                        </div>
                    </div>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-team" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-400 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="shrink-0 select-none font-mono text-sm hp-muted sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-2xl px-8 py-4 text-lg font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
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
