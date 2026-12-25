@use('App\Services\Docs\DocsUtils')
@use('App\View\Marketing\DocsPage')
<x-marketing-layout look="daylight" page="docs">
    <x-slot name="title">Event Schedule Documentation: User Guide, Selfhost, API</x-slot>
    <x-slot name="breadcrumbTitle">Documentation</x-slot>
    <x-slot name="description">{{ DocsPage::DESCRIPTION }}</x-slot>

    @php
        $pageCount = count(DocsUtils::pages());
        $steps = collect(DocsPage::steps());
        $words = DocsPage::words();
        $night = \Illuminate\Support\Carbon::now()->startOfMonth()->addMonth()->nthOfMonth(2, \Carbon\CarbonInterface::SATURDAY)->locale('en');
    @endphp

    <x-slot name="structuredData">
        {{-- Every other doc page gets its TechArticle from the docs-page component. This page
             renders the layout directly, so it emits its own. The date comes from the manifest. --}}
        <script type="application/ld+json" {!! nonce_attr() !!}>
            {!! \App\Services\Marketing\SeoUtils::jsonLd([
                '@context' => 'https://schema.org',
                '@type' => 'TechArticle',
                'headline' => 'Event Schedule Documentation',
                'description' => DocsPage::DESCRIPTION,
                'author' => \App\Services\Marketing\SeoUtils::organizationRef(),
                'publisher' => \App\Services\Marketing\SeoUtils::organization(),
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => url()->current()],
                'datePublished' => '2024-01-01',
                'dateModified' => collect(DocsUtils::pages())->max('modified') ?: '2024-01-01',
            ], true) !!}
        </script>

        <script type="application/ld+json" {!! nonce_attr() !!}>
            {!! \App\Services\Marketing\SeoUtils::jsonLd([
                '@context' => 'https://schema.org',
                '@type' => 'DefinedTermSet',
                'name' => 'Event Schedule Glossary',
                'description' => 'Key terms used throughout Event Schedule',
                'hasDefinedTerm' => collect($words)->flatten(1)->map(fn (array $entry) => [
                    '@type' => 'DefinedTerm',
                    'name' => $entry['word'],
                    'description' => $entry['means'],
                ])->all(),
            ], true) !!}
        </script>
    </x-slot>

<section id="top" class="opening" style="padding-bottom: 34px">
<x-daylight.squares pale tone="blue" lit="-5,2 5,1 4,4" />
<div class="wrap">
<h1>The whole product, <br><span class="lit">written down</span></h1>
<p class="lead">{{ $pageCount }} guides, from a first schedule to an install of your own.</p>
<div class="lit-search needs-scripts" data-docs-search="{{ route('marketing.docs.search_index') }}">
<label for="find-guide" class="sr">Search guides, settings and API endpoints</label>
<div class="search big"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" aria-hidden="true"><circle cx="10.500" cy="10.500" r="6.500"></circle><path d="M15.500 15.5L21 21"></path></svg><input id="find-guide" type="search" data-role="input" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="find-results" placeholder="Search guides, settings, API endpoints" autocomplete="off" spellcheck="false"><kbd data-role="hint" class="mono" aria-hidden="true">/</kbd><button type="button" data-role="clear" hidden aria-label="Clear search">&times;</button></div>
<div id="find-results" class="found" data-role="results" role="listbox" aria-label="Sections found" hidden></div>
</div>
<div style="margin-top: 16px; display: flex; justify-content: center; flex-wrap: wrap; gap: 8px 24px"><span style="color: var(--ink2)">People ask</span>@foreach (DocsPage::asked() as $question => $url)<a class="inline" href="{{ $url }}">{{ $question }}</a>@endforeach</div>
</div>
</section>
<section id="start" class="night fall" style="padding-bottom: 34px">
<x-daylight.squares lit="-1,1 4,2 -7,4" />
<div class="wrap" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 48px 84px">
<div class="shade">
<h2>From nothing to<br><span class="lit">a live calendar</span></h2>
<p style="margin-top: 16px; color: var(--ink2)">Tick what you want to do. The list is the shortest way through the guides for exactly that, in the order you will need it.</p>
<div class="goals2 needs-scripts">
@foreach (DocsPage::goals() as $goal)<button class="goal" type="button" aria-pressed="{{ $goal['on'] ? 'true' : 'false' }}" data-goal="{{ $goal['key'] }}"><span>{{ $goal['name'] }}</span>@if ($goal['plan'])<span class="tag {{ $goal['plan'] === 'pro' ? 'pro' : 'ent' }}">{{ ucfirst($goal['plan']) }}</span>@endif</button>@endforeach
</div>
<p style="margin-top: 16px; font-size: 15px; color: var(--ink3)">A tag names the plan a goal needs. No tag, no cost.</p>
</div>
<div class="shade">
<div style="display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding-top: 10px"><h3 style="font-size: 28px; letter-spacing: -.035em">Your reading list</h3><span style="color: var(--ink2)"><span data-t="steps">{{ $steps->where('on', true)->count() }} steps</span></span></div>
<ol class="path" tabindex="0" aria-label="Your reading list">
@foreach ($steps as $step)<li data-step="{{ $step['goal'] }}" @class(['extra' => $step['goal'] !== 'base']) @if (! $step['on']) hidden @endif><i>{{ $step['on'] ? $loop->index + 1 - $steps->take($loop->index)->where('on', false)->count() : '' }}</i><a href="{{ $step['url'] }}"><b>{{ $step['title'] }}</b><span>{{ $step['guide'] }}</span></a></li>@endforeach
</ol>
<button class="link needs-scripts" type="button" data-copy-list style="display: inline-flex; align-items: center; min-height: 44px; margin-top: 6px"><span data-t="copy-list">Copy the link to this list</span></button>
</div>
</div>
</section>
<div class="to-day" aria-hidden="true"></div>
<section id="user-guide" class="wrap" style="padding-top: 24px">
<div class="group-top at" style="--at: 61.2%"><h2>The user <span class="lit">guide</span></h2><p class="lead">These follow the app screen by screen. Already in the app? The Help button opens the section for the screen you are on.</p></div>
<div class="shelf">
<div class="book">
<div class="tile" aria-hidden="true"><x-daylight.squares in pale tone="blue" lit="2,0" /><div class="card" style="left: 22px; right: -40px; top: 26px; padding: 18px 20px 24px; border-radius: 16px"><div class="ava" style="width: 40px; height: 40px; border-radius: 11px; font-size: 18px; background: linear-gradient(140deg,#2f6bff,#1cb2e0)">B</div><b style="display: block; margin-top: 11px; font: 800 18px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.03em; white-space: nowrap">The Blue Note</b><div style="margin-top: 15px; display: flex; gap: 9px"><i style="flex: none; width: 24px; height: 24px; border-radius: 50%; background: #2457e6; box-shadow: 0 0 0 2.5px var(--card), 0 0 0 5px var(--ink)"></i><i style="flex: none; width: 24px; height: 24px; border-radius: 50%; background: #0a7550"></i><i style="flex: none; width: 24px; height: 24px; border-radius: 50%; background: #0f7f8c"></i><i style="flex: none; width: 24px; height: 24px; border-radius: 50%; background: #c22f1d"></i><i style="flex: none; width: 24px; height: 24px; border-radius: 50%; background: #334155"></i></div></div></div>
<h3>Set up</h3><p>Create an account, a schedule, and make it yours.</p>
@foreach (DocsUtils::pagesInCluster('set-up') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach
</div>
<div class="book">
<div class="tile blue" aria-hidden="true"><x-daylight.squares in lit="-3,3" /><img src="{{ asset('images/marketing/posters/blues-and-brews.webp') }}" width="720" height="900" loading="lazy" decoding="async" alt="" style="left: 50%; top: 34px; width: 112px; border-radius: 8px; transform: translateX(-118%) rotate(-9deg); box-shadow: 0 20px 34px -12px rgba(4,14,70,.8)"><img src="{{ asset('images/marketing/posters/open-mic.webp') }}" width="720" height="900" loading="lazy" decoding="async" alt="" style="left: 50%; top: 34px; width: 112px; border-radius: 8px; transform: translateX(18%) rotate(9deg); box-shadow: 0 20px 34px -12px rgba(4,14,70,.8)"><img src="{{ asset('images/marketing/posters/jazz-night.webp') }}" width="720" height="900" loading="lazy" decoding="async" alt="" style="left: 50%; top: 22px; width: 122px; border-radius: 8px; transform: translateX(-50%); box-shadow: 0 20px 34px -10px rgba(4,14,70,.9)"></div>
<h3>Events</h3><p>Add events by hand, from text, or from a photo.</p>
@foreach (DocsUtils::pagesInCluster('events') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach
</div>
<div class="book">
<div class="tile dark" aria-hidden="true"><x-daylight.squares in lit="2,2" /><div style="left: 50%; top: 32px; width: 178px; transform: translateX(-50%) rotate(-6deg); filter: drop-shadow(0 0 34px rgba(80,170,255,.7))"><div class="stub-top" style="padding: 17px 18px 16px; border-radius: 14px 14px 0 0; color: #fff"><div style="font: 900 27px/.88 'Red Hat Display', sans-serif; letter-spacing: -.05em; text-transform: uppercase">Jazz<br>Night</div><div style="margin-top: 9px; font-size: 13px">{{ $night->format('D j M') }}, $25</div></div><div style="padding: 14px 40px; background: #fff"><img src="{{ asset('images/marketing/qr-sample.svg') }}" width="25" height="25" loading="lazy" alt="" style="display: block; width: 100%"></div></div></div>
<h3>Sell</h3><p>Take money for tickets, passes and bookings.</p>
@foreach (DocsUtils::pagesInCluster('sell') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach
</div>
<div class="book">
<div class="tile blue" aria-hidden="true"><x-daylight.squares in lit="-3,0" /><div class="sp-phone" style="left: 50%; right: auto; top: 26px; width: 142px; height: 260px; padding: 6px; border-radius: 26px; transform: translateX(-50%)"><div style="border-radius: 21px"><img src="{{ asset('images/marketing/posters/jazz-night.webp') }}" width="720" height="900" loading="lazy" decoding="async" alt="" style="display: block; width: 100%; height: 92px; object-fit: cover; object-position: 50% 78%"><div style="padding: 10px 12px; font-size: 13px; line-height: 1.35; color: var(--ink)"><b>Jazz Night</b><br><span style="color: var(--ink2)">{{ $night->format('D j M') }}</span></div></div></div></div>
<h3>Promote</h3><p>Get your events in front of an audience.</p>
@foreach (DocsUtils::pagesInCluster('promote') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach
</div>
<div class="book">
<div class="tile dark" aria-hidden="true"><x-daylight.squares in lit="1,0" /><div style="left: 26px; right: 26px; bottom: 0; height: 132px; display: flex; align-items: flex-end; gap: 9px"><i style="flex: 1; height: 28%; border-radius: 5px 5px 0 0; background: linear-gradient(#4f8cff,#23409a)"></i><i style="flex: 1; height: 36%; border-radius: 5px 5px 0 0; background: linear-gradient(#4f8cff,#23409a)"></i><i style="flex: 1; height: 52%; border-radius: 5px 5px 0 0; background: linear-gradient(#4f8cff,#23409a)"></i><i style="flex: 1; height: 47%; border-radius: 5px 5px 0 0; background: linear-gradient(#4f8cff,#23409a)"></i><i style="flex: 1; height: 74%; border-radius: 5px 5px 0 0; background: linear-gradient(#4f8cff,#23409a)"></i><i style="flex: 1; height: 100%; border-radius: 5px 5px 0 0; background: linear-gradient(#7ce6ff,#2f6bff); box-shadow: 0 0 26px rgba(80,200,255,.8)"></i><i style="flex: 1; height: 62%; border-radius: 5px 5px 0 0; background: linear-gradient(#4f8cff,#23409a)"></i></div></div>
<h3>Manage</h3><p>Run the day to day and see how it is going.</p>
@foreach (DocsUtils::pagesInCluster('manage') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach
</div>
</div>
</section>

<section id="shelves" class="wrap" style="padding-top: 104px">
<div class="group-top at" style="--at: 45.44%"><h2>Host it, resell it,<br><span class="lit">or script it</span></h2><p class="lead">Three more shelves, for the people who run the software and the people who write code against it.</p></div>
<div class="shelfcards">
<div>
<h3 style="font-size: 26px; letter-spacing: -.03em">Selfhost</h3>
<p style="margin: 8px 0 14px; color: var(--ink2)">Run it on your own server. An install resolves to Enterprise, so no plan gate applies.</p>
<div class="two-up">@foreach (DocsUtils::pagesInGroup('selfhost') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach</div>
</div>
<div>
<h3 style="font-size: 26px; letter-spacing: -.03em">SaaS</h3>
<p style="margin: 8px 0 14px; color: var(--ink2)">Run it as a multi-tenant service, with subdomains, plans and per-tenant custom domains.</p>
@foreach (DocsUtils::pagesInGroup('saas') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach
</div>
<div>
<h3 style="font-size: 26px; letter-spacing: -.03em">Developer</h3>
<p style="margin: 8px 0 14px; color: var(--ink2)">Drive it from your own code over REST. API access is a Pro feature, reads as well as writes.</p>
@foreach (DocsUtils::pagesInGroup('developer') as $guide)<a class="guide" href="{{ route($guide['route']) }}">{{ $guide['nav_title'] ?? $guide['title'] }}</a>@endforeach
<p style="margin-top: 14px; font-size: 16px; color: var(--ink2)">In the reference: auth, schedules, <span class="nw">sub-schedules</span>, events, sales, feedback, appointments and boosts.</p>
</div>
</div>
<div class="glow-box" style="margin-top: 26px"><div class="term-box mono">
<div class="term-top" style="display: flex; align-items: center; justify-content: space-between; gap: 12px"><span>Every endpoint but sign-up and login takes this one header</span><button class="copy needs-scripts" type="button" data-copy="curl -X GET &quot;https://eventschedule.com/api/schedules&quot; -H &quot;X-API-Key: your_api_key_here&quot; -H &quot;Accept: application/json&quot;"><span data-t="copy">Copy</span></button></div>
<pre><span class="p">curl -X GET <b style="font-weight: 400; color: #63d8a8">"https://eventschedule.com<wbr>/api/schedules"</b> \</span><span class="p"><i class="ind">     </i>-H <b style="font-weight: 400; color: #ffcf6b">"X-API-Key: your_api_key_here"</b> \</span><span class="p"><i class="ind">     </i>-H "Accept: application/json"</span></pre>
</div></div>
</section>

<section id="glossary" class="wrap" style="padding-top: 104px">
<div class="group-top at" style="--at: 67.89%"><h2>Fifteen words <br><span class="lit">you will meet</span></h2><p class="lead">The terms the app uses, in three families.</p></div>
<div class="glossary">
@foreach ($words as $family => $entries)
<div class="family"><h3>{{ $family }}</h3><dl>@foreach ($entries as $entry)<div id="term-{{ \Illuminate\Support\Str::slug($entry['word']) }}"><dt><a href="{{ $entry['url'] }}">{{ $entry['word'] }}</a></dt><dd>{{ $entry['means'] }}</dd></div>@endforeach</dl></div>
@endforeach
</div>
</section>

<section id="help" class="wrap" style="padding-top: 96px">
<h2>Not <span class="lit">in here?</span></h2>
<div class="terms three" style="margin-top: 40px">
<div class="term"><h3>Read the FAQ</h3><p>Quick answers about plans, payments and getting started. <a class="inline" href="{{ marketing_url('/faq') }}">Open the FAQ</a></p></div>
<div class="term"><h3>Ask us</h3><p>Write to the people who build Event Schedule. <a class="inline" href="{{ marketing_url('/contact') }}">Contact us</a></p></div>
<div class="term"><h3>Look at the source</h3><p>Read the code, or open an issue to tell us what broke. <a class="inline" href="https://github.com/eventschedule/eventschedule" target="_blank" rel="noopener">Open GitHub</a></p></div>
</div>
</section>
<x-daylight.last-call title="Read enough?<br>Claim your schedule" id="claim-docs" top="64px"><p style="margin-top: 12px; font-size: 16px; color: #dbe5ff">Set up in seconds. No credit card required.</p></x-daylight.last-call>
</x-marketing-layout>
