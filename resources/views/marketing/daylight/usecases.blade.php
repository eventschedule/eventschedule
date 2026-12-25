@use('App\View\Marketing\UseCasesPage')
<x-marketing-layout look="daylight" page="use-cases">
    <x-slot name="title">Event Scheduling Software for Any Industry | Event Schedule</x-slot>
    <x-slot name="description">Event scheduling software for performers, venues, curators and communities: what it should do, eight questions to ask before you choose, and zero platform fees.</x-slot>
    <x-slot name="breadcrumbTitle">Use Cases</x-slot>

    @php
        $groups = UseCasesPage::groups();
        $picked = 'Comedians';
        $first = $groups['performers']['uses'][$picked];
        // The evening the six samples share: the second Saturday of next month, always still to come.
        $night = \Illuminate\Support\Carbon::now()->startOfMonth()->addMonth()->nthOfMonth(2, \Carbon\CarbonInterface::SATURDAY)->locale('en');
        $faqs = [
            ['q' => 'What is event scheduling software?', 'a' => 'Software for publishing a set of dates and running what happens around them: a public calendar people can browse and subscribe to, a page for each event, registration or ticket sales with a limit on places, repeating events, sync with the calendars you already use, and check-in at the door. It sits between a plain shared calendar, which cannot take sign-ups or money, and full event management suites, which add budgets, suppliers and staff rotas.'],
            ['q' => 'How much does event scheduling software cost?', 'a' => 'It is priced in three ways, often mixed: a monthly subscription, a fee taken from each ticket sold, or a free plan with paid extras. Compare them at your own ticket price and volume, because a per-ticket fee grows with every sale while a subscription does not. Event Schedule is free for calendars, free registration and door scanning; Pro, which lets a ticket carry a price, is '.plan_price($proMonthly).' a month per schedule, and Enterprise is '.plan_price($entMonthly).' a month. There is no platform fee on any plan, only your payment processor\'s own, and a selfhosted install has every feature at no cost.'],
            ['q' => 'What types of events can I manage?', 'a' => 'Any kind. Musicians share gig schedules, bars list their weekly lineups, theaters manage their season calendars, fitness instructors schedule classes, and conference organizers run multi-day programs. Event Schedule works for in-person events, online events, and hybrid events across every industry.'],
            ['q' => 'Is Event Schedule open source?', 'a' => 'Yes. Event Schedule is fully open source. You can use the hosted version at eventschedule.com or selfhost it on your own server for complete control over your data and branding. The selfhosted version includes all features with no limits.'],
        ];
        $moreFaqs = [
            ['q' => 'What should I look for when choosing event scheduling software?', 'a' => 'Start with the jobs you actually need: a calendar people can use, sign-ups or ticket sales, repeating events, calendar sync, a way to reach your audience, and check-in. Then ask each tool what one ticket costs you at your price, where the money lands, whether each date of a repeating event has its own capacity, whether buyers must create an account, how the free plan is limited and in what unit, whether it can carry your own name, and how you would take your data with you if you left.'],
        ];
        $audiences = [];
        foreach ($groups as $group) {
            $audiences[$group['guide']] = $group['name'];
            foreach ($group['uses'] as $name => $use) {
                $audiences[$use['url']] ??= $name;
            }
        }
        $directory = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => 'Event Scheduling for Every Industry',
            'description' => 'Event scheduling and ticketing for musicians, venues, restaurants, theaters, online events, and more.',
            'url' => url('/use-cases'),
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => count($audiences),
                'itemListElement' => array_map(
                    fn ($url, $name, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'url' => $url],
                    array_keys($audiences), $audiences, array_keys(array_values($audiences))
                ),
            ],
        ];
    @endphp

    <x-slot name="structuredData">
    <script type="application/ld+json" {!! nonce_attr() !!}>@json($directory, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
    <x-seo.faq-schema :items="array_slice(array_merge($faqs, $moreFaqs), 0, 6)" />
    </x-slot>

<section class="opening" style="padding-bottom: 20px">
<x-daylight.squares pale tone="blue" lit="-6,1 5,2 -5,3" />
<div class="wrap">
<h1><span class="kick">Event scheduling software</span> Whatever you put on, <br><span class="lit">somebody here runs it</span></h1>
<p class="lead">Share your events, <a class="inline" href="{{ marketing_url('/features/ticketing') }}">sell tickets</a> with zero platform fees, and <a class="inline" href="{{ marketing_url('/features/newsletters') }}">email your followers</a> when you have new dates. Free forever, open source, and yours to <a class="inline" href="{{ marketing_url('/selfhost') }}">selfhost</a>.</p>
</div>
</section>
<section id="find" class="night fall" style="padding-bottom: 24px">
<x-daylight.squares lit="4,2 -5,1 -4,3" />
<div class="wrap" style="text-align: center">
<h2>What do <span class="lit">you put on?</span></h2>
<div class="needs-scripts" style="max-width: 520px; margin: 26px auto 0; text-align: left"><label for="find-use" class="sr">Search use cases</label>
<div class="search"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.500"></circle><path d="M15.500 15.5L21 21"></path></svg><input id="find-use" type="search" placeholder="Tribute nights, taprooms, story time" data-find-use autocomplete="off"></div></div>
<div class="pills needs-scripts" role="group" aria-label="Kinds of organizer" style="margin-top: 20px; justify-content: center">@foreach ($groups as $id => $group)<button class="pill" type="button" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" data-group="{{ $id }}">{{ $group['tab'] }}<span data-hits></span></button>@endforeach</div>
</div>
<div class="round-room" aria-hidden="true"><div class="turning" data-room>
@foreach (UseCasesPage::room() as $id => $wall)
<div class="arc" data-wall="{{ $id }}" data-on="{{ $loop->first ? 'true' : 'false' }}">
@foreach ($wall as $spot)
@if ($spot['picture'])
<div class="fl" style="transform: {{ $spot['place'] }}"><img src="{{ $spot['picture'] }}" alt="" width="216" height="290" @if (! $loop->parent->first) loading="lazy" @endif decoding="async"></div>
@else
<div class="fl code" style="transform: {{ $spot['place'] }}"><b>{{ $spot['card'][0] }}</b><span style="white-space: pre-line">{{ $spot['card'][1] }}</span></div>
@endif
@endforeach
</div>
@endforeach
</div></div>
<div class="wrap picked">
<div>
@foreach ($groups as $id => $group)
<div class="names" role="group" aria-label="{{ $group['name'] }}" data-names="{{ $id }}" @if (! $loop->first) hidden @endif>@foreach ($group['uses'] as $name => $use)<button class="use" type="button" aria-pressed="{{ $name === $picked ? 'true' : 'false' }}" data-use="{{ $name }}" data-kinds="{{ $use['kinds'] }}" data-more="{{ $use['find'] }}" data-url="{{ $use['url'] }}">{{ $name }}</button>@endforeach</div>
@endforeach
</div>
<div aria-live="polite"><div style="font: 700 22px/1.2 'Red Hat Display', sans-serif; letter-spacing: -.02em" data-t="use">{{ $picked }}</div><p style="margin-top: 8px; color: var(--ink2)"><span data-t="kinds">{{ $first['kinds'] }}</span>.</p><div style="margin-top: 20px; display: flex; flex-wrap: wrap; gap: 12px 24px; align-items: center"><a class="btn go" href="{{ app_url('/sign_up') }}">Start for free</a><a class="link" href="{{ $first['url'] }}" data-guide>See the full guide<span class="sr">: <span data-t="use">{{ $picked }}</span></span></a></div></div>
</div>
</section>
<div class="to-day" aria-hidden="true"></div>
<section class="wrap" style="padding-top: 28px">
<div class="group-top at" style="--at: 68.44%"><h2>Put it on once.<br><span class="lit">It turns up in six places.</span></h2><p class="lead">The six groups are not six products. Take one event, Jazz&nbsp;Night at The&nbsp;Blue&nbsp;Note. The venue puts it on once and everyone meets it where they are.</p></div>
<div class="six">

<article id="performers">
<div class="panel"><x-daylight.squares in pale tone="blue" lit="2,0" /><div class="card" style="padding: 20px">
<div style="display: flex; align-items: center; gap: 12px"><div class="ava" style="background: #1668d6">M</div><div style="line-height: 1.3"><b>The Marlowe Trio</b><br><span class="sm">The act's own page</span></div></div>
<div class="rule" style="margin-top: 16px; padding-top: 16px; display: flex; align-items: center; gap: 12px"><div class="date"><small>{{ $night->format('M') }}</small><b>{{ $night->format('j') }}</b></div><div style="flex: 1; line-height: 1.35"><b>Jazz Night</b><br><span class="sm">At The Blue Note</span></div><span class="tag free">Accepted</span></div>
</div></div>
<h3>Performers and artists</h3>
<p>A venue adds you to its event, you accept, and the date is on your own page. Calendar sync and followers are free. Already listed by a venue? Claim the page with your name.</p>
@include('marketing.daylight.who', ['uses' => $groups['performers']['uses']])
<a class="link" href="{{ $groups['performers']['guide'] }}">The performers guide</a>
</article>

<article id="venues">
<div class="panel p-dusk"><x-daylight.squares in lit="-4,4" /><div class="card" style="padding: 20px">
<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 12px"><div style="line-height: 1.3"><b>In the room</b><br><span class="sm">150 places</span></div><b class="num">$25</b></div>
<div class="rule" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0 16px"><div style="line-height: 1.3"><b>Livestream</b><br><span class="sm">Watch from home</span></div><b class="num">$10</b></div>
<div style="display: grid; place-items: center; height: 44px; border-radius: 10px; background: var(--accent); color: #fff; font-weight: 600">Buy tickets</div>
</div></div>
<h3>Venues and event spaces</h3>
<p>On sale on your page and scanned at your door. Booking requests and recurring nights are free, priced tickets are Pro, reserved seating is Enterprise.</p>
@include('marketing.daylight.who', ['uses' => $groups['venues']['uses']])
<a class="link" href="{{ $groups['venues']['guide'] }}">The venues guide</a>
</article>

<article id="curators">
<div class="panel"><x-daylight.squares in pale tone="blue" lit="3,5 -4,0" /><div class="card" style="padding: 20px">
<b>Eastside Tonight</b>
<div style="margin-top: 12px; display: grid; gap: 10px">
<div class="mini"><img src="{{ asset('images/marketing/posters/breathwork.webp') }}" alt="" width="44" height="52" loading="lazy" decoding="async"><div><b>Breathwork</b><br><span class="sm">Harbour Yoga, 7:00&nbsp;PM</span></div></div>
<div class="mini"><img src="{{ asset('images/marketing/posters/jazz-night.webp') }}" alt="" width="44" height="52" loading="lazy" decoding="async"><div><b>Jazz Night</b><br><span class="sm">The Blue Note, 8:00&nbsp;PM</span></div></div>
<div class="mini"><img src="{{ asset('images/marketing/posters/stand-up-saturday.webp') }}" alt="" width="44" height="52" loading="lazy" decoding="async"><div><b>Stand-up Saturday</b><br><span class="sm">Backroom Comedy, 8:00&nbsp;PM</span></div></div>
</div>
</div></div>
<h3>Curators and promoters</h3>
<p>Name other schedules as sources and their events appear without anyone typing them in. Public submissions wait for your approval.</p>
@include('marketing.daylight.who', ['uses' => $groups['curators']['uses']])
<a class="link" href="{{ $groups['curators']['guide'] }}">The curators guide</a>
</article>

<article id="online">
<div class="panel  p-night night"><x-daylight.squares in lit="-4,0" /><div class="card" style="padding: 20px">
<div style="line-height: 1.3"><b>Jazz Night, livestream</b><br><span class="sm">Ticket #0117</span></div>
<div style="margin-top: 16px; padding: 14px 16px; border-radius: 12px; background: var(--soft); display: flex; align-items: center; gap: 12px"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="var(--link)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a4.500 4.5 0 0 0 6.4 0l3-3A4.500 4.5 0 0 0 13 4.6l-1 1M14 10a4.500 4.5 0 0 0-6.400 0l-3 3A4.500 4.5 0 0 0 11 19.4l1-1"></path></svg><div style="line-height: 1.35"><b>Your link to watch</b><br><span class="sm">Opens at 8:00&nbsp;PM</span></div></div>
<div style="margin-top: 14px; display: grid; place-items: center; height: 44px; border-radius: 10px; background: var(--accent); color: #fff; font-weight: 600">Join the stream</div>
</div></div>
<h3>Online events</h3>
<p>The full link is on the ticket and the public listing shows only its domain. Any streaming service works, because it is a link.</p>
@include('marketing.daylight.who', ['uses' => $groups['online']['uses']])
<a class="link" href="{{ $groups['online']['guide'] }}">How online events work</a>
</article>

<article id="communities">
<div class="panel"><x-daylight.squares in pale tone="blue" lit="3,6" /><div class="card" style="padding: 20px">
<b>Riverside, what's on</b>
<div style="margin-top: 12px; display: grid; gap: 9px">
<div class="strand" style="--c: #2457e6"><span>Music</span><b>Jazz Night</b></div>
<div class="strand" style="--c: #12996b"><span>Family</span><b>Lantern Walk</b></div>
<div class="strand" style="--c: #e08a12"><span>Market</span><b>Food Truck Row</b></div>
</div>
<div class="sm" style="margin-top: 14px; display: flex; align-items: center; gap: 8px"><svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="var(--ok)" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4 8-9"></path></svg>In members' own calendars</div>
</div></div>
<h3>Organizations and communities</h3>
<p>Set the regular dates once, give each strand its own link, and take free sign-ups with a cap. Registration is unlimited on every plan.</p>
@include('marketing.daylight.who', ['uses' => $groups['communities']['uses']])
<a class="link" href="{{ $groups['communities']['guide'] }}">The communities guide</a>
</article>

<article id="developers">
<div class="panel p-night night"><x-daylight.squares in lit="2,0" /><div class="card mono" style="padding: 20px; font-size: 13.5px; line-height: 1.75; white-space: nowrap; color: var(--ink2); overflow: hidden"><span style="color: var(--ok)">GET</span> <b style="color: var(--ink); font-weight: 500">/api/events</b><br>{<br>&nbsp;&nbsp;"name": <b style="color: var(--link); font-weight: 500">"Jazz Night"</b>,<br>&nbsp;&nbsp;"starts_at": "{{ $night->format('Y-m-d') }} 20:00",<br>&nbsp;&nbsp;"venue_name": "The Blue Note"<br>}</div></div>
<h3>Developers and AI agents</h3>
<p>A REST API and signed webhooks on Pro and every selfhosted install. iCal and RSS feeds on every schedule, free, with no key.</p>
@include('marketing.daylight.who', ['uses' => $groups['developers']['uses']])
<a class="link" href="{{ $groups['developers']['guide'] }}">The developer guide</a>
</article>

</div>
</section>

<section class="wrap" id="choosing" style="padding-top: 104px">
<div class="group-top at" style="--at: 52.33%"><h2>Eight questions to<br><span class="lit">ask any tool you try</span></h2><p class="lead">Put the same ones to every option, this one included. Here is how we answer.</p></div>
<div class="ask" style="margin-top: 40px">
<div class="term"><h3>What does one ticket cost me, at my price?</h3><p>No platform fee on any plan. A priced ticket needs Pro, {{ plan_price($proMonthly) }}&nbsp;a&nbsp;month. On a $25 ticket, Stripe's US card rate comes to $1.03.</p></div>
<div class="term"><h3>Where does the money land?</h3><p>With you: your own Stripe, PayPal, Payfast, Razorpay or Invoice Ninja account, a payment link, or cash at the door.</p></div>
<div class="term"><h3>Can each date of a repeating event have its own capacity?</h3><p>Yes. The registration limit and the ticket quantities are per date.</p></div>
<div class="term"><h3>Do buyers need an account?</h3><p>No. A name and an email address.</p></div>
<div class="term"><h3>Does it sync with the calendar my team already uses?</h3><p>Both ways, with Google Calendar{{ outlook_sync_enabled() ? ', Outlook' : '' }} and CalDAV, free.</p></div>
<div class="term"><h3>What happens when I outgrow the free plan?</h3><p>Events and free registrations stay unlimited. Newsletters go from 10&nbsp;emails a month to 100 on Pro and 1,000 on Enterprise.</p></div>
<div class="term"><h3>Can it carry my name rather than its own?</h3><p>Our branding comes off on Pro. A custom domain is Enterprise.</p></div>
<div class="term"><h3>Can I take my data and leave?</h3><p>Yes. Backup and restore on every plan, sales export and the API on Pro, and the code is open source, so you can selfhost it.</p></div>
</div>
<p class="aside" style="margin-top: 20px"><b>And what it is not.</b> Event Schedule does not host video, and has no volunteer shift sign-ups or text-message marketing. Comparing prices? The <a class="inline" href="{{ marketing_url('/ticket-fee-calculator') }}">ticket fee calculator</a> sets several platforms side by side.</p>
</section>

<x-daylight.faq title='Common <br><span class="lit">questions</span>' :items="$faqs" :more="$moreFaqs" top="96px" />

<x-daylight.related path="use-cases" />

<x-daylight.last-call title="Whatever you<br>run, start free" id="claim-uses">
<p style="margin-top: 12px; font-size: 16px; color: #dbe5ff">Set up in seconds. No platform fees, ever.</p>
</x-daylight.last-call>
</x-marketing-layout>
