@use('App\View\Marketing\SelfhostPage')
<x-marketing-layout look="daylight" page="selfhost" :green="true">
    <x-slot name="title">{{ __('marketing.selfhost_title') }}</x-slot>
    <x-slot name="description">{{ __('marketing.selfhost_description') }}</x-slot>
    <x-slot name="breadcrumbTitle">Selfhost</x-slot>

    @php
        $ways = SelfhostPage::ways();
        $features = SelfhostPage::features();
        [$before, $latest] = SelfhostPage::versions();
        $checked = \Illuminate\Support\Carbon::parse(config('open_source_alternatives.checked'))->format('F Y');
        $night = \Illuminate\Support\Carbon::now()->startOfMonth()->addMonth()->nthOfMonth(2, \Carbon\CarbonInterface::SATURDAY)->locale('en');
        // Where the address a visitor types is written (selfhost.js).
        $domain = '<span data-t="domain">your-domain.com</span>';
        $faqs = [
            ['q' => 'How do updates work?', 'a' => 'Once a day the scheduler asks GitHub for the latest release, and Settings > App update shows it beside your installed version. One click downloads it, replaces the files and runs the database migrations, with no terminal needed. Before it changes anything it checks that your PHP is new enough for that release and that the web-server user can write every file of the app; if either fails, nothing is touched and the screen says why, and php artisan app:update on the server does the same job. A Docker install updates by rebuilding its image instead. Take a backup first.'],
            ['q' => 'What do I need to back up?', 'a' => 'Three things, before every update and on a timer of your own: the database, the storage directory, and the .env file. It holds APP_KEY, and a database restored without its key cannot read your payment and mail credentials. Keep the copies off the server.'],
            ['q' => 'Which settings are worth checking on day one?', 'a' => 'Run a current PHP patch release. Point the document root at public, not the install folder. Behind a proxy or Cloudflare, set TRUSTED_PROXIES. Leave sign-up closed. Add both Cloudflare Turnstile keys to protect sign-in, checkout and bookings.'],
            ['q' => 'How do I know it is healthy?', 'a' => 'Run php artisan schedule:run by hand. Check the Queue screen for a tick in the last minute or two. Buy or register for a test event and wait for the email. Open its public page and check the images load.'],
            ['q' => 'What am I agreeing to?', 'a' => 'The software comes as is, your data and customers are yours to look after, and we cannot reach into your server to recover anything. The licence is the Attribution Assurance License, which asks only that the original attribution stays in place.'],
        ];
        $moreFaqs = [
            ['q' => 'Is Event Schedule really free to selfhost?', 'a' => 'Yes. Event Schedule is open source under the Attribution Assurance License. There is no licence fee, no per-event charge and no platform fee on ticket sales. Your only costs are the server and the processing fees your payment provider charges.'],
            ['q' => 'Do I get the paid features when I selfhost?', 'a' => 'A selfhosted install is treated as Enterprise throughout the code, so ticketing, team members, the API, AI generation and everything else are included at no cost. Two features, auto import from URLs and one-click app updates, exist only on selfhosted installs. Per-schedule custom domains are the one thing that does not carry over, because they belong to hosted mode and your install already runs on a domain you chose.'],
            ['q' => 'What do I need on the server?', 'a' => 'PHP 8.2 or newer on a current patch release, with the BCMath, Ctype, Fileinfo, Intl, JSON, Mbstring, OpenSSL, PDO (MySQL), MySQLi, Tokenizer, XML, cURL, GD and Zip extensions. MySQL 5.7+ or MariaDB 10.3+, Apache or Nginx with rewrites and the document root on the public directory, an SSL certificate, and a way to run one command every minute. Most shared hosts already meet this. Composer and Node are not needed, because the release zip ships with its dependencies installed.'],
            ['q' => 'Can I run Event Schedule with Docker?', 'a' => 'Yes. The eventschedule/dockerfiles repository runs it with Docker Compose in four containers: the app on PHP-FPM, Nginx on port 8080, MariaDB 11 and a scheduler that replaces the cron entry. You need Docker Engine 24 or newer with Compose v2, and a reverse proxy such as Caddy or Traefik for HTTPS. Set a fixed APP_KEY in .env before the first start, and update by rebuilding the image rather than with the in-app Update button.'],
        ];
    @endphp

    <x-slot name="structuredData">
    <x-seo.webpage name="Event Schedule - Selfhosted" :description="__('marketing.selfhost_description')" />
    <x-seo.faq-schema :items="array_slice(array_merge($faqs, $moreFaqs), 0, 6)" />
    </x-slot>

<section id="top" class="opening" style="padding-top: 118px; padding-bottom: 36px">
<x-daylight.squares pale tone="blue" lit="5,1 -6,3 -5,1" />
<div class="wrap">
<h1><span class="kick">Selfhosted event calendar</span> Selfhost the whole thing. <br><span class="lit">Nothing is held&nbsp;back</span></h1>
<p class="lead">An open source event calendar and ticketing platform that runs on your own server. Every Pro and Enterprise feature is included free, with no platform fees and no data leaving your server.</p>
<div style="max-width: 540px; margin: 30px auto 0; text-align: left">
<label for="own-domain" style="display: block; margin-bottom: 10px; font-size: 16px; font-weight: 600">Where would yours live?</label>
<div class="claim">
<div class="field"><span class="mono" style="color: var(--ink2)">https://</span><input id="own-domain" type="text" placeholder="your-domain.com" maxlength="48" autocapitalize="none" data-domain autocomplete="off" spellcheck="false" style="text-align: left"></div>
<a class="btn go" href="#install">Install it</a>
</div>
<p style="margin-top: 12px; font-size: 15px; color: var(--ink2)">Type a domain and the screens below use it. Or <a class="inline" href="https://github.com/eventschedule/eventschedule" target="_blank" rel="noopener">view it on GitHub</a>.</p>
</div>
<div class="rig" id="install">
<div class="con">
<div class="con-tabs needs-scripts" role="group" aria-label="How to install">@foreach ($ways as $key => $way)<button type="button" aria-pressed="{{ $key === 'docker' ? 'true' : 'false' }}" data-way="{{ $key }}"><b>{{ $way['name'] }}</b><span>{{ $way['short'] }}</span></button>@endforeach</div>
@foreach ($ways as $key => $way)
<pre class="mono" data-panel="{{ $key }}" @if ($key !== 'docker') hidden @endif>@foreach ($way['lines'] as [$kind, $line])<span class="{{ $kind }}">{!! str_replace(':domain', $domain, e($line)) !!}</span>@endforeach</pre>
@endforeach
</div>
<div class="site2" aria-hidden="true">
<div class="site2-bar mono"><span data-t="domain">your-domain.com</span></div>
<div style="padding: 24px 24px 26px">
<div style="display: flex; align-items: center; gap: 14px"><div class="ava" style="background: var(--accent)">B</div><div style="line-height: 1.3"><div style="font: 800 23px/1.1 'Red Hat Display', sans-serif; letter-spacing: -.03em">The Blue Note</div><span class="sm">Live jazz, five nights a week</span></div></div>
<div style="margin-top: 20px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px">
<div><img class="poster" src="{{ asset('images/marketing/posters/jazz-night.webp') }}" width="720" height="900" decoding="async" alt="" style="aspect-ratio: 1; object-position: 50% 82%"><div style="margin-top: 10px; line-height: 1.35"><b>Jazz Night</b><br><span class="sm">{{ $night->format('D j M') }}, $25</span></div></div>
<div><img class="poster" src="{{ asset('images/marketing/posters/open-mic.webp') }}" width="720" height="900" decoding="async" alt="" style="aspect-ratio: 1; object-position: 50% 82%"><div style="margin-top: 10px; line-height: 1.35"><b>Open Mic</b><br><span class="sm">{{ $night->copy()->addDays(6)->format('D j M') }}, free</span></div></div>
</div>
</div>
</div>
</div>
<div style="margin-top: 78px; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 24px 72px; text-align: left">
@foreach ($ways as $key => $way)
<div data-panel="{{ $key }}" @if ($key !== 'docker') hidden @endif><h2 style="font-size: 36px; letter-spacing: -.035em">{{ $way['title'] }}</h2><p style="margin-top: 10px; color: var(--ink2)">{{ $way['text'] }} <a class="link" href="{{ $way['link'][1] }}">{{ $way['link'][0] }}</a></p></div>
<ul class="ticks" data-panel="{{ $key }}" style="margin-top: 6px" @if ($key !== 'docker') hidden @endif>@foreach ($way['facts'] as $fact)<li>{{ $fact }}</li>@endforeach</ul>
@endforeach
</div>
<div style="text-align: left"><div class="needs" style="margin-top: 34px; padding-top: 24px; border-top: 1px solid var(--line); ">
<div><b>PHP 8.2 or newer</b><br><span class="sm">With fourteen <a class="inline" href="{{ route('marketing.docs.selfhost.installation') }}#requirements">common extensions</a></span></div>
<div><b>MySQL 5.7+ or MariaDB 10.3+</b><br><span class="sm">Not PostgreSQL or SQLite</span></div>
<div><b>Apache or Nginx</b><br><span class="sm">With rewrites on</span></div>
<div><b>SSL</b><br><span class="sm">Required, HTTPS only</span></div>
</div>
</div>
</div>
</section>
<section id="included" class="night fall" style="padding-bottom: 14px">
<x-daylight.squares lit="4,1 -6,2 5,3" />
<div class="wrap">
<div class="shade" style="max-width: 760px; margin: 0 auto; text-align: center"><h2>Every Pro and Enterprise<br>feature. <span class="lit">Free.</span></h2><p class="lead" style="margin-top: 18px">There is no selfhosted tier to upgrade from. The code treats your install as Enterprise everywhere, so nothing is behind a paywall.</p></div>
<div class="four" style="margin-top: 30px">
<div><b>{{ plan_price(0) }}</b><p>Forever. Hosted Enterprise is {{ plan_price($entMonthly) }}&nbsp;a&nbsp;month.</p></div>
<div><b>{{ count($features) }}</b><p>Of {{ count($features) }} features switched on, all listed below.</p></div>
<div><b>No limit</b><p>On newsletter emails or team members.</p></div>
<div><b>0%</b><p>Platform fees, on any plan.</p></div>
</div>
<div class="chips" style="margin-top: 24px">@foreach ($features as $feature)<{{ $feature['url'] ? 'a' : 'span' }} @class(['chip', 'big' => $feature['big'], 'only' => $feature['only']]) @if ($feature['url']) href="{{ $feature['url'] }}" @endif>{{ $feature['name'] }}@if ($feature['only']) <em>Only here</em>@endif</{{ $feature['url'] ? 'a' : 'span' }}>@endforeach</div>
<p style="margin-top: 20px; text-align: center; color: var(--ink2)">Your guest pages come translated, with {{ count(config('app.supported_languages')) }}&nbsp;languages built in. <a class="inline" href="{{ marketing_url('/features') }}">See the full feature list</a></p>
</div>
</section>
<div class="to-day" aria-hidden="true" style="height: 176px"></div>
<section id="updates" class="wrap" style="padding-top: 20px">
<div class="group-top at" style="--at: 51%"><h2>Two features <br><span class="lit">exist only here</span></h2><p class="lead">The hosted service has neither. On your own server both are part of the install.</p></div>
<div style="margin-top: 34px; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 24px">
<div class="panel" style="padding: 34px; display: flex; flex-direction: column; gap: 32px"><x-daylight.squares in pale tone="blue" lit="2,0" />
<div><h3 style="font-size: 28px; letter-spacing: -.03em">Auto import from the web</h3><p style="margin-top: 10px; color: var(--ink2)">Give it a list of URLs and AI pulls the events in once a day, keeping only the cities you name. It checks each site's robots.txt first.</p></div>
<div class="card" style="margin-top: auto; padding: 24px; display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; font-size: 16px">
<b>Import from</b>
<div class="mono fieldish">thevenue.com/gigs</div>
<div class="mono fieldish">jazzclub.example/calendar</div>
<div style="margin-top: 8px"><div class="kv"><span>Found</span><b>Friday Night Jazz</b></div>
<div class="kv"><span>Date</span><b>{{ $night->copy()->subDay()->format('D j M') }}, 8:00&nbsp;PM</b></div>
<div class="kv"><span>Venue</span><b>The Blue Room, Leeds</b></div></div>
</div>
</div>
<div class="panel p-night night" style="padding: 34px; display: flex; flex-direction: column; gap: 32px"><x-daylight.squares in lit="-4,4" />
<div><h3 style="font-size: 28px; letter-spacing: -.03em">Updates in one click</h3><p style="margin-top: 10px; color: var(--ink2)">When a release lands, a notice appears in your admin panel. Click it and the update applies in seconds, migrations included. No SSH session, no maintenance window.</p></div>
<div class="card" style="margin-top: auto; padding: 24px; font-size: 16px">
<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px"><b>App update</b><span class="tag ent" data-up="status">Update available</span></div>
<div style="margin-top: 14px" class="kv"><span>Installed</span><b class="mono"><span data-up="installed" data-old="{{ $before }}" data-new="{{ $latest }}">{{ $before }}</span></b></div>
<div class="kv"><span>Latest</span><b class="mono">{{ $latest }}</b></div>
<p style="margin: 6px 0 18px; padding: 14px 16px; border-radius: 12px; background: var(--warn-tint); color: var(--warn); font-size: 15px">Back up the database, the storage folder and the .env file first.</p>
<button class="btn go sm needs-scripts" type="button" data-up="press" style="width: 100%">Update</button>
</div>
</div>
</div>
</section>

<section id="data" class="wrap" style="padding-top: 62px">
<div class="group-top at" style="--at: 53%"><h2>The data is yours,<br><span class="lit">and so is the upkeep</span></h2><p class="lead">Nothing is shipped anywhere by default. Here is what stays with you, and what you are on the hook for.</p></div>
<div style="margin-top: 34px; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 48px 72px">
<div>
<h3>What never leaves your server</h3>
<ul class="ticks" style="margin-top: 20px; font-size: 17px; gap: 14px">
<li>Events, attendees, ticket sales and follower emails, in your own database</li>
<li>Stripe and PayPal payments, straight to your own accounts</li>
<li>AI features, on your own Gemini or OpenAI key</li>
<li>No telemetry, no phone-home, no usage reporting</li>
</ul>
<div class="aside" style="margin-top: 24px"><b>Two things are opt-in, and start off.</b> An admin can list your public events on the <a class="inline" href="{{ route('marketing.docs.selfhost.federation') }}">Event Schedule network</a>, each linking back to your site, and can share translation fixes.</div>
</div>
<div>
<h3>Six things nobody does for you</h3>
<div class="chores">
@foreach (SelfhostPage::CHORES as [$name, $text])<label class="chore"><input type="checkbox" data-chore autocomplete="off"><span><b>{{ $name }}</b> {{ $text }}</span></label>@endforeach
</div>
<p aria-live="polite" style="margin-top: 18px; color: var(--ink2)"><span data-t="covered">Tick what you already have covered. Not sure? The hosted version is free to start.</span></p>
</div>
</div>
</section>

<section id="compare" class="wrap" style="padding-top: 62px">
<div class="group-top at" style="--at: 61.67%"><h2>Should you <br><span class="lit">actually selfhost?</span></h2><p class="lead">Honestly, most people should not. It earns its keep when the data has to live on your own infrastructure, or when you are building on top of it.</p></div>
<div class="sheet tight" style="margin-top: 32px"><div style="overflow-x: auto">
<table class="t fit" style="width: 100%; min-width: 720px">
<thead><tr><th scope="col" style="width: 20%"><br></th><th scope="col" style="width: 40%">Hosted</th><th scope="col" class="hl" style="width: 40%">Selfhosted</th></tr></thead>
<tbody>
<tr><th scope="row">Setup</th><td>Under five minutes</td><td class="hl">An afternoon: one-click installer, Docker, or a zip and a wizard</td></tr>
<tr><th scope="row">Infrastructure</th><td>We run the servers, backups and updates</td><td class="hl">Your server, your SSL, your cron, your backups</td></tr>
<tr><th scope="row">Updates</th><td>Automatic, you never think about it</td><td class="hl">One click in your admin panel, when you choose</td></tr>
<tr><th scope="row">Features</th><td>Free, Pro at {{ plan_price($proMonthly) }} or Enterprise at {{ plan_price($entMonthly) }}&nbsp;a&nbsp;month</td><td class="hl">Every Pro and Enterprise feature, included</td></tr>
<tr><th scope="row">Your data</th><td>Hosted by us, exportable at any time</td><td class="hl">Entirely on your own infrastructure</td></tr>
<tr><th scope="row">Support</th><td>Email, priority on Enterprise</td><td class="hl">GitHub issues</td></tr>
<tr><th scope="row">Right for</th><td><b style="color: var(--ink)">Almost everyone. Start here unless you have a reason not to.</b></td><td class="hl"><b style="color: var(--ink)">Data that has to be yours, or something you are building.</b></td></tr>
</tbody>
</table>
</div></div>
<div style="margin-top: 24px; display: flex; flex-wrap: wrap; gap: 14px 28px; align-items: center"><a class="btn quiet" href="{{ demo_url() }}" target="_blank" rel="noopener">Open the admin demo</a><a class="link" href="https://simpsons.eventschedule.com" target="_blank" rel="noopener">See the guest demo</a><a class="link" href="{{ marketing_url('/pricing') }}">Compare hosted plans</a></div>
</section>

<section id="alternatives" class="wrap" style="padding-top: 62px">
<div class="group-top at" style="--at: 69.67%"><h2>Other selfhosted <br><span class="lit">event software</span></h2><p class="lead">We are not the only one. The real differences are the licence, what the server needs, and whether it sells tickets at all.</p></div>
<div class="sheet tight" style="margin-top: 32px"><div style="overflow-x: auto">
<table class="t stack" style="width: 100%; min-width: 980px">
<thead><tr><th scope="col" style="width: 17%">Project</th><th scope="col" style="width: 17%">Licence</th><th scope="col" style="width: 20%">Runs on</th><th scope="col" style="width: 14%">Paid tickets</th><th scope="col" style="width: 32%">Pick it when</th></tr></thead>
<tbody>
<tr><th scope="row" class="hl">Event Schedule</th><td data-l="Licence" class="hl">AAL</td><td data-l="Runs on" class="hl">PHP 8.2+, MySQL or MariaDB, or Docker</td><td data-l="Tickets" class="hl">Yes, all included</td><td data-l="Pick it when" class="hl">you want a public calendar and ticketing in one app on ordinary PHP hosting</td></tr>
@foreach (config('open_source_alternatives.projects') as $project)
<tr><th scope="row">@if ($project['path'])<a class="inline" href="{{ marketing_url($project['path']) }}">{{ $project['name'] }}</a>@else{{ $project['name'] }}@endif</th><td data-l="Licence">{{ $project['short'][0] }}</td><td data-l="Runs on">{{ $project['short'][1] }}</td><td data-l="Tickets">{{ $project['short'][2] }}</td><td data-l="Pick it when">{{ rtrim($project['pick'], '.') }}</td></tr>
@endforeach
</tbody>
</table>
</div></div>
<p style="margin-top: 18px; font-size: 16px; color: var(--ink2)">Read from each project's own website and repository in {{ $checked }}. <a class="inline" href="{{ marketing_url('/open-source') }}#compared">The longer comparison, with hosting and credits</a></p>
</section>

<section id="saas" class="wrap" style="padding-top: 62px">
<div class="act">
<div>
<h2 style="font-size: clamp(34px, 3.9vw, 56px); letter-spacing: -.04em; line-height: 1.02">Or turn it into <br><span class="lit">your own product</span></h2>
<p class="lead" style="margin-top: 18px">The same install runs in multi-tenant mode. Give every customer a subdomain, set your own prices and bill through your Stripe account.</p>
<ul class="ticks"><li>Multi-tenant subdomains built in</li><li>Stripe subscriptions at your own prices</li><li>White label, bar one small licence credit</li><li>No licence fee and no revenue share</li></ul>
<a class="btn quiet" href="{{ marketing_url('/saas') }}" style="margin-top: 32px">See the white-label setup</a>
</div>
<div class="panel p-dusk" style="padding: 40px; display: grid; align-items: center"><x-daylight.squares in lit="3,5 -4,0" />
<div class="card mono" style="overflow: hidden; font-size: 16px">
<div style="padding: 20px 26px; background: #0b1020; color: #fff; display: flex; justify-content: space-between; gap: 12px"><span>IS_HOSTED=<b style="color: #63d8a8; font-weight: 500">true</b></span><span style="color: #aeb8cf">.env</span></div>
<div class="tenant"><span><b><span data-t="domain">your-domain.com</span></b></span><span class="tag">Your platform</span></div>
<div class="tenant"><span><b>blue-note</b>.<wbr><span class="dom"><span data-t="domain">your-domain.com</span></span></span><span class="tag pro">Pro</span></div>
<div class="tenant"><span><b>cellar-club</b>.<wbr><span class="dom"><span data-t="domain">your-domain.com</span></span></span><span class="tag">Free</span></div>
<div class="tenant"><span><b>stillpoint</b>.<wbr><span class="dom"><span data-t="domain">your-domain.com</span></span></span><span class="tag ent">Enterprise</span></div>
<div class="tenant"><span><b>riverside-fest</b>.<wbr><span class="dom"><span data-t="domain">your-domain.com</span></span></span><span class="tag pro">Pro</span></div>
</div>
</div>
</div>
</section>

<x-daylight.faq title='Running it <br><span class="lit">in year two</span>' :items="$faqs" :more="$moreFaqs" more-label="Before you install" top="62px"><p style="margin-top: 16px; color: var(--ink2)">Whether people still trust the calendar a year later comes down to these.</p><p style="margin-top: 14px"><a class="link" href="{{ route('marketing.self_hosting_terms') }}">Read the selfhosting terms</a></p></x-daylight.faq>

<section id="docs" class="wrap" style="padding-top: 62px">
<div class="manual-row"><h2>The whole <span class="lit"><br>manual</span></h2>
<div class="manual">
@foreach (SelfhostPage::manual() as $shelf => $links)
<div><h3>{{ $shelf }}</h3>@foreach ($links as $label => $url)<a class="foot" href="{{ $url }}">{{ $label }}</a>@endforeach</div>
@endforeach
</div>
</div></section>
<x-daylight.related path="selfhost" />

<section id="claim" class="wrap" style="padding-top: 56px">
<div class="last">
<x-daylight.squares lit="-7,1 7,3 -2,0" />
<div class="mine" aria-hidden="true"><x-daylight.squares in pale tone="blue" lit="2,2 -2,3" /><small><span>Selfhosted</span><span>{{ plan_price(0) }}</span></small><b>Your server</b><span class="mono"><span data-t="domain">your-domain.com</span></span></div>
<div>
<h2>Your server<br>is waiting</h2>
<p style="margin-top: 18px; max-width: 460px; font-size: 20px; color: #c3dcd2">Pick an install method and you can be running your own event platform this afternoon.</p>
<div style="margin-top: 26px; display: flex; flex-wrap: wrap; gap: 12px"><a class="btn go" href="{{ route('marketing.docs.selfhost.installation') }}">Read the installation guide</a><a class="btn" href="{{ app_url('/sign_up') }}" style="border-color: rgba(255,255,255,.5); color: #fff">Try hosted instead</a></div>
</div>
</div>
</section>
</x-marketing-layout>
