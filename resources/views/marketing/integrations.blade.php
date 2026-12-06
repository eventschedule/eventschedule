<x-marketing-layout :hp="true">
    @php
        // Five ports only exist where the operator has set them up, and each reads the same
        // predicate the feature itself does: Outlook sync (an Azure app), web push (OneSignal),
        // the accommodation map (Stay22) and the two wallets. A port that is off is not on the
        // panel, in the register or in any count, and the ports after it close up the numbering.
        // Set here, above the slots, because the meta description is the first place it is read.
        $outlookLive = outlook_sync_enabled();
        $pushLive = \App\Services\Messaging\OneSignalService::isConfigured();
        $stayLive = \App\Services\Promotions\Stay22Service::isEnabled();
        $gWalletLive = \App\Services\Wallet\GoogleWalletService::isConfigured();
        $aWalletLive = \App\Services\Wallet\AppleWalletService::isConfigured();
        $walletLive = $gWalletLive || $aWalletLive;
        $walletTitle = $gWalletLive && $aWalletLive ? 'Google Wallet and Apple Wallet' : ($gWalletLive ? 'Google Wallet' : 'Apple Wallet');
        $walletButtons = $gWalletLive && $aWalletLive
            ? 'Add to Google Wallet and Add to Apple Wallet buttons'
            : 'an Add to '.($gWalletLive ? 'Google' : 'Apple').' Wallet button';

        $portCount = 11 + ($outlookLive ? 1 : 0) + ($pushLive ? 1 : 0) + ($stayLive ? 1 : 0) + ($walletLive ? 1 : 0);
        $portWord = [11 => 'eleven', 12 => 'twelve', 13 => 'thirteen', 14 => 'fourteen', 15 => 'fifteen', 16 => 'sixteen'][$portCount];
        $edgeWord = [2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five'][2 + ($pushLive ? 1 : 0) + ($stayLive ? 1 : 0) + ($walletLive ? 1 : 0)];
        $calendarList = $outlookLive ? 'Google Calendar, Outlook and CalDAV' : 'Google Calendar and CalDAV';
    @endphp

    <x-slot name="title">Event Schedule Integrations: Calendars, Stripe, PayPal, API</x-slot>
    <x-slot name="description">{{ ucfirst($portWord) }} real integrations, each labelled with its direction, trigger and plan: Google Calendar, {{ $outlookLive ? 'Outlook, ' : '' }}CalDAV, Stripe, PayPal, webhooks and more.</x-slot>
    <x-slot name="breadcrumbTitle">Integrations</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule - Integrations"
        :description="'Event Schedule connects directly to the services you already run: two-way calendar sync with '.$calendarList.', payments through your own Stripe, PayPal, Payfast or Razorpay account or Invoice Ninja, refunds sent back through Stripe, PayPal and Razorpay, signed outbound webhooks, a REST API, '.($pushLive ? 'OneSignal web push, ' : '').($walletLive ? $walletTitle.' ticket passes, ' : '').($stayLive ? 'a nearby-accommodation map, ' : '').'Eventbrite import, Facebook and Instagram ad boosting, and event creation over WhatsApp.'" />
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
           For-integrations "The Wire" styles. An integration here is not
           a marketplace tile, it is a WIRE: one end terminated in Event
           Schedule, the other end terminated in a service the reader
           already runs. Both ends are visible, and the label on the port
           says the three things a reader actually needs - which way the
           wire runs, what makes data move along it, and which plan it is
           on. The concept and the feature story are the same sentence:
           there is no broker in the middle, which is exactly why the
           money lands in the reader's own Stripe account, the calendar
           events land on the reader's own CalDAV server, and the webhook
           POSTs to the reader's own URL.

           THE SIGNATURE DEVICE IS A PATCH PANEL, NOT A LOGO WALL. A logo
           wall was the first-wave device and it is the wrong one twice
           over: it invites padding the page with services that are not
           integrated, and it says nothing about direction. The panel is
           a fixed physical object - the graphite bezel renders
           IDENTICALLY with .dark on and off, verified with
           --bands=.es-wire-bezel - so .es-wire-track, .es-wire-dir,
           .es-wire-tag, .es-wire-plan and .es-wire-stub carry bezel
           overrides placed AFTER their .dark rules.

           TWO TRAPS THIS PAGE HAS ALREADY PAID FOR, both invisible to the
           desktop verifier and both about the panel's WIDTH on a phone:
           (1) this block is rendered after the prebuilt bundle, so a
           page-local `display:` beats Tailwind's `hidden` on source
           order - any visibility toggle on an .es-wire-* element must be
           page-local too (see .es-wire-track-cell). (2) .es-wire-dir is
           nowrap, so a whole sentence in it sets the panel's min-content
           and widens the hero grid past the viewport (see
           .es-wire-legend). Measure with min-content, not by eye.

           COLOUR: this page keeps its existing accent family, the signal
           green already in the first-wave block (#10b981 / #34d399), on
           a graphite instrument ground. It reads as a live conductor
           rather than a brand hue, which is the point: green means this
           wire is carrying something. Deliberately NOT the bottle green
           of /for-theaters, the forest of /for-food-trucks, the
           exit-sign state green of /for-nightclubs or the teal of
           /for-djs, and deliberately not the shared brand
           blue-sky-cyan gradient, which is chrome and not a page accent.

           NEVER use text-gray-500 on this page's tinted ground - it
           drops to about 4.2. Use .es-wire-muted (7.42 on #f4f6f7).

           BLADE RULE for this block: no @supports() probes with a "#"
           hex inside, which breaks Blade compilation of every later
           parenthesized directive.
           ============================================================== */

        /* --- Layout and ink helpers that would otherwise be Tailwind
               arbitrary values. The marketing bundle is PREBUILT, so any
               arbitrary-value class that is not already compiled into it
               silently does nothing - which is how a page ends up with
               page-coloured ink on an always-dark band. Every design-critical
               colour and size on this page is a real rule here. --- */
        .es-wire-tall { min-height: calc(86svh - 4rem); }
        .es-wire-split { display: grid; }
        @media (min-width: 1024px) {
            .es-wire-split { grid-template-columns: 1.02fr 1fr; }
        }
        .es-wire-rule { border-color: rgba(16, 20, 24, 0.08); }
        .dark .es-wire-rule { border-color: rgba(231, 234, 238, 0.08); }
        .es-wire-tip { background-color: #ffffff; }
        .dark .es-wire-tip { background-color: #151a1e; }
        /* Ink for text sitting on an always-dark band, in BOTH colour modes. */
        .es-wire-onband { color: #e7eaee; }
        .es-wire-onband-muted { color: #9aa3ad; }

        /* --- Ground and ink --- */
        .es-wire-page { background-color: #f4f6f7; color: #101418; }
        .dark .es-wire-page { background-color: #0a0e10; color: #e7eaee; }
        .es-wire-ink { color: #101418; }
        .dark .es-wire-ink { color: #e7eaee; }
        .es-wire-muted { color: #4a5158; }
        .dark .es-wire-muted { color: #9aa3ad; }
        .es-wire-accent { color: #046c50; }
        .dark .es-wire-accent { color: #34d399; }
        /* Always-lit conductor, for the fixed-dark bezel and bands. */
        .es-wire-lit { color: #34d399; }

        /* --- Screen-printed label type --- */
        .es-wire-mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
        }
        .es-wire-tag {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.26em;
            text-transform: uppercase;
            color: #4a5158;
        }
        .dark .es-wire-tag { color: #9aa3ad; }

        /* --- Cards --- */
        .es-wire-card {
            border: 1px solid rgba(16, 20, 24, 0.12);
            border-radius: 1rem;
            background: #ffffff;
        }
        .dark .es-wire-card {
            border-color: rgba(231, 234, 238, 0.12);
            background: #151a1e;
        }
        /* An unterminated port: hollow on purpose, not merely dimmer. */
        .es-wire-open { border-style: dashed; background: transparent; }
        .dark .es-wire-open { background: transparent; }

        /* --- Fixed-dark band: the wiring cabinet --- */
        .es-wire-band {
            background-color: #0c1114;
            background-image: radial-gradient(120% 100% at 50% 0%, #161d21 0%, #101619 55%, #080b0d 100%);
            box-shadow: inset 0 0 90px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(231, 234, 238, 0.05);
        }
        .es-wire-band .es-wire-card {
            border-color: rgba(231, 234, 238, 0.14);
            background: rgba(231, 234, 238, 0.05);
        }
        .es-wire-band .es-wire-tag { color: #34d399; }
        /* The direction label is muted-on-light by default, which is invisible
           on an always-dark band in LIGHT mode. Measured 2.36 before this rule. */
        .es-wire-band .es-wire-dir { color: #9aa3ad; }
        /* Shared classes that flip with the colour mode inside a fixed band. */
        .es-wire-band .grid-overlay {
            background-image:
                linear-gradient(rgba(231, 234, 238, 0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(231, 234, 238, 0.05) 1px, transparent 1px);
        }
        .es-wire-band .animate-shimmer {
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.15), transparent);
            background-size: 200% 100%;
        }
        .es-wire-band .es-claim:focus-within {
            border-color: rgba(52, 211, 153, 0.75);
            box-shadow: 0 0 0 4px rgba(52, 211, 153, 0.22);
        }

        /* --- The patch panel. A rack face, screen-printed, the same real
               object in light mode and dark mode. --- */
        .es-wire-bezel {
            position: relative;
            border: 1px solid rgba(231, 234, 238, 0.13);
            border-radius: 1.1rem;
            padding: 1.35rem 1.25rem 1.1rem;
            background-color: #12171a;
            background-image:
                linear-gradient(180deg, rgba(255, 255, 255, 0.05), rgba(255, 255, 255, 0) 20%),
                radial-gradient(130% 150% at 50% -25%, #1b2226 0%, #0f1417 58%, #0a0e10 100%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.06),
                inset 0 0 60px rgba(0, 0, 0, 0.55),
                0 26px 52px -30px rgba(0, 0, 0, 0.65);
        }
        .es-wire-screw {
            position: absolute;
            width: 7px;
            height: 7px;
            border-radius: 9999px;
            background: radial-gradient(circle at 35% 30%, rgba(231, 234, 238, 0.35), rgba(231, 234, 238, 0.06) 70%);
            box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.5);
        }
        .es-wire-bar {
            height: 1px;
            background: rgba(231, 234, 238, 0.1);
        }

        /* One port: number, label, conductor, direction, plan. */
        .es-wire-row {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            align-items: center;
            gap: 0.7rem;
            padding: 0.42rem 0;
        }
        .es-wire-port {
            display: grid;
            place-items: center;
            flex: none;
            width: 1.45rem;
            height: 1.45rem;
            border-radius: 9999px;
            border: 1px solid rgba(52, 211, 153, 0.45);
            color: #34d399;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.56rem;
            font-weight: 800;
            letter-spacing: 0.02em;
        }
        /* The same lug on a page card rather than on the graphite bezel: the
           bright conductor green is 1.5:1 on white, so it has to darken. The
           bezel is not an .es-wire-card, so its lugs are untouched. */
        .es-wire-card .es-wire-port { border-color: rgba(4, 108, 80, 0.45); color: #046c50; }
        .dark .es-wire-card .es-wire-port,
        .es-wire-band .es-wire-card .es-wire-port { border-color: rgba(52, 211, 153, 0.45); color: #34d399; }

        .es-wire-cell-dir { flex: none; width: 3.4rem; text-align: end; }
        .es-wire-cell-plan { flex: none; width: 3rem; display: flex; justify-content: flex-end; }
        .es-wire-name {
            color: #e7eaee;
            font-size: 0.8rem;
            font-weight: 600;
            line-height: 1.2;
        }
        .es-wire-sub {
            display: block;
            color: #9aa3ad;
            font-size: 0.64rem;
            font-weight: 400;
            letter-spacing: 0.02em;
        }

        /* The conductor. A pulse travels the way the data actually travels. */
        .es-wire-track {
            display: block;
            position: relative;
            min-width: 34px;
            height: 2px;
            border-radius: 2px;
            overflow: hidden;
            background: rgba(231, 234, 238, 0.14);
        }
        .es-wire-track::after {
            content: "";
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 34%;
            border-radius: 2px;
            background: linear-gradient(90deg, transparent, #34d399, transparent);
            animation: es-wire-run 2.6s linear infinite;
            animation-delay: var(--wd, 0s);
        }
        /* The panel's own conductor column. It CANNOT be Tailwind's `hidden ...
           sm:block`: this page-local block is rendered after the prebuilt
           bundle, so `.es-wire-track { display: block }` wins on source order
           and `hidden` silently does nothing. The result was a panel row whose
           min-content was wider than a phone, which widened the hero grid and
           clipped the headline. Hide it here instead, after that rule. */
        .es-wire-track-cell { display: none; }
        @media (min-width: 640px) {
            .es-wire-track-cell { display: block; width: 4rem; }
        }

        .es-wire-track-in::after { animation-name: es-wire-back; }
        /* An open conductor: dashed and carrying nothing, for the one port on the
           page that is not wired yet. No pulse, so nothing to gate for motion. */
        .es-wire-track-open {
            background: repeating-linear-gradient(90deg, rgba(231, 234, 238, 0.28) 0 4px, transparent 4px 9px);
        }
        .es-wire-track-open::after { display: none; }
        .es-wire-track-both::after {
            animation-name: es-wire-run;
            animation-duration: 3.6s;
            animation-direction: alternate;
            animation-timing-function: ease-in-out;
        }
        @keyframes es-wire-run {
            from { transform: translateX(-115%); }
            to   { transform: translateX(320%); }
        }
        @keyframes es-wire-back {
            from { transform: translateX(320%); }
            to   { transform: translateX(-115%); }
        }

        /* Direction label. Muted in the register, screen-print grey on the panel. */
        .es-wire-dir {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.66rem;
            font-weight: 800;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            white-space: nowrap;
            color: #4a5158;
        }
        .dark .es-wire-dir { color: #9aa3ad; }
        /* The key printed along the bottom of the panel is a whole sentence in
           the direction typeface, and .es-wire-dir is nowrap because a
           two-letter label must never break. Nowrap on the key made the panel's
           min-content ~438px, which widened the hero grid past a phone and
           clipped the headline, so the key opts back out of it. */
        .es-wire-legend { white-space: normal; }

        /* --- Plan pills. Green outline = free on every plan; neutral ink
               outline (.es-wire-plan-pro) = a paid tier, and the label itself
               says which one, Pro or Ent. --- */
        .es-wire-plan {
            display: inline-flex;
            align-items: center;
            flex: none;
            padding: 0.1rem 0.45rem;
            border-radius: 0.25rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            border: 1px solid rgba(4, 108, 80, 0.42);
            color: #046c50;
        }
        .dark .es-wire-plan { border-color: rgba(52, 211, 153, 0.42); color: #34d399; }
        .es-wire-band .es-wire-plan { border-color: rgba(52, 211, 153, 0.42); color: #34d399; }
        .es-wire-plan-pro { border-color: rgba(16, 20, 24, 0.35); color: #101418; }
        .dark .es-wire-plan-pro { border-color: rgba(231, 234, 238, 0.38); color: #e7eaee; }
        .es-wire-band .es-wire-plan-pro { border-color: rgba(231, 234, 238, 0.38); color: #e7eaee; }

        /* Bezel overrides. These come AFTER the .dark rules on purpose: equal
           specificity, later declaration wins, so the panel is the same
           physical object whichever colour mode the reader is in. */
        .es-wire-bezel .es-wire-tag { color: #34d399; }
        .es-wire-bezel .es-wire-dir { color: #9aa3ad; }
        .es-wire-bezel .es-wire-plan { border-color: rgba(52, 211, 153, 0.42); color: #34d399; }
        .es-wire-bezel .es-wire-plan-pro { border-color: rgba(231, 234, 238, 0.38); color: #e7eaee; }

        /* --- A stub: the honest "no port here" marker, mode-aware --- */
        .es-wire-stub {
            display: grid;
            place-items: center;
            flex: none;
            width: 1.45rem;
            height: 1.45rem;
            border-radius: 0.3rem;
            border: 1px dashed rgba(16, 20, 24, 0.3);
            color: #4a5158;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.66rem;
            font-weight: 800;
        }
        .dark .es-wire-stub { border-color: rgba(231, 234, 238, 0.3); color: #9aa3ad; }
        /* AFTER the .dark rule: a stub sitting on the graphite bezel is the same
           object in both colour modes, so it cannot use the light-mode ink. */
        .es-wire-bezel .es-wire-stub { border-color: rgba(231, 234, 238, 0.3); color: #9aa3ad; }

        /* --- The register: a real record, so it is a real table --- */
        .es-wire-scroll { overflow-x: auto; }
        .es-wire-reg {
            width: 100%;
            min-width: 34rem;
            border-collapse: collapse;
            text-align: left;
        }
        .es-wire-reg th,
        .es-wire-reg td {
            padding: 0.7rem 0.8rem 0.7rem 0;
            vertical-align: top;
            border-top: 1px solid rgba(16, 20, 24, 0.09);
        }
        .dark .es-wire-reg th,
        .dark .es-wire-reg td { border-top-color: rgba(231, 234, 238, 0.09); }
        .es-wire-reg thead th { border-top: 0; padding-top: 0; padding-bottom: 0.45rem; }
        /* On a phone the register is a list, not a table scrolled sideways: the sentence that
           says what moves each port is the widest column and was the one cut off. Each row
           becomes the port, its direction and its plan on one line with the sentence under
           them. The head is kept for a screen reader (the roles are said outright in the
           markup, because a table laid out as blocks loses them) and taken off the screen. */
        @media (max-width: 639.98px) {
            .es-wire-scroll { overflow-x: visible; }
            .es-wire-reg { display: block; min-width: 0; }
            .es-wire-reg thead {
                position: absolute;
                width: 1px;
                height: 1px;
                overflow: hidden;
                clip: rect(0, 0, 0, 0);
                white-space: nowrap;
            }
            .es-wire-reg tbody { display: block; }
            .es-wire-reg tbody tr {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto auto;
                align-items: center;
                gap: 0.4rem 0.75rem;
                padding: 0.9rem 0;
                border-top: 1px solid rgba(16, 20, 24, 0.09);
            }
            .dark .es-wire-reg tbody tr { border-top-color: rgba(231, 234, 238, 0.09); }
            .es-wire-reg tbody tr:first-child { border-top: 0; padding-top: 0; }
            .es-wire-reg tbody th,
            .es-wire-reg tbody td { display: block; padding: 0; border-top: 0; }
            .es-wire-reg tbody td:nth-child(3) { grid-column: 1 / -1; grid-row: 2; max-width: none; }
            .es-wire-reg tbody td:nth-child(4) { grid-column: 3; grid-row: 1; }
        }

        /* --- Heat-shrink label, for event types and endpoint paths --- */
        .es-wire-slug {
            display: inline-flex;
            align-items: center;
            padding: 0.16rem 0.45rem;
            border-radius: 0.25rem;
            border: 1px solid rgba(16, 20, 24, 0.14);
            background: rgba(16, 20, 24, 0.04);
            color: #101418;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.68rem;
            white-space: nowrap;
        }
        .dark .es-wire-slug {
            border-color: rgba(231, 234, 238, 0.16);
            background: rgba(231, 234, 238, 0.05);
            color: #e7eaee;
        }
        .es-wire-band .es-wire-slug {
            border-color: rgba(231, 234, 238, 0.16);
            background: rgba(231, 234, 238, 0.05);
            color: #e7eaee;
        }

        /* --- Spec strip: the numbers stamped on the side of the block.
               Stacks on narrow screens; becomes a key/value pair grid from sm. --- */
        .es-wire-spec { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0.1rem 0.9rem; }
        .es-wire-spec-k {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            padding-top: 0.55rem;
            color: #4a5158;
        }
        .dark .es-wire-spec-k { color: #9aa3ad; }
        .es-wire-band .es-wire-spec-k { color: #34d399; }
        .es-wire-spec-v { font-size: 0.83rem; line-height: 1.5; }
        @media (min-width: 640px) {
            .es-wire-spec { grid-template-columns: 8rem minmax(0, 1fr); row-gap: 0.4rem; }
            .es-wire-spec-k { padding-top: 0.15rem; }
        }

        /* --- Section numeral, stamped on a bezel corner --- */
        .es-wire-corner {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.35rem 0.85rem;
            border-radius: 0.3rem;
            border: 1px solid rgba(16, 20, 24, 0.18);
            background: #ffffff;
            color: #101418;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            font-weight: 800;
            letter-spacing: 0.04em;
        }
        .dark .es-wire-corner { border-color: rgba(231, 234, 238, 0.2); background: rgba(231, 234, 238, 0.05); color: #e7eaee; }
        .es-wire-band .es-wire-corner { border-color: rgba(231, 234, 238, 0.2); background: rgba(231, 234, 238, 0.05); color: #e7eaee; }
        .es-wire-corner::before {
            content: "";
            width: 2px;
            align-self: stretch;
            border-radius: 1px;
            background: #046c50;
        }
        .dark .es-wire-corner::before { background: #34d399; }
        .es-wire-band .es-wire-corner::before { background: #34d399; }

        /* --- List items: each fact gets its own short strand --- */
        .es-wire-li { position: relative; padding-inline-start: 0.95rem; }
        .es-wire-li::before {
            content: "";
            position: absolute;
            inset-inline-start: 0;
            top: 0.6em;
            width: 0.5rem;
            height: 2px;
            border-radius: 2px;
            background: #046c50;
        }
        .dark .es-wire-li::before { background: #34d399; }

        /* --- Chips --- */
        .es-wire-chip {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.35rem 0.85rem;
            border-radius: 9999px;
            border: 1px solid rgba(16, 20, 24, 0.16);
            background: rgba(255, 255, 255, 0.7);
            color: #4a5158;
            font-size: 0.76rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }
        .dark .es-wire-chip {
            border-color: rgba(231, 234, 238, 0.16);
            background: rgba(231, 234, 238, 0.05);
            color: #b0b8c0;
        }

        /* --- Links and buttons --- */
        .es-wire-link { color: #046c50; }
        .es-wire-link:hover { color: #101418; }
        .dark .es-wire-link { color: #34d399; }
        .dark .es-wire-link:hover { color: #e7eaee; }

        .es-wire-btn {
            background-color: #046c50;
            box-shadow: 0 18px 36px -14px rgba(4, 108, 80, 0.5);
        }
        .es-wire-btn:hover { background-color: #035a42; box-shadow: 0 22px 44px -14px rgba(4, 108, 80, 0.6); }
        /* Dark mode flips to a light conductor, so the label has to go dark.
           .dark .es-wire-btn outranks the text-white utility on its own. */
        .dark .es-wire-btn { background-color: #34d399; color: #0a0e10; }
        .dark .es-wire-btn:hover { background-color: #6ee7b7; }

        /* --- FAQ / related hover --- */
        .es-wire-hover:hover { border-color: rgba(4, 108, 80, 0.45); }
        .dark .es-wire-hover:hover { border-color: rgba(52, 211, 153, 0.45); }
        .es-wire-hover:hover .es-wire-hover-title,
        .es-wire-hover:hover .es-wire-hover-arrow { color: #046c50; }
        .dark .es-wire-hover:hover .es-wire-hover-title,
        .dark .es-wire-hover:hover .es-wire-hover-arrow { color: #34d399; }

        /* --- Shared-system recolors (brand blue by default) --- */
        .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(4, 108, 80, 0.12), transparent 60%);
        }
        .dark .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(52, 211, 153, 0.1), transparent 60%);
        }
        #es-wire-page .es-glare {
            background: radial-gradient(620px circle at var(--gx, 50%) var(--gy, 50%), rgba(4, 108, 80, 0.09), transparent 45%);
        }
        .dark #es-wire-page .es-glare {
            background: radial-gradient(620px circle at var(--gx, 50%) var(--gy, 50%), rgba(255, 255, 255, 0.08), transparent 45%);
        }
        #es-wire-page .es-ring-glow {
            background: radial-gradient(420px circle at var(--gx, 50%) var(--gy, 50%), rgba(4, 108, 80, 0.6), rgba(52, 211, 153, 0.22) 45%, transparent 70%);
        }
        .es-dot:hover .es-dot-pip { background-color: rgba(4, 108, 80, 0.6); }
        .dark .es-dot:hover .es-dot-pip { background-color: rgba(52, 211, 153, 0.6); }
        .es-dot.is-active .es-dot-pip { background: #046c50; }
        .dark .es-dot.is-active .es-dot-pip { background: #34d399; }

        /* --- Focus rings. No border-radius here: setting it would change the
               element's own shape on focus. Outlines already follow it. --- */
        #es-wire-page a:focus-visible,
        #es-wire-page summary:focus-visible,
        #es-wire-page button:focus-visible {
            outline: 2px solid #046c50;
            outline-offset: 3px;
        }
        .dark #es-wire-page a:focus-visible,
        .dark #es-wire-page summary:focus-visible,
        .dark #es-wire-page button:focus-visible {
            outline-color: #34d399;
        }
        .es-wire-band a:focus-visible,
        .es-wire-band summary:focus-visible,
        .es-wire-band button:focus-visible {
            outline-color: #34d399 !important;
        }

        @media (prefers-reduced-motion: reduce) {
            .es-wire-track::after {
                animation: none !important;
                left: 33%;
                transform: none;
                opacity: 0.55;
            }
        }

        /* On a phone the page's own object (the thing in the hero's second column) sat below
           the first screen, so every page opened on the same pill, headline, paragraph and two
           buttons. A little less air, a headline one step down and a 16px lede bring its top
           into view. Phones only; nothing changes from 640px up. */
        @media (max-width: 639.98px) {
            #top { padding-top: 2.5rem; }
            #top h1 { font-size: 2.125rem; margin-bottom: 1.25rem; }
            #top h1 > :first-child { margin-bottom: 1.25rem; }
            #top h1 + p { font-size: 1rem; line-height: 1.5rem; margin-bottom: 1.5rem; }
            #top div:has(> div > h1) { gap: 2rem; }
        }
    </style>

    @php
        // The ports. Direction is the first thing a reader needs, so it is
        // screen-printed on the panel and repeated in the register below. It is
        // the direction the DATA runs, not the direction the call is made in:
        // CalDAV and Eventbrite arrive by us asking rather than them telling.
        // The numbers are given here, in order, after the ports this install has
        // not set up are left out, and $portNo prints them on the section cards
        // further down; the finale's open port is the next one along.
        $ports = array_values(array_filter([
            ['google',     'Google Calendar',  'two-way sync',        'both', 'Free'],
            $outlookLive ? ['outlook', 'Outlook 365', 'Microsoft Graph', 'both', 'Free'] : null,
            ['caldav',     'CalDAV',           'your own server',     'both', 'Free'],
            ['stripe',     'Stripe',           'checkout + webhook',  'both', 'Pro'],
            ['invoiceninja', 'Invoice Ninja',  'invoice or pay link', 'both', 'Pro'],
            ['paypal',     'PayPal',           'orders v2 + capture', 'both', 'Pro'],
            ['payfast',    'Payfast',          'ZAR checkout + ITN',  'both', 'Pro'],
            ['razorpay',   'Razorpay',         'INR link + webhook',  'both', 'Pro'],
            ['webhooks',   'Webhooks',         'your endpoint',       'out',  'Pro'],
            ['api',        'REST API',         'you call us',         'in',   'Pro'],
            ['eventbrite', 'Eventbrite',       'import on demand',    'in',   'Pro'],
            $pushLive ? ['push', 'Web push', 'OneSignal', 'out', 'Pro'] : null,
            $stayLive ? ['stay22', 'Accommodation', 'Stay22 map', 'out', 'Free'] : null,
            ['meta',       'Meta ads',         'boost a campaign',    'out',  'Pro'],
            ['whatsapp',   'WhatsApp',         'Twilio inbound',      'in',   'Ent'],
            $walletLive ? ['wallet', 'Wallet passes', $gWalletLive && $aWalletLive ? 'Google + Apple' : ($gWalletLive ? 'Google' : 'Apple'), 'out', 'Free'] : null,
        ]));
        $portNo = [];
        foreach ($ports as $portAt => $portRow) {
            $portNo[$portRow[0]] = str_pad((string) ($portAt + 1), 2, '0', STR_PAD_LEFT);
            $ports[$portAt][0] = $portNo[$portRow[0]];
        }

        // The register. Every row is traceable to code: the calendar services,
        // StripeController / TicketController, PayPalGateway, PayfastGateway,
        // RazorpayGateway, SaleRefundService (only the Stripe, PayPal and Razorpay
        // drivers can refund),
        // WebhookService, routes/api.php, OneSignalService, Stay22Service and
        // GoogleWalletService.
        $register = array_values(array_filter([
            [
                'Google Calendar', 'both', 'Free',
                'Saving an event writes it to Google straight away. Google notifies us back through a watch channel, and a sweep every fifteen minutes catches anything the channel missed.',
            ],
            $outlookLive ? [
                'Outlook / Microsoft 365', 'both', 'Free',
                'The same shape over Microsoft Graph, with a change subscription inbound and a delta token so a resync does not re-read the whole calendar. Optional Teams meeting link.',
            ] : null,
            [
                'CalDAV', 'both or one', 'Free',
                'Server URL, username, password. Outbound on save; inbound is polled every fifteen minutes, because CalDAV has no notification standard to subscribe to.',
            ],
            [
                'Stripe', 'out then in', 'Pro',
                'Checkout runs on Stripe. On the hosted platform the charge is created on your own connected account, and the result returns as a signed webhook. A refund from the Sales page goes back out along the same wire, in full or in part. It comes with Pro, which is what lets a ticket carry a price.',
            ],
            [
                'Invoice Ninja', 'out then in', 'Pro',
                'Either an invoice per sale, or a payment link the buyer completes on your Invoice Ninja install. A webhook marks the sale paid when it clears. A refund is only recorded here; you return the money in Invoice Ninja.',
            ],
            [
                'PayPal', 'out then in', 'Pro',
                'The buyer approves on PayPal and the payment is taken by a call we make straight afterwards, so the ticket is issued on their return rather than waiting for a callback. A PayPal event CAN join the multi-event cart, unlike Payfast, because the whole order is taken as one payment, and a refund, full or partial, goes back against that payment. Installments are not supported. A selfhost operator can supply one account for the whole install, which an owner who connected their own keeps overriding.',
            ],
            [
                'Payfast', 'out then in', 'Pro',
                'South African rand only, so it is offered on ZAR events and nowhere else. The buyer pays on Payfast and the sale is confirmed by an ITN callback. A Payfast event cannot join the multi-event cart or use installments, and a refund is made in your Payfast dashboard and only recorded here. A selfhost operator can supply one merchant account for the whole install, which an owner who connected their own keeps overriding.',
            ],
            [
                'Razorpay', 'out then in', 'Pro',
                'Indian rupees (INR) only, so it is offered on INR events and nowhere else. The buyer pays on a Razorpay payment link by UPI, card, netbanking or wallet, and the sale is confirmed on their return, or by a webhook if they never come back. A Razorpay event CAN join the multi-event cart, and a refund, full or partial, goes back through Razorpay. Installments are not supported. A selfhost operator can supply one account for the whole install, which an owner who connected their own keeps overriding.',
            ],
            [
                'Webhooks', 'out', 'Pro',
                'Fourteen event types, POSTed as JSON to your URL with an HMAC-SHA256 signature. Five-second timeout, up to three tries, and every attempt logged. A selfhost left on the sync queue tries once.',
            ],
            [
                'REST API', 'in', 'Pro',
                'Full create, read, update and delete on schedules, sub-schedules, events and sales, plus read endpoints for feedback and fan content. Key in a header.',
            ],
            [
                'Eventbrite import', 'in', 'Pro',
                'Paste an Eventbrite private token, pick from the events it finds, and they arrive with their venues, ticket types and images. You press the button; nothing runs on a timer.',
            ],
            $pushLive ? [
                'Web push', 'out', 'Pro',
                'The notifications you already get by email, repeated as browser and mobile push. Per device, opt-in, and only where the site operator has configured it.',
            ] : null,
            $stayLive ? [
                'Accommodation map', 'out', 'Free',
                'Lodging near the venue on your public event pages, dated from the occurrence being viewed. Nothing is requested until the visitor consents.',
            ] : null,
            [
                'Meta ads', 'out', 'Pro',
                'Your event becomes a Facebook and Instagram campaign: you choose budget, dates, audience and placements. The ads run on the ad account of whoever operates your Event Schedule site.',
            ],
            [
                'WhatsApp', 'in', 'Ent',
                'Message the site\'s WhatsApp number, or send a photo of a flyer, and the event is created and answered with its link. Runs over the operator\'s Twilio account.',
            ],
            $walletLive ? [
                $walletTitle, 'out', 'Free',
                'A buyer taps '.($gWalletLive && $aWalletLive ? 'Add to Google Wallet or Add to Apple Wallet' : 'Add to '.$walletTitle).' and the pass is made at that moment, never while a page or an email is rendering. It carries the ticket\'s own QR code, so it scans at the door like the ticket.'.($gWalletLive && $aWalletLive ? ' Each wallet needs the site operator\'s own account with Google or Apple, so a button appears only for the wallets that are set up.' : ''),
            ] : null,
        ]));

        // Webhook event types, verbatim from Webhook::EVENT_TYPES. The heading below counts them,
        // so adding one there means adding it here too.
        $hookTypes = [
            'sale.created', 'sale.paid', 'sale.refunded', 'sale.cancelled',
            'installment.paid', 'installment.failed',
            'event.created', 'event.updated', 'event.deleted', 'event.cancelled',
            'ticket.scanned', 'ticket.booked', 'ticket.booking_cancelled', 'feedback.submitted',
        ];

        $apiPaths = [
            '/api/schedules', '/api/events', '/api/sales',
            '/api/categories', '/api/feedback', '/api/fan-content',
        ];

        $faqs = [
            [
                'q' => 'Which integrations are free?',
                'a' => 'Two-way calendar sync with Google Calendar'.($outlookLive ? ', Outlook or Microsoft 365' : '').' and any CalDAV server is free on every plan, and so are the iCal and RSS feeds of your schedule'.($stayLive || $walletLive ? ', importing from a link or from Google Calendar, and '.implode(' and ', array_filter([$stayLive ? 'the nearby-accommodation map' : null, $walletLive ? $walletTitle.' passes' : null])).', which the site operator switches on.' : ', and importing from a link or from Google Calendar.').' The five money ports, Stripe, PayPal, Payfast, Razorpay and Invoice Ninja, come with Pro at '.plan_price($proMonthly).' a month, which is what lets a ticket or an appointment booking carry a price; free registration and zero-price tickets need no gateway. There are zero platform fees on every plan either way. Pro adds webhooks, the REST API, '.($pushLive ? 'web push, ' : '').'Eventbrite import and ad boosting alongside them. Creating events over WhatsApp is the one Enterprise port, at '.plan_price($entMonthly).', and Feeds, which read another site\'s events about once an hour, are Enterprise on eventschedule.com too. Selfhosted installs resolve to the top tier, so every port is on from the first boot.',
            ],
            [
                'q' => 'Is the calendar sync really two-way?',
                'a' => 'Yes, and you choose the direction per schedule: import only, export only, or both. Outbound happens when you save an event. Inbound arrives through a Google watch channel'.($outlookLive ? ' or a Microsoft Graph change subscription' : '').', backed up by a sweep every fifteen minutes. CalDAV inbound is polled only, because CalDAV has no notification standard to subscribe to.',
            ],
            [
                'q' => 'Where does the ticket money actually go?',
                'a' => 'Into an account you own. With Stripe on the hosted platform the charge is created on your own connected account, so payouts land on your Stripe schedule and you pay Stripe its processing fee and nothing else; a selfhosted install uses your own Stripe keys directly. PayPal, Payfast and Razorpay pay into the account you connect, and Invoice Ninja into the gateway behind your Invoice Ninja company. Event Schedule takes zero platform fees on any of them.',
            ],
            [
                'q' => 'Can I refund through an integration?',
                'a' => 'Through three of them, on Pro. A Stripe, PayPal or Razorpay sale is refunded from the Sales page, in full or in part, and the money goes back through the provider before the sale changes; a partial refund leaves the sale paid and its tickets valid. For Payfast, Invoice Ninja, a payment link or cash, the Sales page offers Mark as Refunded instead, which records the refund without moving money, so you return it wherever it was paid.',
            ],
            [
                'q' => 'Can I connect a tool that is not on this page?',
                'a' => 'That is what the terminal block is for. A webhook POSTs to any URL you own on fourteen event types, signed with HMAC-SHA256 so you can verify it came from us, and the REST API lets your own code read and write schedules, events and sales with a key in an X-API-Key header. There is no Zapier or Make app; those two ports are the general-purpose route, and both are on the Pro plan.',
            ],
            [
                'q' => 'Do you integrate with Zoom, YouTube or Twitch?',
                'a' => 'No, and it is worth being plain about it. An online event carries one link field: mark the event as online and paste the URL to wherever you are streaming.'.($outlookLive ? ' The one place that field gets filled in for you is Outlook, where turning on Teams meetings writes the join link into it for events that have no venue.' : ''),
            ],
            [
                'q' => 'What happens if I delete an event in my calendar?',
                'a' => 'You decide, per schedule. An event deleted in the calendar you import from can be kept in Event Schedule, marked as cancelled so it is hidden but reversible, or deleted outright. Events that have ticket sales or a running ad boost are hidden instead of deleted, so a stray drag in a calendar app cannot take a sold show with it.',
            ],
            [
                'q' => 'Which Event Schedule integration should I set up first?',
                'a' => 'The one at the start of your events. If they already live in your '.($outlookLive ? 'Google, Outlook or CalDAV' : 'Google or CalDAV').' calendar, connect that calendar first: it is free and it fills your schedule. If you sell tickets, connect Stripe (or PayPal, Payfast or Razorpay where those fit your currency) next, because that is where the money lands, and a priced ticket needs Pro. On eventschedule.com, fill in Email Settings after that, so confirmations come from your own address and you can email buyers about a change. Webhooks and the API come last, once you know what your own systems need to hear.',
            ],
            [
                'q' => 'Can Event Schedule import events from another website automatically?',
                'a' => 'Yes, in three ways. A Feed reads a calendar address (.ics or webcal), an RSS, Atom or JSON feed, or a page that lists events, about once an hour, and publishes new events or holds them as drafts for you; it is Enterprise on eventschedule.com and included when you selfhost. Import from a link reads the same kinds of address once, when you ask, on every plan, and publishes what it adds. A curator schedule can also name event and venue schedules on Event Schedule as event sources, and everything they publish is listed on it automatically, free.',
            ],
            [
                'q' => 'Can people subscribe to my schedule in their own calendar app?',
                'a' => 'Yes, on every plan and with no account needed. Each schedule has an iCal feed address that Google Calendar, Apple Calendar and Outlook can subscribe to, and an RSS feed for readers. A subscribed calendar re-reads the address on its own, so a date you move reaches it without anybody doing anything. Recurring events are listed date by date for the next 90 days. Visitors are offered the iCal feed in the Add to Calendar menu of an event that is not selling tickets or taking registrations, and you can copy both addresses from Edit Schedule, Integrations, Calendar text and feeds.',
            ],
        ];

        // Where to start, by what the reader runs. Every line is checked against the user guide
        // and docs/FEATURES.md: calendar reads arrive as drafts (creating-schedules#publish-on-arrival),
        // event sources are a curator's (FEATURES "Curator event sources"), Feeds are Enterprise on
        // hosted (EventFeed::allowedFor()), Invoice Ninja is the one gateway appointments cannot use
        // (InvoiceNinjaGateway::supportsAppointments()), webhooks and keys live on the ACCOUNT.
        $startCards = [
            [
                'You perform', 'A band, a comedian, a DJ, a speaker',
                [
                    ['First', ($outlookLive ? 'Google Calendar or Outlook' : 'Google Calendar').', both ways. The gigs already in your phone come in as drafts you publish, or straight onto your page once you turn on Publish new events automatically. Use a calendar that holds gigs only.'],
                    ['Then', 'Give fans your schedule\'s iCal feed address, so their own calendar follows yours and a moved date updates itself.'],
                    ['Plan', 'Free. Selling your own shows at a price, and the payment ports that take the money, come with Pro.'],
                ],
                '/google-calendar', 'Google Calendar sync',
            ],
            [
                'You run a venue', 'Selling tickets to your own nights',
                [
                    ['First', 'Stripe, or PayPal. The charge lands in your own account. The payment ports come with Pro, which is what lets a ticket carry a price.'],
                    ['Then', 'Calendar sync out to the calendar your staff already read, so the bar and the door see the same nights the public does.'],
                    ['Hosted', 'On eventschedule.com, fill in Email Settings, so confirmations come from your own address and you can email buyers when a night moves.'],
                ],
                '/stripe', 'Selling tickets with Stripe',
            ],
            [
                'You curate', 'A community or city calendar',
                [
                    ['First', 'Event sources: name the event and venue schedules you list, and everything they publish lands on yours automatically. Free.'],
                    ['Then', 'Import from a link for a calendar file or an events page you only need once. Free, and what you tick is published.'],
                    ['Later', 'Feeds, for somebody else\'s list read about once an hour, with new events published or held as drafts. Enterprise on eventschedule.com.'],
                ],
                '/for-curators', 'Event Schedule for curators',
            ],
            [
                'You teach by appointment', 'Lessons, coaching, consultations',
                [
                    ['First', 'Calendar sync in from the calendar you live in. Events synced in close the booking slots they overlap; an entry your calendar marks private is not pulled in, so it closes nothing.'],
                    ['Then', 'A payment port for paid sessions, any of them except Invoice Ninja, which comes with Pro. One free appointment type is on Free; a price on a type is Pro.'],
                    ['Plan', 'Free to start, Pro for paid or extra types.'],
                ],
                '/features/appointments', 'Appointment booking',
            ],
            [
                'You bill or sell abroad', 'Invoices, rand or rupees',
                [
                    ['First', 'Invoice Ninja when the buyer is an organisation that needs an invoice rather than a receipt.'],
                    ['Or', 'Payfast for events priced in South African rand, Razorpay for Indian rupees, with UPI, cards, netbanking and wallets.'],
                    ['Plan', 'Pro. The payment ports come with paid ticket selling.'],
                ],
                '/invoiceninja', 'Invoice Ninja invoicing',
            ],
            [
                'You run your own systems', 'A CRM, a spreadsheet, a members database',
                [
                    ['First', 'Webhooks, so your own code hears about every sale, refund, scan and change as it happens, signed so you can prove it came from us.'],
                    ['Then', 'The REST API, to create events from your system and read sales back to reconcile anything a webhook missed.'],
                    ['Plan', 'Pro. Both belong to your account, under Settings, Developers, not to one schedule.'],
                ],
                '/docs/developer/webhooks', 'Webhook reference',
            ],
        ];

        // One ticketed night through every wire, in the order things happen. Webhook names are
        // Webhook::EVENT_TYPES; a draft sends nothing (docs/developer/webhooks#drafts); change emails
        // to buyers need Email Settings on hosted (docs/creating-events#notify-attendees).
        $nightSteps = [
            ['Planning', 'You make the event here, or it arrives: from your own calendar by sync, from another site by a feed, from Eventbrite by import. A draft goes nowhere. Publishing it writes it to every calendar you connected and sends event.created to your webhooks.'],
            ['On sale', 'A buyer pays on Stripe\'s page or approves on PayPal, and the money settles in your account. Your endpoint hears sale.created when the order is made and sale.paid when the payment is confirmed.'],
            ['A minute later', 'The buyer\'s confirmation carries the QR code'.($walletLive ? ', with '.($gWalletLive && $aWalletLive ? 'Add to Google Wallet and Add to Apple Wallet' : 'Add to '.$walletTitle).' beneath it' : '').'. On eventschedule.com it comes from your own address once Email Settings are filled in.'],
            ['A change', 'Move the start time and save. Every connected calendar is updated and your endpoint hears event.updated. Saving asks whether to notify attendees; on eventschedule.com, emailing buyers and registrants needs the schedule\'s Email Settings.'],
            ['A refund', 'Refund from the Sales page and the money goes back through Stripe, PayPal or Razorpay before the sale changes, and your endpoint hears sale.refunded. For any other method you return the money yourself and mark it refunded.'],
            ['At the door', 'Any phone with a browser scans the QR code'.($walletLive ? ', wallet pass or not,' : '').' and each admitted ticket sends ticket.scanned, so a live count can appear somewhere of your own.'],
            ['The morning after', 'Feedback requests go out if you switched them on (Pro, and on eventschedule.com with Email Settings filled in), and each answer arrives as feedback.submitted. The sales CSV export (Pro) carries the answers to your checkout questions to whoever does the books.'],
        ];

        $wireMistakes = [
            ['Every event twice', 'A calendar that is synced with your schedule and also subscribed to its iCal feed shows each event twice, one entry from each. Give your own calendar the sync and everybody else the feed.'],
            ['Publishing your whole diary', 'Events read from a calendar arrive as drafts, and that is a safety catch. Turn on Publish new events automatically only for a calendar that holds public events alone, or every entry that is not marked private becomes a public event.'],
            ['A webhook that works before it answers', 'Event Schedule waits five seconds for a 2xx. A handler that writes to a spreadsheet first can time out, be retried, and record one sale twice. Answer at once, queue the work, and key each delivery on data.id together with the event type.'],
            ['Building a priced event on Free', 'It is easy to set up the whole event and only then learn that a ticket with a price, and the payment ports that collect it, come with Pro. If the event is free, it needs neither: free registration and zero-price tickets need no payment port at all.'],
        ];

        $dotSections = [
            ['top', 'The panel'],
            ['direction', 'Direction'],
            ['register', 'The register'],
            ['start', 'Where to start'],
            ['night', 'One night, every wire'],
            ['calendars', 'Calendar ports'],
            ['money', 'Money ports'],
            ['block', 'Terminal block'],
            ['edges', 'Operator ports'],
            ['partners', 'Partner apps'],
            ['open', 'Not wired'],
            ['faq', 'Questions'],
            ['claim', 'Wire it up'],
        ];
    @endphp

    <div id="es-wire-page" class="es-wire-page">

    <!-- ============================================================ -->
    <!-- 1. Hero: the patch panel                                     -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero noise relative es-wire-tall flex scroll-mt-24 items-center overflow-hidden py-16">
        <div class="absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 30% 30%, rgba(4, 108, 80, 0.18), rgba(4, 108, 80, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 70% 40%, rgba(52, 211, 153, 0.13), rgba(52, 211, 153, 0) 65%);"></div>
            <div class="es-spot absolute inset-0"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:60px_60px] [mask-image:radial-gradient(ellipse_75%_65%_at_50%_40%,black_25%,transparent_75%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="es-wire-split grid items-center gap-14">
                <div>
                    <h1 class="es-balance es-wire-ink mb-8 text-[2.4rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="es-fade-up es-d-1 glass inline-flex items-center gap-3 rounded-full px-5 py-2.5 mb-8">
                            <svg aria-hidden="true" class="es-wire-accent h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                            </svg>
                            <span class="es-wire-muted text-sm font-medium tracking-wide">{{ ucfirst($portWord) }} Event Schedule integrations</span>
                        </x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">No middle layer.</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line">Just <span class="es-wire-accent">wires.</span></span></span>
                    </h1>

                    <p class="es-fade-up es-d-2 es-wire-muted mb-8 max-w-xl text-lg sm:text-xl">
                        Every Event Schedule integration talks straight to the services you already run: your calendar or your own CalDAV server, your own Stripe or PayPal account, your own endpoint. {{ ucfirst($portWord) }} ports, each labelled with which way it runs, what makes data move, and which plan it is on.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col items-start gap-4 sm:flex-row sm:flex-wrap">
                        <a href="#register" class="glass group inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-2xl px-7 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
                            Read the wiring register
                            <svg aria-hidden="true" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                        </a>
                        <a href="{{ app_url('/sign_up') }}" class="es-wire-btn group inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-2xl px-8 py-4 text-lg font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            Start for free
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- The panel. A fixed physical object: identical in both colour modes. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="es-wire-bezel">
                        <span class="es-wire-screw" style="top: 0.55rem; left: 0.55rem;" aria-hidden="true"></span>
                        <span class="es-wire-screw" style="top: 0.55rem; right: 0.55rem;" aria-hidden="true"></span>
                        <span class="es-wire-screw" style="bottom: 0.55rem; left: 0.55rem;" aria-hidden="true"></span>
                        <span class="es-wire-screw" style="bottom: 0.55rem; right: 0.55rem;" aria-hidden="true"></span>

                        <div class="mb-2 flex items-baseline justify-between gap-3 px-1">
                            <p class="es-wire-tag">Integration panel</p>
                            <p class="es-wire-dir">{{ $portCount }} ports</p>
                        </div>
                        <div class="es-wire-bar mb-1.5" aria-hidden="true"></div>

                        <div class="px-1">
                            @foreach ($ports as $portIndex => [$num, $portName, $portSub, $portDir, $portPlan])
                                <div class="es-wire-row">
                                    <span class="es-wire-port" aria-hidden="true">{{ $num }}</span>
                                    <span class="min-w-0">
                                        <span class="es-wire-name">{{ $portName }}</span>
                                        <span class="es-wire-sub es-wire-mono">{{ $portSub }}</span>
                                    </span>
                                    <span class="flex items-center gap-2.5">
                                        <span class="es-wire-track @if ($portDir === 'in') es-wire-track-in @endif @if ($portDir === 'both') es-wire-track-both @endif es-wire-track-cell" style="--wd: {{ $portIndex * 0.22 }}s;" aria-hidden="true"></span>
                                        <span class="es-wire-dir es-wire-cell-dir">{{ $portDir }}</span>
                                        <span class="es-wire-cell-plan"><span class="es-wire-plan @if ($portPlan !== 'Free') es-wire-plan-pro @endif">{{ $portPlan }}</span></span>
                                    </span>
                                </div>
                            @endforeach
                        </div>

                        <div class="es-wire-bar mb-2 mt-1.5" aria-hidden="true"></div>
                        <p class="es-wire-dir es-wire-legend px-1">out = data leaves here &middot; in = data arrives here</p>
                    </div>
                </div>
            </div>

            <!-- What is on the other end of the wires -->
            <div class="es-fade-up es-d-4 mx-auto mt-14 max-w-3xl">
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($chipCopy = 0; $chipCopy < 2; $chipCopy++)
                                @foreach (array_filter(['Google Calendar', $outlookLive ? 'Outlook' : null, $outlookLive ? 'Microsoft 365' : null, 'Nextcloud', 'Radicale', 'Fastmail', 'Baikal', 'Stripe', 'PayPal', 'Payfast', 'Razorpay', 'Invoice Ninja', $gWalletLive ? 'Google Wallet' : null, $aWalletLive ? 'Apple Wallet' : null, 'Eventbrite', 'Facebook', 'Instagram', 'WhatsApp', 'Your endpoint']) as $chip)
                                    <span @if ($chipCopy === 1) aria-hidden="true" @endif class="es-wire-chip">{{ $chip }}</span>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. Direction (fixed-dark band)                               -->
    <!-- ============================================================ -->
    <section id="direction" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="es-wire-band noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>02</span></div>
                    <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Direction</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        A wire has a direction. <span class="es-wire-lit">So does every port here.</span>
                    </h2>
                    <p class="mt-5 text-lg es-wire-onband-muted" data-reveal style="--reveal-delay: 0.15s;">
                        Almost every integration question is really a direction question. So this is the first thing the labels tell you.
                    </p>
                </div>

                <div class="grid gap-6 md:grid-cols-3" data-reveal-group="110">
                    <div class="es-wire-card p-6" data-reveal="panel">
                        <div class="mb-4 flex items-center gap-3">
                            <span class="es-wire-track block w-full" aria-hidden="true"></span>
                            <span class="es-wire-dir">out</span>
                        </div>
                        <h3 class="mb-2 text-lg font-bold es-wire-onband">Data leaves here</h3>
                        <p class="text-sm es-wire-onband-muted">Saving an event is the trigger, not a timer: that save is what pushes it to the calendars you have connected and POSTs it to your webhook URL. Nothing waits for a nightly batch.</p>
                    </div>
                    <div class="es-wire-card p-6" data-reveal="panel">
                        <div class="mb-4 flex items-center gap-3">
                            <span class="es-wire-track es-wire-track-in block w-full" aria-hidden="true"></span>
                            <span class="es-wire-dir">in</span>
                        </div>
                        <h3 class="mb-2 text-lg font-bold es-wire-onband">Data arrives here</h3>
                        <p class="text-sm es-wire-onband-muted">{{ $outlookLive ? 'Google and Microsoft tell us' : 'Google tells us' }} when something changed; Stripe, Invoice Ninja, Payfast and Twilio report the same way. Where a service cannot tell us, we ask: CalDAV on a timer, Eventbrite when you press import. PayPal and Razorpay are asked on purpose, because the payment is confirmed by our own call when the buyer comes back. The REST API is inbound too, with your code doing the calling.</p>
                    </div>
                    <div class="es-wire-card p-6" data-reveal="panel">
                        <div class="mb-4 flex items-center gap-3">
                            <span class="es-wire-track es-wire-track-both block w-full" aria-hidden="true"></span>
                            <span class="es-wire-dir">both</span>
                        </div>
                        <h3 class="mb-2 text-lg font-bold es-wire-onband">Two-way</h3>
                        <p class="text-sm es-wire-onband-muted">Both of those on one port, with the loop guarded at each end so an edit that arrived from a calendar is not immediately pushed back out to it.</p>
                    </div>
                </div>

                <p class="mx-auto mt-10 max-w-2xl text-center es-wire-onband-muted" data-reveal>
                    One honest difference: CalDAV has no notification standard, so its inbound leg is polled every fifteen minutes rather than pushed. Worth knowing before you pick a server.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. The register: a real record, so a real table               -->
    <!-- ============================================================ -->
    <section id="register" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>03</span></div>
                <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The register</p>
                <h2 class="es-balance es-wire-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    {{ ucfirst($portWord) }} ports, <span class="es-wire-accent">written down.</span>
                </h2>
                <p class="es-wire-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Every one of them is on this page in full: the direction it runs, what makes data move along it, and the plan it is on. No marketplace, no logos we merely admire, and the gaps people hit are spelled out further down rather than left for you to find.
                </p>
            </div>

            <div class="es-wire-card p-5 sm:p-7" data-reveal="panel">
                <div class="es-wire-scroll">
                    <table class="es-wire-reg" role="table">
                        <caption class="sr-only">The {{ $portWord }} Event Schedule integration ports, with the direction each one runs, what makes data move along it, and the plan it is on</caption>
                        <thead role="rowgroup">
                            <tr class="es-wire-tag" role="row">
                                <th scope="col" role="columnheader" class="font-bold">Port</th>
                                <th scope="col" role="columnheader" class="font-bold">Wire</th>
                                <th scope="col" role="columnheader" class="font-bold">What moves it</th>
                                <th scope="col" role="columnheader" class="font-bold">Plan</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach ($register as [$regName, $regDir, $regPlan, $regWhat])
                                <tr role="row">
                                    <th scope="row" role="rowheader" class="es-wire-ink text-sm font-bold">{{ $regName }}</th>
                                    <td role="cell" class="es-wire-dir">{{ $regDir }}</td>
                                    <td role="cell" class="es-wire-muted max-w-md text-sm">{{ $regWhat }}</td>
                                    <td role="cell"><span class="es-wire-plan @if ($regPlan !== 'Free') es-wire-plan-pro @endif">{{ $regPlan }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="es-wire-muted mt-5 text-xs">
                    Selfhosted installs resolve to the top tier, so every port above is on from the first boot. On the hosted platform, Pro is {{ plan_price($proMonthly) }} a month and Enterprise, which the WhatsApp port needs, is {{ plan_price($entMonthly) }}.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. Where to start: which port first, by what you run          -->
    <!-- ============================================================ -->
    <section id="start" class="scroll-mt-24 es-wire-rule border-t py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>04</span></div>
                <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Where to start</p>
                <h2 class="es-balance es-wire-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    You will not need all {{ $portWord }}. <span class="es-wire-accent">Start where your events start.</span>
                </h2>
                <p class="es-wire-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The order matters more than the count. Wire the place your events already come from first, then the place the money goes, then whatever has to hear about it. Here is that order for six kinds of organizer.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="90">
                @foreach ($startCards as [$startWho, $startSub, $startRows, $startPath, $startLink])
                    <div class="es-wire-card flex flex-col p-7" data-reveal="panel">
                        <p class="es-wire-tag mb-3">{{ $startSub }}</p>
                        <h3 class="es-wire-ink mb-4 text-xl font-bold">{{ $startWho }}</h3>
                        <div class="es-wire-spec mb-5">
                            @foreach ($startRows as [$startKey, $startText])
                                <span class="es-wire-spec-k">{{ $startKey }}</span>
                                <span class="es-wire-spec-v es-wire-muted">{{ $startText }}</span>
                            @endforeach
                        </div>
                        <a href="{{ marketing_url($startPath) }}" class="es-wire-link mt-auto inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                            {{ $startLink }}
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="mx-auto mt-16 mb-8 max-w-3xl text-center">
                <p class="es-wire-tag mb-4" data-reveal>What each plan wires</p>
                <h3 class="es-balance es-wire-ink text-2xl font-black tracking-tight md:text-3xl" data-reveal style="--reveal-delay: 0.05s;">
                    The calendars are free. <span class="es-wire-accent">The money and the code are Pro.</span>
                </h3>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3" data-reveal-group="100">
                <div class="es-wire-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-plan">Free</span>
                        <span class="es-wire-dir">{{ plan_price(0) }}</span>
                    </div>
                    <ul class="es-wire-muted space-y-2 text-sm">
                        <li class="es-wire-li">Two-way sync with {{ $outlookLive ? 'Google Calendar, Outlook' : 'Google Calendar' }} and any CalDAV server</li>
                        <li class="es-wire-li">Your schedule's iCal and RSS feeds, for anybody to subscribe to</li>
                        <li class="es-wire-li">Import from a link or from Google Calendar, and a curator's event sources</li>
                        <li class="es-wire-li">Email Settings on eventschedule.com, to send from your own address</li>
                        <li class="es-wire-li">Free registration and zero-price tickets, which need no payment port</li>
                        @if ($walletLive || $stayLive)
                            <li class="es-wire-li">{{ ucfirst(implode(' and ', array_filter([$walletLive ? 'wallet passes' : null, $stayLive ? 'the accommodation map' : null]))) }}, where the site operator has set {{ $walletLive && $stayLive ? 'them' : 'it' }} up</li>
                        @endif
                    </ul>
                </div>
                <div class="es-wire-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                        <span class="es-wire-dir">{{ plan_price($proMonthly) }} / month</span>
                    </div>
                    <ul class="es-wire-muted space-y-2 text-sm">
                        <li class="es-wire-li">A price on a ticket through Stripe, PayPal, Payfast, Razorpay or Invoice Ninja, or on an appointment through any of them but Invoice Ninja</li>
                        <li class="es-wire-li">Refunds sent back through Stripe, PayPal and Razorpay</li>
                        <li class="es-wire-li">Webhooks, the REST API and the Appointment API</li>
                        <li class="es-wire-li">Eventbrite import{{ $pushLive ? ' and web push' : '' }}</li>
                        <li class="es-wire-li">Boosting an event on Facebook and Instagram</li>
                    </ul>
                </div>
                <div class="es-wire-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-plan es-wire-plan-pro">Ent</span>
                        <span class="es-wire-dir">{{ plan_price($entMonthly) }} / month</span>
                    </div>
                    <ul class="es-wire-muted space-y-2 text-sm">
                        <li class="es-wire-li">Everything in Pro</li>
                        <li class="es-wire-li">Feeds: another site's calendar, RSS, Atom or JSON feed, or events page, read about once an hour</li>
                        <li class="es-wire-li">Creating events by sending a WhatsApp message or a photo of a flyer</li>
                    </ul>
                    <p class="es-wire-muted mt-auto pt-5 text-sm">Selfhosted, every line on all three cards is on from the first boot, and the operator keys are yours to add.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. One ticketed night, through every wire (fixed-dark band)   -->
    <!-- ============================================================ -->
    <section id="night" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="es-wire-band noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>05</span></div>
                    <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">How the wires fit together</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        One ticketed night, <span class="es-wire-lit">through every wire.</span>
                    </h2>
                    <p class="mt-5 text-lg es-wire-onband-muted" data-reveal style="--reveal-delay: 0.15s;">
                        Integrations are easier to choose when you can see what each one carries on an ordinary night. Here is one show, from the day it is planned to the morning after, with the wire that moves at each step and the webhook your own code would hear.
                    </p>
                </div>

                <div class="es-wire-card p-6 sm:p-8" data-reveal="panel">
                    <div class="es-wire-spec">
                        @foreach ($nightSteps as [$nightWhen, $nightWhat])
                            <span class="es-wire-spec-k">{{ $nightWhen }}</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">{{ $nightWhat }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="mx-auto mt-14 mb-8 max-w-3xl text-center">
                    <p class="es-wire-tag mb-4" data-reveal>Four wiring mistakes</p>
                    <h3 class="es-balance text-2xl font-black tracking-tight text-white md:text-3xl" data-reveal style="--reveal-delay: 0.05s;">
                        What goes wrong when the wires <span class="es-wire-lit">meet.</span>
                    </h3>
                </div>

                <div class="grid gap-4 md:grid-cols-2" data-reveal-group="100">
                    @foreach ($wireMistakes as [$mistakeTitle, $mistakeText])
                        <div class="es-wire-card p-6" data-reveal="panel">
                            <h4 class="mb-2 text-lg font-bold es-wire-onband">{{ $mistakeTitle }}</h4>
                            <p class="text-sm es-wire-onband-muted">{{ $mistakeText }}</p>
                        </div>
                    @endforeach
                </div>

                <p class="mx-auto mt-10 max-w-2xl text-center es-wire-onband-muted" data-reveal>
                    The <a href="{{ route('marketing.docs.developer.webhooks') }}#best-practices" class="es-wire-lit font-semibold hover:underline">webhook best practices</a> and the <a href="{{ route('marketing.docs.creating_schedules') }}#integrations" class="es-wire-lit font-semibold hover:underline">Integrations tab in the user guide</a> go further into each of these.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 6. Calendar ports                                            -->
    <!-- ============================================================ -->
    <section id="calendars" class="scroll-mt-24 es-wire-rule border-y py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>06</span></div>
                <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Calendar ports</p>
                <h2 class="es-balance es-wire-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Your calendar, or <span class="es-wire-accent">your own server.</span>
                </h2>
                <p class="es-wire-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    {{ $outlookLive ? 'Three ports' : 'Two ports' }}, all free on every plan, all two-way, and all with the direction under your control per schedule.
                </p>
            </div>

            {{-- Two columns when the Outlook card is off, so the row still closes. --}}
            <div class="grid grid-cols-1 gap-4 {{ $outlookLive ? 'md:grid-cols-3' : 'md:grid-cols-2' }}" data-reveal-group="100">
                <a href="{{ marketing_url('/google-calendar') }}" class="es-bento group relative block" data-reveal="panel" data-tilt="4">
                    <div class="es-tilt-inner es-wire-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10 flex h-full flex-col">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <span class="es-wire-port" aria-hidden="true">{{ $portNo['google'] }}</span>
                                <h3 class="es-wire-ink text-xl font-bold">Google Calendar</h3>
                                <span class="es-wire-plan">Free</span>
                            </div>
                            <p class="es-wire-muted mb-4 text-sm">Connect with Google, choose which calendar, and pick the direction. Outbound happens on save; inbound arrives on a watch channel, so a change made in Google shows up without waiting.</p>
                            <ul class="es-wire-muted space-y-2 text-sm">
                                <li class="es-wire-li">Pick the calendar, not just the account</li>
                                <li class="es-wire-li">Sync one event on its own, or take it back out</li>
                                <li class="es-wire-li">Force a full re-push when a calendar has drifted</li>
                            </ul>
                            <span class="es-wire-link mt-auto inline-flex items-center gap-1 pt-5 text-sm font-semibold transition-all group-hover:gap-2">
                                Google Calendar sync
                                <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                            </span>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </a>

                @if ($outlookLive)
                <a href="{{ marketing_url('/outlook-calendar') }}" class="es-bento group relative block" data-reveal="panel" data-tilt="4">
                    <div class="es-tilt-inner es-wire-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10 flex h-full flex-col">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <span class="es-wire-port" aria-hidden="true">{{ $portNo['outlook'] }}</span>
                                <h3 class="es-wire-ink text-xl font-bold">Outlook and Microsoft 365</h3>
                                <span class="es-wire-plan">Free</span>
                            </div>
                            <p class="es-wire-muted mb-4 text-sm">The same shape over Microsoft Graph. A change subscription notifies us inbound, and a delta token means a resync reads what changed rather than the whole calendar again.</p>
                            <ul class="es-wire-muted space-y-2 text-sm">
                                <li class="es-wire-li">Personal, work and school accounts</li>
                                <li class="es-wire-li">Optional Teams meeting on events with no venue</li>
                                <li class="es-wire-li">The Teams join link lands in the event's link field</li>
                            </ul>
                            <span class="es-wire-link mt-auto inline-flex items-center gap-1 pt-5 text-sm font-semibold transition-all group-hover:gap-2">
                                Outlook calendar sync
                                <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                            </span>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </a>
                @endif

                <a href="{{ marketing_url('/caldav') }}" class="es-bento group relative block" data-reveal="panel" data-tilt="4">
                    <div class="es-tilt-inner es-wire-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10 flex h-full flex-col">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <span class="es-wire-port" aria-hidden="true">{{ $portNo['caldav'] }}</span>
                                <h3 class="es-wire-ink text-xl font-bold">CalDAV</h3>
                                <span class="es-wire-plan">Free</span>
                            </div>
                            <p class="es-wire-muted mb-4 text-sm">Nextcloud, Radicale, Baikal, Fastmail or anything else that speaks CalDAV. Give it a server URL and credentials, test the connection, then choose from the calendars it finds.</p>
                            <ul class="es-wire-muted space-y-2 text-sm">
                                <li class="es-wire-li">Calendars discovered for you after the test</li>
                                <li class="es-wire-li">Push, pull, both ways, or off</li>
                                <li class="es-wire-li">No third party in the path at all</li>
                            </ul>
                            <span class="es-wire-link mt-auto inline-flex items-center gap-1 pt-5 text-sm font-semibold transition-all group-hover:gap-2">
                                CalDAV sync
                                <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                            </span>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </a>
            </div>

            <div class="es-wire-card mx-auto mt-6 max-w-4xl p-7" data-reveal="panel">
                <p class="es-wire-tag mb-4">The setting people ask about first</p>
                <h3 class="es-wire-ink mb-3 text-lg font-bold">What happens when you delete it there</h3>
                <p class="es-wire-muted mb-5 text-sm">
                    For a schedule that imports from a calendar, you choose what an outside deletion means. It is one setting with three answers, and it is the difference between a tidy calendar and a missing show.
                </p>
                <div class="es-wire-spec">
                    <span class="es-wire-spec-k">Keep it</span>
                    <span class="es-wire-spec-v es-wire-muted">The default. The event stays in Event Schedule and your calendar is simply tidier than your schedule.</span>
                    <span class="es-wire-spec-k">Mark cancelled</span>
                    <span class="es-wire-spec-v es-wire-muted">Hidden from the public schedule, still there for you, and reversible.</span>
                    <span class="es-wire-spec-k">Delete it</span>
                    <span class="es-wire-spec-v es-wire-muted">Gone. Except where the event has ticket sales or a running ad boost, in which case it is hidden instead.</span>
                </div>
                <p class="es-wire-muted mt-5 text-sm">
                    <a href="{{ marketing_url('/features/calendar-sync') }}" class="es-wire-link font-semibold hover:underline">How calendar sync works</a>
                    is the longer version, and the
                    <a href="{{ route('marketing.docs.creating_schedules') }}#integrations" class="es-wire-link font-semibold hover:underline">user guide</a>
                    walks through the actual screens.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. Money ports                                               -->
    <!-- ============================================================ -->
    <section id="money" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>07</span></div>
                <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Money ports</p>
                <h2 class="es-balance es-wire-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    The money never <span class="es-wire-accent">lands here.</span>
                </h2>
                <p class="es-wire-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    All five payment ports terminate in an account you own, and all five come with Pro, which is what lets a ticket carry a price in the first place. Event Schedule charges zero platform fees on ticket sales on every plan, which is only possible because it is not in the middle of the transaction.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3" data-reveal-group="100">
                <div class="es-wire-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-port" aria-hidden="true">{{ $portNo['stripe'] }}</span>
                        <h3 class="es-wire-ink text-xl font-bold">Stripe</h3>
                        <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                    </div>
                    <p class="es-wire-muted mb-5 text-sm">Checkout runs on Stripe's own page. On the hosted platform the charge is created on your connected account, so payouts arrive on your Stripe schedule, and the confirmation returns to us as a signed webhook.</p>
                    <div class="es-wire-spec mb-5">
                        <span class="es-wire-spec-k">Fees</span>
                        <span class="es-wire-spec-v es-wire-muted">Stripe's processing fee. Nothing from us.</span>
                        <span class="es-wire-spec-k">Methods</span>
                        <span class="es-wire-spec-v es-wire-muted">Whatever you have enabled in your own Stripe dashboard.</span>
                        <span class="es-wire-spec-k">Selfhost</span>
                        <span class="es-wire-spec-v es-wire-muted">Your own Stripe keys, used directly.</span>
                        <span class="es-wire-spec-k">Refunds</span>
                        <span class="es-wire-spec-v es-wire-muted">Full or partial, from the Sales page, sent back through Stripe.</span>
                    </div>
                    <a href="{{ marketing_url('/stripe') }}" class="es-wire-link mt-auto inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                        Stripe payments
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </a>
                </div>

                <div class="es-wire-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-port" aria-hidden="true">{{ $portNo['invoiceninja'] }}</span>
                        <h3 class="es-wire-ink text-xl font-bold">Invoice Ninja</h3>
                        <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                    </div>
                    <p class="es-wire-muted mb-5 text-sm">Point Event Schedule at your Invoice Ninja install with an API token and URL. Useful when the buyer is an organisation that needs a document rather than a receipt.</p>
                    <div class="es-wire-spec mb-5">
                        <span class="es-wire-spec-k">Invoice mode</span>
                        <span class="es-wire-spec-v es-wire-muted">An invoice is raised per sale and the buyer pays it.</span>
                        <span class="es-wire-spec-k">Pay-link mode</span>
                        <span class="es-wire-spec-v es-wire-muted">The buyer goes to an Invoice Ninja payment link and chooses quantities there.</span>
                        <span class="es-wire-spec-k">Back to us</span>
                        <span class="es-wire-spec-v es-wire-muted">A webhook marks the sale paid when the payment clears.</span>
                        <span class="es-wire-spec-k">Refunds</span>
                        <span class="es-wire-spec-v es-wire-muted">Recorded here, not sent. Return the money in Invoice Ninja.</span>
                    </div>
                    <a href="{{ marketing_url('/invoiceninja') }}" class="es-wire-link mt-auto inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                        Invoice Ninja invoicing
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </a>
                </div>

                <div class="es-wire-card es-wire-open flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-3">
                        <span class="es-wire-stub" aria-hidden="true"></span>
                        <h3 class="es-wire-ink text-xl font-bold">Not a wire</h3>
                    </div>
                    <p class="es-wire-muted mb-5 text-sm">Two of the payment options are deliberately not integrations, and it is better that you know which.</p>
                    <div class="es-wire-spec">
                        <span class="es-wire-spec-k">Cash</span>
                        <span class="es-wire-spec-v es-wire-muted">The sale is recorded with your own payment instructions attached. Nothing is called, nothing confirms itself.</span>
                        <span class="es-wire-spec-k">Payment URL</span>
                        <span class="es-wire-spec-v es-wire-muted">Send buyers to any link you already use. It is a signpost, not a connection, so you reconcile it yourself.</span>
                    </div>
                    <p class="es-wire-muted mt-auto pt-5 text-sm">Free registration with a capacity limit needs no payment port at all, works on every plan, and has no monthly ceiling on it.</p>
                </div>
            </div>

            <div class="es-wire-card mx-auto mt-6 max-w-4xl p-7" data-reveal="panel">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    {{-- Separate chips, not one reading "06 · 07 · 08": .es-wire-port is a fixed 1.45rem
                         circle with no overflow, sized for the two characters every other row
                         uses, so a seven-glyph label spills out of it and into this heading. --}}
                    <span class="es-wire-port" aria-hidden="true">{{ $portNo['paypal'] }}</span>
                    <span class="es-wire-port" aria-hidden="true">{{ $portNo['payfast'] }}</span>
                    <span class="es-wire-port" aria-hidden="true">{{ $portNo['razorpay'] }}</span>
                    <h3 class="es-wire-ink text-lg font-bold">PayPal, Payfast and Razorpay</h3>
                    <span class="es-wire-dir">both</span>
                    <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                </div>
                <p class="es-wire-muted mb-5 text-sm">
                    Three more ports out to a buyer and back again, which come with Pro like the rest of the money ports. All three let a selfhost operator supply one account for the whole install, which an owner who connects their own keeps overriding.
                </p>
                <div class="es-wire-spec mb-5">
                    <span class="es-wire-spec-k">PayPal</span>
                    <span class="es-wire-spec-v es-wire-muted">The buyer approves at PayPal and the payment is taken by a call we make on their return, so the ticket is issued there rather than waiting for a callback. It can join the multi-event cart; it cannot be used for installments. Refunds, full or partial, go back through PayPal.</span>
                    <span class="es-wire-spec-k">Payfast</span>
                    <span class="es-wire-spec-v es-wire-muted">South African rand only, so it is offered on ZAR events and nowhere else, confirmed by an ITN callback. It can join neither the cart nor installments, and a refund is made in your Payfast dashboard.</span>
                    <span class="es-wire-spec-k">Razorpay</span>
                    <span class="es-wire-spec-v es-wire-muted">Indian rupees (INR) only, so it is offered on INR events and nowhere else. The buyer pays by UPI, card, netbanking or wallet on a Razorpay payment link and the ticket is issued on their return, or by a webhook if they never come back. It can join the multi-event cart; it cannot be used for installments. Refunds, full or partial, go back through Razorpay.</span>
                </div>
                <a href="{{ marketing_url('/paypal') }}" class="es-wire-link inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                    PayPal payments
                    <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                </a>
            </div>

            <div id="eventbrite" class="es-wire-card mx-auto mt-6 max-w-4xl scroll-mt-24 p-7" data-reveal="panel">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <span class="es-wire-port" aria-hidden="true">{{ $portNo['eventbrite'] }}</span>
                    <h3 class="es-wire-ink text-lg font-bold">If the money currently lands at Eventbrite</h3>
                    <span class="es-wire-dir">in</span>
                    <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                </div>
                <p class="es-wire-muted mb-5 text-sm">
                    There is one import port, and it points at Eventbrite. It runs when you press the button, not on a timer, so it is a move rather than a running sync.
                </p>
                <div class="es-wire-spec">
                    <span class="es-wire-spec-k">Credential</span>
                    <span class="es-wire-spec-v es-wire-muted">An Eventbrite private token you paste in. It is used for that import and never stored.</span>
                    <span class="es-wire-spec-k">What comes</span>
                    <span class="es-wire-spec-v es-wire-muted">The events you tick, with their venues, images and ticket types, prices and quantities.</span>
                    <span class="es-wire-spec-k">What does not</span>
                    <span class="es-wire-spec-v es-wire-muted">Past orders and attendees. Sold tickets stay where they were sold, so run the two in parallel until the last one is scanned.</span>
                </div>
                <p class="es-wire-muted mt-5 text-sm">
                    <a href="{{ marketing_url('/eventbrite-alternative') }}" class="es-wire-link font-semibold hover:underline">Event Schedule compared with Eventbrite</a>
                    goes through the rest of the move.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. The terminal block (fixed-dark band)                      -->
    <!-- ============================================================ -->
    <section id="block" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="es-wire-band noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 28% 28%, rgba(52, 211, 153, 0.12), rgba(52, 211, 153, 0) 60%); opacity: 0.5;"></div>
                <div class="grid-overlay absolute inset-0 opacity-25"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>08</span></div>
                    <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The terminal block</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Two spare terminals, <span class="es-wire-lit">for wires we did not build.</span>
                    </h2>
                    <p class="mt-5 text-lg es-wire-onband-muted" data-reveal style="--reveal-delay: 0.15s;">
                        There is no Zapier app. Instead there is one wire out and one wire in, both general purpose, both documented, both on the Pro plan.
                    </p>
                </div>

                <div class="grid gap-6 lg:grid-cols-2" data-reveal-group="110">
                    <div class="es-wire-card p-7" data-reveal="panel">
                        <div class="mb-4 flex flex-wrap items-center gap-2">
                            <span class="es-wire-port" aria-hidden="true">{{ $portNo['webhooks'] }}</span>
                            <span class="es-wire-dir">out</span>
                            <h3 class="text-xl font-bold es-wire-onband">Webhooks</h3>
                            <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                        </div>
                        <p class="mb-5 text-sm es-wire-onband-muted">Fourteen event types, POSTed as JSON to a URL you own. Subscribe to all of them or pick the ones you care about.</p>
                        <div class="mb-6 flex flex-wrap gap-1.5" aria-hidden="true">
                            @foreach ($hookTypes as $hookType)
                                <span class="es-wire-slug">{{ $hookType }}</span>
                            @endforeach
                        </div>
                        <div class="es-wire-spec">
                            <span class="es-wire-spec-k">Signature</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">HMAC-SHA256 of the body in an <span class="es-wire-mono">X-Webhook-Signature</span> header, keyed on a secret you can regenerate.</span>
                            <span class="es-wire-spec-k">Retries</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">Five-second timeout, up to three attempts, backing off about thirty seconds then about sixty. A selfhost left on the sync queue sends once.</span>
                            <span class="es-wire-spec-k">Log</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">Every attempt kept with its status, response and duration, and a test button to fire one on demand.</span>
                            <span class="es-wire-spec-k">Safety</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">Private and reserved addresses are refused and redirects are not followed, so a webhook cannot be aimed inside the server.</span>
                        </div>
                        <a href="{{ route('marketing.docs.developer.webhooks') }}" class="es-wire-lit mt-6 inline-flex items-center gap-1 text-sm font-semibold transition-all hover:gap-2">
                            Webhook reference
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>

                    <div class="es-wire-card p-7" data-reveal="panel">
                        <div class="mb-4 flex flex-wrap items-center gap-2">
                            <span class="es-wire-port" aria-hidden="true">{{ $portNo['api'] }}</span>
                            <span class="es-wire-dir">in</span>
                            <h3 class="text-xl font-bold es-wire-onband">REST API</h3>
                            <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                        </div>
                        <p class="mb-5 text-sm es-wire-onband-muted">Create, read, update and delete schedules, sub-schedules, events and sales from your own code, plus read endpoints for post-event feedback and fan content.</p>
                        <div class="mb-6 flex flex-wrap gap-1.5" aria-hidden="true">
                            @foreach ($apiPaths as $apiPath)
                                <span class="es-wire-slug">{{ $apiPath }}</span>
                            @endforeach
                        </div>
                        <div class="es-wire-spec">
                            <span class="es-wire-spec-k">Auth</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">A key in an <span class="es-wire-mono">X-API-Key</span> header. Only a hash of it is stored, and it expires a year after it is issued.</span>
                            <span class="es-wire-spec-k">Rate</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">Three hundred reads and thirty writes a minute, counted per account.</span>
                            <span class="es-wire-spec-k">Shape</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">JSON in, JSON out, with the same encoded identifiers the app's own URLs use.</span>
                            <span class="es-wire-spec-k">Pairs with</span>
                            <span class="es-wire-spec-v es-wire-onband-muted">The webhook opposite: it tells you something happened, this reads or changes it.</span>
                        </div>
                        <a href="{{ route('marketing.docs.developer.api') }}" class="es-wire-lit mt-6 inline-flex items-center gap-1 text-sm font-semibold transition-all hover:gap-2">
                            API reference
                            <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 9. Operator ports                                            -->
    <!-- ============================================================ -->
    <section id="edges" class="scroll-mt-24 es-wire-rule border-t py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>09</span></div>
                <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Operator ports</p>
                <h2 class="es-balance es-wire-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    {{ $edgeWord }} ports the site operator <span class="es-wire-accent">holds the key to.</span>
                </h2>
                <p class="es-wire-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    These {{ strtolower($edgeWord) }} need a credential that belongs to whoever runs the Event Schedule site, not to your schedule. If one of them is missing, that is why.
                </p>
            </div>

            {{-- Two columns: when exactly one of web push and the accommodation map is set up the
                 count is odd, and the WhatsApp card spans the last row so no hole is left. --}}
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2" data-reveal-group="100">
                @if ($pushLive)
                <div id="web-push" class="es-wire-card flex scroll-mt-24 flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-port" aria-hidden="true">{{ $portNo['push'] }}</span>
                        <span class="es-wire-dir">out</span>
                        <h3 class="es-wire-ink text-xl font-bold">Web push</h3>
                        <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                    </div>
                    <p class="es-wire-muted mb-4 text-sm">The notification emails you already receive, repeated as browser and mobile push through OneSignal. On top of email, not instead of it.</p>
                    <ul class="es-wire-muted mt-auto space-y-2 text-sm">
                        <li class="es-wire-li">Per device: enable it on the phone and the laptop separately</li>
                        <li class="es-wire-li">Opt-in, and off until you turn it on</li>
                        <li class="es-wire-li">On iPhone and iPad, the site has to be on the home screen first</li>
                    </ul>
                </div>
                @endif

                @if ($stayLive)
                <div id="accommodation-map" class="es-wire-card flex scroll-mt-24 flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-port" aria-hidden="true">{{ $portNo['stay22'] }}</span>
                        <span class="es-wire-dir">out</span>
                        <h3 class="es-wire-ink text-xl font-bold">Accommodation map</h3>
                        <span class="es-wire-plan">Free</span>
                    </div>
                    <p class="es-wire-muted mb-4 text-sm">A Stay22 map of lodging near the venue on your public event pages, with the dates taken from the occurrence being viewed. Free on every plan, off by default.</p>
                    <ul class="es-wire-muted mt-auto space-y-2 text-sm">
                        <li class="es-wire-li">Nothing is requested until the visitor consents or clicks</li>
                        <li class="es-wire-li">Suppressed for past events, embeds and password-gated pages</li>
                        <li class="es-wire-li">Add your own affiliate ID and the commission is yours</li>
                    </ul>
                </div>
                @endif

                <div class="es-wire-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-port" aria-hidden="true">{{ $portNo['meta'] }}</span>
                        <span class="es-wire-dir">out</span>
                        <h3 class="es-wire-ink text-xl font-bold">Facebook and Instagram ads</h3>
                        <span class="es-wire-plan es-wire-plan-pro">Pro</span>
                    </div>
                    <p class="es-wire-muted mb-4 text-sm">Boosting turns an event into a Meta campaign. The ads run on the ad account belonging to whoever operates the site, so there is no Meta login for you to connect and no ad manager to learn.</p>
                    <ul class="es-wire-muted space-y-2 text-sm">
                        <li class="es-wire-li">Facebook and Instagram feeds, Stories and Reels</li>
                        <li class="es-wire-li">Budget by the day or for the whole run, with your own audience</li>
                        <li class="es-wire-li">The boost is paid for here rather than to Meta</li>
                    </ul>
                    <p class="es-wire-muted mt-auto pt-5 text-sm">
                        <a href="{{ marketing_url('/features/boost') }}" class="es-wire-link font-semibold hover:underline">Event boosting</a>
                    </p>
                </div>

                <div class="es-wire-card flex flex-col p-7{{ $pushLive xor $stayLive ? ' md:col-span-2' : '' }}" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="es-wire-port" aria-hidden="true">{{ $portNo['whatsapp'] }}</span>
                        <span class="es-wire-dir">in</span>
                        <h3 class="es-wire-ink text-xl font-bold">WhatsApp</h3>
                        <span class="es-wire-plan es-wire-plan-pro">Ent</span>
                    </div>
                    <p class="es-wire-muted mb-4 text-sm">The one port where a message becomes an event. Send text or a photo of a flyer to the site's WhatsApp number and the event is created on your default schedule, with a reply carrying its link.</p>
                    <ul class="es-wire-muted space-y-2 text-sm">
                        <li class="es-wire-li">Runs over the operator's Twilio account, on the Enterprise plan</li>
                        <li class="es-wire-li">Only a phone number verified on your own account can create anything</li>
                        <li class="es-wire-li">The flyer you sent becomes the event's image</li>
                    </ul>
                    <p class="es-wire-muted mt-auto pt-5 text-sm">
                        <a href="{{ route('marketing.docs.creating_events') }}#whatsapp" class="es-wire-link font-semibold hover:underline">Creating events over WhatsApp</a>
                    </p>
                </div>
            </div>

            @if ($walletLive)
            <div id="google-wallet" class="es-wire-card mx-auto mt-6 max-w-4xl scroll-mt-24 p-7" data-reveal="panel">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <span class="es-wire-port" aria-hidden="true">{{ $portNo['wallet'] }}</span>
                    <span class="es-wire-dir">out</span>
                    <h3 class="es-wire-ink text-lg font-bold">{{ $walletTitle }}</h3>
                    <span class="es-wire-plan">Free</span>
                </div>
                <p class="es-wire-muted mb-5 text-sm">
                    A convenience for the people holding your tickets. Buyers get {{ $walletButtons }} on their ticket page, their order page and the confirmation email, and the pass carries the same QR code as the ticket, so the free door scanner reads it like any other.
                </p>
                <div class="es-wire-spec">
                    <span class="es-wire-spec-k">Credential</span>
                    <span class="es-wire-spec-v es-wire-muted">@if ($gWalletLive && $aWalletLive)A Google Wallet issuer account for Google's, an Apple Developer Program membership for Apple's, each belonging to the site operator. A wallet that is not set up shows no button and nothing is sent anywhere.@else{{ $gWalletLive ? 'A Google Wallet issuer account' : 'An Apple Developer Program membership' }}, belonging to the site operator.@endif</span>
                    <span class="es-wire-spec-k">Trigger</span>
                    <span class="es-wire-spec-v es-wire-muted">The buyer tapping the button. The pass is made then, never while a page or an email is being rendered.</span>
                    <span class="es-wire-spec-k">After saving</span>
                    <span class="es-wire-spec-v es-wire-muted">The pass is a snapshot. A cancelled or refunded ticket stays on the phone but is refused at the door, because the scanner checks the live sale.</span>
                </div>
                <p class="es-wire-muted mt-5 text-sm">
                    <a href="{{ route('marketing.docs.tickets') }}#wallet-passes" class="es-wire-link font-semibold hover:underline">Wallet passes in the user guide</a>
                </p>
            </div>
            @endif

            <div class="es-wire-card mx-auto mt-6 max-w-4xl p-7" data-reveal="panel">
                <p class="es-wire-tag mb-4">Or hold the keys yourself</p>
                <h3 class="es-wire-ink mb-3 text-lg font-bold">Selfhosting? You are the operator</h3>
                <p class="es-wire-muted mb-4 text-sm">Run your own install and {{ $pushLive && $stayLive && $walletLive ? 'all five of those keys are' : 'every operator key, web push, the accommodation map and wallet passes included, is' }} yours to add, alongside your own Google, Microsoft and Stripe credentials. Every port in the register is on, because a selfhosted install resolves to the top tier. An install that is not eventschedule.com can also share its public events with the eventschedule.com listings, which an admin switches on and each schedule's team then chooses to join.</p>
                <p class="es-wire-muted text-sm">
                    <a href="{{ route('marketing.docs.selfhost.installation') }}" class="es-wire-link font-semibold hover:underline">Selfhost installation guide</a>
                </p>
            </div>
        </div>
    </section>

    {{-- ============================================================
         10. Partner apps: built on the wires, not a port of their own.
         Kept out of the sixteen ports above on purpose: nothing here is
         a connection Event Schedule makes. The Stackapella connection is
         being built (stackapella docs/event-schedule-integration-plan.md);
         when it opens, the "being built" words here and on /stackapella
         are the ones to change.
         ============================================================ --}}
    <section id="partners" class="scroll-mt-24 es-wire-rule border-t py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>10</span></div>
                <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Partner apps</p>
                <h2 class="es-balance es-wire-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Apps that plug in <span class="es-wire-accent">from the other end.</span>
                </h2>
                <p class="es-wire-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Not a port of ours, so not one of the {{ $portWord }}: an app on the far side of the wire, which reads your schedule and books into it.
                </p>
            </div>

            <div class="es-wire-card p-7 sm:p-9" data-reveal="panel">
                <div class="mb-5 flex flex-wrap items-center gap-3">
                    @include('marketing.partials.integration-logo', ['name' => 'stackapella', 'class' => 'h-9 w-9 shrink-0'])
                    <h3 class="es-wire-ink text-xl font-bold">Stackapella</h3>
                    <span class="es-wire-dir">both</span>
                    <span class="es-wire-dir">being built</span>
                </div>
                <p class="es-wire-muted mb-6 text-sm">
                    A web app where singers learn their part from a guide voice and record every part of a song in time. Voice teachers and choirs can use the two side by side today: the lessons, rehearsals and concerts here, the practice there. The connection being built puts them together.
                </p>
                <div class="es-wire-spec mb-6">
                    <span class="es-wire-spec-k">Connecting</span>
                    <span class="es-wire-spec-v es-wire-muted">From Stackapella's settings: sign in to Event Schedule, approve, pick a schedule. A selfhosted install connects with an API key and its address.</span>
                    <span class="es-wire-spec-k">Lessons</span>
                    <span class="es-wire-spec-v es-wire-muted">Singers book your appointment types from inside Stackapella, at the times your hours leave open, and a move or a cancel in either app reaches the other.</span>
                    <span class="es-wire-spec-k">Choirs</span>
                    <span class="es-wire-spec-v es-wire-muted">A Stackapella choir group shows your next rehearsals and concerts with what to practise, and the songs appear on the event page.</span>
                    <span class="es-wire-spec-k">Stays here</span>
                    <span class="es-wire-spec-v es-wire-muted">Your hours, buffers, calendar sync, reminders and public pages. Stackapella reads them and keeps no second copy.</span>
                </div>
                <div class="flex flex-wrap gap-x-6 gap-y-2">
                    <a href="{{ marketing_url('/stackapella') }}" class="es-wire-link inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                        Event Schedule and Stackapella
                        <svg aria-hidden="true" class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </a>
                    <a href="https://stackapella.com/?ref=eventschedule" target="_blank" rel="noopener" class="es-wire-link inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                        stackapella.com
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 11. Unterminated: what is honestly not here                  -->
    <!-- ============================================================ -->
    <section id="open" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>11</span></div>
                <p class="es-wire-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Unterminated</p>
                <h2 class="es-balance es-wire-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Ports that <span class="es-wire-accent">are not there.</span>
                </h2>
                <p class="es-wire-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    You came here to find out whether this fits your stack. That answer is worth as much when it is no, so here are the four gaps people hit.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2" data-reveal-group="90">
                <div class="es-wire-card es-wire-open p-7" data-reveal="panel">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="es-wire-stub" aria-hidden="true"></span>
                        <h3 class="es-wire-ink text-lg font-bold">No streaming-platform integrations</h3>
                    </div>
                    <p class="es-wire-muted text-sm">
                        An online event carries one link field. Mark the event as online and paste the URL to wherever you are streaming, whether that is Zoom, Meet, YouTube or something else entirely. Nothing is created for you and nothing is read back.@if ($outlookLive) The single exception is Outlook: turn on Teams meetings and the join link is written into that same field for events with no venue.@endif
                    </p>
                </div>

                <div class="es-wire-card es-wire-open p-7" data-reveal="panel">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="es-wire-stub" aria-hidden="true"></span>
                        <h3 class="es-wire-ink text-lg font-bold">No Zapier or Make app</h3>
                    </div>
                    <p class="es-wire-muted text-sm">
                        There is no listing in either directory. The general-purpose route is the terminal block above: a signed webhook out on fourteen event types, and the REST API in. Both accept a plain HTTP client, so an automation tool that can POST and receive JSON can be wired up without a connector.
                    </p>
                </div>

                <div class="es-wire-card es-wire-open p-7" data-reveal="panel">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="es-wire-stub" aria-hidden="true"></span>
                        <h3 class="es-wire-ink text-lg font-bold">No accounting or CRM sync</h3>
                    </div>
                    <p class="es-wire-muted text-sm">
                        Invoice Ninja is the only invoicing wire, and there is nothing that pushes sales into a ledger or contacts into a CRM. What exists instead is a Pro sales export to CSV, including the answers to any custom questions, plus the sale webhooks if you would rather have the data arrive as it happens.
                    </p>
                </div>

                <div class="es-wire-card es-wire-open p-7" data-reveal="panel">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="es-wire-stub" aria-hidden="true"></span>
                        <h3 class="es-wire-ink text-lg font-bold">No conflict detection</h3>
                    </div>
                    <p class="es-wire-muted text-sm">
                        Two-way sync copies events between calendars. It does not compare them, and nothing on this page will warn you that you have accepted two things at the same hour. If a clash matters, the calendar you already read every morning is still the place you will spot it.
                    </p>
                </div>
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 12. FAQ                                                      -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <div class="es-wire-corner mb-6" data-reveal aria-hidden="true"><span>12</span></div>
                <h2 class="es-balance es-wire-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Frequently asked questions
                </h2>
                <p class="es-wire-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    What people ask before they wire anything up.
                </p>
            </div>

            <div class="space-y-3" data-reveal-group="80">
                @foreach ($faqs as $faqIndex => $faq)
                    <details name="faq" class="es-wire-hover es-wire-card group p-6 transition-all duration-200" data-reveal>
                        <summary class="es-wire-ink flex cursor-pointer items-start gap-3 font-semibold">
                            <span class="es-wire-accent es-wire-mono flex-none text-sm font-bold" aria-hidden="true">{{ str_pad($faqIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="es-wire-hover-title flex-1 transition-colors">{{ $faq['q'] }}</span>
                            <svg aria-hidden="true" class="es-wire-muted mt-0.5 h-5 w-5 flex-none transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                        </summary>
                        <p class="faq-answer es-wire-muted mt-4 leading-relaxed ps-9">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <x-marketing.related-pages />

    <!-- ============================================================ -->
    <!-- 13. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="es-wire-band noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>
                <div class="relative z-10">
                    <p class="es-wire-tag mb-4">Free forever</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Pick a port. <span class="es-wire-lit">Wire it up.</span>
                    </h2>
                    <p class="mx-auto mb-10 max-w-2xl text-lg es-wire-onband-muted">
                        Calendar sync{{ $stayLive ? ', the accommodation map' : '' }} and free registration with no ceiling on it are free forever. {{ plan_price($proMonthly) }} a month buys paid ticket sales and adds webhooks, the API{{ $pushLive ? ', push' : '' }} and the imports. Nothing is taken from the door on any plan.
                    </p>

                    {{-- The last port on the panel is the reader's own, and it is the only
                         one still dashed. The field below is what terminates it. --}}
                    <div class="es-wire-bezel mx-auto mb-6 max-w-sm text-start" aria-hidden="true">
                        <span class="es-wire-screw" style="top: 0.5rem; left: 0.5rem;"></span>
                        <span class="es-wire-screw" style="top: 0.5rem; right: 0.5rem;"></span>
                        <span class="es-wire-screw" style="bottom: 0.5rem; left: 0.5rem;"></span>
                        <span class="es-wire-screw" style="bottom: 0.5rem; right: 0.5rem;"></span>
                        <div class="mb-1.5 flex items-baseline justify-between gap-3 px-1">
                            <p class="es-wire-tag">Port {{ $portCount + 1 }}</p>
                            <p class="es-wire-dir">open</p>
                        </div>
                        <div class="es-wire-bar mb-1"></div>
                        <div class="es-wire-row px-1">
                            <span class="es-wire-stub"></span>
                            <span class="min-w-0">
                                <span class="es-wire-name">Your schedule</span>
                                <span class="es-wire-sub es-wire-mono">nothing terminated yet</span>
                            </span>
                            <span class="es-wire-track es-wire-track-open w-16"></span>
                        </div>
                    </div>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-4 sm:px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-base font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0">
                            <span class="shrink-0 select-none font-mono text-sm es-wire-onband-muted sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="es-wire-btn group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-2xl px-8 py-4 text-lg font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            <span class="relative z-10 flex items-center gap-2">
                                Start for free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="mt-6 text-sm es-wire-onband-muted">No credit card required</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Desktop dot nav -->
    <nav class="es-dotnav fixed top-1/2 z-40 hidden -translate-y-1/2 lg:block ltr:right-5 rtl:left-5" aria-label="Page sections">
        <ul class="glass flex flex-col items-center gap-1.5 rounded-full px-2 py-3">
            @foreach ($dotSections as [$sectionId, $sectionLabel])
                <li class="relative">
                    <a href="#{{ $sectionId }}" class="es-dot group block rounded-full" aria-label="{{ $sectionLabel }}">
                        <span class="es-dot-pip block h-2 w-2 rounded-full bg-gray-400/60 dark:bg-white/30"></span>
                        <span class="pointer-events-none absolute top-1/2 -translate-y-1/2 whitespace-nowrap rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-700 opacity-0 shadow-lg transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100 ltr:right-full ltr:mr-3 rtl:left-full rtl:ml-3 es-wire-tip dark:border-white/10 dark:text-gray-300">{{ $sectionLabel }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    </div>

    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
