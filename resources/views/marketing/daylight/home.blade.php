@use('App\View\Marketing\DaylightHome')
@use('App\View\Marketing\HomePage')
@use('App\View\Marketing\PricingPage')
{{-- The homepage of the daylight redesign. What it shows is App\View\Marketing\DaylightHome and what
     it does resources/js/pages/daylight/home.js (the example page, the checkout, the sums, the film)
     and home-flyer.js (a flyer dropped on it). It is whole with no script. --}}
@php
    $home = DaylightHome::data($discoverEvents);
    ['first' => $first, 'suffix' => $suffix, 'fees' => $fees, 'pro' => $pro] = $home;
    $copy = $describe['copy'] ?? $hero['default'];
@endphp
<x-marketing-layout look="daylight" page="home">
    <x-slot name="title">{{ __('marketing.home_title') }}</x-slot>
    <x-slot name="description">{{ __('marketing.home_description') }}</x-slot>
    <x-slot name="breadcrumbTitle">Home</x-slot>
    <x-slot name="structuredData">
        @include('marketing.partials.home-structured-data', ['faqs' => array_slice(array_merge($home['faqs'], $home['moreFaqs']), 0, 6)])
    </x-slot>
    <x-slot name="headMeta">
        {{-- On a phone the cookie question covers the flyer box and the box for a link, so there it is
             asked once the page is moved. Nothing optional is set until it is answered. --}}
@if ($describe)
        {{-- The same with "Describe it" on the page, whose script says when somebody is writing
             (describe.js): the keyboard moves the page, and the question would cover the box. --}}
        <script {!! nonce_attr() !!}>
            document.documentElement.classList.add('first-look');
            window.addEventListener('scroll', function () {
                var page = document.documentElement.classList;
                if (window.scrollY > 40 && !page.contains('describing')) {
                    page.remove('first-look');
                }
            }, { passive: true });
        </script>
        @vite(['resources/css/describe-box.css', 'resources/js/pages/daylight/describe.js'])
@else
        <script {!! nonce_attr() !!}>
            document.documentElement.classList.add('first-look');
            window.addEventListener('scroll', function moved() {
                if (window.scrollY > 40) {
                    window.removeEventListener('scroll', moved);
                    document.documentElement.classList.remove('first-look');
                }
            }, { passive: true });
        </script>
@endif
        @include('marketing.daylight.hero-picker')
    </x-slot>

<section class="hero" data-hero-stage>
<div class="corridor" aria-hidden="true">
@foreach (DaylightHome::WALLS as $side => $columns)
<div class="side {{ $side }}">
@foreach ($columns as $column)
<div @class(['col', 'b' => $loop->iteration === 2])>@foreach (array_map(DaylightHome::wallPicture(...), $column) as [$picture, $crop])<img @class([$crop]) src="{{ $picture }}" alt="" width="236" height="315" decoding="async" fetchpriority="low">@endforeach</div>
@endforeach
</div>
@endforeach
</div>
@if ($describe)
<div class="mine" aria-hidden="true" data-mine><img class="mine-pic" alt="" hidden data-flyer-picture></div>
@else
<div class="mine" aria-hidden="true" data-mine><x-daylight.squares in pale tone="blue" lit="2,2 -2,3" /><small><span>On the wall</span><span>This week</span></small><b data-claim-name>Your name</b><span class="mono"><span data-claim-slug>your-name</span><wbr>{{ $suffix }}</span><img class="mine-pic" alt="" hidden data-flyer-picture></div>
@endif
<div class="wrap hero-say">
<h1><span class="kick">Free event calendar</span> <span data-hero="l1">{{ $copy['line1'] }}</span> <br><span class="lit" data-hero="l2">{{ $copy['line2'] }}</span></h1>
<p class="lead" data-hero="sub">{{ $copy['subtitle'] }}</p>
</div>
@if (count($hero['variants']) > 1 && ! $describe)
<script {!! nonce_attr() !!}>
    (function (copy) {
        copy && [['l1', 'line1'], ['l2', 'line2'], ['sub', 'subtitle']].forEach(function (at) {
            document.querySelector('[data-hero="' + at[0] + '"]').textContent = copy[at[1]];
        });
    })(window.esHeroCopy);
</script>
@endif
<div class="wrap hero-do">
@if ($describe)
@include('marketing.daylight.describe')
<div data-flyer-way hidden>
<button class="back" type="button" data-door-back>Back to describing it</button>
@endif
<div class="dropin needs-scripts" data-dropin data-has="nothing">
<x-daylight.squares lit="1,3 -6,1 5,0" />
<label class="drop-slot" for="flyer" data-drop-slot>
<span class="drop-here" data-for="nothing"><span class="by-mouse">Drop it here</span><span class="by-touch">Add yours</span></span><img class="drop-idle" src="{{ asset('images/marketing/posters/jazz-night.webp') }}" width="720" height="900" alt="" draggable="true" data-sample-drag="jazz" data-for="nothing">
<span class="drop-pic" data-for="sample own" hidden><img alt="" data-flyer-picture></span><i class="drop-scan" aria-hidden="true" data-for="sample own" hidden></i>
</label>
<div class="drop-say">
<h2 data-for="nothing">Drop a flyer.<br>We set up the&nbsp;rest.</h2>
<p data-for="nothing">AI reads the date, place and price, then puts the event on your page.</p>
<div class="drop-got" role="status" data-for="sample own" hidden><p class="drop-ok"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.400" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4 8-9"></path></svg><span data-t="flyerSays"></span></p><h2><bdi data-t="flyerTitle"></bdi></h2>
<p data-flyer-wait hidden>AI is finding the date, place and&nbsp;price.</p>
<dl data-flyer-facts><div><dt>When</dt><dd><bdi data-t="flyerWhen"></bdi></dd></div><div><dt>Where</dt><dd><bdi data-t="flyerWhere"></bdi></dd></div><div><dt>Price</dt><dd><bdi data-t="flyerPrice"></bdi></dd></div></dl></div>
<div class="drop-fix" data-flyer-fields hidden>
<label class="all"><span>Event</span><input type="text" data-f="title" maxlength="120" autocomplete="off" placeholder="What is it called?"></label>
<label><span>Day</span><input type="text" data-f="date" autocomplete="off" placeholder="Pick a day"></label>
<label><span>Starts</span><input type="time" data-f="start"></label>
<label><span>Place</span><input type="text" data-f="venue" maxlength="120" autocomplete="off" placeholder="Where is it?"></label>
<label><span>Price</span><input type="text" data-f="price" maxlength="80" autocomplete="off" placeholder="Free or $10"></label>
<x-honeypot />
</div>
<div class="drop-go"><input id="flyer" class="sr" type="file" accept="image/*" aria-label="Choose a flyer"><label class="btn" for="flyer" data-t="flyerButton">Choose a flyer</label><button class="drop-change" type="button" data-flyer-change hidden>Change something</button><span class="drop-paste" role="status" data-t="flyerHint">or paste one</span></div>
<div data-flyer-captcha></div>
</div>
<div class="drop-try" role="group" aria-label="Try one of our flyers">
<p>Or try one of ours</p>
@foreach ($home['pages'] as $key => $page)<button type="button" draggable="true" aria-pressed="false" data-sample="{{ $key }}" data-sample-drag="{{ $key }}"><img src="{{ $page['events'][0]['img'] }}" width="32" height="40" alt="" draggable="false">{{ $page['label'] }}</button>@endforeach
</div>
</div>
<form class="linkline" action="{{ app_url('/sign_up') }}" method="get" data-claim-form>
<label for="claim-hero"><b data-t="linkSays">Or start with your link</b><span>No credit card. Set up in under 2&nbsp;minutes.</span></label>
<div class="claim">
<div class="field"><input id="claim-hero" name="schedule" type="text" placeholder="your-name" maxlength="30" autocomplete="off" autocapitalize="none" spellcheck="false" data-claim><span class="mono" style="color: var(--ink2)">{{ $suffix }}</span></div>
<button class="btn go" type="submit">Claim it free</button>
</div>
<p class="drop-kept" data-flyer-kept hidden>AI reads your flyer. We do not save the picture until you press Claim it free, and we delete it within three hours if you do not create an account.</p>
</form>
@if ($describe)
</div>
@endif
</div>
<div class="wrap" id="your-page" style="position: relative; z-index: 2; margin-top: 26px">
<div class="sitebox">
<div class="card" style="border-radius: 20px; overflow: hidden">
<div class="site-bar" style="display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 12px; height: 52px; padding: 0 20px; background: var(--soft); border-bottom: 1px solid var(--line)">
<div style="display: flex; gap: 7px"><i style="width: 11px; height: 11px; border-radius: 50%; background: var(--line2)"></i><i style="width: 11px; height: 11px; border-radius: 50%; background: var(--line2)"></i><i style="width: 11px; height: 11px; border-radius: 50%; background: var(--line2)"></i></div>
<div class="mono" style="min-width: 0; padding: 7px 18px; border-radius: 8px; background: var(--card); border: 1px solid var(--line); font-size: 14px; color: var(--ink2); overflow: hidden; text-overflow: ellipsis; white-space: nowrap"><b style="color: var(--link); font-weight: 500" data-t="siteSlug">{{ $first['slug'] }}</b>{{ $suffix }}</div>
<span></span>
</div>
<div class="site-page" style="padding: 30px 36px 34px">
<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 16px">
<div style="flex: none; display: grid; place-items: center; width: 56px; height: 56px; border-radius: 14px; background: var(--accent); color: #fff; font: 800 26px/1 'Red Hat Display', sans-serif" data-t="siteInitial">B</div>
<div style="flex: 1 1 200px">
<div style="font: 800 28px/1.15 'Red Hat Display', sans-serif; letter-spacing: -.03em"><bdi data-t="siteName">{{ $first['name'] }}</bdi></div>
<div style="font-size: 16px; color: var(--ink2)"><bdi data-t="siteTagline">{{ $first['tagline'] }}</bdi></div>
</div>
<span class="btn quiet sm">Follow</span>
</div>
<div class="site-grid" style="margin-top: 26px; display: grid; gap: 24px 20px">
@foreach ($first['events'] as $e)
<div style="display: flex; flex-direction: column; gap: 14px" data-site-event>
<div class="pic-box"><img class="poster" src="{{ $e['img'] }}" width="720" height="900" alt="{{ $e['title'] }} poster" decoding="async"><span class="just" hidden>Just added</span></div>
<div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 10px">
<div><div style="font: 700 18px/1.3 'Red Hat Display', sans-serif; letter-spacing: -.015em"><bdi data-t="title">{{ $e['title'] }}</bdi></div><div style="font-size: 15px; color: var(--ink2)" data-t="when">{{ $e['when'] }}</div></div>
<span @class(['tag', $e['price'] === 'Free' ? 'free' : 'pro']) data-t="price">{{ $e['price'] }}</span>
</div>
</div>
@endforeach
<div class="book-card" style="display: flex; flex-direction: column; gap: 0; padding: 20px; border: 1px solid var(--line); border-radius: 14px; background: var(--bg)">
<div style="font: 700 18px/1.3 'Red Hat Display', sans-serif; letter-spacing: -.015em" data-t="bookTitle">{{ $first['book'][0] }}</div>
<div style="font-size: 15px; color: var(--ink2)" data-t="bookMeta">{{ $first['book'][1] }}</div>
<div style="margin: 18px 0 10px; font-size: 15px; font-weight: 600" data-t="bookDay">{{ $first['book'][2] }}</div>
<div class="slots">
@foreach ($first['book'][3] as $i => $slot)<button class="slot" type="button" aria-pressed="{{ $i === 2 ? 'true' : 'false' }}" data-slot="{{ $i }}">{{ $slot }}</button>@endforeach
</div>
<div style="margin-top: auto; padding-top: 12px"><span class="btn go sm" style="width: 100%"><span>Book <span data-t="bookSlot">{{ $first['book'][3][2] }}</span></span></span></div>
</div>
</div>
</div>
</div>
<a class="tour" href="https://www.youtube.com/watch?v={{ HomePage::FILM }}" target="_blank" rel="noopener" data-film><svg width="26" height="26" viewBox="0 0 26 26" aria-hidden="true"><circle cx="13" cy="13" r="13" fill="var(--accent)"></circle><path d="M10.500 8.6v8.800l7-4.400z" fill="#fff"></path></svg>Watch the 3-minute overview</a>
</div>
</div>
<x-daylight.squares pale tone="blue" lit="6,4 -7,5" />
</section>
<section class="wrap" style="padding-top: 70px">
<div class="facts">
<div><b class="lit">0%</b><p><strong>Platform fees.</strong> <span style="color: var(--ink2)">Payments land in your own Stripe or PayPal account, not ours.</span></p></div>
<div><b class="lit">{{ plan_price(0) }}</b><p><strong>Free forever.</strong> <span style="color: var(--ink2)">Unlimited events, schedules and free registrations.</span></p></div>
<div><b class="lit">100%</b><p><strong>Open source.</strong> <span style="color: var(--ink2)">AAL licensed. Selfhost it and every paid feature is included.</span></p></div>
</div>
</section>

<section class="plan-act">
<x-daylight.squares pale tone="blue" lit="5,1 0,4 4,5" />
<div class="wrap act">
<div>
<h2><span class="lit">Plan.</span></h2>
<p class="lead" style="margin-top: 18px">Drop a flyer and get an event. Or type one in, or connect a calendar.</p>
<div class="points">
<div><h3><a href="{{ marketing_url('/features/ai') }}">AI reads the details</a></h3><p>Flyers, links, press releases or screenshots. Your page can be read in {{ count(config('app.supported_languages')) }}&nbsp;languages, and Enterprise writes descriptions and designs flyers too.</p></div>
<div><h3><a href="{{ marketing_url('/features/calendar-sync') }}">Calendars sync both ways</a></h3><p>Google Calendar{{ outlook_sync_enabled() ? ', Outlook' : '' }} and any CalDAV server. Edit in either place and the other follows.</p></div>
<div><h3><a href="{{ marketing_url('/features/appointments') }}">Appointments are built in</a></h3><p>Guests pick an open time in their own timezone, free or paid. Never double-booked.</p></div>
</div>
</div>
<div class="reading">
<div class="shot">
<img src="{{ asset('images/marketing/posters/jazz-night.webp') }}" alt="Jazz Night poster with the venue, date, doors and price outlined">
<i data-n="1" style="left: 4.5%; top: 3.7%; width: 34%; height: 7.2%"></i>
<i data-n="2" style="right: 4.5%; top: 3.7%; width: 24%; height: 7.2%"></i>
<i data-n="3" style="left: 4.5%; top: 90%; width: 35%; height: 7%"></i>
<i data-n="4" style="right: 4.5%; top: 90%; width: 14%; height: 7%"></i>
<i class="scan"></i>
</div>
<div class="card read-card">
<div style="display: flex; align-items: center; gap: 14px"><div class="date"><small>Jan</small><b>9</b></div><div><div style="font: 700 22px/1.2 'Red Hat Display', sans-serif; letter-spacing: -.02em">Jazz Night</div><div style="font-size: 15px; color: var(--ink2)">Read from your flyer</div></div></div>
<div style="margin-top: 18px; display: grid">
<div class="kv"><span><em class="numtag">1</em>Venue</span><b>The Blue Note</b></div>
<div class="kv"><span><em class="numtag">2</em>Date</span><b>Sat&nbsp;9&nbsp;Jan</b></div>
<div class="kv"><span><em class="numtag">3</em>Doors</span><b>8:00&nbsp;PM</b></div>
<div class="kv"><span><em class="numtag">4</em>Price</span><b>$25</b></div>
</div>
<div style="margin-top: 16px; display: flex; align-items: center; gap: 10px; font-size: 15px; color: var(--ok); font-weight: 600"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.400" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4 8-9"></path></svg>Synced to your calendar</div>
</div>
</div>
</div>
</section>

<div class="to-dusk" aria-hidden="true"></div>
<section class="dusk">
<x-daylight.squares lit="5,6 1,10 -1,7" />
<div class="wrap act">
<div>
<h2>Promote.</h2>
<p class="lead" style="margin-top: 18px">One link, everywhere. Put it in your bio, print the QR code, or <a class="inline" style="color: inherit" href="{{ marketing_url('/features/embed-calendar') }}">embed the calendar</a> in your own site.</p>
<div class="points">
<div><h3><a href="{{ marketing_url('/features/newsletters') }}">Newsletters</a></h3><p>New dates go out by themselves. Write your own in a <span class="nw">drag-and-drop</span> editor, with segments and A/B tests.</p></div>
<div><h3><a href="{{ marketing_url('/features/boost') }}">Boost</a></h3><p>Turn any event into a Facebook or Instagram ad in minutes, on Pro.</p></div>
<div><h3><a href="{{ marketing_url('/features/analytics') }}">Analytics</a></h3><p>Views, sources, devices, check-ins and revenue per event, with nothing to install.</p></div>
</div>
</div>
<div class="spread">
<div class="sp-site"><span class="lbl" style="left: 112px; top: -18px">On your site</span>
<div class="mono" style="padding: 21px 26px 15px; border-bottom: 1px solid var(--line); font-size: 14px; color: var(--ink2)">yourwebsite.com/events</div>
<div class="sp-nav" aria-hidden="true"><span>Home</span><span>Menu</span><b>Events</b><span>Contact</span></div>
<div style="padding: 22px 26px 0 112px"><div style="font: 800 26px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.03em; padding-bottom: 16px">The Blue Note</div>
<div class="listing"><div class="date"><small>Jan</small><b>9</b></div><div style="flex: 1; min-width: 0"><b>Jazz Night</b><br><span style="font-size: 15px; color: var(--ink2)">8:00&nbsp;PM, $25</span></div><span class="tag pro">Tickets</span></div><div class="listing"><div class="date"><small>Jan</small><b>15</b></div><div style="flex: 1; min-width: 0"><b>Open Mic</b><br><span style="font-size: 15px; color: var(--ink2)">7:30&nbsp;PM, free</span></div><span class="tag free">Register</span></div><div class="listing"><div class="date"><small>Jan</small><b>23</b></div><div style="flex: 1; min-width: 0"><b>Blues &amp; Brews</b><br><span style="font-size: 15px; color: var(--ink2)">9:00&nbsp;PM, $18</span></div><span class="tag pro">Tickets</span></div><div class="listing"><div class="date"><small>Jan</small><b>30</b></div><div style="flex: 1; min-width: 0"><b>Jazz Night</b><br><span style="font-size: 15px; color: var(--ink2)">8:00&nbsp;PM, $25</span></div><span class="tag pro">Tickets</span></div>
</div></div>
<div class="sp-qr"><div style="font: 800 29px/.98 'Red Hat Display', sans-serif; letter-spacing: -.04em">Scan for<br>what's on</div><img src="{{ asset('images/marketing/qr-sample.svg') }}" width="188" height="188" loading="lazy" alt="QR code" style="display: block; width: 100%; margin-top: 18px"><div style="margin-top: 14px; font-size: 15px; font-weight: 600">The Blue Note</div></div>
<div class="sp-phone"><span class="lbl" style="left: 50%; top: -18px; transform: translateX(-50%)">Link in bio</span><div>
<img src="{{ asset('images/marketing/posters/jazz-night.webp') }}" alt="" style="display: block; width: 100%; height: 214px; object-fit: cover; object-position: 50% 74%">
<div style="flex: 1; display: flex; flex-direction: column; padding: 18px 16px 16px"><div style="font: 800 22px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.03em">Jazz Night</div><div style="margin-top: 4px; font-size: 14px; line-height: 1.4; color: var(--ink2)">Sat&nbsp;9&nbsp;Jan, doors 8:00&nbsp;PM<br>The Blue Note</div><div style="margin-top: 12px; font-size: 14px; line-height: 1.4"><b>$25</b> <span style="color: var(--ink2)">general admission</span></div><div style="margin-top: auto; display: grid; place-items: center; height: 46px; border-radius: 12px; background: linear-gradient(180deg,#3d70f6,#2153e2); color: #fff; font-size: 15px; font-weight: 600">Get tickets</div></div>
</div></div>
</div>
</div>
</section>

<section class="room">
<x-daylight.squares lit="5,0 0,1 -7,4" />
<div class="wrap act">
<div>
<h2>Sell.</h2>
<p class="lead" style="margin-top: 18px">Tickets on sale, no platform fees. Ticket types, <span class="nw">add-ons</span>, promo codes and reserved seating.</p>
<div class="points">
<div><h3><a href="{{ marketing_url('/features/ticketing') }}">Paid straight to you</a></h3><p>Stripe, PayPal, Payfast, Razorpay, Invoice Ninja, a payment link or cash.</p></div>
<div><h3><a href="{{ marketing_url('/features/ticketing') }}">"Notify me" before the on-sale</a></h3><p>Visitors ask to be told when tickets go live, and they are.</p></div>
<div><h3><a href="{{ marketing_url('/features/check-in') }}">QR check-in at the door</a></h3><p>Every ticket carries a code you can scan, on any plan.</p></div>
</div>
</div>
<div class="till">
<div class="glass">
<div style="display: flex; align-items: center; gap: 14px; padding-bottom: 18px"><div class="date"><small>Jan</small><b>9</b></div><div><div style="font: 700 21px/1.2 'Red Hat Display', sans-serif; letter-spacing: -.02em">Jazz Night</div><div style="font-size: 15px; color: var(--ink2)">Sat&nbsp;8:00&nbsp;PM, The Blue Note</div></div></div>
@foreach (DaylightHome::LINES as $i => [$name, $note, $price, $count])
<div class="rule" style="display: flex; align-items: center; gap: 12px; padding: 12px 0" data-line="{{ $i }}"><div style="flex: 1; line-height: 1.35"><b>{{ $name }}</b><br><span style="font-size: 15px; color: var(--ink2)">{{ $note }}</span></div><b class="num">{{ PricingPage::usd($price, true) }}</b><div style="display: flex; align-items: center; border: 1px solid var(--line2); border-radius: 10px"><button class="step" type="button" data-step="-1" aria-label="One fewer {{ $name }}">−</button><span class="num" style="width: 14px; text-align: center; font-weight: 600" data-t="count">{{ $count }}</span><button class="step" type="button" data-step="1" aria-label="One more {{ $name }}">+</button></div></div>
@endforeach
<div class="rule" style="display: flex; justify-content: space-between; padding: 14px 0"><span style="color: var(--ink2)">Platform fee</span><b style="color: var(--ok)">0%</b></div>
<span class="btn go" style="width: 100%"><span>Checkout, $<span data-t="checkout">{{ array_sum(array_map(fn ($line) => $line[2] * $line[3], DaylightHome::LINES)) }}</span></span></span>
</div>
<div class="stub">
<div class="stub-top"><x-daylight.squares in lit="2,3" /><div style="display: flex; justify-content: space-between; font-size: 14px; font-weight: 600"><span>The Blue Note</span><span>GA x1</span></div><div style="margin-top: 30px; font: 900 44px/.86 'Red Hat Display', sans-serif; letter-spacing: -.055em; text-transform: uppercase">Jazz<br>Night</div><div style="margin-top: 14px; font-size: 16px; font-weight: 500">Sat&nbsp;9&nbsp;Jan, 8:00&nbsp;PM</div></div>
<div class="stub-low"><img src="{{ asset('images/marketing/qr-sample.svg') }}" width="188" height="188" loading="lazy" alt="Ticket QR code" style="display: block; width: 100%"><div class="mono" style="margin-top: 14px; text-align: center; font-size: 14px; color: #465068">#0042</div></div>
<div class="inn"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.400" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4 8-9"></path></svg>Checked in</div>
</div>
</div>
</div>
<div class="wrap house">
<b>142</b><p>of 150 through the door</p>
<svg viewBox="0 0 1240 200" role="img" aria-label="Six rows of seats, 142 of 150 lit"><g class="seats">@foreach (DaylightHome::seats() as $seat)<rect @class(['seat', 'no-show' => ! $seat['came']]) x="{{ $seat['x'] }}" y="{{ $seat['y'] }}" width="{{ $seat['size'] }}" height="{{ $seat['size'] }}" rx="{{ round($seat['size'] / 5, 1) }}" style="animation-delay: {{ $seat['delay'] }}s"></rect>@endforeach</g></svg>
</div>
</section>
<div class="to-day" aria-hidden="true" style="height: 190px"></div>

<section class="wrap" style="padding-top: 28px">
<div style="display: flex; flex-wrap: wrap; gap: 20px 72px; align-items: flex-end; justify-content: space-between">
<h2 style="flex: 1 1 480px">Zero platform fees.<br><span class="lit">Run the numbers.</span></h2>
<p class="lead" style="flex: 1 1 380px; max-width: 480px">No per-ticket charges. Past your payment provider's own fee, every sale is yours. Paid tickets are on Pro, {{ $pro }}&nbsp;a&nbsp;month.</p>
</div>
<div class="count" data-count style="margin-top: 92px">
<div style="display: flex; flex-direction: column; gap: 34px">
<div class="receipt"><div>
<div style="font-size: 15px; font-weight: 600; color: #5a6172">The morning after</div>
<div style="margin: 4px 0 16px; font: 800 30px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.035em">Jazz Night</div>
<div class="ln"><span>Tickets sold</span><b data-t="tickets">{{ DaylightHome::TICKETS }}</b></div>
<div class="ln"><span>Ticket price</span><b>$<span data-t="each">{{ DaylightHome::PRICE }}</span></b></div>
<div class="ln"><span>Ticket sales</span><b data-t="gross">{{ $fees['gross'] }}</b></div>
<div style="margin-top: 18px; font-size: 16px; color: #5a6172">You keep up to</div>
<div class="num" style="font: 800 82px/.95 'Red Hat Display', sans-serif; letter-spacing: -.065em; color: #0a7550" data-t="more">{{ $fees['more'] }}</div>
<div style="font-size: 16px; color: #5a6172">more on this event.</div>
</div></div>
<div style="display: grid; gap: 22px">
<div><label for="c-tickets" style="display: flex; align-items: baseline; justify-content: space-between"><span style="color: var(--ink2)">Tickets sold</span><b class="num" style="font: 800 24px/1 'Red Hat Display', sans-serif; letter-spacing: -.03em" data-t="tickets">{{ DaylightHome::TICKETS }}</b></label><input id="c-tickets" type="range" min="10" max="1000" step="10" value="{{ DaylightHome::TICKETS }}" data-tickets style="--p: 14.1%; margin-top: 6px"></div>
<div><label for="c-price" style="display: flex; align-items: baseline; justify-content: space-between"><span style="color: var(--ink2)">Ticket price</span><b class="num" style="font: 800 24px/1 'Red Hat Display', sans-serif; letter-spacing: -.03em">$<span data-t="each">{{ DaylightHome::PRICE }}</span></b></label><input id="c-price" type="range" min="10" max="150" step="1" value="{{ DaylightHome::PRICE }}" data-price style="--p: 10.7%; margin-top: 6px"></div>
</div>
</div>
<div>
<b style="display: block; font-size: 18px; text-wrap: balance">What it costs to sell <span data-t="gross">{{ $fees['gross'] }}</span> of tickets</b>
<div style="margin-top: 16px; display: grid">
@foreach ($fees['rows'] as $key => $row)
<div class="rule" style="padding: 16px 0 20px" data-platform="{{ $key }}"><div style="display: flex; align-items: baseline; justify-content: space-between; gap: 16px"><div><b style="font-size: 18px">{{ $row['name'] }}</b> <span style="margin-left: 6px; font-size: 15px; color: var(--ink2)">{{ $row['note'] }}</span></div><b class="num" style="font: 800 24px/1 'Red Hat Display', sans-serif; letter-spacing: -.03em" data-t="cost">{{ $row['cost'] }}</b></div><div data-bar style="margin-top: 12px; height: 22px; border-radius: 0 6px 6px 0; width: {{ $row['bar'] }}%; background: {{ $loop->first ? 'var(--accent)' : 'var(--line2)' }}; transition: width .25s"></div></div>
@endforeach
</div>
<div style="margin-top: 14px; display: flex; flex-wrap: wrap; gap: 12px 28px; align-items: center"><a class="btn go" href="#claim">Start for free</a><a class="link" href="{{ marketing_url('/pricing') }}">See the plans</a><a class="link" href="{{ marketing_url('/switch-from-eventbrite') }}">Switching from Eventbrite?</a></div>
</div>
</div>
<details class="more" style="margin-top: 22px; max-width: 900px; font-size: 16px; color: var(--ink2)"><summary>How we worked this out</summary><p style="margin-top: 6px">Estimates from each platform's published US rates, for an organizer who absorbs the fees, with one ticket per order. Stripe processing (2.9% + $0.30 per ticket) is included for Event Schedule and Luma. Eventbrite includes its 2.9% payment processing fee per order. Luma is shown at whichever of its free and Plus plans is cheaper, with Plus at its annual price. TicketLeap includes its 3% transaction fee per order. Our figure includes the Pro subscription; an event that only collects free registrations costs nothing.</p></details>
</section>

<section class="wrap" style="padding-top: 88px">
<div style="display: flex; flex-wrap: wrap; gap: 20px 72px; align-items: flex-end; justify-content: space-between">
<h2 style="flex: 1 1 480px">The tools you<br><span class="lit">already use</span></h2>
<p class="lead" style="flex: 1 1 380px; max-width: 480px">Calendars sync both ways and payments go straight to you. Import from <a class="inline" href="{{ marketing_url('/switch-from-eventbrite') }}">Eventbrite</a>, or build on the <a class="inline" href="{{ marketing_url('/docs/developer/api') }}">REST API and webhooks</a>.</p>
</div>
<div class="hub">
<svg viewBox="0 0 1200 246" preserveAspectRatio="none" aria-hidden="true"><path class="wire" d="M300 35C380 35 380 123 452 123"></path><path class="wire" d="M748 123C820 123 820 35 900 35"></path><path class="wire" d="M300 123C380 123 380 123 452 123"></path><path class="wire" d="M748 123C820 123 820 123 900 123"></path><path class="wire" d="M300 211C380 211 380 123 452 123"></path><path class="wire" d="M748 123C820 123 820 211 900 211"></path><path class="pulse" pathLength="200" d="M300 35C380 35 380 123 452 123" style="animation-delay: -0.00s"></path><path class="pulse" pathLength="200" d="M748 123C820 123 820 35 900 35" style="animation-delay: -0.55s"></path><path class="pulse" pathLength="200" d="M300 123C380 123 380 123 452 123" style="animation-delay: -1.1s"></path><path class="pulse" pathLength="200" d="M748 123C820 123 820 123 900 123" style="animation-delay: -1.65s"></path><path class="pulse" pathLength="200" d="M300 211C380 211 380 123 452 123" style="animation-delay: -2.2s"></path><path class="pulse" pathLength="200" d="M748 123C820 123 820 211 900 211" style="animation-delay: -2.75s"></path></svg>
<ul aria-label="Calendars"><li><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" aria-hidden="true"><rect x="3.500" y="5" width="17" height="15.500" rx="3"></rect><path d="M3.500 10h17M8 2.8v4M16 2.8v4" stroke-linecap="round"></path></svg>Google Calendar</li><li><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" aria-hidden="true"><rect x="3.500" y="5" width="17" height="15.500" rx="3"></rect><path d="M3.500 10h17M8 2.8v4M16 2.8v4" stroke-linecap="round"></path></svg>Apple Calendar</li><li><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" aria-hidden="true"><rect x="3.500" y="5" width="17" height="15.500" rx="3"></rect><path d="M3.500 10h17M8 2.8v4M16 2.8v4" stroke-linecap="round"></path></svg>CalDAV</li></ul>
<div class="hub-mid"><div style="margin: 0 auto; display: grid; place-items: center; width: 60px; height: 60px; border-radius: 16px; background: linear-gradient(140deg,#2f6bff,#1cb2e0); font: 800 28px/1 'Red Hat Display', sans-serif">B</div><div style="margin-top: 14px; font: 800 25px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.03em">The Blue Note</div><div class="mono" style="margin-top: 6px; font-size: 14px; color: #a9b8e2">blue-note{{ $suffix }}</div></div>
<ul aria-label="Payments"><li><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" aria-hidden="true"><rect x="2.500" y="5" width="19" height="14" rx="3"></rect><path d="M2.500 10h19M6.500 15h4" stroke-linecap="round"></path></svg>Stripe</li><li><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" aria-hidden="true"><rect x="2.500" y="5" width="19" height="14" rx="3"></rect><path d="M2.500 10h19M6.500 15h4" stroke-linecap="round"></path></svg>PayPal</li><li><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" aria-hidden="true"><rect x="2.500" y="5" width="19" height="14" rx="3"></rect><path d="M2.500 10h19M6.500 15h4" stroke-linecap="round"></path></svg>Invoice Ninja</li></ul>
</div>
<div class="bill">
<div class="bill-top"><span>Also on the bill</span><a class="link" href="{{ marketing_url('/features') }}">See all features</a></div>
@foreach (DaylightHome::BILL as [$size, $names])
<p style="--z: {{ $size }}">@foreach ($names as $name => $slug)<span><a href="{{ marketing_url('/features/'.$slug) }}">{{ $name }}</a></span>@endforeach</p>
@endforeach
</div>
</section>

@if ($home['street'])
@php
    // One lap is wide enough to fill any window, and is printed twice so that it runs on without a seam.
    $lap = max(1, (int) ceil(2600 / array_sum(array_map(fn ($poster) => 270 * min($poster['ratio'], 1.9) + 18, $home['street']))));
@endphp
<section id="discover" style="padding-top: 88px">
<div class="wrap" data-discovery-notice hidden style="margin-bottom: 24px"></div>
<div class="wrap" style="display: flex; flex-wrap: wrap; gap: 20px 72px; align-items: flex-end; justify-content: space-between">
<h2 style="flex: 1 1 480px">Discover events<br><span class="lit">across the community</span></h2>
<div style="flex: 1 1 380px; max-width: 480px"><p class="lead">Live music, fitness classes, comedy nights and meetups. Run events of your own? They can be on this wall too.</p><div style="margin-top: 16px; display: flex; flex-wrap: wrap; gap: 6px 26px"><a class="link" href="{{ marketing_url('/browse') }}">Browse all events</a><a class="link" href="#claim">Get your events discovered</a></div></div>
</div>
<div class="passing" data-passing><div>
@for ($copy = 0; $copy < $lap * 2; $copy++)
@foreach ($home['street'] as $poster)
<a class="pass" href="{{ $poster['url'] }}" target="_blank" rel="noopener" data-at="{{ $poster['at'] }}" data-ends="{{ $poster['ends'] }}" @if (! $copy) data-discovery-event="{{ $poster['hash'] }}" @endif @if ($copy) tabindex="-1" aria-hidden="true" @endif><img src="{{ $poster['image'] }}" @if ($poster['srcset']) srcset="{{ $poster['srcset'] }}" sizes="{{ (int) (270 * $poster['ratio']) }}px" @endif width="{{ (int) (270 * min($poster['ratio'], 1.9)) }}" height="270" style="width: {{ (int) (270 * min($poster['ratio'], 1.9)) }}px; object-fit: cover" loading="lazy" decoding="async" alt=""><span data-when>{{ $poster['when'] }}{{ $poster['every'] !== '' ? ', '.$poster['every'] : '' }}</span><b><bdi>{{ $poster['name'] }}</bdi></b></a>
@endforeach
@endfor
</div></div>
<div class="wrap needs-scripts"><button class="linkish" type="button" data-passing-hold style="margin-top: 14px">Pause the posters</button></div>
</section>
@endif

@if ($homeQuotes)
<section class="wrap" id="quotes" style="padding-top: 88px">
<h2>Organizers, <span class="lit">in their words</span></h2>
<div class="quotes">
@foreach ($homeQuotes as $quote)
<figure class="card"><blockquote><bdi>&ldquo;{{ $quote['quote'] }}&rdquo;</bdi></blockquote><figcaption>@if ($quote['image'])<img src="{{ $quote['image'] }}" alt="" width="48" height="48" loading="lazy" decoding="async">@endif<span><b><bdi>{{ $quote['person'] ?: $quote['name'] }}</bdi></b><bdi>{{ $quote['title'] ?: ($quote['person'] ? $quote['name'] : '') }}</bdi></span><a class="link" href="{{ $quote['url'] }}">See their schedule</a></figcaption></figure>
@endforeach
</div>
</section>
@endif

<x-daylight.faq title='Common <br><span class="lit">questions</span>' :items="$home['faqs']" :more="$home['moreFaqs']" top="88px"><p style="margin-top: 16px; color: var(--ink2)">Not here? <a class="inline" href="{{ marketing_url('/faq') }}">Read them all</a>.</p></x-daylight.faq>

<x-daylight.last-call title="Your next event,<br>on sale today" id="claim-end" button="Claim it free">
<p style="margin-top: 12px; font-size: 16px; color: #dbe5ff">No credit card. Zero platform fees.</p>
</x-daylight.last-call>

<dialog class="cinema" data-cinema aria-label="Event Schedule in three minutes"><div data-screen></div><form method="dialog"><button class="btn quiet sm" type="submit">Close</button></form></dialog>
<script type="application/json" id="home-config">{!! json_encode($home['island'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>
</x-marketing-layout>
