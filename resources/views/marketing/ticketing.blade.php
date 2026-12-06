<x-marketing-layout :hp="true">
    @php
        // Every Google Wallet claim on this page reads the same predicate the button itself does
        // (GoogleWalletService::isConfigured()), so an install without an issuer account never
        // promises a button no buyer can find. Set here, above the structured-data slot, because
        // the featureList in that slot is the first place it is read.
        $walletLive = \App\Services\Wallet\GoogleWalletService::isConfigured();
    @endphp

    <x-slot name="title">{{ __('marketing.ticketing_title') }}</x-slot>
    <x-slot name="description">{{ __('marketing.ticketing_description') }}</x-slot>
    <x-slot name="breadcrumbTitle">Ticketing</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule Ticketing"
        description="Sell tickets from your own event page with named ticket types, promo codes, add-ons and passes, take payment through your own Stripe or PayPal account, then scan the QR code at the door. Zero platform fees on ticket sales." />
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {
        "@context": "https://schema.org",
        "@type": "HowTo",
        "name": "How to sell tickets with Event Schedule",
        "description": "Three steps from a published event to a scanned ticket at the door.",
        "step": [
            {
                "@type": "HowToStep",
                "position": 1,
                "name": "Connect a payment method",
                "text": "Connect your own Stripe or PayPal account, or Invoice Ninja, Payfast, Razorpay, or a payment URL, or take cash at the door. Money from card sales settles into your account, not ours."
            },
            {
                "@type": "HowToStep",
                "position": 2,
                "name": "Add your ticket types",
                "text": "Give each ticket type a name, a price, a quantity and, if you want one, a sales start and end date. Add promo codes, add-ons and custom questions on their own tabs."
            },
            {
                "@type": "HowToStep",
                "position": 3,
                "name": "Scan at the door",
                "text": "Every ticket goes out with a QR code. Open Sales on your phone, tap Scan Tickets, and each ticket admits once. The check-in dashboard keeps the count."
            }
        ]
    }
    </script>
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
           For ticketing "The Turnstile" styles. A turnstile is the only
           machine in the building that touches BOTH halves of a ticket:
           it will not turn until the ticket is valid, it turns once per
           ticket, and it keeps a count. That is the whole argument of
           this page - Event Schedule is that turnstile with an empty
           coin slot. So the page is built as sale side / turn / door
           side, and the mid-page moment is a gate log of the real
           verdicts the scanner returns.

           WHY NOT A DRAWING. CLAUDE.md forbids decorative outline
           illustrations, so there is no turnstile rotor, no arm and no
           gate anywhere in here. The concept is carried by MATERIAL and
           TYPOGRAPHY instead: perforated ticket stock, a machined
           counter plate, and monospace tabular readings.

           WHY NOT "THE DOOR". /for-nightclubs already owns the doorway
           and stands OUTSIDE the club in brushed steel. This page is
           deliberately the mechanism just inside it, and it never uses
           steel as its material.

           COLOUR: the page keeps its inherited sky/blue family, spent
           sparingly, because the campaign's hue wheel is spent and the
           brief pins each page to its existing hue. Distinctiveness
           comes from structure and material, not from a new hue.

           MEASURED (never guessed):
             light ground #f2f5f8: ink #0e1520 16.74, muted #4a5462 7.02,
               accent #075985 6.91
             dark ground  #080d13: ink #e8eef5 16.69, muted #93a4b8 7.65,
               accent #7dd3fc 11.69
             plate #161d25:  ink #e6edf4 14.38, muted #94a3b4 6.60,
               lit #7dd3fc 10.19, admit #4ade80 9.75, refuse #fca5a5 8.95
             band  #0c1219:  muted #93a4b8 7.38, lit #7dd3fc 11.28
             stub  #f5f2ea:  ink #1a1712 15.97, muted #5b5344 6.79,
               accent #075985 6.76
           NEVER text-gray-500 on this page: 4.83 on pure white but only
           ~4.2 on this tinted ground.

           FIXED PHYSICAL OBJECTS, identical with .dark on and off:
             .es-turn-plate  the machined counter plate
             .es-turn-stub   the ticket stock and its counterfoil
             .es-turn-band   the gate hall
           Nothing inside those carries a dark: variant, and the shared
           classes that flip themselves (grid-overlay, animate-shimmer,
           es-claim:focus-within) are overridden per band below.

           BLADE RULE for this block: never use @supports probes here. A
           "#" hex inside a parenthesized at-rule condition breaks Blade
           compilation of every later parenthesized directive.
           ============================================================== */

        /* --- Ground and ink --- */
        .es-turn-page { background-color: #f2f5f8; color: #0e1520; }
        .dark .es-turn-page { background-color: #080d13; color: #e8eef5; }
        .es-turn-ink { color: #0e1520; }
        .dark .es-turn-ink { color: #e8eef5; }
        .es-turn-muted { color: #4a5462; }
        .dark .es-turn-muted { color: #93a4b8; }
        .es-turn-accent { color: #075985; }
        .dark .es-turn-accent { color: #7dd3fc; }
        /* Always-lit accent, for the fixed-dark surfaces in both modes. */
        .es-turn-lit { color: #7dd3fc; }

        /* --- The perforation. The page's signature rule: every band is
               separated by a tear line, because a ticket is a thing that
               comes apart into a sold half and an admitted half. --- */
        .es-turn-perf {
            height: 3px;
            border: 0;
            background-image: radial-gradient(circle at center, rgba(14, 21, 32, 0.34) 0, rgba(14, 21, 32, 0.34) 1px, rgba(14, 21, 32, 0) 1.5px);
            background-size: 10px 3px;
            background-repeat: repeat-x;
            background-position: center;
        }
        .dark .es-turn-perf {
            background-image: radial-gradient(circle at center, rgba(232, 238, 245, 0.3) 0, rgba(232, 238, 245, 0.3) 1px, rgba(232, 238, 245, 0) 1.5px);
        }
        /* Vertical tear, between a ticket and its counterfoil. Fixed in
           both colour modes: it lives only on .es-turn-stub. */
        .es-turn-perf-v {
            width: 3px;
            flex: none;
            align-self: stretch;
            background-image: radial-gradient(circle at center, rgba(26, 23, 18, 0.4) 0, rgba(26, 23, 18, 0.4) 1px, rgba(26, 23, 18, 0) 1.5px);
            background-size: 3px 10px;
            background-repeat: repeat-y;
            background-position: center;
        }

        /* --- The counter plate: machined metal, FIXED in both modes --- */
        .es-turn-plate {
            border-radius: 1.1rem;
            border: 1px solid rgba(232, 238, 245, 0.13);
            background-color: #161d25;
            background-image:
                repeating-linear-gradient(90deg, rgba(255, 255, 255, 0.03) 0 1px, rgba(255, 255, 255, 0) 1px 4px),
                radial-gradient(130% 95% at 50% 0%, #1e2732 0%, #161d25 55%, #0c1218 100%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.07),
                inset 0 -22px 44px rgba(0, 0, 0, 0.45),
                0 24px 50px -26px rgba(3, 10, 18, 0.6);
        }
        .es-turn-plate-ink { color: #e6edf4; }
        .es-turn-plate-muted { color: #94a3b4; }
        /* A milled seam across the plate, where a real counter housing splits. */
        .es-turn-seam {
            height: 1px;
            background-image: linear-gradient(90deg, rgba(232, 238, 245, 0) 0%, rgba(232, 238, 245, 0.2) 18%, rgba(232, 238, 245, 0.2) 82%, rgba(232, 238, 245, 0) 100%);
            box-shadow: 0 1px 0 rgba(0, 0, 0, 0.5);
        }

        /* --- Registers: a label on the left, a tabular reading on the right --- */
        .es-turn-reg {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 1rem;
        }
        .es-turn-read {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            letter-spacing: 0.04em;
            font-weight: 700;
        }
        .es-turn-count {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            font-weight: 800;
            letter-spacing: 0.05em;
            line-height: 1;
            font-size: clamp(2.7rem, 9vw, 4rem);
            color: #e6edf4;
        }
        /* The shared odometer paints each digit with the brand gradient. On a
           machined plate a counter drum is solid ink, so override it. The
           strip spans are built at runtime by marketing-home.js. */
        .es-turn-plate .es-od-strip span {
            background-image: none;
            -webkit-text-fill-color: #e6edf4;
            color: #e6edf4;
        }

        /* --- The duplex: sale side, the turn, door side --- */
        .es-turn-duplex { display: grid; gap: 1.5rem; }
        @media (min-width: 1024px) {
            .es-turn-duplex { grid-template-columns: 1fr auto 1fr; gap: 2rem; align-items: stretch; }
        }
        /* The detent rail. A turnstile advances one notch at a time, so the
           rail is notched rather than continuous. Abstract stroke, not a
           drawing of anything. */
        .es-turn-rail {
            position: relative;
            flex: 1 1 0;
            width: auto;
            height: 3px;
            min-width: 2.5rem;
            border-radius: 2px;
            background-image: repeating-linear-gradient(90deg, rgba(7, 89, 133, 0.85) 0 11px, rgba(7, 89, 133, 0.16) 11px 18px);
        }
        .dark .es-turn-rail {
            background-image: repeating-linear-gradient(90deg, rgba(125, 211, 252, 0.85) 0 11px, rgba(125, 211, 252, 0.18) 11px 18px);
        }
        @media (min-width: 1024px) {
            .es-turn-rail {
                width: 3px;
                height: auto;
                min-width: 0;
                min-height: 3rem;
                background-image: repeating-linear-gradient(180deg, rgba(7, 89, 133, 0.85) 0 11px, rgba(7, 89, 133, 0.16) 11px 18px);
            }
            .dark .es-turn-rail {
                background-image: repeating-linear-gradient(180deg, rgba(125, 211, 252, 0.85) 0 11px, rgba(125, 211, 252, 0.18) 11px 18px);
            }
        }
        /* One notch of travel at a time: steps() is the whole point of the
           device. Only shown on the vertical rail, where there is travel to
           see; on the stacked layout the rail is 3px tall. */
        .es-turn-tick { display: none; }
        @media (min-width: 1024px) {
            .es-turn-tick {
                display: block;
                position: absolute;
                left: -3px;
                top: 0;
                width: 9px;
                height: 9px;
                border-radius: 9999px;
                background-color: #075985;
                box-shadow: 0 0 10px rgba(7, 89, 133, 0.65);
            }
            .dark .es-turn-tick { background-color: #7dd3fc; box-shadow: 0 0 10px rgba(125, 211, 252, 0.6); }
            html.es-anim .es-turn-tick { animation: es-turn-step 5.4s steps(6, end) infinite; }
        }
        @keyframes es-turn-step {
            from { top: 0; }
            to { top: calc(100% - 9px); }
        }

        /* The hub chip that sits on the rail: one ticket, one turn. */
        .es-turn-hub {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.3rem 0.7rem;
            border-radius: 9999px;
            border: 1px solid rgba(7, 89, 133, 0.35);
            background-color: #f2f5f8;
            color: #075985;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.1em;
            white-space: nowrap;
        }
        .dark .es-turn-hub {
            border-color: rgba(125, 211, 252, 0.35);
            background-color: #080d13;
            color: #7dd3fc;
        }

        /* --- Cards --- */
        .es-turn-card {
            border: 1px solid rgba(14, 21, 32, 0.12);
            border-radius: 1rem;
            background-color: #ffffff;
        }
        .dark .es-turn-card {
            border-color: rgba(232, 238, 245, 0.12);
            background-color: rgba(232, 238, 245, 0.04);
        }
        .es-turn-band .es-turn-card {
            border-color: rgba(232, 238, 245, 0.14);
            background-color: rgba(232, 238, 245, 0.05);
        }
        .es-turn-hover:hover { border-color: rgba(7, 89, 133, 0.45); }
        .dark .es-turn-hover:hover { border-color: rgba(125, 211, 252, 0.45); }
        .es-turn-hover:hover .es-turn-hover-title,
        .es-turn-hover:hover .es-turn-hover-arrow { color: #075985; }
        .dark .es-turn-hover:hover .es-turn-hover-title,
        .dark .es-turn-hover:hover .es-turn-hover-arrow { color: #7dd3fc; }

        /* --- The ticket stub: real ticket stock, FIXED in both modes --- */
        .es-turn-stub {
            display: flex;
            align-items: stretch;
            border-radius: 0.75rem;
            overflow: hidden;
            background-color: #f5f2ea;
            background-image: repeating-linear-gradient(0deg, rgba(26, 23, 18, 0.028) 0 1px, rgba(26, 23, 18, 0) 1px 3px);
            box-shadow: 0 22px 44px -22px rgba(3, 10, 18, 0.6), inset 0 0 0 1px rgba(26, 23, 18, 0.1);
        }
        .es-turn-stub-ink { color: #1a1712; }
        .es-turn-stub-muted { color: #5b5344; }
        .es-turn-stub-accent { color: #075985; }
        /* A QR has to be dark on light to scan, so this panel is fixed too. */
        .es-turn-qr {
            width: 5.5rem;
            height: 5.5rem;
            border-radius: 0.4rem;
            background-color: #ffffff;
            padding: 0.3rem;
            box-shadow: inset 0 0 0 1px rgba(26, 23, 18, 0.12);
        }
        .es-turn-qr svg { display: block; width: 100%; height: 100%; }

        /* --- The gate log: the verdicts the scanner actually returns --- */
        .es-turn-log { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .es-turn-row {
            display: grid;
            grid-template-columns: 4.9rem 1fr;
            align-items: baseline;
            gap: 0.75rem;
            padding: 0.55rem 0;
            border-top: 1px solid rgba(232, 238, 245, 0.09);
        }
        .es-turn-verdict {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.1rem 0.4rem;
            border-radius: 0.25rem;
            border: 1px solid currentColor;
            font-size: 0.6rem;
            font-weight: 800;
            letter-spacing: 0.12em;
        }
        .es-turn-verdict-pass { color: #4ade80; }
        .es-turn-verdict-warn { color: #fcd34d; }
        .es-turn-verdict-stop { color: #fca5a5; }

        /* --- Fixed-dark band: the gate hall --- */
        .es-turn-band {
            background-color: #0c1219;
            background-image: radial-gradient(125% 100% at 50% 0%, #16202b 0%, #0e151d 55%, #070c11 100%);
            box-shadow: inset 0 0 90px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(232, 238, 245, 0.05);
        }
        /* Shared classes that flip with the colour mode. Pinned per band so
           the hall renders identically with .dark on and off. */
        .es-turn-band .grid-overlay {
            background-image:
                linear-gradient(rgba(232, 238, 245, 0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(232, 238, 245, 0.05) 1px, transparent 1px);
        }
        .es-turn-band .animate-shimmer {
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.15), transparent);
            background-size: 200% 100%;
        }
        .es-turn-band .es-claim:focus-within {
            border-color: rgba(125, 211, 252, 0.75);
            box-shadow: 0 0 0 4px rgba(125, 211, 252, 0.22);
        }
        /* Ink for the band. No dark: variants: the hall is the same hall in
           both colour modes, so these are single fixed values. */
        .es-turn-band-ink { color: #e8eef5; }
        .es-turn-band-muted { color: #93a4b8; }

        /* --- Eyebrow labels --- */
        .es-turn-tag {
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.24em;
            text-transform: uppercase;
            color: #4a5462;
        }
        .dark .es-turn-tag { color: #93a4b8; }
        .es-turn-band .es-turn-tag { color: #7dd3fc; }
        .es-turn-plate .es-turn-tag { color: #94a3b4; }

        /* --- Section mark: a gate number on a machined tab --- */
        .es-turn-mark {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.35rem 0.8rem;
            border-radius: 0.3rem;
            border: 1px solid rgba(14, 21, 32, 0.18);
            background-color: #ffffff;
            color: #0e1520;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.08em;
        }
        .dark .es-turn-mark { border-color: rgba(232, 238, 245, 0.2); background-color: rgba(232, 238, 245, 0.05); color: #e8eef5; }
        .es-turn-band .es-turn-mark { border-color: rgba(232, 238, 245, 0.2); background-color: rgba(232, 238, 245, 0.05); color: #e8eef5; }
        .es-turn-mark::before {
            content: "";
            width: 2px;
            align-self: stretch;
            border-radius: 1px;
            background-color: #075985;
        }
        .dark .es-turn-mark::before { background-color: #7dd3fc; }
        .es-turn-band .es-turn-mark::before { background-color: #7dd3fc; }

        /* --- Plan tags --- */
        .es-turn-plan {
            display: inline-flex;
            align-items: center;
            flex: none;
            padding: 0.1rem 0.45rem;
            border-radius: 0.25rem;
            font-size: 0.6rem;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            border: 1px solid rgba(7, 89, 133, 0.4);
            color: #075985;
        }
        .dark .es-turn-plan { border-color: rgba(125, 211, 252, 0.42); color: #7dd3fc; }
        .es-turn-plan-pro { border-color: rgba(14, 21, 32, 0.35); color: #0e1520; }
        .dark .es-turn-plan-pro { border-color: rgba(232, 238, 245, 0.38); color: #e8eef5; }

        /* --- The ticket-type record. A real table: this content IS a record. --- */
        .es-turn-table { width: 100%; border-collapse: collapse; text-align: left; }
        .es-turn-table th,
        .es-turn-table td { padding: 0.7rem 0.6rem; vertical-align: middle; }
        .es-turn-table thead th {
            font-size: 0.64rem;
            font-weight: 800;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #4a5462;
            border-bottom: 1px solid rgba(14, 21, 32, 0.14);
        }
        .dark .es-turn-table thead th { color: #93a4b8; border-bottom-color: rgba(232, 238, 245, 0.14); }
        .es-turn-table tbody tr + tr th,
        .es-turn-table tbody tr + tr td { border-top: 1px solid rgba(14, 21, 32, 0.08); }
        .dark .es-turn-table tbody tr + tr th,
        .dark .es-turn-table tbody tr + tr td { border-top-color: rgba(232, 238, 245, 0.08); }
        .es-turn-num {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        /* --- Chips --- */
        .es-turn-chip {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.35rem 0.85rem;
            border-radius: 9999px;
            border: 1px solid rgba(14, 21, 32, 0.16);
            background-color: rgba(255, 255, 255, 0.7);
            color: #4a5462;
            font-size: 0.76rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }
        .dark .es-turn-chip {
            border-color: rgba(232, 238, 245, 0.16);
            background-color: rgba(232, 238, 245, 0.05);
            color: #a9b6c4;
        }

        /* --- Links and buttons --- */
        .es-turn-link { color: #075985; }
        .es-turn-link:hover { color: #0e1520; }
        .dark .es-turn-link { color: #7dd3fc; }
        .dark .es-turn-link:hover { color: #e8eef5; }
        .es-turn-btn {
            background-color: #075985;
            box-shadow: 0 18px 36px -14px rgba(7, 89, 133, 0.5);
        }
        .es-turn-btn:hover { background-color: #044866; box-shadow: 0 22px 44px -14px rgba(7, 89, 133, 0.6); }
        /* In dark mode the fill goes bright, so the label has to go dark. This
           lives here rather than as dark:text-[#08131c], because that arbitrary
           utility is not in the built CSS and would silently do nothing. */
        .dark .es-turn-btn { background-color: #7dd3fc; color: #08131c; }
        .dark .es-turn-btn:hover { background-color: #a5e2fd; }

        /* --- Dot-nav tooltip --- */
        .es-turn-tip {
            border-radius: 9999px;
            border-color: rgba(14, 21, 32, 0.12);
            background-color: #ffffff;
            color: #0e1520;
        }
        .dark .es-turn-tip {
            border-color: rgba(232, 238, 245, 0.12);
            background-color: #161d25;
            color: #cbd5e1;
        }

        /* --- Shared-system recolours (brand blue by default) --- */
        .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(7, 89, 133, 0.12), transparent 60%);
        }
        .dark .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(125, 211, 252, 0.1), transparent 60%);
        }
        .es-dot:hover .es-dot-pip { background-color: rgba(7, 89, 133, 0.6); }
        .dark .es-dot:hover .es-dot-pip { background-color: rgba(125, 211, 252, 0.6); }
        .es-dot.is-active .es-dot-pip { background-color: #075985; }
        .dark .es-dot.is-active .es-dot-pip { background-color: #7dd3fc; }

        /* --- Focus rings. No border-radius here: setting it would change the
               element's own shape on focus. Outlines already follow it. --- */
        #es-turn-page a:focus-visible,
        #es-turn-page summary:focus-visible,
        #es-turn-page button:focus-visible {
            outline: 2px solid #075985;
            outline-offset: 3px;
        }
        .dark #es-turn-page a:focus-visible,
        .dark #es-turn-page summary:focus-visible,
        .dark #es-turn-page button:focus-visible {
            outline-color: #7dd3fc;
        }
        .es-turn-band a:focus-visible,
        .es-turn-band summary:focus-visible,
        .es-turn-band button:focus-visible {
            outline-color: #7dd3fc !important;
        }

        @media (prefers-reduced-motion: reduce) {
            .es-turn-tick { animation: none !important; top: 42% !important; }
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
        // One event's ticket types, as the product actually stores them:
        // Ticket.type / price / quantity / sales_start_at / sales_end_at, with
        // the remaining count read per occurrence date via Ticket::soldKey($date).
        // Sales windows are ABSOLUTE datetimes, so they are written as dates
        // here, never as "two hours before doors".
        $ticketTypes = [
            ['Early Bird',      '$18',  '60',        'Sep 1 to Oct 30',   'Sold out',  'Volume discount at 4'],
            ['General',         '$25',  '220',       'Open',              '143 left',  ''],
            ['Student',         '$12',  '40',        'Open',              '31 left',   'Max 2 per order'],
            ['Table of six',    '$132', '12',        'Open',              '4 left',    'One ticket, priced for a group'],
            ['Parking',         '$8',   '80',        'Open',              '52 left',   'Add-on, not a ticket'],
            ['Season pass',     '$120', '50',        'Nov 1 to Nov 30',   '26 left',   'Pass: one pool, not per date'],
        ];

        // The states TicketController::scanned() can return for a ticket, in the
        // order the code checks them, and with the tone the scanner actually
        // shows. Nothing invented: each string mirrors a real messages.* key on
        // that path. WARN is deliberately not REFUSE - a second scan of a used
        // ticket comes back amber over the holder's details with the time of the
        // first scan (messages.scan_already_checked_in, scan_first_scanned_at),
        // and no second admission is recorded.
        $gateLog = [
            ['pass', 'ADMIT',  'Sarah M. - General - first scan'],
            ['warn', 'WARN',   'Already checked in, first scanned at 8:12 PM'],
            ['stop', 'REFUSE', 'Not authorized to scan this ticket'],
            ['stop', 'REFUSE', 'Check-in opens 24 hours before the start'],
            ['stop', 'REFUSE', 'The check-in period has ended'],
            ['stop', 'REFUSE', 'This ticket is not paid'],
            ['stop', 'REFUSE', 'This ticket is cancelled'],
            ['stop', 'REFUSE', 'This ticket is refunded'],
        ];

        // Ten and ten, deliberately. The two halves are one turnstile, so a ragged column reads as a
        // broken machine. When a feature is added, fold it into a sibling rather than let one side
        // run long: that is why ticket types carry the zero price and the cap per order, and promo
        // codes carry the volume discount. It holds in the other direction too: the Google Wallet
        // row exists only where the install can issue a pass ($walletLive), so without one it is
        // swapped for the free-registration row rather than dropped, and the door side stays at ten.
        $saleSide = [
            ['Tell me when tickets go on sale', 'Switch on the "Notify me" card and, before anything is on sale, a visitor can leave an email address, no account needed, and hear once when tickets go on sale and again shortly before it starts. You see how many are waiting. Free on every plan.', 'interest-list'],
            ['Ticket types', 'Each one has its own name, price, quantity, optional sales window and optional cap per order, so one buyer cannot take the whole allocation. Zero is a valid price, and that ticket still gets a QR code.'],
            ['Promo codes and group rates', 'A code takes a percentage or a fixed amount off, with usage limits, an expiry date and per-ticket targeting. A volume discount unlocks a lower rate once one ticket line reaches a set quantity.'],
            ['Add-ons', 'Parking, merchandise, a meal package. Priced separately and never discounted by a promo code.'],
            ['Custom questions', 'Up to ten per order, plus up to ten more on any one ticket type when each guest has to answer.'],
            ['Passes and subscriptions', 'One purchase a guest reuses across many events, with its own usage rules.'],
            ['Your own Stripe or PayPal', 'Buyers pay by card, Apple Pay or Google Pay through Stripe, or from a PayPal balance or card, straight into your account. You choose the method per event.'],
            ['Installments', 'A buyer splits the price over monthly charges. The first is taken at checkout and the ticket is valid straight away; the rest come off the saved card on their own.'],
            ['One cart, several events', 'Somebody buying into three of your nights pays once, as a single amount, instead of running checkout three times.', 'cart'],
            ['Refunds that move the money', 'Refund a Stripe, PayPal or Razorpay sale in full or in part from the Sales list, and the money goes back through the provider. A partial refund keeps the tickets valid; a full one puts them back on sale. On Pro, like the sale it reverses.', 'refunds'],
        ];

        $doorSide = [
            ['A QR code per ticket', 'It is on the buyer\'s ticket page, which checkout lands them on, and it goes out with the confirmation email.'],
            $walletLive
                ? ['Add to Google Wallet', 'The ticket page, the order page and the confirmation email carry an Add to Google Wallet button, free registrations included. The pass holds the same QR code, so it scans like any other ticket.']
                : ['Free registrations too', 'A free registration gets a QR code in its confirmation email on the same terms as a paid ticket, and checks in the same way.'],
            ['Your own email sender', 'Optional. Add one once in the schedule\'s settings, under Integrations, Email Settings, and confirmations leave from your own address. Until you do, they leave from ours.'],
            ['Individual tickets', 'Turn it on and every guest on the order gets their own email and their own code.', 'individual-tickets'],
            ['If the plans change', 'Change the date, the time or the venue and the editor asks whether to email everyone holding a ticket, with a note from you; cancelling offers the same. Buyers hear once your own email sender is added, and the interest list hears either way.'],
            ['Scan from a phone', 'Sales, then Scan Tickets, then point the camera. No hardware to buy or rent.'],
            ['One admission per ticket', 'A second scan comes back as an orange warning over the holder details, and no second admission is recorded.'],
            ['It refuses for a reason', 'Unpaid, cancelled, refunded, too early, too late: each one names itself.'],
            ['A live count', 'The check-in dashboard shows progress, a per-ticket-type breakdown and the last ten scans.'],
            ['The record afterwards', 'Every sale carries its check-in status into the CSV export.'],
        ];

        $afterSale = [
            ['Sale notification emails', 'An email each time a ticket sells, with the buyer, the ticket type, the amount, the status and any code used. The first paid sale on an event notifies you, whatever plan you are on.', 'Pro', 'sale-notifications'],
            ['Sales CSV export', 'Buyer, ticket type, amount, promo code, payment method, check-in status and every custom answer.', 'Pro', 'sales-export'],
            ['Ticket waitlist', 'When a date sells out, guests can join. When a ticket comes back, one person at a time is emailed and gets a 24-hour head start before the next is told; the seat is not held.', 'Pro'],
            ['Bulk attendee import', 'Paste rows or upload a CSV for people who paid out of band. Up to 5,000 in one go.', 'Pro', 'attendee-import'],
            ['Gift cards', 'Sell a balance somebody sends to a recipient by email, redeemable against tickets on your schedule.', 'Pro'],
            ['Post-event feedback', 'Star ratings and comments collected from ticket buyers and registrants after the event ends.', 'Pro'],
            ['Webhooks', 'POST notifications for sales, cancellations and check-ins, into whatever you already run.', 'Pro'],
            ['Embeddable ticket form', 'Put the purchase form on the website you already have, in one iframe. The RSVP embed is free.', 'Pro', null, ['marketing.embed_tickets', 'How the ticket embed works']],
        ];

        // Stripe's published US card rate, read from the one place every fee calculator on the
        // site reads it (App\Services\Marketing\TicketFees::rates()['stripe']), worked in cents the way /stripe
        // works it, one ticket per order. Our own line is zero on every row: there is no platform fee.
        $stripeRate = \App\Services\Marketing\TicketFees::rates()['stripe'];
        $feePercent = (float) $stripeRate['percent'];
        $feeFixedCents = (int) round($stripeRate['fixed'] * 100);
        $feeMoney = fn (int $cents) => number_format($cents / 100, 2);
        $feeRateLabel = rtrim(rtrim(number_format($feePercent * 100, 2), '0'), '.').'% + $'.$feeMoney($feeFixedCents);
        $feeLadder = array_map(function (int $cents) use ($feePercent, $feeFixedCents) {
            $fee = (int) round($cents * $feePercent) + $feeFixedCents;

            return ['price' => $cents, 'fee' => $fee, 'keep' => $cents - $fee, 'share' => number_format($fee / $cents * 100, 1)];
        }, [500, 1000, 2500, 5000, 10000]);

        $steps = [
            ['01', 'Connect a payment method', 'Your own Stripe or PayPal account, Invoice Ninja, Payfast, Razorpay, a payment URL, or cash at the door. The money settles into your account, not ours.'],
            ['02', 'Add your ticket types', 'A name, a price, a quantity, and a sales window if you want one. Promo codes, add-ons and custom questions have their own tabs.'],
            ['03', 'Scan at the door', 'Open Sales on your phone and tap Scan Tickets. Each ticket admits once, and the dashboard keeps the count.'],
        ];

        $faqs = [
            [
                'q' => 'What is event ticketing software?',
                'a' => 'Software that sells admission to an event and then checks it at the door: ticket types with prices and quantities, a checkout that takes payment, a ticket with a code the buyer receives by email, and a scanner that admits each code once. Better tools also handle refunds, waitlists, discount codes and a list of buyers you can export. Event Schedule does all of that, the paid parts on Pro, on your own event page, with payment going into your own Stripe or PayPal account.',
            ],
            [
                'q' => 'Can I sell tickets online with Event Schedule?',
                'a' => 'Yes. It is an online ticketing platform built around your own event page: the buyer picks a ticket type there, pays by card, Apple Pay or Google Pay through your own Stripe account or with PayPal, and gets the ticket by email with a QR code for the door. On Pro the checkout can also sit on your own website, through the ticket embed. Putting a price on a ticket is the Pro plan; free registration works on every plan, and no plan adds a platform fee.',
            ],
            [
                'q' => 'What are the fees for selling tickets?',
                'a' => 'Event Schedule charges zero platform fees on ticket sales. Card payments run through your own connected Stripe or PayPal account, so the provider charges you its standard processing rate directly and the rest of the ticket price is yours. Nothing is deducted by us, on any plan, at any volume.',
            ],
            [
                'q' => 'Who pays the card processing fee?',
                'a' => 'You do, out of the ticket price, the same as at a shop counter. There is no separate booking fee added at checkout, so the price on your event page is the price the buyer pays. If you want the processing covered, build it into the price: at Stripe\'s published US card rate of '.$feeRateLabel.' a charge, a $'.$feeMoney($feeLadder[2]['price']).' ticket costs $'.$feeMoney($feeLadder[2]['fee']).' to process, and you keep $'.$feeMoney($feeLadder[2]['keep']).'.',
            ],
            [
                'q' => 'When do I get paid for the tickets I sell?',
                'a' => 'As the processor pays you, not when we do, because we never hold the money. A card sale is charged on your own Stripe account and Stripe pays it out to your bank on the payout schedule of that account; a PayPal sale lands in your PayPal account. Cash at the door is in your hand on the night. Nothing waits until after the event.',
            ],
            [
                'q' => 'Do I need a paid plan to sell tickets?',
                'a' => 'To charge for one, yes: a ticket with a price on it is a Pro feature, at '.plan_price($proMonthly).' a month with a '.config('app.trial_days').'-day free trial, which also brings the live check-in dashboard, waitlists, promo codes, passes and the sales export. We take no platform fee on any tier, whatever you charge. Free registration is separate and unlimited on every plan: turn on RSVP for a free event, set a capacity limit, and attendees still get a confirmation email with a QR code that scans at the door for nothing.',
            ],
            [
                'q' => 'How does QR code check-in work?',
                'a' => 'Every ticket carries its own QR code, shown on the buyer\'s ticket page and sent with the confirmation email. At the door you open Sales on your phone, tap Scan Tickets and point the camera. Each ticket admits once: scan it again and you get a warning instead of an entry. The check-in dashboard refreshes every 10 seconds with the running count and a per-ticket-type breakdown.',
            ],
            // Only where the install can issue a pass; see $walletLive.
            ...($walletLive ? [[
                'q' => 'Can buyers save their tickets to Google Wallet?',
                'a' => 'Yes, on every plan. The ticket page, the order page and the confirmation email carry an Add to Google Wallet button'.(\App\Services\Wallet\AppleWalletService::isConfigured() ? ', with an Add to Apple Wallet button beside it,' : '').' and free registrations get one too. The pass holds the same QR code as the ticket page, so it scans with the same free scanner. It is a snapshot that is not updated afterwards, but the door checks the order live, so a cancelled or refunded ticket is still refused. On a selfhosted install the button appears once the operator adds Google Wallet credentials, and an Add to Apple Wallet button appears beside it once the operator adds Apple\'s pass credentials too.',
            ]] : []),
            [
                'q' => 'Is there a seat map or assigned seating?',
                'a' => 'Yes, on Enterprise. Draw your room once as a reusable seating plan - levels, sections, rows, tables, standing areas and wheelchair spaces - attach it to an event, and buyers pick their own seats off the map. Your box office gets the same map to hold seats back, take a booking over the phone, move somebody or release a single seat. On every other plan a ticket type is a name, a price and a quantity, and the buyer is not choosing a specific seat.',
            ],
            [
                'q' => 'What payment methods are supported?',
                'a' => 'Stripe for credit cards, Apple Pay and Google Pay; PayPal, where buyers pay from a PayPal balance or a card; Payfast for South African rand; Razorpay for Indian rupees (INR), by UPI, card, netbanking or wallet; Invoice Ninja for invoice or payment-link billing; a custom payment URL to send buyers to any system you already use; or cash, where you add payment instructions to the confirmation email and mark the sale paid yourself.',
            ],
            [
                'q' => 'How are refunds handled?',
                'a' => 'From the Sales list, on Pro. For a Stripe, PayPal or Razorpay sale the money goes back through the provider, in full or in part, and the list shows how much has been refunded so far. A partial refund leaves the sale paid and its tickets valid; a full refund, like a cancellation, returns the tickets to the pool for that date, which can trigger the next waitlist notification. An installment plan is refunded in full only, one charge at a time. Every other method shows Mark as Refunded, which records the refund while you return the money yourself. Either way, the refund policy stays yours.',
            ],
            [
                'q' => 'Can I offer promo codes or discounts?',
                'a' => 'Yes. Promo codes take a percentage or a fixed amount off, and each one can have a maximum number of uses, an expiry date, an active toggle, and a target of either all ticket types or specific ones. Every code also generates a shareable link that pre-fills it at checkout. Separately, a volume discount can reward buying several of one ticket type at once.',
            ],
            [
                'q' => 'What happens when tickets sell out?',
                'a' => 'A Join Waitlist button appears on the event page for that date. Guests leave a name and email, and when tickets come back into the pool because a sale was cancelled, refunded or expired, the next person in line is emailed and gets a 24-hour head start before the next is told. The seat is not held for them: the date is back on sale, first come, first served. Only one person is notified at a time, so a single returned ticket is not blasted at the whole list; if they have not bought when the 24 hours are up and the date still has room, the next person is emailed. The waitlist is a Pro feature.',
            ],
            [
                'q' => 'Can people sign up to hear when tickets go on sale?',
                'a' => 'Yes, free on every plan. Switch on the "Notify me" card and, until an event sells, its page offers Tell me when tickets go on sale; once it sells, a quieter Tell me if anything changes sits beside the buy button. A visitor leaves only an email address, without an account, and gets one email when tickets go on sale, a reminder shortly before the event (48 hours by default), and any change or cancellation notice you send. Each date of a recurring event keeps its own list, every email has a one-click unsubscribe, and the event editor shows how many people are waiting. It is not the waitlist, which is for a date that has sold out.',
            ],
            [
                'q' => 'How does inventory work on a recurring event?',
                'a' => 'Per occurrence date. A ticket type with 220 available has 220 for each date the event runs, so a sold-out Saturday does not close the Sunday. A pass is the deliberate exception: one QR code covers the whole series, so a pass draws from a single pool rather than a fresh one per date.',
            ],
            [
                'q' => 'Can I move my existing ticket buyers from another platform?',
                'a' => 'Yes, on Pro. Export the attendee list from the old platform and load it with Import on the Sales page: up to 5,000 rows at a time, with the email address the only required column, and a Quantity column for buyers with several tickets. Turn on Send Email and each paid attendee receives a confirmation with their own QR code, so the whole room checks in with one scanner. Events themselves come across with Import Events, and Import from Eventbrite brings their ticket types and venues too, but not their orders.',
            ],
            [
                'q' => 'Can I get notified when tickets sell, and export the data?',
                'a' => 'Both. Turn on New ticket sale under Schedule, Settings, Notifications to get an email when a ticket sells, with the buyer, the ticket type, the amount, the payment status and any code applied: the first paid sale on each event on any plan, every sale on Pro. On eventschedule.com that email goes out once your schedule has its own email settings. And the Sales list exports to CSV with buyer details, amounts, promo codes, payment method, check-in status and every custom field answer, ready for a spreadsheet.',
            ],
        ];

        $dotSections = [
            ['top', 'The gate'],
            ['halves', 'Both halves'],
            ['types', 'Ticket types'],
            ['turn', 'The turn'],
            ['fee', 'Zero at the gate'],
            ['free', 'Before you upgrade'],
            ['after', 'After the sale'],
            ['choose', 'Before you choose'],
            ['switch', 'Switching'],
            ['faq', 'Questions'],
            ['claim', 'Start selling'],
        ];
    @endphp

    <div id="es-turn-page" class="es-turn-page">

    <!-- ============================================================ -->
    <!-- 1. Hero: the gate and its counter                            -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero noise relative flex min-h-[calc(80svh-4rem)] scroll-mt-24 items-center overflow-hidden py-16">
        <div class="absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 26% 68%, rgba(7, 89, 133, 0.22), rgba(7, 89, 133, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 74% 30%, rgba(2, 132, 199, 0.18), rgba(2, 132, 199, 0) 65%);"></div>
            <div class="es-spot absolute inset-0"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:60px_60px] [mask-image:radial-gradient(ellipse_75%_65%_at_50%_40%,black_25%,transparent_75%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-14 lg:grid-cols-[1.05fr_1fr]">
                <div>
                    <h1 class="es-balance es-turn-ink mb-8 text-[2.4rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="es-fade-up es-d-1 glass inline-flex items-center gap-3 rounded-full px-5 py-2.5 mb-8">
                            <svg aria-hidden="true" class="es-turn-accent h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                            </svg>
                            <span class="es-turn-muted text-sm font-medium tracking-wide">Event ticketing software, with zero platform fees</span>
                        </x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">A ticket is only half of it.</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line">The other half is <span class="es-turn-accent">the turn.</span></span></span>
                    </h1>

                    <p class="es-fade-up es-d-2 es-turn-muted mb-10 max-w-xl text-lg sm:text-xl">
                        Event Schedule sells the ticket, mails the QR code, refuses it at the door if it is not valid, admits it once, and keeps the count. What it takes out of the ticket price: nothing.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col items-start gap-4 sm:flex-row">
                        <a href="{{ route('marketing.docs.tickets') }}" class="glass group inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-2xl px-7 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
                            Read the Ticketing guide
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                        <a href="{{ app_url('/sign_up?intent=sell') }}" class="es-turn-btn group inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-2xl px-8 py-4 text-lg font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            Start selling tickets
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- The counter plate. A turnstile's one organ is its counter. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="es-turn-plate p-6 sm:p-7">
                        <div class="mb-5 flex items-baseline justify-between gap-3">
                            <p class="es-turn-tag">Gate 01</p>
                            <p class="es-turn-plate-muted es-turn-read text-xs">Sat 14 Nov</p>
                        </div>

                        <p class="es-turn-plate-muted mb-2 text-xs font-semibold uppercase tracking-widest">Admitted</p>
                        <div class="es-od es-turn-count mb-6" data-odometer="142">142</div>

                        <div class="es-turn-seam mb-5" aria-hidden="true"></div>

                        <dl class="space-y-3 text-sm">
                            <div class="es-turn-reg">
                                <dt class="es-turn-plate-muted">Tickets sold</dt>
                                <dd class="es-turn-plate-ink es-turn-read">168</dd>
                            </div>
                            <div class="es-turn-reg">
                                <dt class="es-turn-plate-muted">Refused at the door</dt>
                                <dd class="es-turn-plate-ink es-turn-read">3</dd>
                            </div>
                            <div class="es-turn-reg">
                                <dt class="es-turn-plate-muted">Platform fee taken</dt>
                                <dd class="es-turn-lit es-turn-read">0.00</dd>
                            </div>
                        </dl>

                        <p class="es-turn-plate-muted mt-5 border-t border-white/[0.08] pt-4 text-xs leading-relaxed">
                            One number goes up, one stays at zero. The check-in dashboard refreshes every 10 seconds while the doors are open.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Ticket types you can actually create. -->
            <div class="es-fade-up es-d-4 mx-auto mt-14 max-w-4xl">
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($chipCopy = 0; $chipCopy < 2; $chipCopy++)
                                @foreach (['General Admission', 'Early Bird', 'VIP', 'Student', 'Table', 'Free Ticket', 'Season Pass', 'Membership', 'Parking Add-on', 'Free RSVP'] as $chip)
                                    <span @if ($chipCopy === 1) aria-hidden="true" @endif class="es-turn-chip">{{ $chip }}</span>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 2. Both halves: the duplex either side of the turn           -->
    <!-- ============================================================ -->
    <section id="halves" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>02</span></div>
                <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Both halves</p>
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Most tools stop at the <span class="es-turn-accent">checkout page.</span>
                </h2>
                <p class="es-turn-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    A ticket comes apart into two halves: the one you sold and the one you admitted. Both live in the same place here, on the same event, counted against the same quantity.
                </p>
            </div>

            <div class="es-turn-duplex">
                <div class="es-turn-card p-6 sm:p-7" data-reveal="panel">
                    <p class="es-turn-tag mb-5">The sale side</p>
                    <dl class="space-y-4" data-reveal-group="60">
                        {{-- A row with a third entry is one /features links to by name, so it carries that id. --}}
                        @foreach ($saleSide as $saleRow)
                            @php [$sTitle, $sBody] = $saleRow; $sAnchor = $saleRow[2] ?? null; @endphp
                            <div @if ($sAnchor) id="{{ $sAnchor }}" @endif class="scroll-mt-24" data-reveal>
                                <dt class="es-turn-ink text-sm font-bold">{{ $sTitle }}</dt>
                                <dd class="es-turn-muted mt-1 text-sm leading-relaxed">{{ $sBody }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <div class="flex flex-row items-center justify-center gap-4 lg:flex-col" aria-hidden="true">
                    <div class="es-turn-rail">
                        <span class="es-turn-tick"></span>
                    </div>
                    <span class="es-turn-hub">1 ticket &middot; 1 turn</span>
                    <div class="es-turn-rail">
                        <span class="es-turn-tick"></span>
                    </div>
                </div>

                <div class="es-turn-card p-6 sm:p-7" data-reveal="panel">
                    <p class="es-turn-tag mb-5">The door side</p>
                    <dl class="space-y-4" data-reveal-group="60">
                        @foreach ($doorSide as $doorRow)
                            @php [$dTitle, $dBody] = $doorRow; $dAnchor = $doorRow[2] ?? null; @endphp
                            <div @if ($dAnchor) id="{{ $dAnchor }}" @endif class="scroll-mt-24" data-reveal>
                                <dt class="es-turn-ink text-sm font-bold">{{ $dTitle }}</dt>
                                <dd class="es-turn-muted mt-1 text-sm leading-relaxed">{{ $dBody }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>

            <p class="es-turn-muted mx-auto mt-10 max-w-2xl text-center text-sm" data-reveal>
                Nothing is exported between the two sides and nothing is re-keyed. The ticket that was bought is the ticket that gets scanned.
            </p>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 3. Ticket types: a real record, in a real table              -->
    <!-- ============================================================ -->
    <section id="types" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>03</span></div>
                <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Ticket types</p>
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Name your prices. <span class="es-turn-accent">Or your seats.</span>
                </h2>
                <p class="es-turn-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Create as many ticket types as the event needs. Each one carries its own price, its own quantity, and optionally its own sales start and end date.
                </p>
            </div>

            <div class="es-turn-card p-4 sm:p-7" data-reveal="panel">
                <div class="overflow-x-auto">
                    <table class="es-turn-table">
                        <caption class="es-turn-muted mb-4 text-left text-xs">
                            One event's ticket types, with what is left for the occurrence on Sat 14 Nov.
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Ticket type</th>
                                <th scope="col">Price</th>
                                <th scope="col" class="hidden sm:table-cell">Quantity</th>
                                <th scope="col" class="hidden md:table-cell">Sales window</th>
                                <th scope="col">Sat 14 Nov</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ticketTypes as [$tName, $tPrice, $tQty, $tWindow, $tLeft, $tNote])
                                <tr>
                                    <th scope="row" class="es-turn-ink text-sm font-bold">
                                        {{ $tName }}
                                        @if ($tNote)
                                            <span class="es-turn-muted block text-[0.65rem] font-normal">{{ $tNote }}</span>
                                        @endif
                                    </th>
                                    <td class="es-turn-ink es-turn-num text-sm font-semibold">{{ $tPrice }}</td>
                                    <td class="es-turn-muted es-turn-num hidden text-xs sm:table-cell">{{ $tQty }}</td>
                                    <td class="es-turn-muted es-turn-num hidden text-xs md:table-cell">{{ $tWindow }}</td>
                                    <td class="es-turn-muted es-turn-num text-xs">{{ $tLeft }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Four, so the pair /features names in one row, sales windows and group rates, sit side by side. --}}
            <div class="mt-8 grid gap-4 md:grid-cols-2" data-reveal-group="90">
                <div class="es-turn-card p-6" data-reveal="panel">
                    <h3 class="es-turn-ink mb-2 text-base font-bold">A window is a date, not a countdown</h3>
                    <p class="es-turn-muted text-sm leading-relaxed">A sales start and end are stored as single moments in time, so an early bird ends on the date you set. Separately, a per-event option keeps selling until the event ends rather than stopping at the start time.</p>
                </div>
                <div class="es-turn-card p-6" data-reveal="panel">
                    <h3 class="es-turn-ink mb-2 text-base font-bold">A group rate rewards the bigger order</h3>
                    <p class="es-turn-muted text-sm leading-relaxed">Give a ticket type a minimum quantity, two or more, and a percentage or a fixed amount comes off once one order reaches it. It comes off that ticket line only, never off an add-on, and a promo code is then worked out on what is left, so the two never discount the same money twice.</p>
                </div>
                <div class="es-turn-card p-6" data-reveal="panel">
                    <h3 class="es-turn-ink mb-2 text-base font-bold">Inventory is per date</h3>
                    <p class="es-turn-muted text-sm leading-relaxed">On a recurring event, each occurrence gets its own count, so a sold-out Saturday does not close the Sunday. A combined limit can also cap the total across every ticket type at once.</p>
                </div>
                <div class="es-turn-card p-6" data-reveal="panel">
                    <h3 class="es-turn-ink mb-2 text-base font-bold">Seat maps are an Enterprise thing</h3>
                    <p class="es-turn-muted text-sm leading-relaxed">Everything above sells by the number: a "Table of six" type prices a table and limits how many exist. Enterprise adds the real chart, where you draw the room once and the buyer takes seat H14 off it.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. The turn: the ticket, and the verdict (fixed-dark band)    -->
    <!-- ============================================================ -->
    <section id="turn" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="es-turn-band noise relative overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-6xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>04</span></div>
                    <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The turn</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        It turns <span class="es-turn-lit">once.</span>
                    </h2>
                    <p class="mt-5 text-lg es-turn-band-muted" data-reveal style="--reveal-delay: 0.15s;">
                        Point a phone camera at the code and what comes back is a decision, not a guess. Admitted on a first scan; warned if that code has already been through; refused with the reason named.
                    </p>
                </div>

                <div class="grid items-start gap-8 lg:grid-cols-[1.05fr_1fr]">
                    <!-- The ticket and its counterfoil: real stock, fixed in both modes. -->
                    <div data-reveal="panel">
                        <div class="es-turn-stub">
                            <div class="min-w-0 flex-1 p-5 sm:p-6">
                                <p class="es-turn-stub-muted text-[0.6rem] font-extrabold uppercase tracking-[0.2em]">Admit one</p>
                                <h3 class="es-turn-stub-ink mt-2 text-xl font-black leading-tight">Jazz Night</h3>
                                <p class="es-turn-stub-muted mt-1 text-sm">Sat 14 Nov &middot; The Blue Room</p>
                                <div class="mt-4 space-y-1.5 text-sm">
                                    <div class="es-turn-reg">
                                        <span class="es-turn-stub-muted">Ticket type</span>
                                        <span class="es-turn-stub-ink es-turn-read">General</span>
                                    </div>
                                    <div class="es-turn-reg">
                                        <span class="es-turn-stub-muted">Holder</span>
                                        <span class="es-turn-stub-ink es-turn-read">Sarah M.</span>
                                    </div>
                                    <div class="es-turn-reg">
                                        <span class="es-turn-stub-muted">Paid</span>
                                        <span class="es-turn-stub-accent es-turn-read">$25.00</span>
                                    </div>
                                </div>
                                <p class="es-turn-stub-muted mt-4 text-xs leading-relaxed">
                                    Ticket notes ride along in the confirmation email and on this page: directions, parking, what to bring.
                                </p>
                            </div>
                            <div class="es-turn-perf-v" aria-hidden="true"></div>
                            <div class="flex flex-none flex-col items-center justify-center gap-3 p-5">
                                <div class="es-turn-qr" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 29 29" aria-hidden="true"><path fill="#1f2937" d="M0 0h7v7H0zm2 2v3h3V2zm8 0h1v1h1v1h-1v1h-1V3h-1V2h1zm4 0h1v4h-1V4h-1V3h1V2zm4 0h3v1h-2v1h-1V2zm5 0h7v7h-7zm2 2v3h3V4zM2 10h1v1h1v1H2v-1H1v-1h1zm4 0h1v1H5v1H4v-1h1v-1h1zm3 0h1v3h1v1h-1v-1H9v-1h1v-1H9v-1zm5 0h1v2h1v-2h1v3h-1v1h-1v-1h-1v-1h-1v-1h1v-1zm5 0h1v1h-1v1h-1v-1h1v-1zm3 0h1v2h1v-1h1v3h-1v-1h-1v2h-1v-3h-1v-1h1v-1zM0 14h1v1h1v-1h2v1h-1v1h1v2H3v-2H2v-1H0v-1zm4 0h1v1H4v-1zm9 0h1v1h-1v-1zm8 0h2v1h-2v-1zm0 2v1h1v1h1v1h-1v1h1v1h-2v-2h-1v-1h1v-1h-1v-1h1zm4 0h1v1h-1v-1zM0 18h1v1H0v-1zm2 0h2v1h1v2H4v-1H3v1H2v-2h1v-1H2v-1zm5 0h3v1h1v2h-1v1h-1v-2H8v1H7v-1H6v-1h1v-1zm6 0h2v1h1v-1h1v2h-2v1h-1v-2h-1v-1zm-5 2h1v1H8v-1zM0 22h7v7H0zm2 2v3h3v-3zm9-2h1v1h-1v-1zm2 0h1v1h1v2h-2v-1h-1v-1h1v-1zm3 0h3v1h-2v2h2v1h2v2h-1v1h-2v-1h-1v1h-2v-2h1v-2h-1v-2h1v-1zm7 0h1v1h1v1h-1v3h1v-2h1v3h1v-1h1v2h-2v1h-1v-1h-1v-1h-1v1h-2v-1h1v-2h1v-1h-1v-2h1v-1zm-9 2h1v1h-1v-1zm-2 2h1v1h-1v-1zm7 0h1v1h-1v-1zm-5 2h1v1h-1v-1zm2 0h2v1h-2v-1z"/></svg>
                                </div>
                                <p class="es-turn-stub-muted es-turn-read text-[0.58rem]">ES-8F42-1176</p>
                            </div>
                        </div>

                        <p class="mt-5 text-sm leading-relaxed es-turn-band-muted">
                            Turn on individual tickets and every guest on one order gets a stub of their own: their own confirmation email, their own code, and their own line in the check-in count.
                        </p>
                    </div>

                    <!-- The gate log: the verdicts the scanner really returns. -->
                    <div data-reveal="panel">
                        <div class="es-turn-plate p-5 sm:p-6">
                            <div class="mb-4 flex items-baseline justify-between gap-3">
                                <p class="es-turn-tag">Gate log</p>
                                <p class="es-turn-plate-muted es-turn-read text-xs">doors 19:30</p>
                            </div>
                            <div class="es-turn-log text-xs">
                                @foreach ($gateLog as [$gKind, $gVerdict, $gReason])
                                    <div class="es-turn-row">
                                        <span class="es-turn-verdict @if ($gKind === 'pass') es-turn-verdict-pass @elseif ($gKind === 'warn') es-turn-verdict-warn @else es-turn-verdict-stop @endif">{{ $gVerdict }}</span>
                                        <span class="es-turn-plate-ink min-w-0">{{ $gReason }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <p class="es-turn-plate-muted mt-5 border-t border-white/[0.08] pt-4 text-xs leading-relaxed">
                                The window closes when the event ends, worked out from its start plus its duration. Scanning happens inside the admin panel, so anybody signed in to the schedule can work the door; adding team members of their own is an Enterprise feature.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="mt-10 grid gap-4 md:grid-cols-3" data-reveal-group="90">
                    <div class="es-turn-card p-6" data-reveal="panel">
                        <h3 class="mb-2 text-base font-bold es-turn-band-ink">Progress, live</h3>
                        <p class="text-sm leading-relaxed es-turn-band-muted">A percentage bar for the whole event, a breakdown per ticket type, and the last ten check-ins with names and times.</p>
                    </div>
                    <div class="es-turn-card p-6" data-reveal="panel">
                        <h3 class="mb-2 text-base font-bold es-turn-band-ink">Filtered by date</h3>
                        <p class="text-sm leading-relaxed es-turn-band-muted">Pick the event and the occurrence date, so a recurring event's Saturday count never mixes with its Sunday one.</p>
                    </div>
                    <div class="es-turn-card p-6" data-reveal="panel">
                        <h3 class="mb-2 text-base font-bold es-turn-band-ink">No hardware</h3>
                        <p class="text-sm leading-relaxed es-turn-band-muted">Whatever phone is in your pocket. The dashboard works on the same phone, or on a tablet propped at the desk.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 5. Zero at the gate                                          -->
    <!-- ============================================================ -->
    <section id="fee" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>05</span></div>
                <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">The fee</p>
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Nothing is taken <span class="es-turn-accent">at the gate.</span>
                </h2>
                <p class="es-turn-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Card sales run through your own connected Stripe or PayPal account. The provider charges you its standard processing rate directly, and the platform fee line is the one that stays at zero.
                </p>
            </div>

            <div class="grid items-start gap-8 lg:grid-cols-[1.05fr_1fr]">
                <div class="es-turn-card p-6 sm:p-8" data-reveal="panel">
                    <p class="es-turn-tag mb-5">One $25 ticket</p>
                    <dl class="space-y-3 text-sm">
                        <div class="es-turn-reg">
                            <dt class="es-turn-muted">Ticket price</dt>
                            <dd class="es-turn-ink es-turn-read">25.00</dd>
                        </div>
                        <div class="es-turn-reg">
                            <dt class="es-turn-muted">Event Schedule platform fee</dt>
                            <dd class="es-turn-accent es-turn-read text-base">0.00</dd>
                        </div>
                        <div class="es-turn-reg">
                            <dt class="es-turn-muted">Payment processing</dt>
                            <dd class="es-turn-muted es-turn-read text-xs">Stripe's or PayPal's rate, billed by them</dd>
                        </div>
                    </dl>
                    <div class="my-5" aria-hidden="true">
                        <hr class="es-turn-perf">
                    </div>
                    <p class="es-turn-ink text-sm font-semibold">The rest lands in your own Stripe or PayPal account.</p>
                    <p class="es-turn-muted mt-2 text-sm leading-relaxed">
                        Not in ours, and not on a payout schedule we control. Take cash at the door instead and there is nothing to process at all: add payment instructions to the confirmation email and mark the sale paid when you are handed the money.
                    </p>
                    <p class="es-turn-muted mt-4 text-xs leading-relaxed">
                        We are not going to put a competitor's fee table next to this. Check whatever you use today against your own last event and draw your own conclusion.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2" data-reveal-group="80">
                    <a href="{{ marketing_url('/stripe') }}" data-reveal class="es-turn-card es-turn-hover group flex flex-col p-6 transition-all duration-200 hover:shadow-md">
                        <svg aria-hidden="true" class="es-turn-accent mb-4 h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" /></svg>
                        <h3 class="es-turn-hover-title es-turn-ink mb-2 text-base font-bold transition-colors">Stripe</h3>
                        <p class="es-turn-muted mb-4 text-sm leading-relaxed">Cards, Apple Pay and Google Pay, into your own connected account.</p>
                        <span class="es-turn-hover-arrow es-turn-muted mt-auto inline-flex items-center gap-1 text-xs font-semibold transition-colors">
                            Learn more
                            <svg aria-hidden="true" class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </span>
                    </a>

                    <a href="{{ route('marketing.paypal') }}" data-reveal class="es-turn-card es-turn-hover group flex flex-col p-6 transition-all duration-200 hover:shadow-md">
                        <svg aria-hidden="true" class="es-turn-accent mb-4 h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                        <h3 class="es-turn-hover-title es-turn-ink mb-2 text-base font-bold transition-colors">PayPal</h3>
                        <p class="es-turn-muted mb-4 text-sm leading-relaxed">A PayPal balance or a card, into your own PayPal account, and one payment for a multi-event cart.</p>
                        <span class="es-turn-hover-arrow es-turn-muted mt-auto inline-flex items-center gap-1 text-xs font-semibold transition-colors">
                            Learn more
                            <svg aria-hidden="true" class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </span>
                    </a>

                    <a href="{{ marketing_url('/invoiceninja') }}" data-reveal class="es-turn-card es-turn-hover group flex flex-col p-6 transition-all duration-200 hover:shadow-md">
                        <svg aria-hidden="true" class="es-turn-accent mb-4 h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                        <h3 class="es-turn-hover-title es-turn-ink mb-2 text-base font-bold transition-colors">Invoice Ninja</h3>
                        <p class="es-turn-muted mb-4 text-sm leading-relaxed">Invoice or payment-link billing, for the buyers who need a real invoice.</p>
                        <span class="es-turn-hover-arrow es-turn-muted mt-auto inline-flex items-center gap-1 text-xs font-semibold transition-colors">
                            Learn more
                            <svg aria-hidden="true" class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </span>
                    </a>

                    <div data-reveal class="es-turn-card flex flex-col p-6">
                        <svg aria-hidden="true" class="es-turn-accent mb-4 h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        <h3 class="es-turn-ink mb-2 text-base font-bold">Payfast and Razorpay</h3>
                        <p class="es-turn-muted text-sm leading-relaxed">For events priced in South African rand (Payfast) or Indian rupees (Razorpay), paid into your own account.</p>
                    </div>

                    <div data-reveal class="es-turn-card flex flex-col p-6">
                        <svg aria-hidden="true" class="es-turn-accent mb-4 h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" /></svg>
                        <h3 class="es-turn-ink mb-2 text-base font-bold">Payment URL</h3>
                        <p class="es-turn-muted text-sm leading-relaxed">Send buyers to whatever you already run, and keep the ticket record here.</p>
                    </div>

                    <div data-reveal class="es-turn-card flex flex-col p-6">
                        <svg aria-hidden="true" class="es-turn-accent mb-4 h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        <h3 class="es-turn-ink mb-2 text-base font-bold">Cash at the door</h3>
                        <p class="es-turn-muted text-sm leading-relaxed">Hold the ticket unpaid, then mark it paid. Unpaid holds can auto-release after a set number of hours so the seats go back on sale.</p>
                    </div>
                </div>
            </div>

            {{-- The fee, worked at five prices. Figures come from $feeLadder above (TicketFees), so they
                 match /stripe and the fee calculator to the cent. --}}
            <div class="mt-14 grid items-start gap-8 lg:grid-cols-[1fr_1.05fr]">
                <div data-reveal>
                    <p class="es-turn-tag mb-4">How ticketing software charges</p>
                    <h3 class="es-turn-ink mb-4 text-2xl font-black tracking-tight">Three ways to be billed, and one bill everyone pays</h3>
                    <p class="es-turn-muted mb-4 text-sm leading-relaxed">
                        Every ticketing tool you look at charges in one of three shapes: a percentage plus a fixed
                        amount on each ticket, a flat amount per ticket, or a monthly subscription with nothing
                        per ticket. Many tools let you pass their share on to buyers as a service fee, which
                        changes the price your audience sees, not what the night costs.
                    </p>
                    <p class="es-turn-muted mb-4 text-sm leading-relaxed">
                        On top of any of them sits card processing, which nobody escapes. Here that is the only
                        deduction: Stripe charges it on your own account, and we add nothing. The table shows
                        Stripe's published US card rate, {{ $feeRateLabel }} per charge, on one ticket per order.
                    </p>
                    <p class="es-turn-muted text-sm leading-relaxed">
                        Read the last column before you price a cheap ticket. The fixed part of the fee weighs most
                        on a small price, so a few dollars of entry loses a far bigger share than a hundred-dollar
                        seat. For a door charge that small, cash at the door or a free registration may serve you
                        better. To put named platforms side by side at your own price and volume, use the
                        <x-link href="{{ marketing_url('/ticket-fee-calculator') }}" class="es-turn-link font-semibold">ticket fee calculator</x-link>.
                    </p>
                </div>

                <div class="es-turn-card p-4 sm:p-7" data-reveal="panel">
                    <div class="overflow-x-auto">
                        <table class="es-turn-table">
                            <caption class="es-turn-muted mb-4 text-left text-xs">
                                One ticket per order, USD, at Stripe's published US card rate. The platform fee is zero on every row.
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">Ticket</th>
                                    <th scope="col">Stripe's fee</th>
                                    <th scope="col">Platform fee</th>
                                    <th scope="col">You keep</th>
                                    <th scope="col" class="hidden sm:table-cell">Fee share</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($feeLadder as $rung)
                                    <tr>
                                        <th scope="row" class="es-turn-ink es-turn-num text-sm font-bold">{{ $feeMoney($rung['price']) }}</th>
                                        <td class="es-turn-muted es-turn-num text-sm">{{ $feeMoney($rung['fee']) }}</td>
                                        <td class="es-turn-accent es-turn-num text-sm font-bold">{{ $feeMoney(0) }}</td>
                                        <td class="es-turn-ink es-turn-num text-sm font-semibold">{{ $feeMoney($rung['keep']) }}</td>
                                        <td class="es-turn-muted es-turn-num hidden text-xs sm:table-cell">{{ $rung['share'] }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="es-turn-muted mt-4 text-xs leading-relaxed">
                        A priced ticket needs Pro, at {{ plan_price($proMonthly) }} a month whatever you sell. Stripe's
                        rate differs by country and card type, and PayPal sets its own; check yours in their dashboards.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 6. Before you upgrade: registration is free                  -->
    <!-- ============================================================ -->
    <section id="free" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>06</span></div>
                <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Before you upgrade</p>
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    You may not need <span class="es-turn-accent">any of this.</span>
                </h2>
                <p class="es-turn-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    If the event is free and you only want a headcount, the free plan already does it, with no cap and no payment method to connect. Pro starts where the money does. Read this before you pay us anything.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2" data-reveal-group="100">
                <div class="es-turn-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <h3 class="es-turn-ink text-lg font-black">Registration</h3>
                        <span class="es-turn-plan">Free</span>
                    </div>
                    <p class="es-turn-muted mb-5 text-sm leading-relaxed">A name and an email. No payment method to connect, no ticket types to configure.</p>
                    <ul class="es-turn-muted space-y-2.5 text-sm">
                        @foreach (['A Register button on your event page', 'An optional RSVP limit, counted per occurrence date', 'A confirmation email carrying the guest\'s own QR code, to scan at the door', 'Registration notes in that email: directions, parking, what to bring', 'Guests can cancel their own registration from the email link', 'Every registration listed on the Sales tab'] as $freeItem)
                            <li class="flex gap-2.5">
                                <svg aria-hidden="true" class="es-turn-accent mt-0.5 h-4 w-4 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                <span>{{ $freeItem }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="es-turn-muted mt-auto pt-5 text-xs leading-relaxed">Free on every plan. Newsletters are free too, up to 10 emails a month with each recipient counting as one, so you can email the people who came.</p>
                </div>

                <div class="es-turn-card flex flex-col p-7" data-reveal="panel">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <h3 class="es-turn-ink text-lg font-black">The moment there is a price on it</h3>
                        <span class="es-turn-plan es-turn-plan-pro">Pro</span>
                    </div>
                    <p class="es-turn-muted mb-5 text-sm leading-relaxed">Put a number in the price field and you are on Pro, which brings the rest of this page with it: {{ plan_price($proMonthly) }} a month with a {{ config('app.trial_days') }}-day free trial, and still zero platform fees.</p>
                    <ul class="es-turn-muted space-y-2.5 text-sm">
                        @foreach (['Ticket types with their own price, quantity and sales window', 'Promo codes, add-ons, gift cards and installment plans', 'Passes and season subscriptions across many events', 'Custom questions at checkout, and individual tickets per guest', 'The check-in dashboard and the sold-out waitlist', 'The ticket form embedded on the website you already have'] as $proItem)
                            <li class="flex gap-2.5">
                                <svg aria-hidden="true" class="es-turn-accent mt-0.5 h-4 w-4 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                <span>{{ $proItem }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="es-turn-muted mt-auto pt-5 text-xs leading-relaxed">Registration and ticketing are mutually exclusive on one event. Need free and paid side by side? Add a $0 ticket type next to the paid ones.</p>
                </div>
            </div>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 7. After the sale                                            -->
    <!-- ============================================================ -->
    <section id="after" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>07</span></div>
                <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">After the sale</p>
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    The part that happens <span class="es-turn-accent">on Monday.</span>
                </h2>
                <p class="es-turn-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The count at the gate is only useful if it survives the night. These are the eight things the Sales list does once the doors are shut.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4" data-reveal-group="70">
                @foreach ($afterSale as $afterRow)
                    @php [$aTitle, $aBody, $aPlan] = $afterRow; $aAnchor = $afterRow[3] ?? null; $aLink = $afterRow[4] ?? null; @endphp
                    <div @if ($aAnchor) id="{{ $aAnchor }}" @endif class="es-turn-card flex scroll-mt-24 flex-col p-6" data-reveal="panel">
                        <span class="es-turn-plan es-turn-plan-pro mb-3 self-start">{{ $aPlan }}</span>
                        <h3 class="es-turn-ink mb-2 text-base font-bold">{{ $aTitle }}</h3>
                        <p class="es-turn-muted text-sm leading-relaxed">{{ $aBody }}</p>
                        @if ($aLink)
                            <a href="{{ route($aLink[0]) }}" class="es-turn-link mt-auto inline-flex items-center gap-1 pt-4 text-sm font-semibold transition-colors">
                                {{ $aLink[1] }}
                                <svg aria-hidden="true" class="h-3.5 w-3.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="es-turn-muted mx-auto mt-8 max-w-3xl text-center text-sm" data-reveal>
                On eventschedule.com, sale notification emails and feedback requests go out, and gift cards go on sale, once your schedule has its own email settings.
            </p>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 7b. Before you choose: a buyer's guide (08)                  -->
    <!-- ============================================================ -->
    {{-- The questions are the ones that hold for any ticketing tool; each card's last line is how
         this one answers, with the tier from docs/FEATURES.md (priced tickets, refunds, the check-in
         dashboard, waitlist, promo codes, export: Pro; seating plans: Enterprise, venue schedules;
         QR scanning and ticket sales windows: every plan) and a link to the page that goes deeper. --}}
    @php
        $chooseGuide = [
            ['What comes off each ticket, and who pays it?', 'A platform fee, card processing, or both. Ask for the fee on your real price, not on an example, and ask whether it is added to what the buyer pays, because that changes the price on your poster.', 'No platform fee on any plan. Stripe or PayPal charge their processing on your own account. A ticket with a price needs Pro.', '#fee', 'The fee, worked'],
            ['Who holds the money until the event?', 'If the tool collects the payment itself, your ticket money sits in its account until it pays you. Find out when that is before you book a band or pay a deposit on the room.', 'The charge is created on your own Stripe or PayPal account, so the money is never ours to hold. Stripe pays it out to your bank on its usual schedule for your account.', marketing_url('/stripe'), 'Selling with Stripe'],
            ['Can one event carry several prices?', 'Early bird, standard, student and a table for six are four ticket types with their own price and stock, not four events. Look for sales windows that end on a date and a cap per order.', 'Each ticket type has its own price, quantity, optional sales start and end, and limit per order.', '#types', 'Ticket types'],
            ['How is capacity counted on a repeating event?', 'A weekly night with one shared pool of 200 can sell 200 seats for Friday and none for the rest. Capacity has to belong to each date.', 'Per date: a quantity of 200 is 200 for every date. A combined limit can cap all ticket types together, and a pass draws from one pool.', marketing_url('/features/recurring-events'), 'Recurring events'],
            ['What happens at the door?', 'A list on a clipboard does not stop a screenshot being used twice. You want each ticket admitted once, by any phone, without renting hardware.', 'A QR code per ticket and a scanner in the browser on every plan. A second scan is flagged. The live check-in dashboard is Pro.', marketing_url('/features/check-in'), 'Check-in'],
            ['Does a refund actually send the money back?', 'A refund that only marks the ticket leaves you sending money back by hand. Ask whether the money moves, whether a partial refund exists, and what happens to the ticket afterwards.', 'On Pro, Stripe, PayPal and Razorpay sales are refunded from the Sales list, in full or in part, and the money goes back through the provider. Refund there, not in the provider\'s dashboard, or the ticket keeps scanning.', route('marketing.docs.tickets').'#refunds', 'How refunds work'],
            ['What happens when it sells out?', 'Returned tickets are the easiest sales you will ever make, if someone is waiting for them. A waitlist that emails everyone at once starts a race instead.', 'On Pro a Join Waitlist button appears for the sold-out date. When a ticket comes back, one person at a time is emailed and gets a 24-hour head start before the next is told; the seat is not held.', marketing_url('/features/waitlist'), 'Waitlist'],
            ['Can you discount without giving the night away?', 'A code shared once on social media can end up everywhere. Usage limits, an expiry date and codes tied to one ticket type keep a discount where you meant it.', 'On Pro: percentage or fixed codes with usage limits, an expiry and chosen ticket types, plus a volume discount for bigger orders.', marketing_url('/features/promo-codes'), 'Promo codes'],
            ['Do your buyers need to pick a seat?', 'General admission sells by number. A theatre with numbered rows needs a seat map the buyer clicks, and a box office that can hold and move seats.', 'Seating plans are Enterprise and belong to venue schedules. Every other plan sells by quantity, which suits most rooms.', marketing_url('/features/allocated-seating'), 'Allocated seating'],
            ['Can you take your buyer list with you?', 'The people who bought are your audience for the next event. Check that you can export every buyer and every answer, not just a total.', 'On Pro the Sales list exports to CSV with buyers, amounts, codes, payment method, check-in status and custom answers. Webhooks are Pro too.', route('marketing.docs.tickets').'#export', 'Exporting sales'],
        ];
    @endphp

    <section id="choose" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>08</span></div>
                <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Before you choose</p>
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Ten questions for any <span class="es-turn-accent">ticketing software.</span>
                </h2>
                <p class="es-turn-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Ask them of every tool on your list, this one included. Each card says why the question
                    matters, then how Event Schedule answers it, so you can hold the others to the same standard.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2" data-reveal-group="70">
                @foreach ($chooseGuide as $gi => [$gQ, $gWhy, $gHere, $gHref, $gLink])
                    <div class="es-turn-card flex flex-col p-6" data-reveal="panel">
                        <p class="es-turn-accent es-turn-num mb-2 text-xs font-bold">{{ str_pad($gi + 1, 2, '0', STR_PAD_LEFT) }}</p>
                        <h3 class="es-turn-ink mb-2 text-base font-bold">{{ $gQ }}</h3>
                        <p class="es-turn-muted mb-4 text-sm leading-relaxed">{{ $gWhy }}</p>
                        <hr class="es-turn-perf mb-4" aria-hidden="true">
                        <p class="es-turn-ink mb-4 text-sm leading-relaxed"><span class="es-turn-tag me-1">Here</span> {{ $gHere }}</p>
                        <a href="{{ $gHref }}" class="es-turn-link mt-auto inline-flex items-center gap-1 text-sm font-semibold transition-colors">
                            {{ $gLink }}
                            <svg aria-hidden="true" class="h-3.5 w-3.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="mt-12" data-reveal>
                <h3 class="es-turn-ink mb-6 text-center text-xl font-black">Or start from the event in front of you</h3>
                <div class="grid gap-4 md:grid-cols-3" data-reveal-group="80">
                    @foreach ([
                        ['A free community night', 'You need registration, not ticketing: a name, an email and a QR code for the door. That costs nothing here, whatever your plan. Nor is there a payment method to connect.', marketing_url('/features/registration'), 'Free registration'],
                        ['A paid night every week', 'Check that capacity belongs to each date and that you can skip or move one date without touching the rest. Then work out what the fixed part of the card fee does to your price.', marketing_url('/features/recurring-events'), 'Recurring events'],
                        ['A seated show', 'Numbered seats need a seat map and a box office that can hold and move seats. Without one, sell sections as separate ticket types with their own stock.', marketing_url('/features/allocated-seating'), 'Allocated seating'],
                    ] as [$eTitle, $eBody, $eHref, $eLink])
                        <div class="es-turn-card flex flex-col p-6" data-reveal="panel">
                            <h4 class="es-turn-ink mb-2 text-base font-bold">{{ $eTitle }}</h4>
                            <p class="es-turn-muted mb-4 text-sm leading-relaxed">{{ $eBody }}</p>
                            <a href="{{ $eHref }}" class="es-turn-link mt-auto inline-flex items-center gap-1 text-sm font-semibold transition-colors">
                                {{ $eLink }}
                                <svg aria-hidden="true" class="h-3.5 w-3.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 7c. Switching from another tool (09)                         -->
    <!-- ============================================================ -->
    {{-- Checked: Import from Eventbrite copies events, ticket types and venues, not orders, and
         needs Pro (docs/ai-import #eventbrite-import); a calendar feed or a page's own event data is
         read without AI (#link-import); Import Attendees is Pro, 5,000 rows, Email the only required
         column, repeated emails in one import skipped, Send Email mails each paid row the checkout
         confirmation (docs/tickets #importing-attendees, FEATURES.md "Bulk attendee import"); the
         currency locks once an event has taken money (docs/tickets #currency-lock). --}}
    <section id="switch" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>09</span></div>
                <p class="es-turn-tag mb-4" data-reveal style="--reveal-delay: 0.05s;">Switching</p>
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Moving tickets mid-season, <span class="es-turn-accent">without a second door.</span>
                </h2>
                <p class="es-turn-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The risk in changing ticketing tools is not the setup. It is a night where some guests hold
                    the old ticket, some hold the new one, and the door has two lists. Five steps avoid it.
                </p>
            </div>

            <ol class="space-y-4" data-reveal-group="80">
                @foreach ([
                    ['01', 'Pick the moment sales move', 'Decide which event is the first one sold here and stop selling it on the old platform before you open it here. Two systems selling one room will sell the same seats twice.'],
                    ['02', 'Bring the events over', 'Import from Eventbrite, on Pro, copies your events with their ticket types and venues. From anywhere else, paste the link to your events page into Import Events: a calendar feed, or a page that publishes its events as data, is read directly. Set each event\'s currency before the first sale, because it locks once an event has taken money.'],
                    ['03', 'Bring the people who already bought', 'Orders do not travel with the events. Export the attendee list from the old system and load it with Import, on the Sales page (Pro): up to 5,000 rows at a time, with Email the only required column. Give a buyer with several tickets one row and a Quantity, because a repeated email in one import is skipped. Turn on Send Email and each paid attendee gets the same confirmation, QR code included, as somebody who bought here.'],
                    ['04', 'Run one door', 'With the earlier buyers imported, every ticket for the night is on one list. One scanner admits them all, and the check-in count is the whole room, not the half that bought last.'],
                    ['05', 'Move the links last', 'Swap the buy links on your website, your social profiles and your mailing list for the event page, or put the ticket embed where the old widget was. Leave the old event page up with a line pointing here until its date has passed.'],
                ] as [$mNum, $mTitle, $mBody])
                    <li class="es-turn-card flex gap-5 p-6" data-reveal>
                        <span class="es-turn-accent es-turn-num flex-none text-2xl font-black" aria-hidden="true">{{ $mNum }}</span>
                        <div>
                            <h3 class="es-turn-ink mb-1.5 text-base font-bold">{{ $mTitle }}</h3>
                            <p class="es-turn-muted text-sm leading-relaxed">{{ $mBody }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>

            <p class="es-turn-muted mx-auto mt-8 max-w-3xl text-center text-sm" data-reveal>
                The details are in the user guide:
                <x-link href="{{ route('marketing.docs.ai_import') }}#eventbrite-import" class="es-turn-link font-semibold">Import from Eventbrite</x-link>,
                <x-link href="{{ route('marketing.docs.tickets') }}#importing-attendees" class="es-turn-link font-semibold">importing attendees</x-link>
                and
                <x-link href="{{ route('marketing.docs.tickets') }}#currency-lock" class="es-turn-link font-semibold">the currency lock</x-link>.
                Leaving Eventbrite in particular?
                <x-link href="{{ marketing_url('/switch-from-eventbrite') }}" class="es-turn-link font-semibold">Switching from Eventbrite</x-link>
                walks through it.
            </p>
        </div>
    </section>

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 8. Three steps                                               -->
    <!-- ============================================================ -->
    <section class="scroll-mt-24 py-20 lg:py-24">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <h2 class="es-balance es-turn-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal>
                    Three steps
                </h2>
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-3" data-reveal-group="120">
                @foreach ($steps as [$stepNum, $stepTitle, $stepBody])
                    <div class="es-turn-card p-7" data-reveal="panel">
                        <div class="es-turn-accent es-turn-num mb-3 text-2xl font-black">{{ $stepNum }}</div>
                        <h3 class="es-turn-ink mb-2 text-lg font-bold">{{ $stepTitle }}</h3>
                        <p class="es-turn-muted text-sm leading-relaxed">{{ $stepBody }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <hr class="es-turn-perf mx-auto max-w-7xl" aria-hidden="true">

    <!-- ============================================================ -->
    <!-- 9. FAQ                                                       -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <div class="es-turn-mark mb-6" data-reveal aria-hidden="true"><span>10</span></div>
                <h2 class="es-balance es-turn-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Frequently asked questions
                </h2>
                <p class="es-turn-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    What people ask before they put their door money through somebody else's software.
                </p>
            </div>

            <div class="space-y-3" data-reveal-group="80">
                @foreach ($faqs as $faqIndex => $faq)
                    <details name="faq" class="es-turn-card es-turn-hover group p-6 transition-all duration-200" data-reveal>
                        <summary class="es-turn-ink flex cursor-pointer items-start gap-3 font-semibold">
                            <span class="es-turn-accent es-turn-num flex-none text-sm font-bold" aria-hidden="true">{{ str_pad($faqIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="es-turn-hover-title flex-1 transition-colors">{{ $faq['q'] }}</span>
                            <svg aria-hidden="true" class="es-turn-muted mt-0.5 h-5 w-5 flex-none transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                        </summary>
                        <p class="faq-answer es-turn-muted mt-4 leading-relaxed ps-9">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <x-marketing.related-pages />

    <!-- ============================================================ -->
    <!-- 10. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="es-turn-band noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>
                <div class="relative z-10">
                    <p class="es-turn-tag mb-4">Zero platform fees</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Sell the ticket. <span class="es-turn-lit">Keep the ticket.</span>
                    </h2>
                    <p class="mx-auto mb-10 max-w-2xl text-lg es-turn-band-muted">
                        Publishing your events, taking free registrations and scanning at the door are free forever, with no monthly ceiling on any of them. Charge for a seat, and add the live check-in dashboard and the waitlist, for {{ plan_price($proMonthly) }} a month. Nothing is taken at the gate either way.
                    </p>

                    {{-- The last register. The hero's counter climbed to 142; this one never
                         moves, and it is the one the page has been arguing about all along. --}}
                    <div class="es-turn-plate mx-auto mb-10 max-w-sm p-6 text-left">
                        <p class="es-turn-plate-muted mb-2 text-xs font-semibold uppercase tracking-widest">Platform fee taken</p>
                        <div class="es-turn-count">0.00</div>
                        <div class="es-turn-seam my-5" aria-hidden="true"></div>
                        <p class="es-turn-plate-muted text-xs leading-relaxed">
                            The other register on the same machine. It counted 142 admissions tonight and charged for none of them.
                        </p>
                    </div>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-4 sm:px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-base font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0">
                            <span class="shrink-0 select-none font-mono text-sm text-gray-400 sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up?intent=sell') }}" class="es-turn-btn group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-2xl px-8 py-4 text-lg font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            <span class="relative z-10 flex items-center gap-2">
                                Start for free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="mt-6 text-sm es-turn-band-muted">No credit card required</p>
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
                        <span class="pointer-events-none absolute top-1/2 -translate-y-1/2 whitespace-nowrap rounded-full es-turn-tip border px-3 py-1 text-xs font-medium opacity-0 shadow-lg transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100 ltr:right-full ltr:mr-3 rtl:left-full rtl:ml-3">{{ $sectionLabel }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    </div>

    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
