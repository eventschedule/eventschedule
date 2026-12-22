{{--
    The homepage (2026-12-22): your name in lights. The visitor's name is lit up as a sign on the page
    it makes, and that name and its light run through everything below: what their tickets cost
    to sell, the film, what it does, a place among real events, the prices. What they typed and picked rides the sign-up links (?schedule=,
    ?look=) and is what their first schedule starts as (RegisteredUserController::create(),
    NewSchedulePage).

    What is shown is App\View\Marketing\HomePage, the behaviour resources/js/pages/homepage.js, the
    styles partials/home-styles. With no script, or with motion off, every section stands finished.

    The HTML is one anonymous copy kept at the edge (docs/CACHING.md): nothing here may depend on
    who is asking.

    TWO HOMEPAGES (from 2026-12-22, HeroExperiment::PAIR_ROUND): while the test runs this document
    holds the page before this one too (partials/home-classic), and the picker, in the head, says which
    of them the browser builds. The other stays in a template element: not drawn, not run, no pictures
    fetched, its ids and styles in nobody's way. The old page waits in one of its own, so a crawler and
    a visitor with no script have this page alone. For this page the opening tag is written by
    $hmGate, only for a visitor given the old one; a closing tag with nothing open is ignored.
--}}
@php
    $hmBoth = $hero['both'];
    // Ended on the old page: it is printed alone.
    $hmOldAlone = ! $hmBoth && $hero['page'] === \App\Services\Marketing\HeroExperiment::PAGE_FULL;
    $hmGate = $hmBoth ? '<script '.nonce_attr().'>if (window.esHome === \'full\') { document.write(\'<template>\'); }</script>' : '';
    $hmGateEnd = $hmBoth ? '</template>' : '';
    $home = \App\View\Marketing\HomePage::load($discoverEvents);
    $hmIsland = $home['island'];
    // Outlook only where this install can sync with it.
    $hmCalendars = outlook_sync_enabled() ? 'Google Calendar, Outlook or CalDAV' : 'Google Calendar or CalDAV';
    $hmControls = route('discovery.controls');
    // The fee comparison is in dollars on every install; our own prices go through plan_price().
    $hmUsd = fn (int $amount) => '$'.number_format($amount);
    $hmArrow = '<svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10h13M11 4.5 16.5 10 11 15.5"/></svg>';
    $hmQr = 'M0 0h9v9H0V0zm2 2v5h5V2H2zm1 1h3v3H3V3zm17-3h9v9h-9V0zm2 2v5h5V2h-5zm1 1h3v3h-3V3zM0 20h9v9H0v-9zm2 2v5h5v-5H2zm1 1h3v3H3v-3zM12 0h2v2h-2V0zm3 0h2v4h-2V0zm-3 4h2v3h-2V4zm3 3h4v2h-4V7zm-3 3h3v2h-3v-2zm5 0h2v3h-2v-3zm7 1h2v2h-2v-2zm3-1h2v4h-2v-4zM0 12h2v2H0v-2zm3 0h4v2H3v-2zm5 1h2v4H8v-4zm3 3h2v2h-2v-2zm3-2h3v2h-3v-2zm5 1h2v3h-2v-3zm3 1h4v2h-4v-2zm5 1h2v2h-2v-2zm-15 4h4v2h-4v-2zm5 1h2v2h-2v-2zm3-2h2v4h-2v-4zm3 2h4v2h-4v-2zm-7 3h2v4h-2v-4zm-3 1h2v3h-2v-3zm8 0h3v2h-3v-2zm5-1h2v4h-2v-4z';
@endphp
<x-marketing-layout>
    {{-- The search result is its own pair of strings and does NOT follow the headline test. For four
         days in 2026-10 it did, and search clicks fell (HeroExperimentTest holds it). --}}
    <x-slot name="title">{{ __('marketing.home_title') }}</x-slot>
    <x-slot name="description">{{ __('marketing.home_description') }}</x-slot>
    <x-slot name="breadcrumbTitle">Home</x-slot>
    <x-slot name="structuredData">
        @include('marketing.partials.home-structured-data', ['faqs' => $home['faqs']])
    </x-slot>
    <x-slot name="preload">
        @include('marketing.partials.hp-head')
    </x-slot>
    <x-slot name="headMeta">
        {{-- Motion gate: hidden pre-reveal states apply only with this class, so a visitor without script or
             with motion off, and a crawler, always sees everything. --}}
        <script {!! nonce_attr() !!}>
            if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                document.documentElement.classList.add('es-anim');
            }
        </script>
        @include('marketing.partials.home-hero-picker')
        @unless ($hmOldAlone)
            {!! $hmGate !!}
            @include('marketing.partials.home-styles')
            {!! $hmGateEnd !!}
        @endunless
    </x-slot>

    <div id="hp">
    @if ($hmBoth || $hmOldAlone)
        {{-- The old page's way in had other words in the header, which is above this and already built. --}}
        <script {!! nonce_attr() !!}>
            if (@json($hmOldAlone) || window.esHome === 'full') {
                document.querySelectorAll('header [data-head-start]').forEach(function (label) { label.textContent = 'Get Started'; });
            }
        </script>
    @endif

    @unless ($hmOldAlone)
    {!! $hmGate !!}
    @include('marketing.partials.hp-kit')
    <script {!! nonce_attr() !!}>
    {{-- On a phone the cookie question covers the box for a name and the way to sign up, so there it is asked once the page is moved (home-styles). Nothing optional is set until it is answered. --}}
    (function (root) {
        root.classList.add('hm-first-look');
        window.addEventListener('scroll', function moved() {
            if (window.scrollY > 40 && !document.querySelector('[data-hm].is-reading') && !document.querySelector('.hm input:focus')) {
                window.removeEventListener('scroll', moved);
                root.classList.remove('hm-first-look');
            }
        }, { passive: true });
    })(document.documentElement);
    </script>

    <div class="hm" data-hm>
        @include('marketing.partials.home-sign')
        @include('marketing.partials.home-page')
        @include('marketing.partials.home-room')
        @include('marketing.partials.home-film')
        @include('marketing.partials.home-features')
        @include('marketing.partials.home-street')
        @include('marketing.partials.home-quotes')
        @include('marketing.partials.home-poster')
        @include('marketing.partials.home-prices')
        @include('marketing.partials.home-close')
        {{-- A flyer held over the page, anywhere: homepage/flyer.js. --}}
        <div class="hm-over" data-hm-over hidden aria-hidden="true"><b>Let go.</b></div>
    </div>

    <script {!! nonce_attr() !!}>
        window.HomePage = @json($hmIsland);
        window.HomeDiscoveryControls = @json($hmControls);
    </script>
    @vite(['resources/js/pages/homepage.js'])
    {!! $hmGateEnd !!}
    @endunless

    @if ($hmBoth)
        <template id="home-classic">
            @include('marketing.partials.home-classic', ['classicCopy' => $hero['variants'][array_search(\App\Services\Marketing\HeroExperiment::PAGE_FULL, $hero['pages'], true)]])
        </template>
        <script {!! nonce_attr() !!}>
            (function (old) {
                if (window.esHome === 'full') {
                    old.replaceWith(old.content);
                }
            })(document.getElementById('home-classic'));
        </script>
    @elseif ($hmOldAlone)
        @include('marketing.partials.home-classic', ['classicCopy' => $hero['default']])
    @endif
    </div>
</x-marketing-layout>
