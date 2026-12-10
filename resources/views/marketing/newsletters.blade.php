<x-marketing-layout :hp="true">
    <x-slot name="title">Event Newsletter Builder, Free to Start - Event Schedule</x-slot>
    <x-slot name="description">Write newsletters to subscribers, followers and ticket buyers, and let new events reach subscribers as a digest. Free for 10 emails a month, counted per recipient.</x-slot>
    <x-slot name="breadcrumbTitle">Newsletters</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule Newsletters"
        description="Send newsletters to email subscribers, followers and ticket buyers, while new public events reach confirmed subscribers as an automatic digest. Drag-and-drop editor, templates, audience segments, A/B testing and delivery analytics." />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        /* ==============================================================
           For-newsletters "The Send" styles.

           CONCEPT: the franking counter in a mailroom. The meter charges BY
           THE ENVELOPE, not by the letter that was written - so one letter
           to forty people costs forty. One tray leaves on a timer (the
           new-event digest) and is deliberately not metered; everything
           else is fed in by hand.

           Both halves of that object are the product, exactly:

             1. CORRECTED 2026-09. There IS one automatic rail now:
                app:send-event-announcements, hourly on both rails, mails
                a DIGEST of newly published public events to CONFIRMED
                role_subscribers (AudienceResolver::announcementRecipients),
                floored at usage.audience_announcement_min_hours and
                deliberately OUTSIDE the newsletter allowance. Account
                followers (role_user level 'follower') are NOT on it - they
                are reached only by NewsletterEmail, which still runs from
                a button a human pressed. The page's spine is now that
                split, not the absence of automatic mail. A THIRD list sits
                beside it (2026-09): event_interests, one event and one date
                at a time, email only, never a segment and never in the
                allowance, which section 01's tint panel spells out. The
                other mail runs the other way: EventChangeNotifier tells that
                list, and TICKET BUYERS when the schedule can mail them (its own SMTP on hosted, a working mailer on selfhost),
                only once the owner confirms the notice on a change or a
                cancellation; only the on-sale email and the reminder go to
                that list without asking. NotifyRequestChanges emails the
                OWNER when a request lands.

             2. ScheduleLimits::newsletterLimit() caps RECIPIENTS, not sends.
                NewsletterService::send() rejects the send when
                newslettersSentThisMonth() + $recipients->count() > limit,
                and newslettersSentThisMonth() sums sent_count. A
                newsletter to 40 followers spends 40. That unit has
                silently regressed on this site before, so the page states
                it as arithmetic and repeats the arithmetic three ways in
                a register the numbers are computed from.

           DEVICES: the outgoing docket (hero), the empty automatic tray
           set against the letter you wrote (01), the postage register
           plus a real <table> of allowances (02), the addressed list
           (03), the letter sheet folded into thirds (04), and a real
           <table> of per-recipient returns (05). The section marks are
           franked dies with a cancellation bar.

           NOT USED, deliberately: the first-wave version of this page ran
           three full-bleed layers of flowing dashes ("emails in flight").
           That reads as network chrome, says nothing true, and collided
           with /features/calendar-sync's sync pulse. It is gone. Nor an
           envelope OBJECT for 04: /gift-cards owns the flapped envelope
           (.es-gift-env), and 04 is the letter, not the postage. The word
           "envelope" still carries the allowance argument, which is the
           only place it belongs.

           COLOUR: the page keeps its inherited sky/cyan hue family, but
           pushed off the shared brand chrome (#4E81FA -> #0EA5E9 ->
           #22D3EE) into deep petrol ink, which is a mailroom machine
           rather than a product gradient. #0b5c78 is 194deg at 29%
           lightness against the chrome's 199deg at 47%. Not teal
           (for-djs, ~174deg) and not the bright sky the audience pages
           use as a highlight.

           MEASURED (never text-gray-500 on this tinted ground):
             light  ground #f2f5f7 | ink #111a20 16.09 | muted #4b5158
                    7.33 / 7.82 card / 6.74 sub | accent #0b5c78 6.81 /
                    7.26 card | heading stops #0a4d64 8.49 and #14738f
                    4.95 / 5.27 card | white on the #0b5c78 button 7.46 |
                    ink on the #cfd8dd register digit 12.17
             dark   ground #0b1014 | ink #e8eef2 16.33 | muted #a3aeb8
                    8.46 / 7.70 card / 6.86 sub | accent #7fd0ea 10.92 /
                    9.94 card | white on the #12708f button 5.62 | ink on
                    the #1b232a register digit 13.60
             band   (identical in both modes, ground #0c1318) white 18.72
                    | dim #a3aeb8 8.29 / 7.20 inner panel | lit #7fd0ea
                    10.71
           ============================================================== */

        /* --- Ground and ink ---------------------------------------- */
        .es-send-page { background-color: #f2f5f7; color: #111a20; }
        .dark .es-send-page { background-color: #0b1014; color: #e8eef2; }
        .es-send-ink { color: #111a20; }
        .dark .es-send-ink { color: #e8eef2; }
        .es-send-muted { color: #4b5158; }
        .dark .es-send-muted { color: #a3aeb8; }
        .es-send-accent { color: #0b5c78; }
        .dark .es-send-accent { color: #7fd0ea; }
        /* Always-lit pair, for the bands that do not change between modes. */
        .es-send-lit { color: #7fd0ea; }
        .es-send-dim { color: #a3aeb8; }

        .es-send-grad {
            background-image: linear-gradient(102deg, #0a4d64, #14738f);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .dark .es-send-grad,
        .es-send-band .es-send-grad {
            background-image: linear-gradient(102deg, #a8e2f4, #6fc8e6);
        }

        /* --- Surfaces ---------------------------------------------- */
        .es-send-card {
            /* --es-ring-radius so the shared .es-ring-glow hover ring follows
               this frame instead of its 1.5rem default. */
            --es-ring-radius: 0.7rem;
            background-color: #fbfcfd;
            border: 1px solid rgba(17, 26, 32, 0.12);
            border-radius: 0.7rem;
        }
        .dark .es-send-card {
            background-color: #141b21;
            border-color: rgba(232, 238, 242, 0.13);
        }
        .es-send-sub {
            background-color: #e7ecef;
            border-radius: 0.45rem;
        }
        .dark .es-send-sub { background-color: #1c2530; }
        .es-send-tint {
            background-color: #e2ebef;
            border: 1px solid rgba(11, 92, 120, 0.24);
            border-radius: 0.7rem;
        }
        .dark .es-send-tint {
            background-color: #12242e;
            border-color: rgba(127, 208, 234, 0.26);
        }
        .es-send-hover { transition: border-color 0.2s ease, box-shadow 0.2s ease; }
        .es-send-hover:hover {
            border-color: rgba(11, 92, 120, 0.45);
            box-shadow: 0 12px 30px -20px rgba(17, 26, 32, 0.55);
        }
        .dark .es-send-hover:hover {
            border-color: rgba(127, 208, 234, 0.42);
            box-shadow: 0 12px 30px -20px rgba(0, 0, 0, 0.85);
        }
        /* Rules and dividers are page-local rather than arbitrary-value
           Tailwind borders: this campaign never runs a build, so a
           border-[rgba(17,26,32,0.1)] that is not already in the built
           marketing-app CSS paints nothing at all. */
        .es-send-rule-t { border-top: 1px solid rgba(17, 26, 32, 0.1); }
        .dark .es-send-rule-t { border-top-color: rgba(232, 238, 242, 0.1); }
        .es-send-split > * + * { border-top: 1px solid rgba(17, 26, 32, 0.1); }
        .dark .es-send-split > * + * { border-top-color: rgba(232, 238, 242, 0.1); }
        .es-send-micro { font-size: 0.64rem; }

        /* The dot-nav tooltip in the shared markup reaches for a hex
           background, so its surface is defined here instead. */
        .es-send-tip {
            background-color: #ffffff;
            border: 1px solid rgba(17, 26, 32, 0.14);
            color: #111a20;
        }
        .dark .es-send-tip {
            background-color: #141b21;
            border-color: rgba(232, 238, 242, 0.14);
            color: #e8eef2;
        }

        /* --- Eyebrow and numerals ---------------------------------- */
        .es-send-tag {
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #0b5c78;
        }
        .dark .es-send-tag { color: #7fd0ea; }
        .es-send-band .es-send-tag { color: #7fd0ea; }

        .es-send-num {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
            font-variant-numeric: tabular-nums;
        }

        /* --- The franked die: the section mark ---------------------
           A stamp with the cancellation bars struck across the top. The
           bars are a repeating gradient, not a drawing. */
        .es-send-die {
            position: relative;
            display: inline-flex;
            align-items: flex-end;
            justify-content: center;
            width: 2.5rem;
            height: 2.5rem;
            padding-bottom: 0.4rem;
            border: 1px solid rgba(17, 26, 32, 0.22);
            border-radius: 0.3rem;
            background-color: rgba(17, 26, 32, 0.035);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.78rem;
            font-weight: 700;
            color: #111a20;
        }
        .dark .es-send-die {
            border-color: rgba(232, 238, 242, 0.22);
            background-color: rgba(232, 238, 242, 0.05);
            color: #e8eef2;
        }
        .es-send-band .es-send-die {
            border-color: rgba(232, 238, 242, 0.22);
            background-color: rgba(232, 238, 242, 0.05);
            color: #e8eef2;
        }
        .es-send-die::before {
            content: "";
            position: absolute;
            top: 0.42rem;
            left: 0.4rem;
            right: 0.4rem;
            height: 0.42rem;
            background-image: repeating-linear-gradient(90deg, #0b5c78 0 2px, transparent 2px 5px);
            opacity: 0.8;
        }
        .dark .es-send-die::before,
        .es-send-band .es-send-die::before {
            background-image: repeating-linear-gradient(90deg, #7fd0ea 0 2px, transparent 2px 5px);
        }

        /* --- The register: a postage meter counts pieces ----------- */
        .es-send-reg { display: inline-flex; gap: 0.3rem; }
        .es-send-digit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.2rem;
            padding: 0.5rem 0.35rem;
            border-radius: 0.28rem;
            /* A resolvable colour under the gradient, so the digit's ink is
               scored against the drum it actually sits on (13.17) rather than
               against whatever card is behind it. */
            background-color: #d8e0e4;
            background-image: linear-gradient(180deg, #eef2f4 0%, #cfd8dd 47%, #e3eaed 53%, #d4dde1 100%);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.75), inset 0 -1px 0 rgba(17, 26, 32, 0.14);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            font-size: 1.5rem;
            font-weight: 800;
            line-height: 1;
            color: #111a20;
        }
        .dark .es-send-digit {
            background-color: #222b32;
            background-image: linear-gradient(180deg, #2c3740 0%, #1b232a 47%, #263038 53%, #1f272e 100%);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08), inset 0 -1px 0 rgba(0, 0, 0, 0.5);
            color: #e8eef2;
        }

        .es-send-bar {
            height: 0.5rem;
            border-radius: 999px;
            background-color: rgba(17, 26, 32, 0.12);
            overflow: hidden;
        }
        .dark .es-send-bar { background-color: rgba(232, 238, 242, 0.14); }
        .es-send-fill {
            height: 100%;
            border-radius: 999px;
            background-image: linear-gradient(90deg, #0b5c78, #14738f);
        }
        .dark .es-send-fill { background-image: linear-gradient(90deg, #4fb2d4, #7fd0ea); }

        /* --- The franking impression on the docket ----------------- */
        .es-send-stamp {
            position: relative;
            border: 1px dashed rgba(11, 92, 120, 0.5);
            border-radius: 0.4rem;
            background-color: rgba(11, 92, 120, 0.07);
            padding: 0.85rem 1rem 0.85rem 1.6rem;
        }
        .dark .es-send-stamp {
            border-color: rgba(127, 208, 234, 0.45);
            background-color: rgba(127, 208, 234, 0.09);
        }
        .es-send-stamp::before {
            content: "";
            position: absolute;
            top: 0.5rem;
            bottom: 0.5rem;
            left: 0.6rem;
            width: 0.3rem;
            background-image: repeating-linear-gradient(180deg, #0b5c78 0 2px, transparent 2px 5px);
            opacity: 0.8;
        }
        .dark .es-send-stamp::before {
            background-image: repeating-linear-gradient(180deg, #7fd0ea 0 2px, transparent 2px 5px);
        }

        /* --- The letter: one sheet, folded into thirds -------------
           Deliberately NOT an envelope object. /gift-cards owns the
           flapped envelope (.es-gift-env, a clip-path flap folded over
           the card) and a second one here would be house furniture.
           This section is the LETTER anyway, which is the whole point
           of the page: you write ONE of these, and it becomes forty-two
           envelopes. The two creases are where a sheet folds to fit a
           business envelope, drawn as soft gradient shadows rather than
           an outline. */
        .es-send-sheet {
            --es-ring-radius: 0.3rem;
            position: relative;
            padding: 1.6rem 1.3rem 1.4rem;
            border: 1px solid rgba(17, 26, 32, 0.13);
            border-radius: 0.3rem;
            background-color: #fdfefe;
            box-shadow: 0 22px 46px -34px rgba(17, 26, 32, 0.55);
        }
        .dark .es-send-sheet {
            border-color: rgba(232, 238, 242, 0.12);
            background-color: #171f26;
            box-shadow: 0 22px 46px -30px rgba(0, 0, 0, 0.9);
        }
        .es-send-sheet::before,
        .es-send-sheet::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            height: 0.45rem;
            pointer-events: none;
            background-image: linear-gradient(180deg, rgba(17, 26, 32, 0.1), rgba(17, 26, 32, 0));
        }
        .dark .es-send-sheet::before,
        .dark .es-send-sheet::after {
            background-image: linear-gradient(180deg, rgba(0, 0, 0, 0.55), rgba(0, 0, 0, 0));
        }
        .es-send-sheet::before { top: 33.33%; }
        .es-send-sheet::after { top: 66.66%; }

        /* --- Block-type chips ------------------------------------- */
        .es-send-chip {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            border: 1px solid rgba(17, 26, 32, 0.14);
            background-color: rgba(17, 26, 32, 0.035);
            padding: 0.2rem 0.65rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: #111a20;
        }
        .dark .es-send-chip {
            border-color: rgba(232, 238, 242, 0.16);
            background-color: rgba(232, 238, 242, 0.05);
            color: #e8eef2;
        }

        /* --- Plan pills. Tiers ONLY, never a state badge. ---------- */
        .es-send-plan {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            border: 1px solid transparent;
            padding: 0.1rem 0.5rem;
            font-size: 0.6rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }
        .es-send-plan-free { border-color: rgba(17, 26, 32, 0.24); color: #4b5158; }
        .dark .es-send-plan-free { border-color: rgba(232, 238, 242, 0.26); color: #a3aeb8; }
        .es-send-plan-pro {
            border-color: rgba(11, 92, 120, 0.5);
            background-color: rgba(11, 92, 120, 0.09);
            color: #0b5c78;
        }
        .dark .es-send-plan-pro {
            border-color: rgba(127, 208, 234, 0.42);
            background-color: rgba(127, 208, 234, 0.1);
            color: #7fd0ea;
        }

        /* --- Records: two real tables ------------------------------ */
        .es-send-wrap { overflow-x: auto; }
        .es-send-table {
            width: 100%;
            min-width: 32rem;
            border-collapse: collapse;
            font-size: 0.875rem;
        }
        .es-send-table caption { text-align: start; }
        .es-send-table th,
        .es-send-table td {
            padding: 0.7rem 0.85rem;
            text-align: start;
            border-bottom: 1px solid rgba(17, 26, 32, 0.1);
            vertical-align: top;
        }
        .dark .es-send-table th,
        .dark .es-send-table td { border-bottom-color: rgba(232, 238, 242, 0.1); }
        .es-send-table thead th {
            font-size: 0.64rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #4b5158;
            white-space: nowrap;
        }
        .dark .es-send-table thead th { color: #a3aeb8; }
        .es-send-table tbody th { font-weight: 700; color: #111a20; white-space: nowrap; }
        .dark .es-send-table tbody th { color: #e8eef2; }
        .es-send-table td { color: #4b5158; }
        .dark .es-send-table td { color: #a3aeb8; }
        .es-send-table tfoot th,
        .es-send-table tfoot td {
            border-bottom: none;
            border-top: 2px solid rgba(11, 92, 120, 0.35);
            color: #111a20;
            font-weight: 700;
        }
        .dark .es-send-table tfoot th,
        .dark .es-send-table tfoot td {
            border-top-color: rgba(127, 208, 234, 0.4);
            color: #e8eef2;
        }

        /* --- Buttons ---------------------------------------------- */
        .es-send-btn {
            background-color: #0b5c78;
            color: #ffffff;
            transition: background-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
        }
        .es-send-btn:hover {
            background-color: #094c63;
            transform: translateY(-1px);
            box-shadow: 0 14px 28px -16px rgba(11, 92, 120, 0.9);
        }
        .dark .es-send-btn { background-color: #12708f; }
        .dark .es-send-btn:hover { background-color: #0b5c78; }
        .es-send-ghost {
            border: 1px solid rgba(17, 26, 32, 0.22);
            color: #111a20;
            transition: border-color 0.2s ease, background-color 0.2s ease;
        }
        .es-send-ghost:hover { border-color: rgba(11, 92, 120, 0.5); background-color: rgba(11, 92, 120, 0.07); }
        .dark .es-send-ghost { border-color: rgba(232, 238, 242, 0.24); color: #e8eef2; }
        .dark .es-send-ghost:hover { border-color: rgba(127, 208, 234, 0.45); background-color: rgba(127, 208, 234, 0.09); }

        /* --- The bands: one physical machine, identical in both modes
           A resolvable background-color sits under the gradient so text
           over it is scored against something real. */
        .es-send-band {
            background-color: #0c1318;
            background-image:
                radial-gradient(ellipse 70% 55% at 50% 0%, rgba(11, 92, 120, 0.45), rgba(11, 92, 120, 0) 70%),
                linear-gradient(180deg, #101a20, #0c1318);
        }
        /* Nothing inside a band may change between colour modes. These
           three shared classes carry their own .dark rules in
           marketing.css and are invisible to a grep of this file. */
        .es-send-band .grid-overlay {
            background-image:
                linear-gradient(rgba(232, 238, 242, 0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(232, 238, 242, 0.05) 1px, transparent 1px);
        }
        .es-send-band .animate-shimmer {
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.15), transparent);
            background-size: 200% 100%;
        }
        .es-send-band .es-claim:focus-within {
            border-color: rgba(127, 208, 234, 0.75);
            box-shadow: 0 0 0 4px rgba(127, 208, 234, 0.22);
        }

        /* Shared chrome that is hard-coded brand blue. */
        .es-dot:hover .es-dot-pip { background-color: rgba(11, 92, 120, 0.65); }
        .dark .es-dot:hover .es-dot-pip { background-color: rgba(127, 208, 234, 0.6); }
        .es-dot.is-active .es-dot-pip { background: #0b5c78; }
        .dark .es-dot.is-active .es-dot-pip { background: #7fd0ea; }

        /* The one animation on the page: the ready lamp on the docket.
           Never set border-radius on a focus outline; an outline already
           follows the element's own radius. */
        .es-send-pulse {
            display: inline-block;
            width: 0.5rem;
            height: 0.5rem;
            border-radius: 999px;
            background-color: #0b5c78;
            animation: es-send-lamp 2.6s ease-in-out infinite;
        }
        .dark .es-send-pulse { background-color: #7fd0ea; }
        @keyframes es-send-lamp {
            0%, 100% { opacity: 0.45; }
            50% { opacity: 1; }
        }

        #es-send-page a:focus-visible,
        #es-send-page summary:focus-visible,
        #es-send-page button:focus-visible,
        #es-send-page input:focus-visible {
            outline: 2px solid #0b5c78;
            outline-offset: 2px;
        }
        .dark #es-send-page a:focus-visible,
        .dark #es-send-page summary:focus-visible,
        .dark #es-send-page button:focus-visible,
        .dark #es-send-page input:focus-visible {
            outline-color: #7fd0ea;
        }
        .es-send-band a:focus-visible,
        .es-send-band summary:focus-visible,
        .es-send-band button:focus-visible,
        .es-send-band input:focus-visible {
            outline-color: #7fd0ea !important;
        }

        @media (prefers-reduced-motion: reduce) {
            .es-send-pulse { animation: none; opacity: 1; }
            .es-send-btn:hover { transform: none; }
        }
    </style>

    @php
        // ONE send, and every figure on the page is derived from it, so the
        // docket, the register and the returns table cannot drift apart.
        // The arithmetic is the argument: envelopes == recipients.
        $send = [
            'subject'    => 'Three nights in November',
            'list'       => 'All followers',
            'recipients' => 42,
            'blocks'     => 6,
            'template'   => 'Modern',
            'allowance'  => 100,
        ];
        $usedPct = (int) round($send['recipients'] / $send['allowance'] * 100);
        $register = str_pad((string) $send['recipients'], 4, '0', STR_PAD_LEFT);

        // Three ways to spend the same allowance. Each pair multiplies out
        // in the label, so a reader can check the unit for themselves.
        $spends = [
            [1, 40, 'One newsletter to forty followers.'],
            [10, 4, 'Ten newsletters to four people each.'],
            [4, 25, 'Four newsletters to twenty-five people. A whole Pro month.'],
        ];

        // ScheduleLimits::newsletterLimit(). Null means no cap at all.
        $allowances = [
            ['Free', '10', 'The whole builder: blocks, templates, segments, scheduling, tracking, A/B tests.'],
            ['Pro, '.plan_price($proMonthly).' a month', '100', 'Also lets you upload image files into a newsletter rather than linking to them.'],
            ['Enterprise', '1,000', 'For a schedule sending to a large list every month.'],
            ['Your own SMTP', 'No limit', 'Point the schedule at your own mail server and the monthly cap comes off.'],
            ['Selfhosted', 'No limit', 'Your install, your mail service, no counting.'],
        ];

        // A sent newsletter's per-recipient record: NewsletterRecipient rows
        // carry sent_at, opened_at, open_count, clicked_at, click_count.
        // Fictional people on example.com; a real list is never public.
        $returns = [
            ['Dana Whitlock', 'dana@example.com', 'Nov 3, 9:02am', 'Nov 3, 9:14am', '2 links'],
            ['Marco Oyelaran', 'marco@example.com', 'Nov 3, 9:02am', 'Nov 3, 10:40am', null],
            ['Priya Raman', 'priya@example.com', 'Nov 3, 9:02am', null, null],
            ['Sam Beckley', 'sam@example.com', 'Nov 3, 9:03am', 'Nov 3, 9:07am', '1 link'],
            ['Ada Nkemelu', 'ada@example.com', 'Nov 3, 9:03am', null, null],
        ];
        $totals = ['delivered' => 42, 'opened' => 18, 'clickers' => 7];
        $openPct = (int) round($totals['opened'] / $totals['delivered'] * 100);
        $clickPct = (int) round($totals['clickers'] / $totals['delivered'] * 100);

        // The fourteen block types a schedule's builder offers, in the order it
        // lists them: _builder.blade.php availableBlockTypes (the non-admin arm).
        // 'Offer' is on the admin arm only, so it is deliberately not here.
        $blockTypes = [
            'Heading', 'Text', 'Events', 'Button', 'Image', 'Divider', 'Spacer',
            'Social links', 'Profile image', 'Header banner', 'Video',
            'Quote', 'Sponsors', 'Poll',
        ];

        $faqs = [
            [
                'q' => 'How do subscribers join my newsletter?',
                'a' => 'Mostly from your public pages. A signed-out visitor leaves a name and an email address in the sign-up form on your schedule page or any event page, and joins once they click the confirmation link, which also sets up an account for them that follows your schedule. A buyer can tick the box at checkout and joins straight away, because the ticket already goes to that address. People with an account can press Follow, and the follower QR code, free on every plan, opens the sign-up form from a poster or a flyer. You can also write to ticket buyers without them joining anything, and add addresses one at a time, pasted in bulk, or uploaded as a CSV. All subscribers can unsubscribe with one click.',
            ],
            [
                'q' => 'Does adding an event email my followers?',
                'a' => 'It depends which list you mean, and the two behave differently. Somebody who left an email address on your schedule and confirmed it, or ticked the box at checkout, is a SUBSCRIBER, and publishing new public events does send them a short digest on its own, batched and never more than one every three days per schedule, outside the allowance this page counts. It is never one email per event. Somebody signed in who pressed Follow is an ACCOUNT FOLLOWER, and nothing reaches them except a newsletter you compose and send. Confirming a sign-up also sets up an account that follows you, but it is the confirmed address that puts somebody on the digest, not the Follow.',
            ],
            [
                'q' => 'What is the difference between subscribers, followers and the interest list?',
                'a' => 'Three lists, and a newsletter can reach only two of them. Subscribers gave your schedule an email address and confirmed it, or ticked the box at checkout: they get the automatic digest of new events, at most one every three days, and any newsletter you send them. Account followers pressed Follow while signed in, and hear from you only through a newsletter. The interest list belongs to one event, one date at a time: an address left under "Tell me when tickets go on sale" gets an email when tickets go on sale and a reminder shortly before it starts, plus any change or cancellation notice you send. It is not a subscription to your schedule, it never counts against your allowance, and no newsletter segment can reach it.',
            ],
            [
                'q' => 'What should an event newsletter include?',
                'a' => 'A subject that names the event or the month, a preview line that adds the second reason to open, one short paragraph about the thing you most want people to do, a button for it, and then the events themselves with dates, prices and links. In the builder that is a Heading, a Text block, a Button and an Events block, with your social links at the foot. Leave out the welcome paragraph and the list of everything you did last month: the reader opened it to find out what is on and how to go.',
            ],
            [
                'q' => 'How often should I send an event newsletter?',
                'a' => 'Once a month is the rhythm most event lists can keep, with an extra send only when something is worth it: tickets going on sale, a date close to selling out, an added date. Weekly suits a schedule whose programme changes every week. Whatever you pick, keep it regular, and remember that subscribers already get the automatic digest when you publish new public events, so a newsletter should add something the digest cannot.',
            ],
            [
                'q' => 'Can a newsletter send itself every month?',
                'a' => 'Yes, on every plan. In Review and send choose Schedule for later and then Repeat, every week or every month. Each copy works its events out when it goes, so pair it with a date range in the Events block, such as the rest of the month it is sent in, and write {month} in the subject to have each copy name its month. A send is skipped, and the owner told why, when there is nothing to list, nobody to send to or not enough allowance left. A repeat that could never fit your plan is refused when you set it up: a weekly one is checked as five sends a month.',
            ],
            [
                'q' => 'Can I email only people who have not bought a ticket yet?',
                'a' => 'No. Segments add people together and none of them takes buyers out, so a "last tickets" newsletter to everyone also reaches the people who already have one. Write a line for them ("Already booked? See you on Friday") rather than leaving them wondering whether their ticket counts. The reverse works: the Ticket Buyers segment, narrowed to one event, reaches the people who ordered for it, including orders that were never paid.',
            ],
            [
                'q' => 'How many newsletters can I send?',
                'a' => 'The limits count recipients rather than sends: a newsletter to 100 followers uses 100 of the monthly allowance, and your team members, who receive every newsletter, count too. The free plan includes 10 newsletter emails per month per schedule, the Pro plan increases this to 100, and Enterprise to 1,000. A selfhosted install has no limit, and neither does a schedule that sends through its own SMTP server.',
            ],
            [
                'q' => 'Is the newsletter builder a paid feature?',
                'a' => 'No. The builder is on the free plan, and so are segments, the five templates, scheduling a send, test sends, open and click tracking, and A/B tests. A paid plan buys you more newsletter emails a month, and Pro adds image file uploads inside a newsletter. An image URL works on any plan.',
            ],
            [
                'q' => 'How does email deliverability work?',
                'a' => 'Event Schedule handles email delivery infrastructure for you, and every message carries one-click unsubscribe headers, a bulk precedence header and a reply-to address pointing at your schedule\'s contact email when it has one. Any schedule can also configure its own SMTP server, which sends from your own From Name and From Address and removes the monthly recipient limit. If you do, set up SPF, DKIM and DMARC records for the sending domain, use an address on a domain you own rather than a free mailbox, and mail only people who asked to hear from you.',
            ],
            [
                'q' => 'Can I see who opened it?',
                'a' => 'Yes. Every recipient gets their own tracked record, so the stats page shows who was delivered to, who opened, who clicked and which links they clicked, along with the top ten links and when opens and clicks arrived. You can see your followers by name and email address on your own screens; your public page never lists them.',
            ],
            [
                'q' => 'Can I test a newsletter before it goes out?',
                'a' => 'Yes. Preview it in the browser at any point, and send a test to your schedule\'s own email address to check how it renders in a real inbox. A test does not come off your monthly allowance. When you are happy, send it now or pick a date and time and let it go out on its own.',
            ],
        ];

        // Subject lines: weak, better, and why. The third row is sourced from
        // NewsletterEmail::envelope(): without the schedule's own email settings the
        // From name is the platform's (mail.from.name); the schedule is the Reply-To.
        $subjectRows = [
            ['November newsletter', 'Ember & Ash on Friday, and four more nights', 'It names the thing inside, not the envelope it came in.'],
            ['Don\'t miss out!!!', 'Last 30 tickets for Saturday\'s matinee', 'A number and a day are a reason to open it now. Capitals and exclamation marks are a reason to filter it.'],
            ['Exciting news!', 'Riverside Arts: the 2027 season is on sale', 'Unless your own email settings set the From Name, the sender line is not your schedule\'s name, so the subject has to say who it is from.'],
            ['What\'s on', 'What\'s on in {month}', 'In a repeating newsletter, each copy names the month its events are in.'],
        ];

        // A monthly programme, top to bottom: the default block set, re-ordered.
        $anatomy = [
            ['Profile image', 'As the first block it becomes the masthead: your logo and your schedule\'s name.'],
            ['Heading', 'What\'s on in {month}. It copies the subject until you type in it.'],
            ['Text', 'Two sentences on the one night you most want filled. No welcome paragraph.'],
            ['Button', 'Book Ember & Ash. One button, for that one thing.'],
            ['Events', 'The rest of the month it is sent in, as cards: dates, prices or Sold Out, and links.'],
            ['Social links', 'Already filled in from your schedule.'],
        ];

        // Six sends most event lists need. Segment behaviour from NewsletterSegment
        // (no segment subtracts; Ticket Buyers and Waitlist narrow to one event; the
        // sub-schedule segment is that strand's buyers) and docs newsletters #recipients
        // (everyone = followers + email subscribers; buyers are not in it).
        $sendPlan = [
            ['The monthly programme', 'Everyone: your followers and email subscribers', 'Set it to repeat on the 1st, with the Events block on the rest of the month it is sent in and {month} in the subject.'],
            ['Tickets on sale', 'Everyone, plus Ticket Buyers to reach past bookers who never signed up', 'Subscribers also get the automatic digest of new events, so say what the digest cannot: who, why this one, what sells first.'],
            ['Last call', 'Everyone, or the Sub-schedule segment for one strand\'s buyers', 'No segment leaves out people who already bought, so give them a line of their own.'],
            ['A date added', 'Waitlist, narrowed to that event', 'The people who could not get in are the likeliest to book the new date. Send it the day the date goes up.'],
            ['Thank you, and the next one', 'Ticket Buyers, narrowed to that event', 'It includes cancelled, refunded and abandoned orders, so word it for anyone who booked or nearly did.'],
            ['Press and partners', 'A manual list', 'Keep it apart from your audience, so a press note never lands in a fan\'s inbox.'],
        ];

        // What a month of sending costs, in recipients. The weekly rows count five
        // sends because that is how a weekly repeat is checked
        // (NewsletterController::repeatTooBig). Limits from ScheduleLimits::newsletterLimit().
        $planFits = function (int $perMonth): string {
            foreach ([['Free', 10], ['Pro', 100], ['Enterprise', 1000]] as [$fitName, $fitLimit]) {
                if ($perMonth <= $fitLimit) {
                    return $fitName;
                }
            }
            return 'Own email settings';
        };
        $budgetRows = [
            ['A new schedule', 9, 'Monthly', 1],
            ['A weekly class', 20, 'Weekly repeat', 5],
            ['A small venue', 45, 'Monthly, plus one extra newsletter', 2],
            ['The same venue, a year on', 60, 'Monthly, plus one extra newsletter', 2],
            ['An arts centre', 300, 'Monthly', 1],
            ['A busy club night', 400, 'Weekly repeat', 5],
        ];

        // Deliverability, in the order it matters. Own email settings and the DNS
        // records: docs creating-schedules #integrations-email. Confirmed sign-ups:
        // docs newsletters #email-subscribers. Failed and Unsubscribed: #analytics.
        $deliverTips = [
            ['Send from a domain you own', 'Your own email settings send from a From Name and From Address you choose. Put that address on a domain you own, not a free mailbox, and add the SPF, DKIM and DMARC records your mail provider gives you. Those three records are what tell an inbox the mail really is yours.'],
            ['Mail only people who asked', 'The sign-up form mails a confirmation link and nobody is sent anything until it is clicked, which keeps typed-in strangers off your list. An old spreadsheet is the risky part: import only people who agreed to hear from you, because complaints from people who did not are what land the next send in spam.'],
            ['Read Failed and Unsubscribed', 'Every send\'s statistics count the messages the mail server could not deliver and the people who left through that newsletter\'s link. Delete failed addresses from your manual lists. An unsubscribe rate that climbs is the list telling you that you send too often or off topic.'],
            ['Send yourself a test, every time', 'A test goes to you and does not come off the allowance. Look at the three things that most often differ from the preview: the images, the links and dark mode.'],
            ['Words, not one big picture', 'A newsletter that is a single image arrives blank wherever images are blocked, and an open is counted by an image, so those readers never show as opened. Keep the facts in text and give every image its alt text.'],
            ['Keep a rhythm', 'A list that hears from you every month remembers who you are. One that hears from you twice a year has forgotten signing up, and some of them will press Report spam instead of Unsubscribe.'],
        ];

        $dotSections = [
            ['top', 'The send'],
            ['rails', 'Two rails'],
            ['meter', 'The allowance'],
            ['list', 'The list'],
            ['letter', 'The letter'],
            ['receipt', 'The returns'],
            ['run', 'How a send runs'],
            ['write', 'Writing it'],
            ['plan', 'Who and how often'],
            ['inbox', 'Reaching the inbox'],
            ['faq', 'Questions'],
            ['claim', 'Get started'],
        ];
    @endphp

    <div id="es-send-page" class="es-send-page">

    <!-- ============================================================ -->
    <!-- 1. Hero: the outgoing docket                                 -->
    <!-- ============================================================ -->
    {{-- The nav overlays the top of the page, so the hero carries extra top
         padding rather than letting the docket sit under it. --}}
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden pb-16 pt-28">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 26% 30%, rgba(11, 92, 120, 0.22), rgba(11, 92, 120, 0) 62%); opacity: 0.55;"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 76% 64%, rgba(127, 208, 234, 0.16), rgba(127, 208, 234, 0) 62%); opacity: 0.45;"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:72px_72px] [mask-image:radial-gradient(ellipse_72%_62%_at_50%_38%,black_22%,transparent_74%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-12 lg:grid-cols-2 lg:gap-16">
                <div>
                    <h1 class="es-balance mb-7 text-[2.6rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="block es-send-tag es-fade-up es-d-1 mb-5">Event newsletter builder</x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">Franked one at a time,</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line">and <span class="es-send-grad">counted that way</span>.</span></span>
                    </h1>

                    <p class="es-send-muted es-fade-up es-d-2 mb-9 max-w-xl text-lg sm:text-xl">
                        Publish new events and the people who subscribed get one digest, automatically,
                        and it costs you nothing from the meter. Everything else is a letter you write:
                        compose it, pick the list, press send. The allowance charges by the envelope.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col gap-3 sm:flex-row">
                        <a href="{{ app_url('/sign_up') }}" class="es-send-btn inline-flex items-center justify-center gap-2 rounded-lg px-7 py-4 text-base font-semibold">
                            Get started free
                            <svg aria-hidden="true" class="h-5 w-5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                        <a href="{{ route('marketing.docs.newsletters') }}" class="es-send-ghost inline-flex items-center justify-center gap-2 rounded-lg px-7 py-4 text-base font-semibold">
                            Read the Newsletters guide
                            <svg aria-hidden="true" class="h-5 w-5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>
                </div>

                <!-- The docket: one job on the counter, waiting for a person. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="es-send-card p-6 sm:p-8">
                        <div class="mb-5 flex items-center justify-between gap-3">
                            <p class="es-send-tag">Outgoing</p>
                            <span class="es-send-muted es-send-micro inline-flex items-center gap-2 font-bold uppercase tracking-[0.16em]">
                                <span class="es-send-pulse" aria-hidden="true"></span>
                                Waiting for you
                            </span>
                        </div>

                        <p class="es-send-ink mb-6 text-2xl font-black leading-tight sm:text-3xl">{{ $send['subject'] }}</p>

                        <dl class="es-send-split">
                            <div class="flex items-baseline justify-between gap-4 py-2.5">
                                <dt class="es-send-muted text-sm">List</dt>
                                <dd class="es-send-ink text-sm font-semibold">{{ $send['list'] }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-4 py-2.5">
                                <dt class="es-send-muted text-sm">Recipients</dt>
                                <dd class="es-send-ink es-send-num text-sm font-semibold">{{ $send['recipients'] }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-4 py-2.5">
                                <dt class="es-send-muted text-sm">Blocks</dt>
                                <dd class="es-send-ink es-send-num text-sm font-semibold">{{ $send['blocks'] }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-4 py-2.5">
                                <dt class="es-send-muted text-sm">Template</dt>
                                <dd class="es-send-ink text-sm font-semibold">{{ $send['template'] }}</dd>
                            </div>
                        </dl>

                        <div class="es-send-stamp mt-6">
                            <p class="es-send-accent es-send-num text-lg font-black">{{ $send['recipients'] }} envelopes</p>
                            <p class="es-send-muted mt-0.5 text-sm">One per recipient. That is how the allowance counts.</p>
                        </div>
                    </div>

                    <p class="es-send-muted mt-5 text-xs">
                        Until somebody presses send, this sits in Drafts and no address is touched.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. Two rails (01)                                            -->
    <!-- ============================================================ -->
    <section id="rails" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>01</span></div>
                <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The distinction</p>
                <h2 class="es-balance es-send-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    One rail runs itself. <span class="es-send-grad">The other is yours</span>.
                </h2>
                <p class="es-send-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Your list hears from you in two ways. A digest of the events you just published
                    leaves without you, for the people who subscribed. Every newsletter is a letter
                    you wrote.
                </p>
            </div>

            <!-- A duplex split, because the argument IS the split. -->
            <div class="grid gap-4 md:grid-cols-2" data-reveal-group="100">
                <div class="es-send-card p-6 sm:p-8" data-reveal="panel">
                    <p class="es-send-tag mb-4">Leaves on its own</p>
                    <div class="es-send-split">
                        @foreach ([
                            ['A digest of what you published', 'One message covering the batch. Announce a whole season in an afternoon and it is still one message, never one per event.'],
                            ['To people who confirmed an address', 'Subscribers who clicked the link in the confirmation email, or ticked the box at checkout. Somebody who only pressed Follow is not on this rail.'],
                            ['At most once every three days', 'A cadence floor per schedule, so a busy week cannot turn into a run of mail in your name.'],
                            ['Outside the allowance entirely', 'It does not spend a single envelope, because the promise was made to the reader rather than to you.'],
                        ] as [$t, $d])
                            <div class="py-3.5">
                                <p class="es-send-ink text-sm font-bold">{{ $t }}</p>
                                <p class="es-send-muted mt-1 text-sm">{{ $d }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="es-send-muted mt-5 text-sm">
                        One toggle under Settings, Notifications turns it off for a schedule. It is on
                        by default, because the sign-up form and the checkout box both promise updates.
                    </p>
                </div>

                <div class="es-send-card p-6 sm:p-8" data-reveal="panel">
                    <p class="es-send-tag mb-4">Leaves because you decided</p>
                    <div class="es-send-split">
                        @foreach ([
                            ['A newsletter you composed', 'Your words, your blocks, your subject line.'],
                            ['To a list you chose', 'Your subscribers, your followers, ticket buyers, one sub-schedule, or addresses you brought with you.'],
                            ['At a moment you picked', 'Send it now, or set a date and time and let it go out on its own.'],
                            ['With your address to reply to', 'Replies land with the schedule, not with us.'],
                        ] as [$t, $d])
                            <div class="py-3.5">
                                <p class="es-send-ink text-sm font-bold">{{ $t }}</p>
                                <p class="es-send-muted mt-1 text-sm">{{ $d }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-5">
                        <span class="es-send-plan es-send-plan-free">Free</span>
                        <span class="es-send-muted ml-2 text-sm">Ten emails a month, each recipient counting as one, before you pay for anything.</span>
                    </p>
                </div>
            </div>

            <div class="es-send-tint mt-4 p-6 sm:p-7" data-reveal>
                <p class="es-send-ink text-sm font-bold">A third list, kept per event, and not one you write to</p>
                <p class="es-send-muted mt-2 text-sm">
                    Switch on the "Notify me" card and an upcoming public event page offers "Tell me when tickets go on sale", or "Tell
                    me if anything changes" once it is selling. A visitor leaves an email address and
                    nothing else, and hears about that one event only: an email when tickets go on
                    sale, a reminder shortly before it starts, and any change or cancellation notice
                    you send. It is not a subscription to your schedule, no segment can reach it,
                    and it never
                    spends an envelope. The event's Tickets panel shows how many people are waiting.
                </p>
                <p class="es-send-muted mt-3 text-sm">
                    Two more emails run the other way. When you move a one-off event's date, change
                    its venue or join link, or cancel it, Event Schedule offers to send a notice,
                    and it goes only if you confirm: to that list, and to the event's ticket holders
                    if the schedule sends through its own SMTP server. And you are emailed when a
                    booking request lands on your schedule. None of it is a newsletter, and none of
                    it spends an envelope.
                </p>
                <a href="{{ route('marketing.docs.tickets') }}#interest-list" class="es-send-accent mt-4 inline-flex items-center text-sm font-semibold hover:underline">
                    How the interest list works
                    <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. The allowance (02)                                        -->
    <!-- ============================================================ -->
    <section id="meter" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>02</span></div>
                <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The allowance</p>
                <h2 class="es-balance es-send-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Counted by the envelope, <span class="es-send-grad">not the letter</span>.
                </h2>
                <p class="es-send-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    This is the one number on the page worth reading twice. The monthly allowance
                    counts recipients. A newsletter to forty followers spends forty of it.
                </p>
            </div>

            <div class="grid gap-4 lg:grid-cols-5" data-reveal-group="100">
                <!-- The register. Its digits and its bar come from the same figure. -->
                <div class="es-send-card flex flex-col p-6 sm:p-8 lg:col-span-2" data-reveal="panel">
                    <p class="es-send-tag mb-5">Envelopes this month</p>
                    <div class="es-send-reg" role="img" aria-label="{{ $send['recipients'] }} envelopes used this month">
                        @foreach (str_split($register) as $digit)
                            <span class="es-send-digit">{{ $digit }}</span>
                        @endforeach
                    </div>
                    <p class="es-send-muted es-send-num mt-4 text-sm">
                        {{ $send['recipients'] }} of {{ $send['allowance'] }} used
                    </p>
                    <div class="es-send-bar mt-3" aria-hidden="true">
                        <div class="es-send-fill" style="width: {{ $usedPct }}%;"></div>
                    </div>
                    <p class="es-send-muted mt-5 text-sm">
                        One send of {{ $send['recipients'] }} took {{ $send['recipients'] }} off a
                        Pro month. The counter resets at the start of each month.
                    </p>

                    {{-- Each row here is what NewsletterService::send() actually does before
                         it compares the count to the limit: merge the segments, unique() on
                         the lowercased email, drop the unsubscribes, then count. A test send
                         is a recipient row left at status 'test', which sent_count skips. --}}
                    <div class="es-send-rule-t mt-auto pt-5">
                        <p class="es-send-ink mb-1 text-sm font-bold">What spends one</p>
                        <dl class="es-send-split">
                            @foreach ([
                                ['One address on the list', 'One envelope'],
                                ['The same person in two segments', 'Counted once'],
                                ['Somebody who unsubscribed', 'Not counted'],
                                ['A test send to your own address', 'Not counted'],
                            ] as [$cK, $cV])
                                <div class="flex items-baseline justify-between gap-3 py-2">
                                    <dt class="es-send-muted text-sm">{{ $cK }}</dt>
                                    <dd class="es-send-ink shrink-0 text-sm font-semibold">{{ $cV }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                </div>

                <!-- Same allowance, three ways to spend it. -->
                {{-- min-w-0: this holds the allowance table. Without it the grid track
                     sizes to the table min-content and the page scrolls at 390px. --}}
                <div class="min-w-0 lg:col-span-3">
                    <div class="grid gap-4 sm:grid-cols-3">
                        @foreach ($spends as [$sends, $each, $note])
                            <div class="es-send-card es-send-hover flex h-full flex-col p-5" data-reveal>
                                <p class="es-send-accent es-send-num text-2xl font-black">{{ $sends }} &times; {{ $each }} = {{ $sends * $each }}</p>
                                <p class="es-send-muted mt-2 text-sm">{{ $note }}</p>
                            </div>
                        @endforeach
                    </div>

                    <div class="es-send-card mt-4 p-6 sm:p-7" data-reveal>
                        <div class="es-send-wrap">
                            <table class="es-send-table">
                                <caption class="es-send-muted mb-4 text-sm">
                                    Newsletter emails each month, one per recipient, per schedule. Nothing else in the newsletter
                                    builder is gated by plan.
                                </caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Plan</th>
                                        <th scope="col">Recipients</th>
                                        <th scope="col">What that includes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($allowances as [$plan, $cap, $note])
                                        <tr>
                                            <th scope="row">{{ $plan }}</th>
                                            <td class="es-send-num whitespace-nowrap">{{ $cap }}</td>
                                            <td>{{ $note }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-8 text-center" data-reveal>
                <span class="es-send-plan es-send-plan-free">Free</span>
                <span class="es-send-muted ml-2 text-sm">
                    Blocks, templates, segments, scheduling, test sends, open and click tracking and
                    A/B tests are all on the free plan.
                </span>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. The list (03)                                             -->
    <!-- ============================================================ -->
    <section id="list" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-start gap-14 lg:grid-cols-2 lg:gap-16">
                <div>
                    <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>03</span></div>
                    <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The list</p>
                    <h2 class="es-balance es-send-ink mb-6 text-3xl font-black leading-tight tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Addressed to <span class="es-send-grad">people who asked</span>.
                    </h2>
                    <p class="es-send-muted mb-8 max-w-xl text-lg leading-relaxed" data-reveal style="--reveal-delay: 0.15s;">
                        Somebody leaves a name and an email address in the sign-up form on your schedule
                        or event pages, ticks the box at checkout, or presses Follow with an account. The
                        QR code you print opens the same form, and a list you already had can come with
                        you. Ticket buyers are reachable without doing anything at all.
                    </p>

                    <ul class="space-y-4" data-reveal-group="90">
                        @foreach ([
                            ['Confirming sets up an account', 'Somebody who confirms from the sign-up form also gets an account that follows your schedule, with no password until they add one. They are still listed once, as a subscriber.'],
                            ['Combine and it deduplicates', 'Pick more than one segment and they are merged by lowercase email address, so nobody receives two copies of the same newsletter.'],
                            ['Unsubscribes are removed', 'Every message carries a one-click unsubscribe link. Anyone who uses it drops out of every later send for that schedule.'],
                            ['Your team is added too', 'Owners, admins and viewers on the schedule are added to the recipients whichever segment you choose, unless they have unsubscribed, so nobody on the inside is surprised by it.'],
                        ] as [$t, $d])
                            <li class="flex items-start gap-3" data-reveal>
                                <svg aria-hidden="true" class="es-send-accent mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                <span><span class="es-send-ink font-semibold">{{ $t }}</span> <span class="es-send-muted">- {{ $d }}</span></span>
                            </li>
                        @endforeach
                    </ul>

                    <div class="es-send-tint mt-8 p-5" data-reveal>
                        <p class="es-send-ink text-sm font-bold">Who can see the list</p>
                        <p class="es-send-muted mt-2 text-sm">
                            You can see your followers by name and email address on your own followers,
                            segment and stats screens. Your public schedule page never lists them, and
                            neither does an embedded calendar.
                        </p>
                    </div>
                </div>

                <div class="es-bento group relative" data-tilt="3" data-reveal="panel">
                    <div class="es-tilt-inner es-send-card overflow-hidden p-6 sm:p-7">
                        <div class="mb-5 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="es-send-ink text-lg font-bold">Segments</h3>
                            <span class="es-send-muted es-send-num text-xs">reusable, per schedule</span>
                        </div>

                        <div class="space-y-2.5">
                            @foreach ([
                                ['Email subscribers', 'Everyone who confirmed an address on your sign-up form or ticked the box at checkout.', null],
                                ['All followers', 'People who pressed Follow with an account. Subscribers are their own segment, so nobody lands in both.', null],
                                ['Ticket buyers', 'Everyone who started an order or registered, or narrow it to one event. Cancelled, refunded and unfinished orders are included.', null],
                                ['A manual list', 'Typed in, pasted in bulk, or uploaded as a CSV of up to ten thousand rows.', null],
                                ['Sub-schedule buyers', 'People who bought into one strand of your schedule.', null],
                                ['Waitlist', 'People waiting on a full registration or a sold-out ticket. The ticket waitlist itself is a Pro feature.', null],
                            ] as [$segName, $segWhat, $segPlan])
                                <div class="es-send-sub p-3.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="es-send-ink text-sm font-semibold">{{ $segName }}</p>
                                        @if ($segPlan)
                                            <span class="es-send-plan es-send-plan-pro">{{ $segPlan }}</span>
                                        @endif
                                    </div>
                                    <p class="es-send-muted mt-0.5 text-sm">{{ $segWhat }}</p>
                                </div>
                            @endforeach
                        </div>

                        <p class="es-send-muted es-send-rule-t mt-5 pt-4 text-xs">
                            Save a segment once and pick it from a list next time. Imported addresses
                            go into a manual segment, not into your followers, so pick that segment to reach them again.
                        </p>

                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. The letter (04)                                           -->
    <!-- ============================================================ -->
    <section id="letter" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-start gap-14 lg:grid-cols-2 lg:gap-16">
                <div class="order-2 lg:order-1">
                    <div class="es-bento group relative" data-tilt="3" data-reveal="panel">
                        <div class="es-tilt-inner es-send-sheet">
                            <p class="es-send-muted es-send-micro mb-3 font-bold uppercase tracking-[0.18em]">One letter, written once</p>
                            <div class="space-y-2">
                                @foreach ([
                                    ['Profile image', 'Your schedule picture, centred.'],
                                    ['Heading', $send['subject']],
                                    ['Text', 'Markdown, so a link is a link and a list is a list.'],
                                    ['Events', 'Three upcoming dates, pulled in as cards.'],
                                    ['Button', 'See the full calendar'],
                                    ['Social links', 'Website, and wherever else you post.'],
                                ] as [$bName, $bWhat])
                                    {{-- Deliberately NOT the shared .es-ai-field stagger: its
                                         transition-delay grows with the item index, so with six
                                         blocks the last one was still fading in 1.4s after load
                                         for reduced-motion and no-JS visitors, and it measured
                                         mid-fade. The sheet reveals as one panel instead. --}}
                                    <div class="es-send-sub px-3.5 py-2.5">
                                        <p class="es-send-accent es-send-micro font-bold uppercase tracking-[0.14em]">{{ $bName }}</p>
                                        <p class="es-send-ink mt-0.5 text-sm">{{ $bWhat }}</p>
                                    </div>
                                @endforeach
                            </div>
                            <p class="es-send-muted es-send-num mt-4 text-xs">{{ $send['blocks'] }} blocks &middot; template: {{ $send['template'] }}</p>

                            <div class="es-glare" aria-hidden="true"></div>
                            <div class="es-ring-glow" aria-hidden="true"></div>
                        </div>
                    </div>
                </div>

                <div class="order-1 lg:order-2">
                    <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>04</span></div>
                    <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The letter</p>
                    <h2 class="es-balance es-send-ink mb-6 text-3xl font-black leading-tight tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Built from <span class="es-send-grad">fourteen kinds of block</span>.
                    </h2>
                    <p class="es-send-muted mb-8 max-w-xl text-lg leading-relaxed" data-reveal style="--reveal-delay: 0.15s;">
                        Drag them into order, clone one, delete one. The events block reads your
                        upcoming dates, so a monthly digest does not mean retyping the calendar into
                        an email.
                    </p>

                    <div class="mb-8 flex flex-wrap gap-2" data-reveal>
                        @foreach ($blockTypes as $bt)
                            <span class="es-send-chip">{{ $bt }}</span>
                        @endforeach
                    </div>

                    <div class="space-y-3" data-reveal-group="90">
                        @foreach ([
                            ['Five templates to start from', 'Modern, Classic, Minimal, Bold or Compact. Each is a layout of its own, and arrives with colours, a typeface and a button shape to start from.'],
                            ['Then make it yours', 'Background, accent and text colours, six email-safe fonts, rounded or square buttons, events as cards or as a list, and your own footer line.'],
                            ['Save it as your template', 'Keep a finished newsletter as a starting point and the next one begins already dressed.'],
                        ] as [$t, $d])
                            <div class="es-send-card es-send-hover p-4" data-reveal>
                                <p class="es-send-ink text-sm font-bold">{{ $t }}</p>
                                <p class="es-send-muted mt-1 text-sm">{{ $d }}</p>
                            </div>
                        @endforeach
                    </div>

                    <p class="mt-7" data-reveal>
                        <span class="es-send-plan es-send-plan-pro">Pro</span>
                        <span class="es-send-muted ml-2 text-sm">
                            Uploading an image file into a newsletter is on Pro. Pointing the image
                            block at a URL works on any plan.
                        </span>
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 6. The returns (05)                                          -->
    <!-- ============================================================ -->
    <section id="receipt" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>05</span></div>
                <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The returns</p>
                <h2 class="es-balance es-send-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Every envelope <span class="es-send-grad">has a receipt</span>.
                </h2>
                <p class="es-send-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Each recipient gets their own record. Opens and clicks are written to it as they
                    land, which is what turns a send into something you can learn from.
                </p>
            </div>

            <!-- A record, so it is a table. -->
            <div class="es-send-card p-5 sm:p-7" data-reveal="panel">
                <div class="es-send-wrap">
                    <table class="es-send-table">
                        <caption class="es-send-muted mb-4 text-sm">
                            {{ $send['subject'] }} &middot; sortable by name, address, status, opened
                            or clicked, fifty rows to a page. Illustrative names.
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Recipient</th>
                                <th scope="col">Delivered</th>
                                <th scope="col">Opened</th>
                                <th scope="col">Clicked</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($returns as [$rName, $rEmail, $rSent, $rOpened, $rClicked])
                                <tr>
                                    <th scope="row">
                                        {{ $rName }}
                                        <span class="es-send-muted es-send-num block text-xs font-normal">{{ $rEmail }}</span>
                                    </th>
                                    <td class="es-send-num whitespace-nowrap">{{ $rSent }}</td>
                                    <td class="es-send-num whitespace-nowrap">{{ $rOpened ?? 'not yet' }}</td>
                                    <td class="whitespace-nowrap">{{ $rClicked ?? 'no' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row">{{ $totals['delivered'] }} delivered</th>
                                <td class="es-send-num">{{ $totals['delivered'] }}</td>
                                <td class="es-send-num">{{ $totals['opened'] }} ({{ $openPct }}%)</td>
                                <td class="es-send-num">{{ $totals['clickers'] }} ({{ $clickPct }}%)</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="es-send-muted es-send-rule-t mt-4 pt-4 text-xs">
                    Five of {{ $totals['delivered'] }} rows shown. The open and click figures in the
                    last row are computed from the two counts beside them, not written by hand.
                </p>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-3" data-reveal-group="100">
                <div class="es-send-card es-send-hover flex h-full flex-col p-6" data-reveal>
                    <h3 class="es-send-ink mb-2 text-lg font-bold">Which links they used</h3>
                    <p class="es-send-muted mb-4 text-sm">The ten most clicked links in the newsletter, counted across everyone who received it.</p>
                    <div class="es-send-split mt-auto">
                        @foreach ([['/thebasement', 4], ['/tickets/nov-14', 2], ['instagram.com', 1]] as [$linkPath, $linkHits])
                            <div class="flex items-baseline justify-between gap-3 py-2">
                                <span class="es-send-ink es-send-num min-w-0 flex-1 truncate text-xs">{{ $linkPath }}</span>
                                <span class="es-send-accent es-send-num shrink-0 text-xs font-bold">{{ $linkHits }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="es-send-card es-send-hover flex h-full flex-col p-6" data-reveal>
                    <h3 class="es-send-ink mb-2 text-lg font-bold">When they read it</h3>
                    <p class="es-send-muted mb-4 text-sm">Opens and clicks are grouped by day, so you can see how long a send keeps working.</p>
                    <p class="es-send-muted es-send-num mt-auto text-sm">
                        11 on the day it went out, 4 the next day, then 2, then 1.
                    </p>
                </div>

                <div class="es-send-card es-send-hover flex h-full flex-col p-6" data-reveal>
                    <h3 class="es-send-ink mb-2 text-lg font-bold">Test two versions</h3>
                    <p class="es-send-muted mb-4 text-sm">Split the subject line or the content across a sample, then let the better one finish the job.</p>
                    <dl class="es-send-split mt-auto">
                        @foreach ([['Testing', 'Subject line'], ['Sample', '20% of the list'], ['Winner by', 'Open rate'], ['Wait', '4 hours'], ['Then', 'Winner goes to the rest']] as [$abK, $abV])
                            <div class="flex items-baseline justify-between gap-3 py-2">
                                <dt class="es-send-muted text-xs">{{ $abK }}</dt>
                                <dd class="es-send-ink text-xs font-semibold">{{ $abV }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>

            <div class="mt-8 text-center" data-reveal>
                <span class="es-send-muted text-sm">
                    Sample size runs from 5% to 50%, the wait from 1 to 72 hours, and the winner is
                    picked on open rate or click rate. Free plan included.
                </span>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. How a send runs (06, fixed dark band)                     -->
    <!-- ============================================================ -->
    <section id="run" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="es-send-band noise relative overflow-hidden rounded-[2rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-14 max-w-3xl text-center">
                    <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>06</span></div>
                    <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">How a send runs</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Six steps, and <span class="es-send-grad">you are on all of them</span>.
                    </h2>
                </div>

                <div class="grid gap-6 md:grid-cols-3" data-reveal-group="110">
                    @foreach ([
                        ['01', 'Compose', 'Add blocks, drag them into order, write the subject line. Save and come back to it as often as you like.'],
                        ['02', 'Choose the list', 'One segment or several. The count of recipients is shown before you commit to anything.'],
                        ['03', 'Preview and test', 'Open it in the browser, then send a test to yourself and read it in a real inbox first.'],
                        ['04', 'Send or schedule', 'Go now, or set a date and time. A scheduled newsletter can be cancelled up until it leaves.'],
                        ['05', 'It leaves in batches', 'Recipients are queued in batches of fifty, spaced out on the way to the mail server rather than fired in one burst.'],
                        ['06', 'Read the returns', 'Opens, clicks, top links and a per-recipient list, ready to shape whatever you send next.'],
                    ] as [$n, $t, $d])
                        <div class="rounded-lg border border-white/10 bg-white/[0.05] p-7 backdrop-blur-sm" data-reveal="panel">
                            <p class="es-send-lit es-send-num mb-3 text-sm font-bold">{{ $n }}</p>
                            <h3 class="mb-2 text-lg font-bold text-white">{{ $t }}</h3>
                            <p class="es-send-dim text-sm">{{ $d }}</p>
                        </div>
                    @endforeach
                </div>

                <div class="mx-auto mt-10 max-w-3xl rounded-lg border border-white/10 bg-white/[0.05] p-6 text-center" data-reveal>
                    <p class="text-sm font-bold text-white">One thing before your first large send</p>
                    <p class="es-send-dim mt-2 text-sm">
                        On the hosted service, a send to more than fifty people needs either the
                        schedule's own SMTP settings or a verified phone number on the account that
                        sends it. Smaller sends go out without either. It is an anti-spam gate, it
                        happens once, and a selfhosted install does not have it.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7b. Writing it (07)                                          -->
    <!-- ============================================================ -->
    <section id="write" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>07</span></div>
                <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Writing it</p>
                <h2 class="es-balance es-send-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    An event newsletter <span class="es-send-grad">people open</span>.
                </h2>
                <p class="es-send-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The reader wants two things: what is on, and how to go. Everything in a good event
                    newsletter serves one of them, starting with the line they see before they open it.
                </p>
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-5">
                {{-- min-w-0, as in section 02: the table inside must not size the track. --}}
                <div class="min-w-0 lg:col-span-3">
                    <div class="es-send-card p-6 sm:p-7" data-reveal="panel">
                        <h3 class="es-send-ink mb-1 text-lg font-bold">The subject line does the selling</h3>
                        <p class="es-send-muted mb-5 text-sm">
                            A phone shows the start of it and little more, so the important words go first. The
                            preview text is the second line an inbox shows; leave it empty and it is the opening
                            of your first text block, so either write it or make that opening worth reading.
                        </p>
                        <div class="es-send-wrap">
                            <table class="es-send-table">
                                <caption class="sr-only">Weak event newsletter subject lines, better versions, and why</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Instead of</th>
                                        <th scope="col">Write</th>
                                        <th scope="col">Why</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($subjectRows as [$subWeak, $subStrong, $subWhy])
                                        <tr>
                                            <td class="whitespace-nowrap">{{ $subWeak }}</td>
                                            <th scope="row" class="es-send-accent">{{ $subStrong }}</th>
                                            <td>{{ $subWhy }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="es-send-muted es-send-rule-t mt-4 pt-4 text-xs">
                            {month} works in the subject, the preview text, a heading, a text block and a button,
                            in any newsletter. To find out which subject your own list prefers, an A/B test sends
                            two to a sample first, though on a list of a few dozen the difference is mostly noise.
                        </p>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="es-bento group relative" data-tilt="3" data-reveal="panel">
                        <div class="es-tilt-inner es-send-sheet">
                            <p class="es-send-muted es-send-micro mb-3 font-bold uppercase tracking-[0.18em]">A monthly programme, top to bottom</p>
                            <div class="space-y-2">
                                @foreach ($anatomy as [$aName, $aWhat])
                                    <div class="es-send-sub px-3.5 py-2.5">
                                        <p class="es-send-accent es-send-micro font-bold uppercase tracking-[0.14em]">{{ $aName }}</p>
                                        <p class="es-send-ink mt-0.5 text-sm">{{ $aWhat }}</p>
                                    </div>
                                @endforeach
                            </div>
                            <p class="es-send-muted mt-4 text-xs">A new newsletter starts with all of these but the Button, plus a second text block; the profile image, header banner and social links are there when your schedule has them.</p>
                            <div class="es-glare" aria-hidden="true"></div>
                            <div class="es-ring-glow" aria-hidden="true"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-6 grid gap-4 md:grid-cols-3" data-reveal-group="100">
                <div class="es-send-card flex h-full flex-col p-6" data-reveal>
                    <h3 class="es-send-ink mb-2 text-lg font-bold">Lead with one thing</h3>
                    <p class="es-send-muted text-sm">
                        Open on the night you most need to fill, the one with a deadline or the one people
                        will talk about. A newsletter that opens with "Hello and welcome to our November
                        update" spends the only line everybody reads on nothing.
                    </p>
                </div>
                <div class="es-send-card flex h-full flex-col p-6" data-reveal>
                    <h3 class="es-send-ink mb-2 text-lg font-bold">Let the Events block list the rest</h3>
                    <p class="es-send-muted text-sm">
                        Do not type dates and prices into text: the Events block reads them from your schedule,
                        shows Sold Out when a date is gone, and leaves out drafts, unlisted events and anything
                        already over. Pick a window (the next 7 days, the next 30, the rest of the month, the
                        whole of next month) and it is worked out when the newsletter goes, not when you wrote it.
                        Under each name it can add one line: the event's short description, or a custom field
                        your event pages show (Pro).
                    </p>
                </div>
                <div class="es-send-card flex h-full flex-col p-6" data-reveal>
                    <h3 class="es-send-ink mb-2 text-lg font-bold">One button, for one action</h3>
                    <p class="es-send-muted text-sm">
                        Three buttons asking for three things get fewer clicks than one asking for one. Give the
                        Button block to the thing you led with; every event in the list already links to its own
                        page, and the top ten links on the statistics page will show you what people chose.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7c. Who and how often (08)                                   -->
    <!-- ============================================================ -->
    <section id="plan" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>08</span></div>
                <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Who and how often</p>
                <h2 class="es-balance es-send-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Six sends, <span class="es-send-grad">and who gets each</span>.
                </h2>
                <p class="es-send-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Most event lists need the same handful of newsletters a season. Each goes to a different
                    set of people, and choosing the right one is most of what makes a list stay subscribed.
                </p>
            </div>

            <div class="es-send-card p-6 sm:p-7" data-reveal="panel">
                <div class="es-send-wrap">
                    <table class="es-send-table">
                        <caption class="es-send-muted mb-4 text-sm">
                            With no segment ticked, a newsletter goes to everyone: your followers and email
                            subscribers together. Ticket buyers who never signed up are not part of it.
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">The send</th>
                                <th scope="col">Send it to</th>
                                <th scope="col">Worth knowing</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sendPlan as [$spSend, $spTo, $spNote])
                                <tr>
                                    <th scope="row">{{ $spSend }}</th>
                                    <td>{{ $spTo }}</td>
                                    <td>{{ $spNote }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4 grid gap-4 lg:grid-cols-5">
                <div class="es-send-card flex flex-col p-6 sm:p-7 lg:col-span-2" data-reveal="panel">
                    <h3 class="es-send-ink mb-3 text-lg font-bold">A rhythm you can keep</h3>
                    <p class="es-send-muted mb-3 text-sm">
                        Once a month is the cadence most event lists hold for years: a programme on the
                        1st, and an extra send only when there is news, such as tickets on sale, a date close
                        to selling out or a date added. Weekly suits a schedule whose programme changes every
                        week, like a club night or a run of classes.
                    </p>
                    <p class="es-send-muted text-sm">
                        A newsletter can repeat itself every week or every month, on your schedule's clock.
                        Each copy is worked out when it goes, and a copy with no events to list, nobody to
                        send to or no allowance left is skipped, with an email to the owner saying why.
                    </p>
                    <a href="{{ route('marketing.docs.newsletters') }}#repeating" class="es-send-accent mt-auto inline-flex items-center pt-5 text-sm font-semibold hover:underline">
                        Repeating newsletters in the guide
                        <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                    </a>
                </div>

                <div class="es-send-card min-w-0 p-6 sm:p-7 lg:col-span-3" data-reveal="panel">
                    <h3 class="es-send-ink mb-1 text-lg font-bold">What a month of sending needs</h3>
                    <p class="es-send-muted mb-4 text-sm">
                        People on the list, team members included, times sends in the month. A weekly repeat is
                        checked as five sends, because a month can hold five weeks, and one that could never fit
                        is refused when you set it up.
                    </p>
                    <div class="es-send-wrap">
                        <table class="es-send-table">
                            <caption class="sr-only">Newsletter emails a month, one per recipient, for six sending patterns, and the plan each fits</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Who</th>
                                    <th scope="col">List</th>
                                    <th scope="col">Sends</th>
                                    <th scope="col">Emails a month</th>
                                    <th scope="col">Fits</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($budgetRows as [$bWho, $bList, $bRhythm, $bTimes])
                                    <tr>
                                        <th scope="row">{{ $bWho }}</th>
                                        <td class="es-send-num">{{ number_format($bList) }}</td>
                                        <td>{{ $bRhythm }}</td>
                                        <td class="es-send-num whitespace-nowrap">{{ number_format($bList * $bTimes) }}</td>
                                        <td class="es-send-ink font-semibold">{{ $planFits($bList * $bTimes) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="es-send-muted es-send-rule-t mt-4 pt-4 text-xs">
                        Monthly allowances of 10, 100 and 1,000 newsletter emails on Free, Pro and Enterprise, each recipient counting as one. A
                        schedule with its own email settings, and a selfhosted install, has no cap. On
                        eventschedule.com a send to more than 50 people also needs a verified phone number
                        or those email settings.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7d. Reaching the inbox (09)                                  -->
    <!-- ============================================================ -->
    <section id="inbox" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>09</span></div>
                <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Reaching the inbox</p>
                <h2 class="es-balance es-send-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Delivered is not <span class="es-send-grad">the same as read</span>.
                </h2>
                <p class="es-send-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Inboxes sort mail by who sent it, whether the sender is who they say they are, and how
                    earlier mail from them was received. Six habits decide most of that.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="90">
                @foreach ($deliverTips as $tipIndex => [$tipTitle, $tipBody])
                    <div class="es-send-card flex h-full flex-col p-6" data-reveal>
                        <p class="es-send-accent es-send-num mb-3 text-sm font-bold">{{ str_pad($tipIndex + 1, 2, '0', STR_PAD_LEFT) }}</p>
                        <h3 class="es-send-ink mb-2 text-lg font-bold">{{ $tipTitle }}</h3>
                        <p class="es-send-muted text-sm">{{ $tipBody }}</p>
                    </div>
                @endforeach
            </div>

            <div class="es-send-tint mt-6 p-6 sm:p-7" data-reveal>
                <p class="es-send-ink text-sm font-bold">Read the open rate as a floor</p>
                <p class="es-send-muted mt-2 text-sm">
                    Opens are counted by a tracking image, so anyone whose mail app blocks images reads your
                    newsletter and is counted as unopened. Compare one send with the last rather than with a
                    number you read elsewhere, and trust clicks more: a click is somebody who wanted to go.
                </p>
                <a href="{{ route('marketing.docs.creating_schedules') }}#integrations-email" class="es-send-accent mt-4 inline-flex items-center text-sm font-semibold hover:underline">
                    Setting up your own email settings
                    <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. Key features                                              -->
    <!-- ============================================================ -->
    <section class="es-send-rule-t py-20">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 class="es-send-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Related features</h2>
            <div class="space-y-3" data-reveal-group="70">
                <div data-reveal>
                    <x-feature-link-card
                        name="Ticketing"
                        description="Sell tickets with QR check-in and zero platform fees, then write to the buyers"
                        :url="marketing_url('/features/ticketing')"
                        icon-color="sky"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="h-5 w-5 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Calendar Sync"
                        :description="(outlook_sync_enabled() ? 'Two-way sync with Google, Outlook and CalDAV' : 'Two-way sync with Google and CalDAV').', and add-to-calendar links for everyone else'"
                        :url="marketing_url('/features/calendar-sync')"
                        icon-color="blue"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="h-5 w-5 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Recurring Events"
                        description="Set events to repeat on any schedule, then digest them in one email"
                        :url="marketing_url('/features/recurring-events')"
                        icon-color="green"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="h-5 w-5 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Fan Videos"
                        description="Let fans share videos and comments on your events"
                        :url="marketing_url('/features/fan-videos')"
                        icon-color="orange"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="h-5 w-5 text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
            </div>
            <div class="mt-6 text-center">
                <a href="{{ marketing_url('/features') }}" class="es-send-accent inline-flex items-center font-medium hover:underline">
                    See all features
                    <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 9. Keep exploring                                            -->
    <!-- ============================================================ -->
    <section class="es-send-rule-t py-16">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 class="es-send-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Popular with</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3" data-reveal-group="70">
                @foreach ([
                    ['/for-comedians', 'Comedians'],
                    ['/for-bars', 'Bars'],
                    ['/for-venues', 'Venues'],
                ] as [$relHref, $relName])
                    <a href="{{ marketing_url($relHref) }}" data-reveal class="es-send-card es-send-hover group flex items-center justify-between p-5">
                        <div>
                            <div class="es-send-muted text-sm">Event Schedule for</div>
                            <div class="es-send-ink text-lg font-semibold">{{ $relName }}</div>
                        </div>
                        <svg aria-hidden="true" class="es-send-accent h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                    </a>
                @endforeach
            </div>
            <div class="mt-6 text-center">
                <a href="{{ route('marketing.docs.newsletters') }}" class="es-send-accent inline-flex items-center font-medium hover:underline">
                    Read the Newsletters guide
                    <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    <x-marketing.related-pages />

    <!-- ============================================================ -->
    <!-- 10. FAQ                                                      -->
    <!-- ============================================================ -->
    <section id="faq" class="es-send-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-send-die mb-6" data-reveal aria-hidden="true"><span>10</span></div>
                <p class="es-send-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Questions</p>
                <h2 class="es-balance es-send-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Asked <span class="es-send-grad">at the counter</span>.
                </h2>
            </div>

            <div class="space-y-4" data-reveal-group="80">
                @foreach ($faqs as $faq)
                    <details name="faq" data-reveal class="es-send-card group/faq overflow-hidden">
                        <summary class="flex cursor-pointer items-center justify-between gap-4 p-6">
                            <h3 class="es-send-ink text-lg font-semibold">{{ $faq['q'] }}</h3>
                            <svg aria-hidden="true" class="es-send-muted h-5 w-5 shrink-0 transition-transform duration-300 group-open/faq:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </summary>
                        <p class="es-send-muted faq-answer px-6 pb-6">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <x-seo.faq-schema :items="$faqs" />

    <!-- ============================================================ -->
    <!-- 11. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="es-send-band noise relative overflow-hidden rounded-[2rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-25"></div>
                </div>

                <div class="relative z-10">
                    <p class="es-send-tag mb-6">Free to start</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black leading-tight tracking-tight text-white md:text-5xl">
                        Write it. <span class="es-send-grad">Then send it</span>.
                    </h2>
                    <p class="es-send-dim mx-auto mb-10 max-w-xl text-lg sm:text-xl">
                        The builder, the segments and the tracking are free. Ten envelopes a month
                        before you pay for anything, and no newsletter goes out until you send it.
                    </p>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-lg border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="es-send-dim shrink-0 select-none font-mono text-sm sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="es-send-btn group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-lg px-8 py-4 text-lg font-semibold">
                            <span class="relative z-10 flex items-center gap-2">
                                Start for free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="es-send-dim mt-6 text-sm">No credit card required</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Section dot navigation -->
    <nav class="es-dotnav fixed top-1/2 z-40 hidden -translate-y-1/2 lg:block ltr:right-5 rtl:left-5" aria-label="Page sections">
        <ul class="glass flex flex-col items-center gap-1.5 rounded-full px-2 py-3">
            @foreach ($dotSections as [$sectionId, $sectionLabel])
                <li class="relative">
                    <a href="#{{ $sectionId }}" class="es-dot group block rounded-full" aria-label="{{ $sectionLabel }}">
                        <span class="es-dot-pip block h-2 w-2 rounded-full bg-gray-400/60 dark:bg-white/30"></span>
                        <span class="es-send-tip pointer-events-none absolute top-1/2 -translate-y-1/2 whitespace-nowrap rounded-full px-3 py-1 text-xs font-medium opacity-0 shadow-lg transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100 ltr:right-full ltr:mr-3 rtl:left-full rtl:ml-3">{{ $sectionLabel }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    </div>

    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
