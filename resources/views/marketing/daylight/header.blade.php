{{-- The daylight header. The links are the ones marketing/partials/header has, in its order, and so
     is who sees what: the edge serves one copy to everyone, so the browser picks the signed-in pair
     from the es_signed_in cookie (MarkSignedIn). $active is the current page's key. --}}
@php
    $links = [
        'features' => ['Features', '/features'],
        'pricing' => ['Pricing', '/pricing'],
        'usecases' => ['Use cases', '/use-cases'],
        'selfhost' => ['Selfhost', '/selfhost'],
        'docs' => ['Docs', '/docs'],
        'browse' => ['Browse', '/browse'],
    ];
    // In the preview (routes/web/marketing.php) the seven pages lead to each other.
    $to = marketing_url(...);
    $asGuest = ! auth()->check() || auth()->user()->email === \App\Services\Demo\DemoService::DEMO_EMAIL;
    $guestOnly = auth()->check() ? '' : ' es-auth-guest';
@endphp
<div class="nav-glass">
    <header class="nav">
        <div class="wrap">
            <div class="nav-in">
                <a class="brand" href="{{ $to('/') }}" aria-label="Event Schedule, home">
                    @include('marketing.daylight.logo')
                    <span><b>Event</b><span>Schedule</span></span>
                </a>
                <nav class="nav-links" aria-label="Main">
                    @foreach ($links as $key => [$label, $path])
                        <a href="{{ $to($path) }}" @if ($active === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                <div class="nav-end">
                    @if (! empty($githubStars))
                        <a class="hide" href="https://github.com/eventschedule/eventschedule" target="_blank" rel="noopener" aria-label="Event Schedule on GitHub, {{ number_format($githubStars) }} stars">GitHub <svg width="15" height="15" viewBox="0 0 24 24" fill="#e8a317" aria-hidden="true"><path d="M12 2.5l2.9 6.2 6.8.8-5 4.7 1.3 6.7-6-3.3-6 3.3 1.3-6.7-5-4.7 6.8-.8z"></path></svg><span class="num">{{ number_format($githubStars) }}</span></a>
                    @endif
                    <button class="icon-btn" type="button" data-theme-toggle aria-label="Toggle dark mode">
                        <svg class="is-day" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.3A8.5 8.5 0 0 1 9.7 3.5a8.5 8.5 0 1 0 10.8 10.8Z"></path></svg>
                        <svg class="is-night" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.2"></circle><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"></path></svg>
                    </button>
                    @if ($asGuest)
                        <a class="hide{{ $guestOnly }}" href="{{ app_url('/login') }}">Sign in</a>
                        <a class="btn go sm{{ $guestOnly }}" href="{{ app_url('/sign_up') }}"><span class="on-wide">Get started</span><span class="on-phone">Start free</span></a>
                        @guest
                            <a class="btn quiet sm es-auth-user" href="{{ app_url('/dashboard') }}">Dashboard</a>
                        @endguest
                    @else
                        <a class="btn quiet sm" href="{{ route('home') }}">Dashboard</a>
                    @endif
                    <button class="icon-btn menu" type="button" data-menu-toggle aria-label="Menu" aria-expanded="false" aria-controls="site-menu"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path class="is-shut" d="M4 8h16M4 16h16"></path><path class="is-open" d="M6 6l12 12M18 6L6 18"></path></svg></button>
                </div>
            </div>
            <nav class="nav-drop" id="site-menu" aria-label="Menu" hidden>
                @foreach ($links as $key => [$label, $path])
                    <a href="{{ $to($path) }}" @if ($active === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                @if ($asGuest)
                    <a class="{{ trim($guestOnly) }}" href="{{ app_url('/login') }}">Sign in</a>
                    <a class="btn go{{ $guestOnly }}" href="{{ app_url('/sign_up') }}" style="margin-top: 12px">Get started</a>
                    @guest
                        <a class="es-auth-user" href="{{ app_url('/dashboard') }}">Dashboard</a>
                    @endguest
                @else
                    <a href="{{ route('home') }}">Dashboard</a>
                @endif
            </nav>
        </div>
    </header>
</div>
