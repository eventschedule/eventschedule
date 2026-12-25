@use('App\Services\Marketing\BrowseWall')
@use('App\View\Marketing\BrowsePage')
<x-marketing-layout look="daylight" page="browse">
    @if ($networkView)
        {{-- Every listing other sites share, filtered as asked: a view of /browse, not a page of
             its own for a search engine, whose answer is /browse itself. --}}
        <x-slot name="title">Events From Other Sites | Event Schedule</x-slot>
        <x-slot name="description">Upcoming events shared by independent sites on the Event Schedule network. Each opens on its own site.</x-slot>
        <x-slot name="robots">noindex, follow</x-slot>
    @else
        <x-slot name="title">Upcoming Events: Music, Comedy, Classes | Event Schedule</x-slot>
        <x-slot name="description">Upcoming live music, comedy, classes, markets and meetups, soonest first. Free to browse, no account needed. Search by event, city or schedule.</x-slot>
    @endif
    <x-slot name="breadcrumbTitle">Browse</x-slot>

    {{-- Structured data: this site's own public events on the mixed wall, never a listing from
         another site (that page is theirs) and nothing on the "From other sites" view. --}}
    <x-slot name="structuredData">
    @php
        $itemListElements = [];
        $pos = 1;
        foreach ($events as $e) {
            $u = $e->getGuestUrl();
            if (! $u) {
                continue;
            }
            $itemListElements[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'url' => $u,
                'name' => $e->name,
            ];
        }
    @endphp
    @if(count($itemListElements) && ! $networkView)
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {{-- SeoUtils::jsonLd escapes < and >, which is load-bearing here: this block is echoed
         raw, so a closing script tag inside an event name would otherwise terminate the
         element and let the rest of the name run as markup. --}}
    {!! \App\Services\Marketing\SeoUtils::jsonLd([
        '@context' => 'https://schema.org',
        '@type' => 'ItemList',
        'name' => 'Upcoming events on Event Schedule',
        'url' => url('/browse'),
        'itemListElement' => $itemListElements,
    ]) !!}
    </script>
    @endif
    </x-slot>

    @php
        $tiles = collect($wall['tiles'])->reject(fn (array $tile) => in_array($tile['kind'], ['label', 'blank'], true));
        // An event with no picture at all is a line of words under its day, not a hole in a row.
        [$pictured, $plain] = $tiles->partition(fn (array $tile) => (bool) $tile['image']);
        // Drawn from the schedule's own round photo, whatever shape a flyer would have had.
        $pictured = $pictured->map(fn (array $tile) => $tile['kind'] === 'type' ? ['ratio' => 1.0] + $tile : $tile)->groupBy('band');
        $plain = $plain->groupBy('band');
        $days = ['week' => ['This <span class="lit">week</span>', 'This week'], 'later' => ['Coming <span class="lit">up</span>', 'Later']];
        $days = array_filter($days, fn (string $band) => isset($pictured[$band]) || isset($plain[$band]), ARRAY_FILTER_USE_KEY);
        $today = isset($pictured['today']) || isset($plain['today']);
        $onNow = $tiles->where('live', true)->count();
        $here = marketing_url('/browse');
        $networkUrl = $here.'?show=network';
        $filtered = $federatedCountry !== '' || $federatedLanguage !== '' || $federatedInstance !== '';
        $hasSwitch = $networkView || $networkTotal > 0;
        $shareGuide = marketing_url('/docs/selfhost/federation');
        $notice = $browseAdmin && is_array(session('discovery_notice')) ? session('discovery_notice') : null;
        $faqs = [
            ['q' => 'How does an event end up on this page?', 'a' => 'By being public, on a schedule whose owner has confirmed an email address or phone number, and by having a picture. That is either the event\'s own flyer, or the profile photo on an event or venue schedule, which covers every event on it. Nothing else is required: no application and no fee. Each schedule is shown once, with its next event, and the page holds the 24 that are on soonest. An event that runs for more than a week, such as an exhibition, is not shown, or it would sit at the top of the page for its whole run.'],
            ['q' => 'What if an event\'s tickets are not on sale yet?', 'a' => 'Open the event and, where the organizer offers it, use Tell me when tickets go on sale, on the page or in its Add to Calendar menu. You leave an email address and nothing else, and you hear when tickets go on sale, if it is cancelled and shortly before it starts, and you get any notice the organizer sends if the date or venue changes. It covers that one date, not the whole schedule, and every email has a one-click unsubscribe.'],
            ['q' => 'Why is there only one event from each schedule?', 'a' => 'So that the page shows who is putting things on rather than who posts the most. Each schedule is here once, with the next thing it has on, and at most four posters come from other sites. Its name under the poster opens the schedule, where the rest are. From other sites lists every one of theirs.'],
            ['q' => 'Why are some events from other websites?', 'a' => 'Event Schedule is open source, so other people run their own copies of it, and some share their events here. Those posters carry the name of the site they come from, and open on it. From other sites, above the posters, shows only theirs.'],
            ['q' => 'Can I browse by city?', 'a' => 'Not with a filter, but search will do it. Type in a city and press Search, and you get the schedules based there.'],
        ];
        $moreFaqs = [
            ['q' => 'Do I need an account to browse?', 'a' => 'No. Everything here is free to read without signing in. Adding an event to your calendar, subscribing to a schedule\'s calendar feed and, where the organizer offers it, asking to be told when tickets go on sale need no account either. You only need one to follow a schedule or publish events of your own.'],
        ];
    @endphp

<section id="top" class="opening" style="padding-top: 118px; padding-bottom: 30px">
<x-daylight.squares pale tone="blue" lit="5,2 -6,1 -5,3" />
<div class="wrap">
@if ($networkView)
<h1>Upcoming events, from <br class="wide"><span class="lit">other Event Schedule sites</span></h1>
<p class="lead">Shared by independent sites that run their own copy of Event Schedule. Each event opens on its own site.</p>
@else
<h1>Upcoming events, from <br class="wide"><span class="lit">the people putting them on</span></h1>
<p class="lead">Live music, comedy, classes, markets and more. Free to browse, no account needed.</p>
@endif
<form class="lit-search" action="{{ marketing_url('/search') }}" method="get" role="search" style="max-width: 640px"><label for="find-event" class="sr">Search by event, city or schedule</label>
<div class="search has-go"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" aria-hidden="true"><circle cx="10.500" cy="10.500" r="6.500"></circle><path d="M15.500 15.5L21 21"></path></svg><input id="find-event" type="search" name="q" placeholder="Search events, cities, schedules" autocomplete="off" data-find><button class="btn go sm" type="submit">Search</button></div></form>
<nav id="network" class="pills" aria-label="Which events" style="margin-top: 26px; justify-content: center">
<a class="pill" href="{{ $here }}" @if (! $networkView) aria-current="page" data-day="all" @endif>All events</a>
@if (! $networkView)
@if ($today)<a class="pill" href="#when-today" data-day="today">Today</a>@endif
@foreach ($days as $band => [$title, $short])<a class="pill" href="#when-{{ $band }}" data-day="{{ $band }}">{{ $short }}</a>@endforeach
@endif
@if ($hasSwitch)<a class="pill" href="{{ $networkUrl }}" @if ($networkView) aria-current="{{ $filtered ? 'true' : 'page' }}" @endif>From other sites{{ $networkTotal > 0 ? ', '.$networkTotal : '' }}</a>@endif
</nav>
</div>
</section>

{{-- What is typed above picks out the posters already on the page; Search asks for everything else. --}}
<section class="wrap" data-found hidden style="padding-top: 48px; min-height: 420px">
<h2 class="day" aria-live="polite" data-t="found"></h2>
<div class="covers" data-found-posters></div>
<p class="lead" style="margin-top: 28px"><a class="inline" href="{{ marketing_url('/search') }}" data-found-all>Search every event for <bdi data-t="asked"></bdi></a> or <button class="linkish" type="button" data-found-clear>show everything</button></p>
</section>

<div id="events" data-browsing>
@if ($notice && in_array($notice['at'] ?? null, [null, 'events'], true))
<div class="wrap">@include('marketing.partials.browse-discovery-notice', ['anchor' => 'events'])</div>
@elseif (! $notice)
@foreach (['message', 'error'] as $flash)@if (session($flash))<p class="wrap bw-flash" role="status">{{ session($flash) }}</p>@endif @endforeach
@endif

@if ($networkView)
@include('marketing.daylight.browse-sites')
@elseif ($tiles->isEmpty())
<section class="wrap" style="padding-top: 48px">
<h2>No upcoming events <span class="lit">yet</span></h2>
<p class="lead" style="margin-top: 14px">If you run events, yours could be the first ones here. It is free to publish.</p>
<p style="margin-top: 26px"><a class="btn go" href="#claim">Put yours up</a></p>
</section>
@else
@if ($today)
<section id="when-today" class="night fall" data-band="today" style="padding-bottom: 30px">
<x-daylight.squares lit="1,2 -1,1 3,1" />
<div class="wrap gal">
<div class="day-top"><h2>Today</h2>@if ($onNow)<span class="onair">{{ $onNow }} on right now</span>@endif</div>
@include('marketing.daylight.rows', ['posters' => $pictured['today'] ?? collect(), 'free' => false, 'eager' => true])
@include('marketing.daylight.plain', ['lines' => $plain['today'] ?? collect()])
</div>
</section>
<div class="to-day" aria-hidden="true" data-band="today"></div>
@endif
@foreach ($days as $band => [$title])
<section id="when-{{ $band }}" class="wrap day-week" data-band="{{ $band }}" style="padding-top: {{ $loop->first ? '26px' : '88px' }}">
<div class="day-top"><h2>{!! $title !!}</h2></div>
@include('marketing.daylight.rows', ['posters' => $pictured[$band] ?? collect(), 'free' => $loop->last, 'eager' => ! $today && $loop->first])
@include('marketing.daylight.plain', ['lines' => $plain[$band] ?? collect()])
</section>
@endforeach
@if (count($teaser['tiles'] ?? []))
<section class="wrap nets" data-band="other" style="padding-top: 104px">
<div class="group-top at" style="--at: 61.2%"><h2>More from <br><span class="lit">other sites</span></h2><p class="lead">Shared by independent sites on the Event Schedule network. Each opens on its own site.</p></div>
<div class="covers five">@foreach (array_slice($teaser['tiles'], 0, 5) as $tile)@include('marketing.daylight.poster', ['site' => true, 'admin' => $browseAdmin])@endforeach</div>
<a class="btn quiet" href="{{ $networkUrl }}" style="margin-top: 32px">See all {{ $networkTotal }}</a>
</section>
@endif
@endif
</div>

@if ($browseAdmin && ! $networkView)
@include('marketing.daylight.browse-hidden')
@endif

<x-daylight.faq title='Common <br><span class="lit">questions</span>' :items="$faqs" :more="$moreFaqs" top="104px" />
<x-seo.faq-schema :items="array_slice(array_merge($faqs, $moreFaqs), 0, 6)" />

<x-daylight.related path="browse" />

<x-daylight.last-call title="Get your next<br>event on this page" id="claim-browse" top="64px">
<p style="margin-top: 12px; font-size: 16px; color: #dbe5ff">No credit card. See the <a class="inline" href="{{ marketing_url('/features') }}" style="color: #fff">features</a> or the <a class="inline" href="{{ marketing_url('/pricing') }}" style="color: #fff">pricing</a>.</p>
</x-daylight.last-call>
<script type="application/json" id="browse-config">{!! json_encode(['network' => $networkUrl, 'click' => marketing_url('/browse/federated'), 'token' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</x-marketing-layout>
