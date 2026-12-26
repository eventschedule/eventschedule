<x-marketing-layout :hp="true">
    <x-slot name="title">Sell Event Tickets with PayPal | Zero Platform Fees</x-slot>
    <x-slot name="description">Take ticket money into your own PayPal account, with no platform fee on any plan. Every payment is read back from PayPal, and refunds can be full or partial.</x-slot>
    <x-slot name="breadcrumbTitle">PayPal</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule - PayPal Integration"
        description="Sell event tickets through your own PayPal business account, with no platform fee on any plan, credentials verified before they are stored and every payment confirmed by reading the capture back from PayPal." />
    </x-slot>

    {{-- Motion gate: the hidden pre-reveal states below only apply when this class is present, so
         no-JS visitors, crawlers and reduced-motion users always see the whole page. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .es-pp-rule { border-top: 1px solid rgba(20, 18, 14, 0.10); }
        .dark .es-pp-rule { border-top-color: rgba(233, 230, 224, 0.10); }

        .es-pp-panel {
            background-color: #ffffff;
            border: 1px solid rgba(20, 18, 14, 0.10);
            border-radius: 1rem;
        }
        .dark .es-pp-panel {
            background-color: rgba(255, 255, 255, 0.04);
            border-color: rgba(233, 230, 224, 0.10);
        }

        /* ---- THE SLIP. Fixed in both modes; see the contract above. ---- */
        .es-pp-slip {
            background-color: #16140f;
            color: #e9e6e0;
            border: 1px solid rgba(255, 255, 255, 0.09);
            border-radius: 1rem;
            box-shadow: 0 18px 45px rgba(9, 8, 6, 0.45);
        }
        .es-pp-slip-ink { color: #e9e6e0; }
        .es-pp-slip-muted { color: #9a938a; }
        .es-pp-slip-accent { color: #95b3ff; }
        .es-pp-slip-rule { border-top: 1px solid rgba(255, 255, 255, 0.09); }

        /* The ladder of steps. The current rung is marked by SHAPE - a solid
           pip against hollow ones - so it survives a mono screen. */
        .es-pp-step {
            width: 0.6rem;
            height: 0.6rem;
            border-radius: 9999px;
            border: 1.5px solid rgba(233, 230, 224, 0.45);
            flex: none;
        }
        .es-pp-step-now { background-color: #95b3ff; border-color: #95b3ff; }
        .es-pp-step-done { background-color: rgba(233, 230, 224, 0.55); border-color: rgba(233, 230, 224, 0.55); }
    </style>

    <div>

        <!-- ============================================================ -->
        <!-- 1. Hero: the slip                                            -->
        <!-- ============================================================ -->
        <section id="top" class="relative scroll-mt-24 overflow-hidden py-16 lg:py-24">
            <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                <div class="grid items-center gap-12 lg:grid-cols-2">
                    <div>
                        <h1 class="es-balance hp-ink text-4xl font-black tracking-tight md:text-6xl" data-reveal style="--reveal-delay: 0.05s;">
                            <x-marketing.hero-eyebrow class="block hp-label mb-4">Sell event tickets with PayPal</x-marketing.hero-eyebrow>
                            Take the money <span class="hp-accent">into your own account.</span>
                        </h1>
                        <p class="hp-muted mt-6 text-lg" data-reveal style="--reveal-delay: 0.1s;">
                            Connect the PayPal business account you already have and sell tickets through it. Taking money for a ticket is the Pro plan, and it comes with every payment method, this one included. Whatever you charge, Event Schedule takes no platform fee and never holds the money on its way to you.
                        </p>
                        <div class="mt-8 flex flex-wrap gap-3" data-reveal style="--reveal-delay: 0.15s;">
                            <a href="{{ app_url('/sign_up?intent=sell') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#1f50dc] px-6 py-3 font-semibold text-white transition-colors hover:bg-[#6f4009]">
                                Start for free
                            </a>
                            <a href="{{ marketing_url('/docs/tickets') }}#paypal" class="hp-ink inline-flex items-center gap-2 rounded-xl border border-gray-300 px-6 py-3 font-semibold transition-colors hover:border-[#1f50dc] dark:border-white/15">
                                Read the guide
                            </a>
                        </div>
                        <p class="hp-muted mt-4 text-sm" data-reveal style="--reveal-delay: 0.2s;">
                            PayPal's own processing fee is the only deduction, and it is PayPal's.
                        </p>
                    </div>

                    @php
                        // The real handleReturn() sequence, in order. Fixed, never random: the page
                        // has to render identically on every request for the band-diff verifier.
                        $ppSteps = [
                            ['done', 'Buyer approves the order at PayPal'],
                            ['now', 'Their held seats are confirmed before anything is taken'],
                            ['todo', 'The capture is requested'],
                            ['todo', 'The result is read back from PayPal and the sale settles'],
                        ];
                    @endphp
                    <div class="es-pp-slip p-6 sm:p-8" data-reveal="panel" style="--reveal-delay: 0.1s;">
                        <p class="es-pp-slip-muted text-xs font-semibold uppercase tracking-widest">Checkout &middot; returning from PayPal</p>
                        <p class="es-pp-slip-ink mt-4 text-2xl font-black leading-tight">Nothing is taken on trust</p>
                        <ol class="mt-6 space-y-4">
                            @foreach ($ppSteps as [$stepState, $stepLabel])
                                <li class="flex items-start gap-3">
                                    <span class="es-pp-step {{ $stepState === 'now' ? 'es-pp-step-now' : ($stepState === 'done' ? 'es-pp-step-done' : '') }} mt-1.5" aria-hidden="true"></span>
                                    <span class="{{ $stepState === 'now' ? 'es-pp-slip-accent font-semibold' : 'es-pp-slip-muted' }} text-sm leading-relaxed">{{ $stepLabel }}</span>
                                </li>
                            @endforeach
                        </ol>
                        <div class="es-pp-slip-rule mt-6 pt-4">
                            <p class="es-pp-slip-muted text-xs leading-relaxed">
                                Every other gateway here is called once the money has already moved. On PayPal the capture is the money, so the check has to come first.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================ -->
        <!-- 1b. How it works, step by step                               -->
        <!-- ============================================================ -->
        {{-- Setup steps: docs/account-settings #paypal (Client ID and Secret from Apps & Credentials,
             Live vs Sandbox, checked on save, test mode warning) and docs/tickets #payment and
             #payment-row (Settings > Payment Methods; Payment Method lists methods that settle the
             event's currency). A priced ticket is Pro (docs/FEATURES.md, Payment gateways). The
             currency locks once the event has taken money (FEATURES.md, Refunds row:
             EventStock::hasSettledMoney()). Buyer side: docs/tickets payment table ("From a PayPal
             balance or by card. The ticket is issued as soon as the buyer returns") and
             PayPalGateway::handleReturn(). --}}
        @php
            $ppSetup = [
                ['Get your API keys from PayPal', 'Sign in at developer.paypal.com with your PayPal business account, open Apps & Credentials, create an app on the Live tab and copy its Client ID and Secret.'],
                ['Paste them into Event Schedule', 'In the admin panel, open Settings, then Payment Methods, and fill in the PayPal row. The keys are tried against PayPal before they are saved, and the listener for late payments is registered for you.'],
                ['Try it in the sandbox first', 'Switch on test mode with the pair from PayPal\'s Sandbox tab, and buy a ticket as the personal test account PayPal creates for you. Before you sell, switch test mode off and paste the Live pair back in: a test ticket looks exactly like a real one.'],
                ['Put a price on a ticket', 'On the event\'s Tickets tab, choose Sell tickets and add your ticket types with their prices. A ticket with a price is the Pro plan.'],
                ['Choose PayPal in the Payment row', 'Set the currency to one PayPal settles, then pick PayPal as the payment method. Choose the currency carefully: once the event has taken money it can no longer be changed.'],
                ['Make one real purchase', 'Have a friend buy the cheapest ticket, or pay with a card or PayPal account other than the one you sell through, since PayPal will not let an account pay itself. Check the email and the ticket, then refund it from the Sales page. A problem found now costs a few cents in fees; found on the day tickets go on sale, it costs sales.'],
            ];
            $ppBuyer = [
                ['Picks tickets on your event page', 'and enters a name and an email address.'],
                ['Pays on PayPal\'s own page', 'from a PayPal balance or by card.'],
                ['Comes back to your page', 'where we check their seats are still held for them, and only then is the payment captured.'],
                ['Gets the ticket at once', 'with its QR code, as soon as PayPal confirms the capture.'],
            ];
        @endphp
        <section id="how" class="es-pp-rule scroll-mt-24 py-20 lg:py-28">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Step by step</p>
                    <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        How to sell event tickets <span class="hp-accent">with PayPal.</span>
                    </h2>
                    <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        A PayPal button or a payment link takes the money. A ticket needs more: a count of places for each date, a ticket with its own code for each buyer, and something to scan at the door. Connecting PayPal to a ticketing page gives you those. Here is the whole setup, and what your buyer sees.
                    </p>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="es-pp-panel p-6 sm:p-8" data-reveal="panel">
                        <h3 class="hp-ink text-lg font-bold">Your side: six steps, once</h3>
                        <ol class="mt-6 space-y-5">
                            @foreach ($ppSetup as $setupIndex => [$setupTitle, $setupBody])
                                <li class="flex gap-4">
                                    <span class="hp-accent w-6 flex-none text-sm font-black" aria-hidden="true">{{ $setupIndex + 1 }}</span>
                                    <div>
                                        <p class="hp-ink text-sm font-semibold">{{ $setupTitle }}</p>
                                        <p class="hp-muted mt-1 text-sm leading-relaxed">{{ $setupBody }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>

                    <div class="flex flex-col gap-4">
                        <div class="es-pp-panel p-6 sm:p-8" data-reveal="panel">
                            <h3 class="hp-ink text-lg font-bold">Your buyer's side: one minute</h3>
                            <ol class="mt-6 space-y-5">
                                @foreach ($ppBuyer as $buyerIndex => [$buyerTitle, $buyerBody])
                                    <li class="flex gap-4">
                                        <span class="hp-accent w-6 flex-none text-sm font-black" aria-hidden="true">{{ $buyerIndex + 1 }}</span>
                                        <p class="hp-muted text-sm leading-relaxed"><span class="hp-ink font-semibold">{{ $buyerTitle }}</span> {{ $buyerBody }}</p>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                        <div class="es-pp-panel flex-1 p-6 sm:p-8" data-reveal="panel">
                            <h3 class="hp-ink text-lg font-bold">Where the money goes</h3>
                            <p class="hp-muted mt-2 text-sm leading-relaxed">
                                Into your own PayPal balance, the moment the payment is captured. Event Schedule never holds it, so there is no payout to wait for from us. PayPal itself can hold funds for a while, especially on a new account, and you move the money to your bank from PayPal. A buyer taking tickets for three of your nights in one basket pays once, in one PayPal payment.
                            </p>
                            <p class="hp-muted mt-3 text-sm leading-relaxed">
                                Every field is in <x-link href="{{ marketing_url('/docs/account-settings') }}#paypal">PayPal in Account Settings</x-link>.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================ -->
        <!-- 2. What is checked, and when                                 -->
        <!-- ============================================================ -->
        <section id="checks" class="es-pp-rule scroll-mt-24 py-20 lg:py-28">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Verification</p>
                    <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Checked <span class="hp-accent">three times over.</span>
                    </h2>
                    <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        A payment integration has three places it can quietly go wrong: the keys, the moment of capture, and afterwards. Each one is checked against PayPal itself rather than assumed.
                    </p>
                </div>

                @php
                    $ppChecks = [
                        ['Your keys, before they are stored', 'Paste a client ID and secret and they are tried against PayPal before the form will save them. A typo is refused there and then, by you, instead of surfacing later as a buyer who cannot pay. If the check itself cannot run, the keys are saved and you are told plainly that we could not verify them - unknown is not the same as wrong.'],
                        ['The seats, before the capture', 'Between approving at PayPal and coming back, a buyer can close the tab, wander off, and return after the hold expired. The sale is re-checked first, and if it can no longer be paid nothing is captured. Taking the payment and only then discovering the seats had gone is the outcome this exists to prevent.'],
                        ['The payment, after the fact', 'The sale settles from the capture read back from PayPal, not from a message we were sent. That is also why a refreshed return page or a webhook arriving first is harmless: an order already captured is read back and settled from the capture that exists, rather than treated as a failure and refunded to nobody.'],
                    ];
                @endphp
                <div class="grid gap-4 md:grid-cols-3" data-reveal-group="90">
                    @foreach ($ppChecks as [$ckName, $ckBody])
                        <div class="es-pp-panel flex flex-col p-6" data-reveal="panel">
                            <h3 class="hp-ink text-base font-bold">{{ $ckName }}</h3>
                            <p class="hp-muted mt-2 text-sm leading-relaxed">{{ $ckBody }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <!-- ============================================================ -->
        <!-- 3. Where it sits among the others                            -->
        <!-- ============================================================ -->
        <section id="place" class="es-pp-rule scroll-mt-24 py-20 lg:py-28">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">One per event</p>
                    <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Pick it <span class="hp-accent">event by event.</span>
                    </h2>
                    <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        Connect the accounts you use in Settings, then choose which one an event takes money through. An event uses one method at a time, so this is a decision you make per event rather than a row of buttons at the checkout.
                    </p>
                </div>

                @php
                    $ppFacts = [
                        ['Included, not an add-on', 'PayPal comes with paid ticketing on Pro, at no extra cost, and the same on Enterprise or a selfhosted install. What you pay for is the plan that lets a ticket carry a price; Event Schedule still adds no fee of its own on top of what you charge.'],
                        ['Refunds move real money', 'From the Sales page, a full or partial refund is issued against the capture PayPal actually took, and the sale only changes once the money has gone back. A partial refund leaves the sale paid and its tickets valid.'],
                        ['One order, one capture', 'A multi-event cart pays as a single amount, so a buyer taking tickets for three of your nights approves once and is charged once.'],
                        ['What it does not do', 'Installment plans are Stripe-only, and gift cards cannot be paid through PayPal either. HUF, JPY and TWD are excluded deliberately, because PayPal rejects a decimal amount in all three and our pricing path can produce one.'],
                    ];
                @endphp
                <div class="grid gap-4 sm:grid-cols-2" data-reveal-group="80">
                    @foreach ($ppFacts as [$fName, $fBody])
                        <div class="es-pp-panel flex flex-col p-6" data-reveal="panel">
                            <h3 class="hp-ink text-base font-bold">{{ $fName }}</h3>
                            <p class="hp-muted mt-2 text-sm leading-relaxed">{{ $fBody }}</p>
                        </div>
                    @endforeach
                </div>

                <div class="es-pp-panel mt-8 p-6" data-reveal="panel">
                    <h3 class="hp-ink text-base font-bold">Selfhosting? One account for the whole install</h3>
                    <p class="hp-muted mt-2 text-sm leading-relaxed">
                        An operator can supply PayPal credentials in the environment and every schedule on the install uses them by default. It is a default rather than an override: a schedule owner who connects their own account keeps using theirs. The webhook id is optional, because a payment is confirmed by reading the capture back rather than by trusting a signature. The listener itself is not: it is registered for owners who connect their own account, but with install-wide credentials the operator adds it, and without one a payment PayPal holds for review stays unresolved.
                    </p>
                </div>
            </div>
        </section>

        <!-- ============================================================ -->
        <!-- 3b. PayPal or Stripe                                         -->
        <!-- ============================================================ -->
        {{-- Every row from this repo: docs/tickets #payment (how the buyer pays, refunds, cart),
             #stripe (Connect Stripe and onboarding; no Connect button on selfhost), the Payout
             Schedule note in docs/tickets (Stripe rolling payouts, PayPal balance), installments
             Stripe-only, gift cards sold through Stripe, Invoice Ninja, a payment link or cash
             (GiftCardController::purchase switch), donations on both (Event::DONATION_GATEWAYS).
             Stripe's US rate from TicketFees::rates()['stripe']. No PayPal rate exists in this repo,
             so none is quoted. --}}
        @php
            $stripeRate = \App\Services\Marketing\TicketFees::rates()['stripe'];
            $stripeRateLabel = rtrim(rtrim(number_format($stripeRate['percent'] * 100, 2), '0'), '.').'% + $'.number_format($stripeRate['fixed'], 2);
            $ppVsStripe = [
                ['Connecting', 'A Client ID and Secret from an app at developer.paypal.com', 'Connect Stripe, then Stripe\'s own onboarding. On a selfhosted install the administrator sets Stripe up once'],
                ['How the buyer pays', 'From a PayPal balance or by card, on PayPal\'s page', 'By card'],
                ['When you have the money', 'In your PayPal balance once the payment is captured, though PayPal can hold funds for a while on a new account', 'Paid out to your bank on a rolling basis, typically 2 business days in the US, and 7 to 14 days for a new account\'s first payout'],
                ['Processing fee', 'PayPal\'s own rate for your country', 'In the US, '.$stripeRateLabel.' per charge'],
                ['Refunds from the Sales page', 'Full or partial, sent back through PayPal', 'Full or partial, sent back through Stripe'],
                ['Monthly installments', 'No', 'Yes, the only method that offers them'],
                ['Selling gift cards', 'No', 'Yes'],
                ['Donations at checkout and the multi-event cart', 'Yes', 'Yes'],
                ['Platform fee from Event Schedule', 'None', 'None'],
            ];
        @endphp
        <section id="vs-stripe" class="es-pp-rule scroll-mt-24 py-20 lg:py-28">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">PayPal or Stripe</p>
                    <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Which one <span class="hp-accent">for your tickets?</span>
                    </h2>
                    <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        You do not have to choose for good. Connect both and pick one on each event. Here is how they differ when what you sell is a ticket.
                    </p>
                </div>

                <div class="es-pp-panel overflow-x-auto p-2 sm:p-4" data-reveal="panel">
                    <table class="w-full text-start text-sm">
                        <caption class="sr-only">PayPal and Stripe compared for selling event tickets with Event Schedule</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="hp-muted px-3 py-3 text-start text-xs font-semibold uppercase tracking-widest"><span class="sr-only">Compared</span></th>
                                <th scope="col" class="hp-accent px-3 py-3 text-start text-xs font-semibold uppercase tracking-widest">PayPal</th>
                                <th scope="col" class="hp-ink px-3 py-3 text-start text-xs font-semibold uppercase tracking-widest">Stripe</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ppVsStripe as [$vsRow, $vsPaypal, $vsStripe])
                                <tr class="es-pp-rule">
                                    <th scope="row" class="hp-ink px-3 py-3 text-start align-top font-semibold">{{ $vsRow }}</th>
                                    <td class="hp-muted px-3 py-3 align-top leading-relaxed">{{ $vsPaypal }}</td>
                                    <td class="hp-muted px-3 py-3 align-top leading-relaxed">{{ $vsStripe }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-8 grid gap-4 md:grid-cols-2" data-reveal-group="80">
                    <div class="es-pp-panel flex flex-col p-6" data-reveal="panel">
                        <h3 class="hp-ink text-base font-bold">Pick PayPal when</h3>
                        <ul class="hp-muted mt-3 space-y-2 text-sm leading-relaxed">
                            <li>Stripe is not available in your country.</li>
                            <li>Your buyers would rather pay from a PayPal balance than type a card into a page they have never seen.</li>
                            <li>Your money already runs through PayPal and you want ticket income beside it.</li>
                        </ul>
                    </div>
                    <div class="es-pp-panel flex flex-col p-6" data-reveal="panel">
                        <h3 class="hp-ink text-base font-bold">Pick Stripe when</h3>
                        <ul class="hp-muted mt-3 space-y-2 text-sm leading-relaxed">
                            <li>You want to offer monthly installments on an expensive ticket or a course.</li>
                            <li>You want gift cards paid for online by card.</li>
                            <li>You want the money paid out to your bank without moving it yourself.</li>
                        </ul>
                        <p class="mt-auto pt-4 text-sm"><x-link href="{{ marketing_url('/stripe') }}">Selling tickets with Stripe</x-link></p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================ -->
        <!-- 3c. Fees and refunds                                         -->
        <!-- ============================================================ -->
        {{-- One order is one PayPal payment ("One order, one capture" above; PayPalGateway creates
             one order per sale), so a fixed part of a rate is charged once per order. Refunds:
             docs/tickets #refunds and #paypal (Refund Ticket, Available to refund, Refund Amount,
             partial refunds keep tickets valid, a refund made in PayPal is not reported back). No
             refund email goes to the buyer (FEATURES.md, Refunds row). Cancelling does not refund
             (docs/creating-events #notify-attendees). --}}
        <section id="fees" class="es-pp-rule scroll-mt-24 py-20 lg:py-28">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <p class="hp-label mb-4" data-reveal style="--reveal-delay: 0.05s;">Fees and refunds</p>
                    <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        What a ticket costs you, <span class="hp-accent">and how to give it back.</span>
                    </h2>
                </div>

                <div class="grid gap-4 md:grid-cols-2" data-reveal-group="80">
                    <div class="es-pp-panel flex flex-col p-6 sm:p-8" data-reveal="panel">
                        <h3 class="hp-ink text-lg font-bold">Working out PayPal's fee</h3>
                        <p class="hp-muted mt-3 text-sm leading-relaxed">
                            PayPal sets its own rates, by country and by kind of payment, and changes them from time to time, so read the current figure on PayPal's merchant fees page for your country rather than trusting a number copied onto a blog. Then do the sum on the order, not on the ticket.
                        </p>
                        <p class="hp-muted mt-3 text-sm leading-relaxed">
                            Four tickets at 20 bought together are one PayPal payment of 80. A percentage applies to the 80, and any fixed amount per transaction is charged once, not four times. So the more tickets a buyer takes in one go, the smaller the fee's share of each.
                        </p>
                        <p class="hp-muted mt-3 text-sm leading-relaxed">
                            Event Schedule adds nothing to that payment. What you pay us is the Pro plan that lets a ticket carry a price, whether you sell ten tickets or ten thousand.
                        </p>
                    </div>
                    <div class="es-pp-panel flex flex-col p-6 sm:p-8" data-reveal="panel">
                        <h3 class="hp-ink text-lg font-bold">Refunding a PayPal ticket</h3>
                        <ol class="hp-muted mt-3 list-decimal space-y-2 ps-5 text-sm leading-relaxed">
                            <li>Open the Sales page and find the sale.</li>
                            <li>Choose Refund Ticket. The dialog shows what is available to refund.</li>
                            <li>Enter the whole amount, or part of it for a partial refund.</li>
                            <li>The money goes back through PayPal first, and only then does the sale change here.</li>
                        </ol>
                        <p class="hp-muted mt-4 text-sm leading-relaxed">
                            A full refund puts the tickets back on sale. A partial one leaves the sale paid and its tickets valid. Always refund here rather than in PayPal: a refund made in PayPal is not reported back, so the ticket would keep scanning at the door. Event Schedule does not email the buyer about a refund, so tell them yourself, and remember that cancelling an event does not refund anyone.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        @include('marketing.partials.pricing-nudge')

        <!-- ============================================================ -->
        <!-- 4. FAQ                                                       -->
        <!-- ============================================================ -->
        @php
            $ppFaqs = [
                ['q' => 'How do I sell event tickets with PayPal?', 'a' => 'Create an app under Apps & Credentials at developer.paypal.com with your PayPal business account and copy its Live Client ID and Secret. Paste them into Settings, Payment Methods in Event Schedule, where they are checked against PayPal before they are saved. Then, on the event\'s Tickets tab, add ticket types with prices and choose PayPal in the Payment row. Buyers pay on PayPal\'s page and get their ticket with a QR code as soon as they return. A ticket with a price is the Pro plan.'],
                ['q' => 'How much does PayPal charge to sell tickets?', 'a' => 'PayPal\'s own processing rate, which it sets by country and by kind of payment; check its current merchant fees page for yours. Event Schedule adds no platform fee on top. Because a buyer\'s whole order is one PayPal payment, a fixed amount per transaction is charged once per order, not once per ticket.'],
                ['q' => 'Is PayPal or Stripe better for selling event tickets?', 'a' => 'Both take the money into your own account with no platform fee from us, and both refund in full or in part from the Sales page. PayPal suits buyers who pay from a PayPal balance and places where Stripe is not available. Stripe is the one to pick for monthly installments or selling gift cards, and it pays out to your bank on its own. You can connect both and choose per event.'],
                ['q' => 'Does Event Schedule take a cut of my ticket sales?', 'a' => 'No. There is no platform fee on any plan. The only deduction is PayPal\'s own processing fee, which is between you and PayPal, and the money goes into your own PayPal account rather than through ours.'],
                ['q' => 'Do I need a paid plan to use PayPal?', 'a' => 'Yes. Selling a ticket that carries a price is Pro or Enterprise, and PayPal comes with it, at no extra cost and with no fee of ours on top. A free schedule has nothing to charge for, so it has nothing for a gateway to settle. Free registration stays unlimited on every plan, and those places need no payment method at all.'],
            ];
        @endphp
        <section id="faq" class="es-pp-rule scroll-mt-24 py-20 lg:py-28">
            <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                <h2 class="hp-ink mb-10 text-center text-3xl font-black tracking-tight md:text-4xl" data-reveal>Questions</h2>
                <div class="space-y-3" data-reveal-group="60">
                    @foreach ($ppFaqs as $faq)
                        <details class="es-pp-panel group p-5" data-reveal="panel">
                            <summary class="hp-ink flex cursor-pointer items-center justify-between gap-4 text-base font-semibold">
                                {{ $faq['q'] }}
                                <svg class="h-5 w-5 shrink-0 transition-transform group-open:rotate-45" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6" />
                                </svg>
                            </summary>
                            <p class="hp-muted mt-3 text-sm leading-relaxed">{{ $faq['a'] }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        <x-seo.faq-schema :items="$ppFaqs" />

        <!-- ============================================================ -->
        <!-- 5. Claim                                                     -->
        <!-- ============================================================ -->
        <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
            <div class="mx-auto max-w-6xl">
                <div class="hp-night noise relative overflow-hidden rounded-[2rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-20" data-reveal="panel">
                    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                        <div class="grid-overlay absolute inset-0 opacity-25"></div>
                    </div>

                    <div class="relative z-10">
                        <p class="hp-label mb-6">Free to start</p>
                        <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black leading-tight tracking-tight text-white md:text-5xl">
                            Your account, <span class="hp-ink-grad">your money</span>.
                        </h2>
                        <p class="mx-auto mb-10 max-w-xl text-lg text-gray-300 sm:text-xl">
                            Connect PayPal, put the tickets on sale, and keep every cent we would otherwise have taken.
                        </p>

                        <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                            <label for="es-claim-input" class="sr-only">Your schedule name</label>
                            <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-lg border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                                <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                    class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0 sm:text-base">
                                <span class="shrink-0 select-none font-mono text-sm text-gray-400 sm:text-base">.eventschedule.com</span>
                            </div>
                            <a href="{{ app_url('/sign_up?intent=sell') }}" class="group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-lg bg-white px-8 py-4 text-lg font-semibold text-[#17130c] transition-colors hover:bg-gray-100">
                                Get Started Free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </a>
                        </div>
                        <p class="mt-6 text-sm text-gray-400">No credit card required</p>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <x-marketing.related-pages />

    {{-- Load-bearing, not decoration: marketing.css hides every [data-reveal] element behind
         html.es-anim, so a page that sets that class and never loads the reveal observer renders
         completely blank below the nav. --}}
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
