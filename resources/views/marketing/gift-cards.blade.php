<x-marketing-layout :hp="true">
    <x-slot name="title">Sell Gift Cards for Events: Amounts, Expiry and Redemption</x-slot>
    <x-slot name="description">How to sell gift cards for your events: choosing amounts, expiry rules, how redemption works and the holiday rush. Balance-tracked cards on the Pro plan.</x-slot>
    <x-slot name="breadcrumbTitle">Gift Cards</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule - Gift Cards"
        description="Sell balance-tracked gift cards your customers buy for someone else and redeem toward tickets for any event on your schedule. Set denominations, deliver by email, and track every card." />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        /* --- Surfaces --------------------------------------------- */
        .es-gift-panel {
            background-color: #fbfbfe;
            border: 1px solid rgba(18, 22, 31, 0.11);
            border-radius: 0.75rem;
        }
        .dark .es-gift-panel {
            background-color: #161a23;
            border-color: rgba(233, 236, 245, 0.13);
        }
        .es-gift-sub {
            background-color: #eaecf4;
            border-radius: 0.5rem;
        }
        .dark .es-gift-sub { background-color: #1e2330; }
        .es-gift-tint {
            background-color: #e6ebf9;
            border: 1px solid rgba(31, 80, 220, 0.22);
            border-radius: 0.75rem;
        }
        .dark .es-gift-tint {
            background-color: #182342;
            border-color: rgba(149, 179, 255, 0.26);
        }
        /* Section separators and list dividers. These are page-local rules
           rather than arbitrary-value Tailwind borders on purpose: this
           campaign never runs a build, so a
           `border-[rgba(18,22,31,0.1)]` that is not already in
           public/build/assets/marketing-app-*.css paints nothing at all. */
        .es-gift-rule-t { border-top: 1px solid rgba(18, 22, 31, 0.1); }
        .dark .es-gift-rule-t { border-top-color: rgba(233, 236, 245, 0.1); }
        .es-gift-split > * + * { border-top: 1px solid rgba(18, 22, 31, 0.1); }
        .dark .es-gift-split > * + * { border-top-color: rgba(233, 236, 245, 0.1); }
        .es-gift-micro { font-size: 0.62rem; }

        .es-gift-num {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
            font-variant-numeric: tabular-nums;
        }

        /* --- The envelope ----------------------------------------- */
        .es-gift-tuck { position: relative; }
        .es-gift-env {
            position: relative;
            z-index: 2;
            margin-top: -1.6rem;
            padding: 3.5rem 1.5rem 1.5rem;
            background-color: #e8eaf3;
            border: 1px solid rgba(18, 22, 31, 0.12);
            border-radius: 0 0 0.85rem 0.85rem;
            box-shadow: 0 24px 50px -34px rgba(18, 22, 31, 0.6);
        }
        .dark .es-gift-env {
            background-color: #1a1f2b;
            border-color: rgba(233, 236, 245, 0.12);
            box-shadow: 0 24px 50px -30px rgba(0, 0, 0, 0.9);
        }
        /* The flap, folded down over the card. A shape, not an outline. */
        .es-gift-env::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3rem;
            background-image: linear-gradient(180deg, #dfe2ee, #ccd2e4);
            clip-path: polygon(0 0, 100% 0, 50% 100%);
        }
        .dark .es-gift-env::before {
            background-image: linear-gradient(180deg, #262d40, #1e2432);
        }
        .es-gift-addr {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.74rem;
            color: #4b5261;
        }
        .dark .es-gift-addr { color: #a3abbd; }
        .es-gift-note {
            font-style: italic;
            color: #12161f;
            border-top: 1px dashed rgba(18, 22, 31, 0.22);
        }
        .dark .es-gift-note {
            color: #e9ecf5;
            border-top-color: rgba(233, 236, 245, 0.22);
        }

        /* --- The card: a FIXED printed object --------------------- */
        .es-gift-card {
            position: relative;
            overflow: hidden;
            z-index: 1;
            padding: 1.5rem 1.5rem 2.6rem;
            border-radius: 0.85rem;
            background-color: #132a5e;
            background-image:
                repeating-linear-gradient(58deg, rgba(255, 255, 255, 0.05) 0 1px, transparent 1px 6px),
                repeating-linear-gradient(-58deg, rgba(255, 255, 255, 0.04) 0 1px, transparent 1px 7px),
                linear-gradient(152deg, #16306b 0%, #0d1c40 100%);
            box-shadow: 0 20px 44px -26px rgba(9, 18, 44, 0.85);
            color: #ffffff;
        }
        .es-gift-card-rule { height: 1px; background-color: rgba(255, 255, 255, 0.18); }
        .es-gift-card-muted { color: #b9c9ea; }
        .es-gift-amount {
            font-size: clamp(2.5rem, 7vw, 3.5rem);
            font-weight: 900;
            line-height: 1;
            letter-spacing: -0.03em;
            font-variant-numeric: tabular-nums;
            background-image: linear-gradient(118deg, #dbe9ff, #a8cbff);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .es-gift-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 1.05rem;
            font-weight: 700;
            color: #ffffff;
        }
        /* A stamp box: a bordered square of print, which is typography. */
        .es-gift-stamp {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 3.4rem;
            height: 3.9rem;
            border: 1px dashed rgba(255, 255, 255, 0.4);
            border-radius: 0.3rem;
            background-color: rgba(255, 255, 255, 0.06);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.6rem;
            line-height: 1.25;
            color: #ffffff;
        }
        /* Foil sweep. Transform only: the band diff samples opacity. */
        .es-gift-shine {
            position: absolute;
            top: -60%;
            bottom: -60%;
            left: -40%;
            width: 22%;
            background-image: linear-gradient(90deg, rgba(255, 255, 255, 0) 0%, rgba(255, 255, 255, 0.16) 50%, rgba(255, 255, 255, 0) 100%);
            transform: rotate(14deg) translateX(0);
            animation: es-gift-sweep 7s ease-in-out infinite;
        }
        @keyframes es-gift-sweep {
            0%, 12% { transform: rotate(14deg) translateX(0); }
            60%, 100% { transform: rotate(14deg) translateX(780%); }
        }
        .es-gift-float { animation: es-gift-bob 6.5s ease-in-out infinite; }
        @keyframes es-gift-bob {
            0%, 100% { transform: translateY(0) rotate(-0.5deg); }
            50% { transform: translateY(-10px) rotate(0.5deg); }
        }

        /* --- The handoff ------------------------------------------ */
        .es-gift-hand { display: grid; gap: 1.5rem; }
        @media (min-width: 1024px) {
            .es-gift-hand {
                grid-template-columns: 1fr auto 1fr;
                align-items: stretch;
                gap: 2rem;
            }
        }

        /* The seam between the two halves of the handoff. A perforation
           texture, horizontal when stacked and vertical side by side. */
        .es-gift-seam {
            background-image: radial-gradient(circle, rgba(18, 22, 31, 0.32) 1.4px, transparent 1.7px);
            background-size: 9px 9px;
            background-repeat: repeat-x;
            background-position: center;
            height: 9px;
            width: 100%;
            align-self: center;
        }
        .dark .es-gift-seam {
            background-image: radial-gradient(circle, rgba(233, 236, 245, 0.34) 1.4px, transparent 1.7px);
        }
        @media (min-width: 1024px) {
            .es-gift-seam {
                height: auto;
                width: 9px;
                align-self: stretch;
                background-repeat: repeat-y;
            }
        }

        /* --- The register ----------------------------------------- */
        .es-gift-table {
            width: 100%;
            border-collapse: collapse;
            font-variant-numeric: tabular-nums;
        }
        .es-gift-table th,
        .es-gift-table td {
            padding: 0.7rem 0.5rem;
            text-align: left;
            vertical-align: baseline;
        }
        .es-gift-table thead th {
            font-size: 0.62rem;
            font-weight: 700;
            color: #4b5261;
            border-bottom: 1px solid rgba(18, 22, 31, 0.16);
        }
        .dark .es-gift-table thead th { color: #a3abbd; border-bottom-color: rgba(233, 236, 245, 0.18); }
        .es-gift-table tbody tr + tr th,
        .es-gift-table tbody tr + tr td { border-top: 1px dashed rgba(18, 22, 31, 0.16); }
        .dark .es-gift-table tbody tr + tr th,
        .dark .es-gift-table tbody tr + tr td { border-top-color: rgba(233, 236, 245, 0.16); }
        .es-gift-table tfoot th,
        .es-gift-table tfoot td {
            border-top: 2px solid rgba(18, 22, 31, 0.2);
            font-weight: 700;
        }
        .dark .es-gift-table tfoot th,
        .dark .es-gift-table tfoot td { border-top-color: rgba(233, 236, 245, 0.22); }
        .es-gift-figure {
            text-align: right;
            white-space: nowrap;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        .es-gift-out { color: #12161f; }
        .dark .es-gift-out { color: #e9ecf5; }
        .es-gift-in { color: #1f50dc; }
        .dark .es-gift-in { color: #95b3ff; }

        /* --- Chips and plan tags ---------------------------------- */
        .es-gift-chip {
            display: inline-flex;
            align-items: center;
            border: 1px solid rgba(18, 22, 31, 0.2);
            border-radius: 999px;
            padding: 0.1rem 0.55rem;
            font-size: 0.66rem;
            font-weight: 700;
            color: #12161f;
            white-space: nowrap;
        }
        .dark .es-gift-chip { border-color: rgba(233, 236, 245, 0.24); color: #e9ecf5; }
        /* Plan tiers ONLY. Never reuse these for a card state. */
        .es-gift-plan {
            display: inline-flex;
            align-items: center;
            border: 1px solid transparent;
            border-radius: 999px;
            padding: 0.1rem 0.5rem;
            font-size: 0.6rem;
            font-weight: 700;
        }
        .es-gift-plan-free { border-color: rgba(18, 22, 31, 0.22); color: #4b5261; }
        .dark .es-gift-plan-free { border-color: rgba(233, 236, 245, 0.26); color: #a3abbd; }
        .es-gift-plan-pro {
            border-color: rgba(31, 80, 220, 0.5);
            background-color: #e6ebf9;
            color: #1f50dc;
        }
        .dark .es-gift-plan-pro {
            border-color: rgba(149, 179, 255, 0.45);
            background-color: #182342;
            color: #95b3ff;
        }
        .es-gift-ghost {
            border: 1px solid rgba(18, 22, 31, 0.22);
            color: #12161f;
            transition: border-color 0.2s ease, background-color 0.2s ease;
        }
        .es-gift-ghost:hover { border-color: rgba(31, 80, 220, 0.5); background-color: #e6ebf9; }
        .dark .es-gift-ghost { border-color: rgba(233, 236, 245, 0.24); color: #e9ecf5; }
        .dark .es-gift-ghost:hover { border-color: rgba(149, 179, 255, 0.45); background-color: #182342; }
        .es-gift-band-panel {
            background-color: #182342;
            border: 1px solid rgba(149, 179, 255, 0.2);
            border-radius: 0.75rem;
        }
        .es-gift-band-sub {
            background-color: #131a31;
            border-radius: 0.5rem;
        }
        .es-gift-band-rule { height: 1px; background-color: rgba(233, 236, 245, 0.16); }

        /* The finale is the same envelope, sealed and franked: the band
           carries the flap on its top edge (the hero's clip-path idiom,
           inverted into the dark stock) and a stamp cancelled by
           postmark bars. Both use fixed values, because the band is a
           pinned object. `noise::before` is already taken by the shared
           texture, so the flap has to be `::after`. */
        .es-gift-seal { padding-top: 5.5rem; }
        @media (min-width: 1024px) {
            .es-gift-seal { padding-top: 7.5rem; }
        }
        .es-gift-seal::after {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3.25rem;
            background-image: linear-gradient(180deg, #1c2848, #141b30);
            clip-path: polygon(0 0, 100% 0, 50% 100%);
            pointer-events: none;
            z-index: 1;
        }
        /* Franked stamp: the hero's stamp box, cancelled by postmark
           bars. Bars are abstract strokes, not a drawing. */
        .es-gift-frank { position: relative; display: inline-flex; }
        .es-gift-frank::after {
            content: "";
            position: absolute;
            top: 50%;
            left: -1.5rem;
            right: -1.5rem;
            height: 1.5rem;
            transform: translateY(-50%) rotate(-8deg);
            background-image: repeating-linear-gradient(180deg, rgba(255, 255, 255, 0.17) 0 1.5px, transparent 1.5px 9px);
            pointer-events: none;
        }

        /* Shared chrome that is hard-coded brand blue. */

        @media (prefers-reduced-motion: reduce) {
            .es-gift-shine, .es-gift-float { animation: none !important; }
            .es-gift-shine { transform: rotate(14deg) translateX(240%); }
        }
    </style>

    @php
        // ONE card runs through the whole page, so no two figures can
        // disagree. Its life:
        //   issued $100 -> spends $40 on Friday Jazz -> spends its last
        //   $60 on the Sunday Matinee (an $81 order, so the buyer tops
        //   up $21) -> that order is cancelled, and the $60 goes back.
        // The code is a real GiftCard::generateCode() shape: 12
        // characters from an alphabet with no I, O, 0 or 1, printed in
        // three groups of four by GiftCard::formattedCode().
        $card = [
            'schedule' => 'Harbour Lights Sessions',
            'amount' => '$100',
            'code' => 'KM4T-9PQX-H2RB',
            'buyer' => 'Dana',
            'recipient' => 'Alex',
            'recipient_email' => 'alex@example.com',
            'message' => 'For the Friday sessions. Pick whichever ones you like.',
            'valid_until' => 'Mar 14, 2027',
        ];

        // The register: entry, what happened, what moved, balance after.
        // 'in' rows are money going ON to the card.
        $register = [
            ['Issued', 'Payment confirmed, card emailed to Alex', '+$100', '$100', true],
            ['Redeemed', '2 tickets, Friday Jazz Session', '-$40', '$60', false],
            ['Redeemed', '3 tickets, Sunday Matinee', '-$60', '$0', false],
            ['Returned', 'Sunday Matinee order cancelled', '+$60', '$60', true],
        ];

        // The order the register's third row came from. The gift card is
        // applied last, against what is left after the promo code.
        $order = [
            ['3 tickets, Sunday Matinee', '$90', false],
            ['Promo code SPRING10', '-$9', false],
            ['Gift card KM4T-9PQX-H2RB', '-$60', true],
        ];

        // Every state a card can be in, as the Gift Cards tab shows it.
        $states = [
            ['Pending Payment', 'Bought, not paid for yet. A cash card sits here until you mark it paid.'],
            ['Active', 'Paid for, in date, with balance left. This is the only state that can be spent.'],
            ['Used up', 'The balance reached zero, so there is nothing left to spend. The card stays open, because a cancelled order puts its money back on.'],
            ['Expired', 'Past its validity date. Set no validity period and a card never lands here.'],
            ['Cancelled', 'Stopped by you, or abandoned at the payment step. It cannot be spent again.'],
            ['Refunded', 'Stopped by you after the money came in. Past redemptions are kept.'],
            ['Payment review', 'What arrived did not match the face value, so it waits for you to check the charge.'],
        ];

        // The buyer picks from a fixed list, so the mock is a fixed list.
        // The second value marks the one shown as chosen.
        $amountChips = [
            ['$25', false],
            ['$50', false],
            ['$100', true],
            ['$150', false],
            ['$250', false],
        ];

        $settings = [
            ['Amounts', 'The denominations buyers can pick, up to twelve of them. There is no free-entry box: an amount that is not on your list is refused.'],
            ['Currency', 'One currency per schedule. A card can only be spent at events priced in it, and the checkout says so plainly if they do not match.'],
            ['Valid for', 'A number of days, or empty for no expiry at all. The clock starts when the payment clears, so a card waiting on cash does not quietly burn its validity.'],
            // RoleUpdateRequest accepts cash, stripe, invoiceninja and payment_url only: the gift card
            // controller never adopted the gateway seam, so PayPal, Payfast and Razorpay cannot sell a card.
            ['How they pay', 'Stripe, Invoice Ninja, a payment link, or cash. PayPal, Payfast and Razorpay cannot take gift card payments, even when they are connected for tickets. Cash cards stay pending until you mark them paid, and only then is the recipient emailed.'],
        ];

        $actions = [
            ['Mark Paid', 'Activate a cash card once the money is in your hand. That is the moment the recipient is emailed the code.'],
            ['Resend email', 'Send the card to the recipient again when it is lost in a mailbox somewhere.'],
            ['Cancel', 'Stop a card being redeemed, whether it was ever paid for or not. Once cancelled it cannot be spent again.'],
            // Status only (GiftCardController::handleAction). Ticket sales now refund through Stripe,
            // PayPal and Razorpay, so the difference is said rather than left to be assumed.
            ['Refund', 'Stop a paid card. Past redemptions stay as they are. Unlike a Stripe, PayPal or Razorpay ticket refund, this moves no money: you return it in your own payment provider.'],
        ];

        $faqs = [
            [
                'q' => 'How do I sell gift cards for my events?',
                'a' => 'Open your schedule\'s Edit page, go to the Tickets tab and open its Gift cards row. Turn on Enable gift cards, add the amounts you want to sell, choose the currency, set how many days a card is valid for (or leave it empty for no expiry), pick how buyers pay, and save. On eventschedule.com the schedule also needs its own email settings, because the card is delivered by email. Once it is live, a Gift Cards button appears on your schedule page and a link under the tickets on your event pages, and the row gives you a purchase link to share. Selling gift cards is on the Pro plan.',
            ],
            [
                'q' => 'What amounts should event gift cards come in?',
                'a' => 'Work from your ticket prices. Three to five amounts usually cover it: one around the price of a single ticket, one for two tickets, one for a pair at your dearest show, and a larger one for a season or a workplace present. Leave a little headroom above a ticket price so a price rise does not leave the card short. You can save up to twelve amounts, and buyers choose from your list rather than typing their own.',
            ],
            [
                'q' => 'Should event gift cards have an expiry date?',
                'a' => 'Many organizers choose none, because a card that never expires never leads to an awkward conversation, and the outstanding balance simply stays on the books until it is spent. If you do set one, make it generous, show it before purchase and print it on the card, which Event Schedule does for you. Laws on gift card expiry differ between countries and regions, and some limit it, so check what applies where you sell before choosing a period.',
            ],
            [
                'q' => 'What can a gift card be spent on?',
                'a' => 'A gift card can be redeemed toward tickets for any event on the schedule that sold it, including events you add later. It works when the event is priced in the same currency as the card.',
            ],
            [
                'q' => 'Which plan includes gift cards?',
                'a' => 'Selling gift cards is a Pro feature, at '.plan_price($proMonthly).' a month. Redeeming a card that has already been bought always works, even if you later turn selling off, because a sold card is an outstanding liability rather than a feature.',
            ],
        ];

    @endphp

    <div>

    <!-- ============================================================ -->
    <!-- 1. Hero: the card in the envelope                            -->
    <!-- ============================================================ -->
    {{-- The nav overlays the top of the page, so the hero carries its own
         top padding rather than letting the envelope sit under it. --}}
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden pb-16 pt-28">
        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-12 lg:grid-cols-2 lg:gap-16">
                <div>
                    <h1 class="es-balance mb-7 text-[2.6rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="block hp-label es-fade-up es-d-1 mb-5">Sell gift cards</x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">Sold to one person.</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="hp-ink-grad">Spent by another</span>.</span></span>
                    </h1>

                    <p class="hp-muted es-fade-up es-d-2 mb-9 max-w-xl text-lg sm:text-xl">
                        A gift card is the only thing you sell that has two customers: the one who pays
                        and the one who turns up. You set the amounts. They write the message. The
                        balance follows the code until it runs out.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col gap-3 sm:flex-row">
                        <a href="{{ app_url('/sign_up?intent=sell') }}" class="hp-cta inline-flex items-center justify-center gap-2 rounded-lg px-7 py-4 text-base font-semibold">
                            Get started free
                            <svg aria-hidden="true" class="h-5 w-5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                        <a href="#register" class="es-gift-ghost inline-flex items-center justify-center gap-2 rounded-lg px-7 py-4 text-base font-semibold">
                            See how the balance works
                            <svg aria-hidden="true" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                        </a>
                    </div>
                </div>

                <!-- The object: a printed card tucked into an addressed
                     envelope. The card is pinned to render identically in
                     both colour modes. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="es-gift-tuck es-gift-float mx-auto max-w-md">
                        <div class="es-gift-card">
                            <div class="es-gift-shine" aria-hidden="true"></div>
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="es-gift-num es-gift-micro es-gift-card-muted font-bold uppercase tracking-[0.22em]">Gift card</p>
                                    <p class="mt-1 text-sm font-semibold text-white">{{ $card['schedule'] }}</p>
                                </div>
                                <div class="es-gift-stamp shrink-0" aria-hidden="true">
                                    <span>ANY</span>
                                    <span>EVENT</span>
                                </div>
                            </div>

                            <p class="es-gift-amount mt-6">{{ $card['amount'] }}</p>
                            <p class="es-gift-card-muted mt-2 text-xs">Balance remaining</p>

                            <div class="es-gift-card-rule my-5" aria-hidden="true"></div>

                            <p class="es-gift-card-muted es-gift-micro font-bold uppercase tracking-[0.2em]">Code</p>
                            <p class="es-gift-code mt-1" dir="ltr">{{ $card['code'] }}</p>
                            <p class="es-gift-card-muted es-gift-num mt-4 text-xs">Valid until {{ $card['valid_until'] }}</p>
                        </div>

                        <div class="es-gift-env">
                            <p class="es-gift-addr">To {{ $card['recipient'] }} &middot; {{ $card['recipient_email'] }}</p>
                            <p class="es-gift-addr mt-1">From {{ $card['buyer'] }}</p>
                            <p class="es-gift-note mt-4 pt-4 text-sm">&ldquo;{{ $card['message'] }}&rdquo;</p>
                        </div>
                    </div>

                    <p class="hp-muted mt-6 text-center text-xs">
                        Twelve characters, printed in three groups of four. No I, O, 0 or 1 in the alphabet, so nobody mistypes it.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. The handoff (01)                                          -->
    <!-- ============================================================ -->
    <section id="handoff" class="es-gift-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The handoff</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Two people, <span class="hp-ink-grad">one code</span>.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The buyer never uses what they paid for, so the form asks for both of them by name.
                    Everything after that follows the code.
                </p>
            </div>

            <div class="es-gift-hand" data-reveal-group="110">
                <div class="es-gift-panel hp-lift p-6 sm:p-7" data-reveal="left">
                    <p class="hp-label mb-3">The buyer pays</p>
                    <h3 class="hp-ink mb-4 text-xl font-bold">{{ $card['buyer'] }}, who is not coming</h3>
                    <ul class="space-y-3">
                        @foreach ([
                            'Picks one of your amounts on the gift card page.',
                            'Leaves their own name and email, so the receipt has somewhere to go.',
                            'Names the recipient, and can write a personal message of up to 500 characters.',
                            'Pays with whichever method you chose.',
                        ] as $step)
                            <li class="flex items-start gap-2.5">
                                <svg aria-hidden="true" class="hp-accent mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                <span class="hp-muted text-sm">{{ $step }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="es-gift-seam" aria-hidden="true"></div>

                <div class="es-gift-panel hp-lift p-6 sm:p-7" data-reveal="right">
                    <p class="hp-label mb-3">The recipient spends</p>
                    <h3 class="hp-ink mb-4 text-xl font-bold">{{ $card['recipient'] }}, who is</h3>
                    <ul class="space-y-3">
                        @foreach ([
                            'Gets an email holding the card, the code and the message.',
                            'Opens a page showing the balance, the original value and any expiry date.',
                            'Enters the code at checkout for any event on the schedule.',
                            'Comes back with the same code until the balance is gone.',
                        ] as $step)
                            <li class="flex items-start gap-2.5">
                                <svg aria-hidden="true" class="hp-accent mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                <span class="hp-muted text-sm">{{ $step }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="mt-6 grid gap-4 md:grid-cols-3" data-reveal-group="90">
                @foreach ([
                    ['Three emails leave', 'The recipient gets the card. The buyer gets a receipt, with the code on it as a backup. You get a sale notification, if you have new-sale emails switched on.'],
                    ['Or the same person twice', 'Send to myself makes the buyer the recipient, which is how a regular tops up their own credit rather than buying a present.'],
                    ['Nothing to print or post', 'The code is the card. There is no plastic to order, no stock to hold, and nothing to reprint when somebody loses it.'],
                ] as [$t, $d])
                    <div class="es-gift-panel hp-lift p-6" data-reveal>
                        <h3 class="hp-ink mb-2 text-base font-bold">{{ $t }}</h3>
                        <p class="hp-muted text-sm">{{ $d }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. The register (02)                                         -->
    <!-- ============================================================ -->
    <section id="register" class="es-gift-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The register</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    A balance, <span class="hp-ink-grad">not a coupon</span>.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Every code carries its own running total. Spend less than it holds and the rest
                    waits for next time. Spend more and it pays what it can. Cancel the order, or
                    refund it in full, and the money goes back on.
                </p>
            </div>

            <div class="es-gift-panel mx-auto max-w-3xl overflow-hidden p-5 sm:p-7" data-reveal="panel">
                <div class="mb-5 flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="hp-ink text-lg font-bold">One card, four entries</h3>
                    <span class="es-gift-num hp-muted text-xs" dir="ltr">{{ $card['code'] }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="es-gift-table text-sm">
                        <caption class="sr-only">The life of one $100 gift card: what was issued, what each order took off it, and the balance left after every entry.</caption>
                        <thead>
                            <tr>
                                <th scope="col">Entry</th>
                                <th scope="col">What happened</th>
                                <th scope="col" class="es-gift-figure">Amount</th>
                                <th scope="col" class="es-gift-figure">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($register as [$entry, $what, $amount, $balance, $isIn])
                                <tr>
                                    <th scope="row" class="hp-ink whitespace-nowrap font-bold">{{ $entry }}</th>
                                    <td class="hp-muted">{{ $what }}</td>
                                    <td class="es-gift-figure {{ $isIn ? 'es-gift-in' : 'es-gift-out' }} font-semibold">{{ $amount }}</td>
                                    <td class="es-gift-figure hp-ink font-semibold">{{ $balance }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" class="hp-ink whitespace-nowrap">Balance</th>
                                <td class="hp-muted text-xs font-normal">Active, and spendable at the next event</td>
                                <td class="es-gift-figure hp-muted text-xs font-normal">of $100</td>
                                <td class="es-gift-figure hp-accent">$60</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <p class="hp-muted es-gift-rule-t mt-5 pt-4 text-xs">
                    That third entry is an $81 order the card could not cover on its own. It paid its
                    last $60 and the customer paid the remaining $21. When the order was cancelled,
                    the $60 went back on to the card rather than evaporating.
                </p>
            </div>

            <div class="mx-auto mt-6 grid max-w-3xl gap-4 sm:grid-cols-2" data-reveal-group="90">
                <div class="es-gift-panel hp-lift p-6" data-reveal>
                    <h3 class="hp-ink mb-2 text-base font-bold">Open a card, see its whole story</h3>
                    <p class="hp-muted text-sm">
                        The Gift Cards tab on your Sales page lists every card you have sold. Open one
                        and you get the buyer, the recipient, the message they wrote, and every order
                        the card was spent on.
                    </p>
                </div>
                <div class="es-gift-panel hp-lift p-6" data-reveal>
                    <h3 class="hp-ink mb-2 text-base font-bold">What you still owe, in one figure</h3>
                    <p class="hp-muted text-sm">
                        The tab header totals the outstanding balance across every active card, per
                        currency. That is money already collected and not yet delivered, which is
                        worth knowing before you read the month's takings.
                    </p>
                </div>
            </div>

            <!-- Every state a card can be in -->
            <div class="mx-auto mt-10 max-w-3xl" data-reveal>
                <h3 class="hp-ink mb-4 text-center text-lg font-bold">Seven states, and no others</h3>
                <dl class="es-gift-panel es-gift-split p-2">
                    @foreach ($states as [$state, $meaning])
                        <div class="flex flex-col gap-1 p-3 sm:flex-row sm:items-baseline sm:gap-4">
                            <dt class="w-40 shrink-0"><span class="es-gift-chip">{{ $state }}</span></dt>
                            <dd class="hp-muted text-sm">{{ $meaning }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            <!-- Owner actions -->
            <div class="mx-auto mt-6 grid max-w-3xl gap-4 sm:grid-cols-2" data-reveal-group="80">
                @foreach ($actions as [$name, $detail])
                    <div class="es-gift-sub p-4" data-reveal>
                        <p class="hp-ink text-sm font-bold">{{ $name }}</p>
                        <p class="hp-muted mt-1 text-sm">{{ $detail }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. At checkout (03, fixed dark band)                         -->
    <!-- ============================================================ -->
    <section id="checkout" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative overflow-hidden rounded-[2rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20 2xl:mx-auto 2xl:max-w-[100rem]">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-14 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">At checkout</p>
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        The code goes in <span class="hp-ink-grad">last</span>.
                    </h2>
                    <p class="mt-5 text-lg text-gray-300" data-reveal style="--reveal-delay: 0.15s;">
                        A gift card is a payment instrument, not a discount, so it is applied after
                        everything else has been worked out: the volume discount, then the promo
                        code, then the card against whatever is left.
                    </p>
                </div>

                <div class="grid items-start gap-8 lg:grid-cols-2 lg:gap-12">
                    <div class="es-gift-band-panel p-6 sm:p-7" data-reveal="panel">
                        <div class="mb-5 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-lg font-bold text-white">Order summary</h3>
                            <span class="hp-lit es-gift-num text-xs">Sunday Matinee</span>
                        </div>

                        <dl class="space-y-2.5">
                            @foreach ($order as [$label, $figure, $isCard])
                                @php
                                    $rowLabelClass = $isCard ? 'hp-lit' : 'text-gray-300';
                                    $rowFigureClass = $isCard ? 'hp-lit' : 'text-white';
                                @endphp
                                <div class="es-gift-band-sub flex items-baseline justify-between gap-4 p-3.5">
                                    <dt class="{{ $rowLabelClass }} min-w-0 text-sm" dir="ltr">{{ $label }}</dt>
                                    <dd class="es-gift-num {{ $rowFigureClass }} shrink-0 text-sm font-semibold">{{ $figure }}</dd>
                                </div>
                            @endforeach
                        </dl>

                        <div class="es-gift-band-rule my-5" aria-hidden="true"></div>

                        <div class="flex items-baseline justify-between gap-4">
                            <p class="text-base font-bold text-white">Left to pay</p>
                            <p class="es-gift-num text-2xl font-black text-white">$21</p>
                        </div>
                        <p class="es-gift-num mt-3 text-xs text-gray-400">Card balance after this order: $0</p>
                    </div>

                    <div class="space-y-4" data-reveal-group="100">
                        @foreach ([
                            ['Costs less than the card', 'The difference stays on the code, and the same code works again at the next event.'],
                            ['Costs more than the card', 'The card covers what it can and the rest is a normal payment, so nobody has to buy a second gift card to make up the gap. If what is left would fall under the card processor\'s minimum charge, that sliver stays on the card instead of becoming a payment it would refuse.'],
                            ['Covers the whole order', 'Checkout finishes with nothing left to pay, and the ticket is issued the same way it would be on any other sale.'],
                            ['A code that will not work stops the order', 'An expired, empty or cancelled card is not quietly ignored and the buyer charged full price. Checkout says what is wrong and waits.'],
                            ['Same schedule, same currency', 'A card is valid at events on the schedule that sold it, priced in the card\'s currency. The checkout names both currencies when they do not match.'],
                            // guest-cart.blade.php carries its own gift_card_code field, so a card
                            // pays for a whole basket rather than one event at a time.
                            ['One card, a whole basket', 'The multi-event cart takes a gift card code too, so somebody holding tickets to three of your nights spends the card once against the total rather than event by event.'],
                        ] as [$t, $d])
                            <div class="es-gift-band-panel p-5" data-reveal>
                                <h3 class="mb-1.5 text-base font-bold text-white">{{ $t }}</h3>
                                <p class="text-sm text-gray-400">{{ $d }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. What you set (04)                                         -->
    <!-- ============================================================ -->
    <section id="setup" class="es-gift-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">What you set</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Four decisions, <span class="hp-ink-grad">then it sells itself</span>.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Everything lives in the Gift cards row of the Tickets tab on your schedule's Edit page.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4" data-reveal-group="100">
                @foreach ($settings as $si => [$name, $detail])
                    <div class="es-gift-panel hp-lift flex flex-col p-6" data-reveal>
                        <p class="es-gift-num hp-accent mb-3 text-xs font-bold">0{{ $si + 1 }}</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">{{ $name }}</h3>
                        <p class="hp-muted text-sm">{{ $detail }}</p>
                    </div>
                @endforeach
            </div>

            <!-- The denominations, as a buyer sees them -->
            <div class="mx-auto mt-8 max-w-3xl" data-reveal>
                <div class="es-gift-panel p-6 sm:p-7">
                    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="hp-ink text-base font-bold">What the buyer chooses from</h3>
                        <span class="hp-muted text-xs">Your list, up to twelve amounts</span>
                    </div>
                    <div class="flex flex-wrap gap-2" aria-hidden="true">
                        @foreach ($amountChips as [$amount, $isChosen])
                            @php $chipClass = $isChosen ? 'es-gift-tint hp-accent' : 'es-gift-sub hp-ink'; @endphp
                            <span class="es-gift-num {{ $chipClass }} rounded-lg px-3.5 py-2 text-sm font-bold">{{ $amount }}</span>
                        @endforeach
                    </div>
                    <p class="hp-muted mt-4 text-sm">
                        Whatever a buyer sends back, it is checked against this list before a card is
                        created. There is no box to type an amount into, so nobody can invent a
                        denomination you never offered.
                    </p>
                </div>
            </div>

            <!-- Where people find it -->
            <div class="mt-6 grid gap-4 md:grid-cols-3" data-reveal-group="90">
                @foreach ([
                    ['A button on your schedule page', 'Once gift cards are on, a Gift Cards button appears alongside the other actions at the top of your public schedule page.'],
                    ['A line by the ticket selector', 'On event pages a small link sits next to the tickets, for the person who came to buy and leaves buying a present instead.'],
                    ['A link you can post anywhere', 'The settings page gives you the purchase link to copy. Put it in a newsletter, a bio, or a pinned post in December.'],
                ] as [$t, $d])
                    <div class="es-gift-panel hp-lift p-6" data-reveal>
                        <h3 class="hp-ink mb-2 text-base font-bold">{{ $t }}</h3>
                        <p class="hp-muted text-sm">{{ $d }}</p>
                    </div>
                @endforeach
            </div>

            <!-- Plan honesty -->
            <div class="es-gift-tint mx-auto mt-10 max-w-3xl p-6" data-reveal>
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="es-gift-plan es-gift-plan-pro">Pro</span>
                    <span class="hp-ink text-sm font-bold">Selling gift cards is on the Pro plan, at {{ plan_price($proMonthly) }} a month.</span>
                </div>
                <p class="hp-muted text-sm">
                    The money is collected on your own payment account and Event Schedule takes no cut
                    of it. Redemption is treated differently from selling: a card that has already been
                    bought stays spendable even if you switch selling off, because a sold card is an
                    outstanding liability rather than a feature. On the hosted service the card is
                    delivered from your schedule's own email settings, so those have to be filled in
                    before the purchase page will open for anybody.
                </p>
                <p class="mt-3">
                    <span class="es-gift-plan es-gift-plan-free">Free</span>
                    <span class="hp-muted ml-2 text-sm">The schedule itself, its public page and its link cost nothing.</span>
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5a. Choosing amounts and rules (05)                          -->
    <!-- ============================================================ -->
    @php
        // A worked set of amounts for one example venue, tickets $15 to $40. These are the
        // organizer's own prices in an example, not ours, so no plan_price() is involved.
        $amountPlan = [
            ['$25', 'One standard ticket, with a little left on the code', 'The easy present for a colleague or a friend, and the leftover brings them back for a second night.'],
            ['$50', 'Two standard tickets', 'A night out for the recipient and whoever they choose to bring.'],
            ['$90', 'A pair for your dearest show', 'Covers two seats at the top price with room to spare, so nobody has to explain why the present does not quite stretch.'],
            ['$150', 'Several nights across a season', 'For the regular in someone\'s life, and for a workplace buying one present for a team.'],
        ];
        $ruleCards = [
            ['Expiry: decide, then say it everywhere', 'Valid for takes a number of days, from 1 to 3,650, counted from the moment the payment is confirmed. Leave it empty and cards never expire. If you set one, it is shown on the purchase page before anyone pays and printed on the card email and the card page, so nobody is surprised. Laws on whether a gift card may expire, and how soon, differ from place to place, so check the rules where you sell before you choose a period.'],
            ['Say what it pays for', 'A card pays at your ticket checkout, for events on the schedule that sold it, priced in the card\'s currency. It does not pay for an appointment booking, and it is not money behind your bar. Put that in a sentence wherever you sell it, because the person who opens it was not there when it was bought.'],
            ['Keep the list short', 'Three to five amounts is plenty. Twelve is the most the form takes, and a long row of buttons slows a buyer down more than it helps. The list is saved lowest first and the purchase page starts on the first amount, so the smallest card is the one already picked.'],
            ['Remember the money is not spent yet', 'A sold card is money in your account for tickets you still owe. The Gift Cards tab on your Sales page totals the outstanding balance on active cards, one figure per currency. Many businesses record a sold card as owed until it is redeemed: ask your accountant how to treat it where you are.'],
        ];
    @endphp
    <section id="amounts" class="es-gift-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Amounts and rules</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Pick amounts from <span class="hp-ink-grad">what your tickets cost</span>.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The best denominations are the ones a buyer can picture as a night out. Start from
                    your ticket prices, not from round numbers, and give each amount a reason to be on
                    the list. Here is one set, worked for a venue whose tickets run from $15 to $40.
                </p>
            </div>

            <div class="es-gift-panel mx-auto max-w-3xl overflow-hidden p-5 sm:p-7" data-reveal="panel">
                <div class="mb-5 flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="hp-ink text-lg font-bold">Four amounts, four reasons</h3>
                    <span class="es-gift-num hp-muted text-xs">Tickets $15 to $40</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="es-gift-table text-sm">
                        <caption class="sr-only">An example set of gift card amounts for a venue with tickets from $15 to $40: what each amount buys and why it is on the list.</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="es-gift-figure">Amount</th>
                                <th scope="col">What it buys</th>
                                <th scope="col">Why it is on the list</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($amountPlan as [$planAmount, $planBuys, $planWhy])
                                <tr>
                                    <th scope="row" class="es-gift-figure hp-accent whitespace-nowrap font-bold">{{ $planAmount }}</th>
                                    <td class="hp-ink font-semibold">{{ $planBuys }}</td>
                                    <td class="hp-muted">{{ $planWhy }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="hp-muted es-gift-rule-t mt-5 pt-4 text-xs">
                    Leave a few dollars of headroom over a ticket price rather than matching it to the
                    cent: prices go up, and a card that falls a dollar short feels smaller than it is.
                    The customer pays any difference at checkout, so a card never has to cover a whole
                    order to be useful.
                </p>
            </div>

            <div class="mx-auto mt-6 grid max-w-5xl gap-4 md:grid-cols-2" data-reveal-group="90">
                @foreach ($ruleCards as [$t, $d])
                    <div class="es-gift-panel hp-lift flex flex-col p-6" data-reveal>
                        <h3 class="hp-ink mb-2 text-base font-bold">{{ $t }}</h3>
                        <p class="hp-muted text-sm">{{ $d }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5b. The gift season (06)                                     -->
    <!-- ============================================================ -->
    @php
        $seasonSteps = [
            ['Early November', 'Set it up and buy one yourself', 'Switch gift cards on, save your amounts, and on eventschedule.com fill in the schedule\'s email settings, which the purchase page waits for. Then buy your smallest card and send it to a second address of your own, so you have seen the purchase page, both emails and the card page exactly as a customer will.'],
            ['Late November', 'Say it out loud', 'Once selling is live, a Gift Cards button sits in your schedule\'s header and a short line under the ticket selector on your event pages. Copy the purchase link from the Gift cards row and put it in your next newsletter, your bio and a post about the shows you have coming up.'],
            ['December', 'Keep it in front of people', 'Pin the link, mention it at the end of every event post, and on Pro run a line in the announcement bar across the top of your pages. Tell people at the door, too: the people at tonight\'s show already like what you put on, and some of them have a friend to buy for.'],
            ['The last few days', 'Sell to the late shoppers', 'A card paid by card through Stripe is emailed as soon as the payment is confirmed, which makes it one of the few presents that can still be bought on the day. There is no delivery date to pick, so a buyer who wants it opened on the morning chooses Send to myself and writes the code inside a card.'],
            ['January', 'Give them something to spend it on', 'Cards bought in December are spent in the new year, so have the next season\'s events listed before the holidays end. Watch the outstanding balance on the Gift Cards tab: it tells you how much of January\'s door is already paid for.'],
        ];
    @endphp
    <section id="season" class="es-gift-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">The gift season</p>
                <h2 class="es-balance hp-ink mb-5 text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Ready by November, <span class="hp-ink-grad">spent by spring</span>.
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Gift buying peaks in the weeks before the end-of-year holidays. A venue, studio
                    or theatre that is ready before that rush catches all of it; one that switches
                    cards on in mid December catches the tail. A plan in five steps:
                </p>
            </div>

            <ol class="mx-auto max-w-3xl space-y-4" data-reveal-group="90">
                @foreach ($seasonSteps as $seasonIndex => [$when, $t, $d])
                    <li class="es-gift-panel hp-lift flex flex-col gap-3 p-6 sm:flex-row sm:gap-6" data-reveal>
                        <div class="w-40 shrink-0">
                            <p class="es-gift-num hp-accent text-xs font-bold">0{{ $seasonIndex + 1 }}</p>
                            <p class="hp-ink mt-1 text-sm font-bold">{{ $when }}</p>
                        </div>
                        <div>
                            <h3 class="hp-ink mb-2 text-base font-bold">{{ $t }}</h3>
                            <p class="hp-muted text-sm">{{ $d }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>

            <div class="es-gift-tint mx-auto mt-8 max-w-3xl p-6" data-reveal>
                <h3 class="hp-ink mb-2 text-base font-bold">Paid in cash? The code waits for you</h3>
                <p class="hp-muted text-sm">
                    A cash card is created as Pending Payment and nothing is emailed until you press
                    Mark Paid on the Gift Cards tab. If you sell cards over the counter in December,
                    mark each one as the money changes hands, or the recipient's email sits waiting
                    while the present is already wrapped.
                </p>
            </div>
        </div>
    </section>

    {{-- The shared plan band. Every one of these pages states its tiers inline
         with Free/Pro chips, but none of them offered a way to see what the
         tiers cost, or even a link to /pricing - a reader who got this far had
         to go back to the header. --}}
    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 6. Related features                                          -->
    <!-- ============================================================ -->
    <section class="es-gift-rule-t py-16">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 class="hp-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Related</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3" data-reveal-group="70">
                <a href="{{ marketing_url('/features/ticketing') }}" data-reveal class="es-gift-panel hp-lift group flex items-center justify-between gap-3 p-5">
                    <div>
                        <div class="hp-muted text-xs">The thing it is spent on</div>
                        <div class="hp-ink text-base font-semibold">Ticketing</div>
                    </div>
                    <svg aria-hidden="true" class="hp-accent h-5 w-5 shrink-0 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                </a>
                <a href="{{ route('marketing.docs.subscriptions') }}" data-reveal class="es-gift-panel hp-lift group flex items-center justify-between gap-3 p-5">
                    <div>
                        <div class="hp-muted text-xs">The other prepaid thing</div>
                        <div class="hp-ink text-base font-semibold">Subscriptions &amp; Passes</div>
                    </div>
                    <svg aria-hidden="true" class="hp-accent h-5 w-5 shrink-0 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                </a>
                <a href="{{ route('marketing.docs.gift_cards') }}" data-reveal class="es-gift-panel hp-lift group flex items-center justify-between gap-3 p-5">
                    <div>
                        <div class="hp-muted text-xs">Step by step</div>
                        <div class="hp-ink text-base font-semibold">Gift Cards guide</div>
                    </div>
                    <svg aria-hidden="true" class="hp-accent h-5 w-5 shrink-0 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                </a>
            </div>
            <div class="mt-6 text-center">
                <a href="{{ marketing_url('/features') }}" class="hp-accent inline-flex items-center font-medium hover:underline">
                    See all features
                    <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    <x-marketing.related-pages />

    <!-- ============================================================ -->
    <!-- 7. FAQ (05)                                                  -->
    <!-- ============================================================ -->
    <section id="faq" class="es-gift-rule-t scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Questions</p>
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Asked before <span class="hp-ink-grad">the first one sells</span>.
                </h2>
            </div>

            <div class="space-y-4" data-reveal-group="80">
                @foreach ($faqs as $faq)
                    <details name="faq" data-reveal class="es-gift-panel group/faq overflow-hidden">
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

    <x-seo.faq-schema :items="$faqs" />

    <!-- ============================================================ -->
    <!-- 8. Finale: seal it                                           -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="hp-night hp-last es-gift-seal noise relative overflow-hidden rounded-[2rem] border border-white/10 px-6 pb-16 text-center shadow-2xl sm:px-12 lg:pb-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-25"></div>
                </div>

                <div class="relative z-10">
                    <div class="es-gift-frank mb-7" aria-hidden="true">
                        <span class="es-gift-stamp">
                            <span>0%</span>
                            <span>TO US</span>
                        </span>
                    </div>
                    <p class="hp-label mb-6">Free to start</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black leading-tight tracking-tight text-white md:text-5xl">
                        Let somebody buy the night <span class="hp-ink-grad">for somebody else</span>.
                    </h2>
                    <p class="mx-auto mb-10 max-w-xl text-lg hp-muted sm:text-xl">
                        Set your amounts, share the link, and let the balance follow the code. None of
                        what you collect comes to us.
                    </p>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-lg border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="shrink-0 select-none font-mono text-sm hp-muted sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up?intent=sell') }}" class="hp-cta group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-lg px-8 py-4 text-lg font-semibold">
                            <span class="relative z-10 flex items-center gap-2">
                                Get Started Free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="mt-6 text-sm hp-muted">No credit card required</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Section dot navigation -->
    </div>

    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
