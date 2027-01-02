{{-- The pages of a request (SetupRequestController): the marketing site's look, in the request's own
     language and direction, on the app's host. Private: found by a secret, so nothing on it measures a
     visit, loads anything from elsewhere or says its address to another site. --}}
@props(['title', 'state' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="same-origin">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}" sizes="32x32">
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-96.png') }}" sizes="96x96">
    @vite(['resources/css/daylight.css', 'resources/css/setup-page.css', 'resources/js/pages/daylight/common.js', 'resources/js/pages/setup.js'])
    @if ($state)
    {{-- The type and the light of a schedule's own page, which its small copy here is drawn with. --}}
    @if ($rubik = font_stylesheet_url('Rubik'))<link rel="stylesheet" href="{{ $rubik }}">@endif
    @include('partials.aurora-styles')
    @endif
    @include('partials.theme-script', ['variants' => false])
</head>
<body>
<div class="es page rich setup">
    <a class="skip" href="#main-content">{{ __('accessibility.skip_to_main') }}</a>
    <div class="nav-glass"><header class="nav"><div class="wrap"><div class="nav-in">
        <a class="brand" href="{{ marketing_url('/') }}" aria-label="Event Schedule" dir="ltr">@include('marketing.daylight.logo')<span><b>Event</b><span>Schedule</span></span></a>
        <div class="nav-end">
            <button class="icon-btn" type="button" data-theme-toggle aria-label="{{ __('messages.describe_dark') }}">
                <svg class="is-day" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.3A8.5 8.5 0 0 1 9.7 3.5a8.5 8.5 0 1 0 10.8 10.8Z"></path></svg>
                <svg class="is-night" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.2"></circle><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"></path></svg>
            </button>
        </div>
    </div></div></header></div>
    <main id="main-content" tabindex="-1">
        <section class="step-page">
            <x-daylight.squares pale tone="blue" lit="-5,2 4,1 5,4" />
            @if ($state)
            {{-- The wave behind "is live", drawn when it goes live and never otherwise. --}}
            <div class="sq pale waves" aria-hidden="true">@foreach (['5,1', '4,0', '3,1', '5,3', '2,0', '1,2', '-1,1', '6,4', '-2,3', '-4,1', '-5,3', '-6,0'] as $place)<i style="--x: {{ explode(',', $place)[0] }}; --y: {{ explode(',', $place)[1] }}; --n: {{ $loop->index }}"></i>@endforeach</div>
            @endif
            {{ $slot }}
        </section>
    </main>
</div>
</body>
</html>
