@use('App\View\Marketing\FeaturesPage')
<x-marketing-layout look="daylight" page="features">
    <x-slot name="title">{{ __('marketing.features_title') }}</x-slot>
    <x-slot name="description">{{ __('marketing.features_description') }}</x-slot>
    <x-slot name="breadcrumbTitle">Features</x-slot>

    @php
        // Every feature, its plan and its page: App\View\Marketing\FeaturesPage.
        $board = FeaturesPage::board();
        $sync = $board['schedule']['sync'];
        $month = FeaturesPage::month();
        $allKeys = array_sum(array_map('count', $board));
        $freeKeys = array_sum(array_map(fn ($bank) => FeaturesPage::lit($bank, 'free'), $board));
        $notes = [
            'free' => 'That is Free: '.plan_price(0).', permanently.',
            'pro' => 'That is Pro: '.plan_price($proMonthly).' a month.',
            'ent' => 'That is Enterprise at '.plan_price($entMonthly).' a month, and every selfhosted install.',
        ];
        $faqs = [
            ['q' => 'Is Event Schedule really free?', 'a' => 'Yes. Everything marked Free is '.plan_price(0).', permanently, and you do not need a credit card to start.'],
            ['q' => 'Do you take a cut of ticket sales?', 'a' => 'No. The platform fee is zero on every plan. A ticket that carries a price needs Pro, '.plan_price($proMonthly).' a month.'],
            ['q' => 'Can I refund a ticket?', 'a' => 'Yes, in full or in part, on a Stripe, PayPal or Razorpay sale.'],
            ['q' => 'Can buyers choose their own seat?', 'a' => 'Yes, with reserved seating on Enterprise. You draw the room once and buyers pick from the map.'],
            ['q' => 'Can I use my own domain?', 'a' => 'Yes, on Enterprise. Point one DNS record at us and the certificate is issued automatically.'],
        ];
        $moreFaqs = [
            ['q' => 'Which payment methods can I accept?', 'a' => 'Stripe and PayPal, each paying into your own account, plus Payfast for events priced in South African rand, Razorpay for events priced in Indian rupees (INR), an Invoice Ninja invoice, a payment link of your own, or cash. They come with Pro, because that is the plan that puts a price on a ticket, and you choose one per event. Installment plans, also on Pro, run on Stripe only.'],
            ['q' => 'Can visitors ask to be told when tickets go on sale?', 'a' => 'Yes, on every plan. Switch on the "Notify me" card and, from Add to Calendar on the event page, a visitor leaves just an email address, with no account, and gets one email when tickets go on sale, one if it is cancelled, a reminder shortly before it starts, and any notice you choose to send if the date or venue changes. Each date of a recurring event is separate, every email has a one-click unsubscribe, and the list does not count against your newsletter allowance. You can see how many people are waiting on the Tickets panel of the event editor.'],
            ['q' => 'Can I run it on my own server?', 'a' => 'Yes. Event Schedule is open source under the Attribution Assurance License. Selfhosted installs include every Enterprise feature at no cost, and the app updates itself with one click from the admin panel.'],
            ['q' => 'Do I need a credit card to start?', 'a' => 'No. You can create a schedule and start publishing events without entering any payment details. You only add a card if you choose to upgrade to Pro or Enterprise.'],
        ];
    @endphp

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule Features"
        description="Every Event Schedule feature: ticketing through Stripe or PayPal with no platform fee, two-way calendar sync, newsletters, AI event import, analytics, and an open-source codebase you can selfhost." />
    <x-seo.faq-schema :items="array_slice(array_merge($faqs, $moreFaqs), 0, 6)" />
    </x-slot>

<section class="opening" style="padding-bottom: 8px">
<x-daylight.squares pale tone="blue" lit="-6,2 5,3 4,1" />
<div class="wrap">
<h1><span class="kick">Event management software</span> Every feature, <br><span class="lit">on one board</span></h1>
<p class="lead">Everything you need to fill seats, from calendars and ticketing to newsletters and analytics.</p>
<a class="btn go" href="{{ app_url('/sign_up') }}" style="margin-top: 26px">Start for free</a>
</div>
</section>
<section id="board" class="night fall" style="padding-bottom: 66px">
<x-daylight.squares lit="5,1 -7,3 6,4" />
<div class="wrap">
<div class="group-top at" style="--at: 58.58%; padding-bottom: 32px"><h2>Forty features. <span class="lit">Press one.</span></h2><p class="lead">Every key is a feature. The lit ones are what your plan gives you.</p></div>
<div class="desk">
<div class="desk-top">
<div class="readout" aria-live="polite"><span class="tag {{ $sync['plan'] }}" style="align-self: flex-start" data-read="plan">{{ FeaturesPage::PLANS[$sync['plan']] }}</span><strong style="margin-top: auto; padding-top: 26px" data-read="name">{{ $sync['name'] }}</strong><p><span data-read="says">{{ $sync['says'] }}</span> <a class="inline" href="{{ $sync['url'] }}" data-read="link">Read more<span class="sr"> about <span data-read="about">{{ $sync['name'] }}</span></span></a></p></div>
<div class="meter">
<div class="seg needs-scripts" role="group" aria-label="Show what a plan includes">@foreach (FeaturesPage::PLANS as $plan => $planName)<button type="button" aria-pressed="{{ $plan === 'free' ? 'true' : 'false' }}" data-show="{{ $plan }}" data-note="{{ $notes[$plan] }}">{{ $planName }}</button>@endforeach</div>
<div style="display: flex; align-items: flex-end; gap: 18px"><b class="num" data-lit-all>{{ $freeKeys }}</b><p style="flex: 1; padding-bottom: 4px; line-height: 1.35; color: var(--ink2)">of {{ $allKeys }} lit. <span data-t="note">{{ $notes['free'] }}</span></p></div>
</div>
</div>
<div class="keys">
@foreach (FeaturesPage::BANKS as $bank => $bankName)
<div><h3>{{ $bankName }} <span class="num"><span data-lit>{{ FeaturesPage::lit($board[$bank], 'free') }}</span> of {{ count($board[$bank]) }}</span></h3><div>
@foreach ($board[$bank] as $key => $feature)
<button @class(['led', 'on' => $feature['plan'] === 'free']) type="button" aria-pressed="{{ $key === 'sync' ? 'true' : 'false' }}" data-key="{{ $key }}" data-plan="{{ $feature['plan'] }}">{{ $feature['name'] }}</button>
@endforeach
</div></div>
@endforeach
</div>
</div>
</div>
</section>
<div class="to-day" aria-hidden="true" style="height: 176px"></div>
<section id="sell" class="wrap chapter" style="padding-top: 16px">
<div class="group-top"><h2>Take <span class="lit">the money</span></h2><p class="lead">Tickets, passes, gift cards and paid bookings, with zero platform fees and payouts straight to your own Stripe account.</p></div>
<div class="group-body">
<div class="panel group-pic"><x-daylight.squares in pale tone="blue" lit="2,0" />
<div class="card" style="padding: 24px 26px 10px">
<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px"><h3>Sales</h3><span class="btn go sm">Scan ticket</span></div>
<div style="margin-top: 16px">
<div class="sale"><div><b>Maya R.</b><span>Jazz Night, 2&nbsp;tickets</span></div><div><b class="num">$50.00</b><span class="good">Paid</span></div></div>
<div class="sale"><div><b>Jonas K.</b><span>Blues &amp; Brews, 1 ticket</span></div><div><b class="num">$18.00</b><span class="good">Paid</span></div></div>
<div class="sale"><div><b>Priya S.</b><span>Gift card</span></div><div><b class="num">$25.00</b><span class="good">Sent</span></div></div>
<div class="sale"><div><b>Tom W.</b><span>Jazz Night, VIP</span></div><div><b class="num">$45.00</b><span>Refunded</span></div></div>
<div class="sale"><div><b>Ana L.</b><span>Season pass</span></div><div><b class="num">$120.00</b><span class="good">Paid</span></div></div>
</div>
</div>
</div>
@include('marketing.daylight.feats', ['bank' => 'sell'])
</div>
</section>

<section id="schedule" class="wrap chapter">
<div class="group-top"><h2>Keep the calendar <span class="lit">straight</span></h2><p class="lead">Two-way sync with the calendar you already live in, repeating events that build themselves, and AI that turns a flyer into a listing.</p></div>
<div class="group-body flip">
<div class="panel group-pic"><x-daylight.squares in pale tone="blue" lit="-4,4" />
<div class="card" style="padding: 24px 26px 26px">
<div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 12px"><h3>{{ $month['title'] }}</h3><span class="tag free">Google Calendar, in sync</span></div>
<div class="month" role="img" aria-label="{{ $month['title'] }}: events on most evenings from Wednesday to Saturday">
@foreach (['S', 'M', 'T', 'W', 'T', 'F', 'S'] as $dow)<span class="dow">{{ $dow }}</span>@endforeach
@for ($blank = 0; $blank < $month['blanks']; $blank++)<i></i>@endfor
@foreach ($month['days'] as $day => $class)<span class="{{ $class }}">{{ $day }}</span>@endforeach
</div>
<div style="margin-top: 16px; display: flex; flex-wrap: wrap; gap: 6px 20px; font-size: 15px; color: var(--ink2)"><span class="key a">Main room</span><span class="key b">Cellar</span><span class="key c">Yard</span></div>
<div class="rule" style="margin-top: 18px; padding-top: 18px; display: flex; align-items: center; gap: 14px"><div class="date"><small>{{ $month['short'] }}</small><b>{{ $month['day'] }}</b></div><div style="line-height: 1.35"><b>Jazz Night</b><br><span style="font-size: 15px; color: var(--ink2)">8:00&nbsp;PM, Main room. Repeats weekly.</span></div></div>
</div>
</div>
@include('marketing.daylight.feats', ['bank' => 'schedule'])
</div>
<p class="aside"><b>Running a market, a fair or an expo?</b> The vendor map puts every stall on a plan your vendors claim from one link and shoppers open from a QR code at the gate. Drawing it is free. <a class="inline" href="{{ marketing_url('/features/vendor-map') }}">See the vendor map</a></p>
</section>

<section id="promote" class="wrap chapter">
<div class="group-top"><h2>Fill <span class="lit">the room</span></h2><p class="lead">Publishing an event already tells the people who subscribed. Newsletters, shareable graphics and Meta ads cover everyone else.</p></div>
<div class="group-body">
<div class="panel group-pic p-dusk"><x-daylight.squares in lit="3,5 -4,0" />
<div class="card" style="overflow: hidden">
<div style="padding: 20px 26px; border-bottom: 1px solid var(--line); font-size: 15px; line-height: 1.7"><span style="color: var(--ink2)">To</span> &nbsp;940 followers and subscribers<br><span style="color: var(--ink2)">Subject</span> &nbsp;<b>New dates at The Blue Note</b></div>
<div style="padding: 24px 26px 26px">
<img src="{{ asset('images/marketing/posters/jazz-night.webp') }}" width="720" height="900" loading="lazy" decoding="async" alt="Jazz Night poster" style="display: block; width: 100%; aspect-ratio: 1.94; object-fit: cover; object-position: 50% 80%; border-radius: 12px">
<div style="margin-top: 18px; font: 800 26px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.03em">New dates announced</div>
<div style="margin-top: 14px; display: grid; gap: 12px; font-size: 16px">
<div style="display: flex; justify-content: space-between; gap: 12px"><b>Jazz Night</b><span style="color: var(--ink2)">Sat&nbsp;9&nbsp;Jan, 8:00&nbsp;PM</span></div>
<div style="display: flex; justify-content: space-between; gap: 12px"><b>Open Mic</b><span style="color: var(--ink2)">Fri&nbsp;15&nbsp;Jan, 7:30&nbsp;PM</span></div>
<div style="display: flex; justify-content: space-between; gap: 12px"><b>Blues &amp; Brews</b><span style="color: var(--ink2)">Sat&nbsp;23&nbsp;Jan, 9:00&nbsp;PM</span></div>
</div>
<span class="btn go sm" style="margin-top: 20px; width: 100%">See the schedule</span>
</div>
</div>
</div>
@include('marketing.daylight.feats', ['bank' => 'promote'])
</div>
</section>

<section id="engage" class="wrap chapter">
<div class="group-top"><h2>Turn a crowd <br><span class="lit">into a following</span></h2><p class="lead">Fan videos, polls, star ratings and <span class="nw">privacy-first</span> analytics, so the people who showed up once have a reason to come back.</p></div>
<div class="group-body flip">
<div class="panel group-pic p-night night"><x-daylight.squares in lit="-4,0" />
<div class="card" style="padding: 26px">
<div style="color: var(--ink2)">Page views this week</div>
<div class="num" style="font: 800 60px/1 'Red Hat Display', sans-serif; letter-spacing: -.05em">12,480</div>
<div class="bars" role="img" aria-label="Page views by day: Monday 780, Tuesday 1,011, Wednesday 1,589, Thursday 1,444, Friday 2,398, Saturday 3,322, Sunday 1,936">
<div title="Monday, 780"><i style="height: 23.5%"></i><span>Mon</span></div>
<div title="Tuesday, 1,011"><i style="height: 30.4%"></i><span>Tue</span></div>
<div title="Wednesday, 1,589"><i style="height: 47.8%"></i><span>Wed</span></div>
<div title="Thursday, 1,444"><i style="height: 43.5%"></i><span>Thu</span></div>
<div title="Friday, 2,398"><i style="height: 72.2%"></i><span>Fri</span></div>
<div class="top" title="Saturday, 3,322"><b class="num">3,322</b><i style="height: 100%"></i><span>Sat</span></div>
<div title="Sunday, 1,936"><i style="height: 58.3%"></i><span>Sun</span></div>
</div>
<div style="margin-top: 22px; display: grid">
<div class="kv"><span>Checked in, Jazz Night</span><b>142 of 150</b></div>
<div class="kv"><span>Ticket sales</span><b>$3,750</b></div>
</div>
</div>
</div>
@include('marketing.daylight.feats', ['bank' => 'engage'])
</div>
</section>

<section id="own-it" class="wrap chapter">
<div class="group-top"><h2>Make it <span class="lit">yours</span></h2><p class="lead">Your domain, your branding, your team, your server. Event Schedule is open source, so nothing here is locked behind us.</p></div>
<div class="group-body">
<div class="panel group-pic"><x-daylight.squares in pale tone="blue" lit="3,6" />
<div class="card" data-inked style="overflow: hidden; --shade: #2457e6">
<div style="padding: 22px 26px; border-bottom: 1px solid var(--line)">
<b>Accent color</b>
<div style="margin-top: 12px; display: flex; gap: 8px" role="group" aria-label="Accent color">@foreach (['Blue' => '#2457e6', 'Green' => '#0a7550', 'Teal' => '#0e7490', 'Red' => '#c22f1d', 'Rust' => '#9a4a07', 'Slate' => '#334155'] as $inkName => $hex)<button class="swatch" type="button" aria-label="{{ $inkName }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" data-ink="{{ $hex }}" style="background: {{ $hex }}"></button>@endforeach</div>
</div>
<div style="padding: 12px; background: var(--shade); transition: background-color .2s"><div class="mono" style="font-size: 14px; color: #fff; text-align: center">events.yourvenue.com</div></div>
<div style="padding: 24px 26px 26px">
<div style="display: flex; align-items: center; gap: 14px"><div style="flex: none; display: grid; place-items: center; width: 52px; height: 52px; border-radius: 13px; background: var(--shade); color: #fff; font: 800 24px/1 'Red Hat Display', sans-serif; transition: background-color .2s">Y</div><div style="line-height: 1.3"><div style="font: 800 24px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.03em">Your venue</div><span style="font-size: 15px; color: var(--ink2)">Your words, your look</span></div></div>
<div style="margin-top: 20px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px"><img class="poster" src="{{ asset('images/marketing/posters/open-mic.webp') }}" width="720" height="900" loading="lazy" decoding="async" alt="Open Mic poster"><img class="poster" src="{{ asset('images/marketing/posters/blues-and-brews.webp') }}" width="720" height="900" loading="lazy" decoding="async" alt="Blues and Brews poster"></div>
<div style="margin-top: 18px; display: grid; place-items: center; height: 46px; border-radius: 10px; background: var(--shade); color: #fff; font-weight: 600; transition: background-color .2s">Get tickets</div>
</div>
</div>
</div>
@include('marketing.daylight.feats', ['bank' => 'own-it'])
</div>
<p class="aside"><b>Open source under the Attribution Assurance License.</b> <a class="inline" href="{{ marketing_url('/docs/account-settings#backup') }}">Backup and restore</a> takes out everything you have made, and brings it back. <a class="inline" href="{{ marketing_url('/open-source') }}">Read the source</a></p>
</section>

<section id="also" class="wrap" style="padding-top: 84px">
<div class="group-top at" style="--at: 68.89%"><h2>Thirty more, <span class="lit">by plan</span></h2><p class="lead">Open any one for the detail. A selfhosted install has every row.</p></div>
<div class="thirty">
@foreach (FeaturesPage::more() as $column)
<div>
@foreach ($column as [$name, $says, $plan, $path])
@php($tag = array_search($plan, FeaturesPage::PLANS, true))
<details class="f" data-p="{{ $tag }}"><summary>{{ $name }} <span class="tag {{ $tag }}">{{ $plan }}</span></summary><p>{{ $says }}. <a class="inline" href="{{ marketing_url($path) }}">Read more<span class="sr"> about {{ $name }}</span></a></p></details>
@endforeach
</div>
@endforeach
</div>
<a class="link" href="{{ marketing_url('/pricing#compare') }}" style="display: inline-block; margin-top: 28px">See the full plan comparison</a>
</section>

<x-daylight.faq title='Common <br><span class="lit">questions</span>' :items="$faqs" :more="$moreFaqs" top="80px" />

<x-daylight.related path="features" />

<x-daylight.last-call title="Ready to<br>get started?" id="claim-features">
<p style="margin-top: 12px; font-size: 16px; color: #dbe5ff">Everyone starts on the Free plan. No credit card required.</p>
</x-daylight.last-call>
</x-marketing-layout>
