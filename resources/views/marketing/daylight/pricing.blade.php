<x-marketing-layout look="daylight" page="pricing">
    <x-slot name="title">{{ __('marketing.pricing_title') }}</x-slot>
    <x-slot name="description">{{ __('marketing.pricing_description') }}</x-slot>
    <x-slot name="breadcrumbTitle">Pricing</x-slot>

    @php
        // Every price, plan and figure: App\View\Marketing\PricingPage. The page is right without its
        // script, which only lets a visitor pick what they need and move the numbers.
        $pricing = \App\View\Marketing\PricingPage::data();
        ['prices' => $prices, 'cut' => $cut, 'trialDays' => $trialDays, 'tickets' => $tickets, 'price' => $price] = $pricing;
        $usd = fn ($amount, $short = false) => \App\View\Marketing\PricingPage::usd($amount, $short);
        $signUp = app_url('/sign_up');

        $plans = [
            'free' => ['name' => 'Free', 'hue' => '#12a06b', 'button' => 'Start for free', 'lines' => [
                'Unlimited events and schedules',
                'Free registration and door scanning',
                'Google Calendar and CalDAV sync',
                'Embed, QR code and event graphics',
                'Analytics, sub-schedules, fan videos',
                'One free appointment type',
                '10 newsletter emails a month',
            ]],
            'pro' => ['name' => 'Pro', 'hue' => '#2f6bff', 'button' => 'Start free trial', 'lines' => [
                'Everything in Free',
                'Paid tickets, passes and promo codes',
                'Every payment method, with refunds',
                'Unlimited appointment types, paid too',
                'Your branding, custom CSS and fields',
                'Boost ads, polls, API and webhooks',
                '100 newsletter emails a month',
            ]],
            'enterprise' => ['name' => 'Enterprise', 'hue' => '#f0912b', 'button' => 'Start free trial', 'lines' => [
                'Everything in Pro',
                'Reserved seating',
                'Up to five team members',
                'Your own domain',
                'Private and password-protected events',
                'AI content and agenda scanning',
                'WhatsApp event creation',
                '1,000 newsletter emails a month',
                'Priority support',
            ]],
        ];

        // What a trial sends (Role::FREE_NEWSLETTER_LIMIT), said wherever the trial is described.
        $trialMail = 'During the free trial, newsletters can go to up to '.number_format($pricing['trialNewsletters']).' people a month. End the trial early to send to more.';

        $terms = [
            ['Free has no clock.', 'No card to start, no trial that runs out, nothing to cancel. Unlimited events, free registration and scanning stay free.'],
            ['We take nothing from a ticket.', "Buyers pay your own Stripe or PayPal account directly. We never hold your money and add nothing to the processor's fee."],
            ['A plan belongs to one schedule.', 'Run three schedules and pay only for the ones that need Pro or Enterprise.'],
            [$trialDays.' days to try a plan.', 'Once per account. A card starts the trial and nothing is charged if you cancel before it ends. '.$trialMail],
            ['Cancel any time. Nothing is deleted.', 'You keep the plan to the end of the period. Tickets you sold stay valid and still scan, and your data is yours to export.'],
            ['An email allowance counts recipients.', 'One newsletter to 100 followers uses 100. Automatic new-event announcements are outside it.'],
        ];

        $faqs = [
            ['q' => 'What is the difference between Pro and Enterprise?', 'a' => 'Pro is for selling: priced tickets, paid bookings and your own branding. Enterprise is for bigger rooms and teams: reserved seating, up to five members, a custom domain and private events.'],
            ['q' => 'Which payment methods can I use?', 'a' => 'Stripe, PayPal, Payfast (South African rand), Razorpay (Indian rupees), Invoice Ninja, a payment link or cash. Charging for a ticket is on Pro and Enterprise, and the money goes straight to your own account.'],
            ['q' => 'Can I refund a ticket?', 'a' => 'Yes, in full or in part. The money goes back through Stripe, PayPal or Razorpay, straight from the Sales page.'],
            ['q' => 'Does the “tell me when tickets go on sale” list cost anything?', 'a' => 'No. Switch on the “Notify me” card for an event and people leave an email to hear when tickets are out. It is on every plan.'],
        ];
        $moreFaqs = [
            ['q' => 'Is there really a free plan?', 'a' => 'Yes. It includes unlimited events, one free appointment type with a public booking page, and unlimited free registration with QR check-in at the door. No credit card is needed.'],
            ['q' => 'How does the free trial work?', 'a' => 'Choose Pro or Enterprise from the Plan tab of a schedule and the first '.$trialDays.' days are free, once per account rather than once per schedule. Enter a card to start, and it is not charged if you cancel before the trial ends. '.$trialMail],
            ['q' => 'What can the free plan do with tickets?', 'a' => 'A great deal, as long as nothing has a price on it. Publish a free ticket and guests reserve a place, get a QR code and are scanned in at the door, with no limit on how many. Putting a price on a ticket is what Pro adds.'],
            ['q' => 'Do you take a cut of ticket sales?', 'a' => "No. There is no platform fee on any plan. Buyers pay your own Stripe or PayPal account directly, so the only deduction is the processor's own fee."],
            ['q' => 'What happens if I cancel or downgrade?', 'a' => 'You keep the plan until the end of the period you paid for, and nothing you created is deleted. Every ticket you sold stays valid and still scans at the door.'],
            ['q' => 'Can I run it on my own server?', 'a' => 'Yes. Event Schedule is open source, and a selfhosted install includes every Enterprise feature at no cost.'],
        ];
    @endphp

    <x-slot name="structuredData">
    <x-seo.webpage name="Event Schedule pricing" :description="__('marketing.pricing_description')" />
    <x-seo.faq-schema :items="array_slice(array_merge($faqs, $moreFaqs), 0, 6)" />
    </x-slot>

    <section class="opening" id="pricing-plans" style="padding-bottom: 56px">
        <x-daylight.squares pale tone="blue" lit="5,2 -6,4 -5,1" />
        <div class="wrap">
            <h1><span class="kick">Event Schedule pricing</span> Pricing that never <br><span class="lit">takes a cut</span></h1>
            <p class="lead">Start free and upgrade when you need more. On {{ number_format($tickets) }}&nbsp;tickets at&nbsp;{{ $usd($price, true) }}, {{ $cut['rival'] }} costs you <b style="color: var(--ink)">{{ $usd($cut['theirs']['total'], true) }}</b>. Here the same night costs <b style="color: var(--ink)">{{ $usd($cut['ours']['total'], true) }}</b>.</p>

            <div class="needs-scripts" style="margin-top: 44px; display: flex; flex-wrap: wrap; gap: 18px 24px; align-items: flex-start; justify-content: space-between; text-align: left">
                <div>
                    <div class="pills tight" role="group" aria-label="Which plan is mine? Pick what you need">
                        <span style="margin-right: 6px; font-weight: 600">I need</span>
                        @foreach ($pricing['needs'] as $need)
                            <button class="pill" type="button" aria-pressed="false" data-need="{{ $need['plan'] }}">{{ $need['label'] }}</button>
                        @endforeach
                    </div>
                    <p aria-live="polite" style="margin-top: 10px; font-size: 16px; color: var(--ink2)" data-t="pick">Pick what you need and your plan is marked.</p>
                </div>
                <div class="bill-by">
                    <div class="seg" role="group" aria-label="Billing">
                        <button type="button" aria-pressed="true" data-bill="month">Monthly</button>
                        <button type="button" aria-pressed="false" data-bill="year">Annual</button>
                    </div>
                    <p>Save up to {{ $prices['most']['saves'] }}&nbsp;a&nbsp;year</p>
                </div>
            </div>

            <div class="tiers" data-tiers data-bill-by="month">
                @foreach ($plans as $key => $plan)
                    <div @class(['tier', 'main' => $key === 'pro']) style="--hue: {{ $plan['hue'] }}" id="plan-{{ $key }}" data-plan="{{ $key }}" data-mine="false">
                        @if ($key === 'pro')
                            <x-daylight.squares in lit="3,2 -4,0" />
                        @endif
                        <div class="plan-top">
                            <h2>{{ $plan['name'] }}</h2>
                            <span class="tag pro" data-yours hidden>Your plan</span>
                            @if ($key === 'pro')
                                <span class="tag pro" data-popular>Most popular</span>
                            @endif
                        </div>
                        @if ($key === 'free')
                            <div class="price"><b>{{ plan_price(0) }}</b><span>forever</span></div>
                            <p class="plan-note">No card. No expiry. Nothing to cancel.</p>
                        @else
                            <div class="price by-month"><b>{{ $prices[$key]['month'] }}</b><span>a month per schedule,<br>or {{ $prices[$key]['year'] }} a year</span></div>
                            <div class="price by-year"><b>{{ $prices[$key]['year'] }}</b><span>a year per schedule,<br>or {{ $prices[$key]['month'] }} a month</span></div>
                            <p class="plan-note by-month">{{ $trialDays }} days free, then {{ $prices[$key]['month'] }} a month.</p>
                            <p class="plan-note by-year">{{ $trialDays }} days free. Saves {{ $prices[$key]['saves'] }} a year.</p>
                        @endif
                        <a @class(['btn', 'go' => $key === 'pro', 'quiet' => $key !== 'pro']) href="{{ $signUp.($key === 'free' ? '' : '?intent='.$key) }}" style="width: 100%">{{ $plan['button'] }}</a>
                        <ul class="ticks">
                            @foreach ($plan['lines'] as $line)
                                <li>@if ($loop->first && $key !== 'free')<b>{{ $line }}</b>@else{{ $line }}@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>

            <div id="selfhost" style="position: relative; z-index: 1; margin-top: 40px; padding: 26px clamp(22px, 2.5vw, 36px); border-radius: 20px; text-align: left; background: radial-gradient(60% 160% at 100% 0, color-mix(in srgb, #12a06b 22%, transparent), transparent), var(--ok-tint); display: flex; flex-wrap: wrap; gap: 16px 32px; align-items: center">
                <p style="flex: 1 1 320px"><b style="font: 700 20px/1.3 'Red Hat Display', sans-serif; letter-spacing: -.015em">Or run it yourself, free forever.</b><br><span style="color: var(--ink2)">Every Enterprise feature is included, and your data stays on your own server.</span></p>
                <a class="btn quiet sm" href="{{ marketing_url('/selfhost') }}">Selfhosting guide</a>
                <a class="link" href="https://github.com/eventschedule/eventschedule" target="_blank" rel="noopener" style="color: color-mix(in srgb, var(--ok) 80%, var(--ink))">View the source</a>
            </div>
        </div>
    </section>

    <section class="night fall" id="fees" style="padding-bottom: 40px" data-cut data-tickets="{{ $tickets }}" data-price="{{ $price }}" data-rates="{{ json_encode($pricing['rates']) }}" data-rivals="{{ json_encode(array_column($pricing['rivals'], null, 'key')) }}">
        <x-daylight.squares lit="1,2 5,1 -7,3" />
        <div class="wrap">
            <div class="group-top at" style="--at: 69.75%"><h2>Zero platform fees.<br><span class="lit">Here's the math.</span></h2><p class="lead">Most ticketing platforms take a cut of every ticket. We take none. Set your own numbers and see.</p></div>

            <div class="dials needs-scripts" style="margin-top: 38px">
                <div>
                    <div class="dial-top"><label for="t-n">Tickets sold</label><span class="typed"><input id="t-n" type="text" inputmode="numeric" autocomplete="off" value="{{ number_format($tickets) }}" data-type="n"></span></div>
                    <input type="range" aria-label="Tickets sold, slider" min="10" max="1000" step="10" value="{{ $tickets }}" data-slide="n" style="margin-top: 8px">
                </div>
                <div>
                    <div class="dial-top"><label for="t-p">Ticket price</label><span class="typed"><span aria-hidden="true">$</span><input id="t-p" type="text" inputmode="decimal" autocomplete="off" value="{{ $price }}" data-type="p"></span></div>
                    <input type="range" aria-label="Ticket price in dollars, slider" min="10" max="150" step="1" value="{{ $price }}" data-slide="p" style="margin-top: 8px">
                </div>
                <div role="group" aria-label="Set against">
                    <div style="margin-bottom: 8px; color: var(--ink2)">Set against</div>
                    <div class="pills">
                        @foreach ($pricing['rivals'] as $rival)
                            <button class="pill" type="button" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" data-rival="{{ $rival['key'] }}">{{ $rival['name'] }}</button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div style="margin-top: 40px; display: grid; gap: 34px">
                <div>
                    <div class="tix-head"><b>One ticket on <span data-t="rival">{{ $cut['rival'] }}</span></b><span data-t="rate">{{ $cut['label'] }}</span></div>
                    @include('marketing.daylight.ticket', ['side' => 'their', 'no' => $tickets, 'face' => $usd($price), 'keep' => $usd($cut['theirKeep']), 'card' => $cut['theirCardShare'], 'take' => $cut['theirTakeShare'], 'fee' => $usd($cut['theirTake'])])
                    <div class="keyline"><span><i style="background: #ff7a66"></i><span><span data-t="rival">{{ $cut['rival'] }}</span> takes <b data-t="theirTake">{{ $usd($cut['theirTake']) }}</b></span></span><span><i class="hatch"></i><span>Card processing takes <b data-t="theirCard">{{ $usd($cut['theirCard']) }}</b></span></span></div>
                </div>
                <div>
                    <div class="tix-head"><b>The same ticket here</b><span>{{ $usd($cut['ours']['plan'], true) }}&nbsp;a&nbsp;month + Stripe, 0% platform fee</span></div>
                    @include('marketing.daylight.ticket', ['side' => 'our', 'no' => $tickets, 'face' => $usd($price), 'keep' => $usd($cut['ourKeep']), 'card' => $cut['ourCardShare']])
                    <div class="keyline"><span><i class="hatch"></i><span>Card processing takes <b data-t="ourCard">{{ $usd($cut['ourCard']) }}</b></span></span><span><i style="background: #3d7bff"></i><span>A month of Pro comes to <b data-t="ourPlan">{{ $usd($cut['ourPlan']) }}</b> a ticket</span></span></div>
                </div>
            </div>

            <div style="margin-top: 52px; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 40px 64px; align-items: end">
                <div>
                    <p style="font: 800 clamp(28px, 3.1vw, 44px)/1.08 'Red Hat Display', sans-serif; letter-spacing: -.04em; text-wrap: balance" aria-live="polite"><span data-t="say1">You keep </span><span data-t="say2" data-gap style="color: var(--ok)">{{ $usd($cut['gap']) }}</span><span data-t="say3"> more on this one event, and you are ahead from {{ $cut['ahead'] === 1 ? 'the first ticket' : 'ticket '.number_format($cut['ahead']) }}.</span></p>
                    <a class="btn go" href="{{ $signUp }}?intent=pro" style="margin-top: 26px">Start your free trial</a>
                </div>
                <div style="display: grid; gap: 18px">
                    <p style="color: var(--ink2)">Of your <b style="color: #fff" data-t="tickets">{{ number_format($tickets) }}</b> tickets, the first <b style="color: #ff9a8a" data-t="theirWorth">{{ number_format($cut['theirWorth']) }}</b> go on fees on <span data-t="rival">{{ $cut['rival'] }}</span>. Here, the first <b style="color: #ff9a8a" data-t="ourWorth">{{ number_format($cut['ourWorth']) }}</b>.</p>
                    <div><div class="stub-head"><span>On <span data-t="rival">{{ $cut['rival'] }}</span></span><b class="num" data-t="theirCost">{{ $usd($cut['theirs']['total']) }}</b></div><div class="stubs" data-bar="their" style="--p: {{ round($cut['theirShare'], 2) }}%"></div></div>
                    <div><div class="stub-head"><span>On Event Schedule</span><b class="num" data-t="ourCost">{{ $usd($cut['ours']['total']) }}</b></div><div class="stubs" data-bar="our" style="--p: {{ round($cut['ourShare'], 2) }}%"></div></div>
                </div>
            </div>

            <details class="more" style="margin-top: 18px">
                <summary>See the whole night, settled</summary>
                <div class="settle" style="margin-top: 12px; overflow-x: auto">
                    <table class="t fit" style="width: 100%; min-width: 560px">
                        <thead><tr><th scope="col" style="width: 44%"><span data-t="tickets">{{ number_format($tickets) }}</span> tickets at $<span data-t="each">{{ $price }}</span></th><th scope="col" style="width: 28%; text-align: right">On <span data-t="rival">{{ $cut['rival'] }}</span></th><th scope="col" style="width: 28%; text-align: right">On Event Schedule</th></tr></thead>
                        <tbody>
                            <tr><th scope="row">Ticket sales</th><td class="end" data-t="sales">{{ $usd($cut['sales']) }}</td><td class="end" data-t="sales">{{ $usd($cut['sales']) }}</td></tr>
                            <tr><th scope="row">Platform fee on tickets</th><td class="end" data-t="theirFees">{{ $usd(-$cut['theirs']['fees']) }}</td><td class="end">{{ $usd(0) }}</td></tr>
                            <tr><th scope="row">One month of the plan</th><td class="end" data-t="theirPlan">{{ $usd(-$cut['theirs']['plan']) }}</td><td class="end">{{ $usd(-$cut['ours']['plan']) }}</td></tr>
                            <tr><th scope="row">Card processing</th><td class="end" data-t="theirProcessing">{{ $usd(-$cut['theirs']['processing']) }}</td><td class="end" data-t="ourProcessing">{{ $usd(-$cut['ours']['processing']) }}</td></tr>
                        </tbody>
                        <tfoot><tr><th scope="row">You keep</th><td class="end" style="font-weight: 600" data-t="theirNight">{{ $usd($cut['sales'] - $cut['theirs']['total']) }}</td><td class="end" style="font-weight: 600; color: var(--ok)" data-t="ourNight">{{ $usd($cut['sales'] - $cut['ours']['total']) }}</td></tr></tfoot>
                    </table>
                </div>
                <p style="margin-top: 16px; max-width: 860px; font-size: 15px; color: var(--ink2)">Estimates for an organizer who absorbs the fees, with one ticket per order, at each platform's published US rates. Stripe processing (2.9% + $0.30 per ticket) and one month of Pro are included on our side. Connect PayPal instead and the money lands in your PayPal account, at PayPal's own rate. The <a class="inline" href="{{ marketing_url('/ticket-fee-calculator') }}">ticket fee calculator</a> sets several platforms side by side.</p>
            </details>
        </div>
    </section>
    <div class="to-day" aria-hidden="true"></div>

    <section class="wrap" id="compare" style="padding-top: 24px">
        <h2>Compare <span class="lit">plans</span></h2>
        <p class="lead" style="margin-top: 20px; max-width: 900px; text-wrap: balance"><b style="color: var(--ink)">On every plan:</b> unlimited events, a public page with embed and QR code, <span class="nw">two-way</span> Google{{ outlook_sync_enabled() ? ', Outlook' : '' }} and CalDAV sync, analytics, free registration with a capacity limit, door scanning, and a platform fee of zero.</p>
        <div class="sheet" style="margin-top: 36px"><div style="overflow-x: auto">
            <table class="t fit four-col" style="width: 100%; min-width: 760px">
                <thead><tr><th scope="col" style="width: 40%">What changes</th><th scope="col" style="width: 18%">Free</th><th scope="col" class="hl" style="width: 21%">Pro</th><th scope="col" style="width: 21%">Enterprise</th></tr></thead>
                <tbody>
                    @foreach ($pricing['rows'] as $row)
                        <tr>
                            <th scope="row">{{ preg_replace('/ \([^)]*\)$/', '', $row[0]) }}</th>
                            @foreach ([1, 2, 3] as $column)
                                <td @class(['hl' => $column === 2, 'yes' => $row[$column] === 'Yes', 'no' => $row[$column] === 'No'])>{{ str_replace(' / ', ' a ', $row[$column]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div></div>
        <p style="margin-top: 18px; font-size: 16px; color: var(--ink2)">A selfhosted install has the full Enterprise column at no cost.</p>
    </section>

    <section class="wrap" id="terms" style="padding-top: 104px">
        <h2>The small print, <br><span class="lit">in large print</span></h2>
        <div class="terms" style="margin-top: 48px">
            @foreach ($terms as [$title, $text])
                <div class="term"><h3>{{ $title }}</h3><p>{{ $text }}</p></div>
            @endforeach
        </div>
    </section>

    <x-daylight.faq title='Common <br><span class="lit">questions</span>' :items="$faqs" :more="$moreFaqs" />

    <x-daylight.related path="pricing" />

    <x-daylight.last-call title="Start sharing<br>your events today" id="claim-pricing">
        <p style="margin-top: 12px; font-size: 16px; color: #dbe5ff">Know other organizers? <a class="inline" href="{{ marketing_url('/docs/referral-program') }}" style="color: #fff">Earn free months with our referral program</a>.</p>
    </x-daylight.last-call>
</x-marketing-layout>
