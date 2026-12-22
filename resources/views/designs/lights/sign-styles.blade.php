{{-- The lit sign (sign.blade.php) for the two pages that carry one, schedule-styles and event-styles.
     Included inside a style block, after the stage's own, with the script that lights it.
     --l1 to --l3 are the three lights; text is never one of them. An element with .hm-lit has its
     light running (resources/js/lit-sign.js); without it the letters glow by text-shadow, which is
     what a browser with no WebGL, no script or motion turned off gets. --}}
@php
    $lightsColours = \App\Services\GuestPages\LightsDesign::lights($pageDesign->role);
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/guest-lights.js']));
@endphp
    @include('designs.lights.sign-font')
    .gk-lights { --l1: {{ $lightsColours[0] }}; --l2: {{ $lightsColours[1] }}; --l3: {{ $lightsColours[2] }}; --W: min(94vw, 100rem); overflow-x: clip; }
    {{-- the light of the page is the sign's --}}
    body:has(.gk-lights) .gp-bg { display: none; }
    .gk-stage.gk-lights::before { content: none; }
    .gk-lights :is(#gp-header, .gk-ev-lit) .gk-mast { position: relative; align-self: flex-start; width: 100vw; margin-inline-start: calc(50% - 50vw); }
    .gk-mast-gl { position: absolute; inset: -14rem 0 -11rem; width: 100%; height: calc(100% + 25rem); opacity: 0; transition: opacity .6s; pointer-events: none; -webkit-mask: linear-gradient(transparent, #000 5rem, #000 62%, transparent); mask: linear-gradient(transparent, #000 5rem, #000 62%, transparent); }
    .hm-lit > .gk-mast-gl { opacity: 1; }
    .gk-mast-box { position: relative; display: flex; align-items: center; justify-content: center; width: min(88vw, 92rem); height: clamp(130px, 31vh, 330px); margin: 1.25rem auto; }
    .gk-lights :is(#gp-header, .gk-ev-lit) .gk-sign { max-width: none; font-family: "Sign", "Red Hat Display", sans-serif; font-variation-settings: 'wght' 900; font-weight: 900; font-size: min(calc(86vw / var(--n) / .68), 17vh, 11rem); text-transform: uppercase; letter-spacing: -.045em; line-height: .86; text-align: center; white-space: nowrap; color: #fff; padding-block: .24em; margin-block: -.24em; text-shadow: 0 0 .06em #fff, 0 0 .3em var(--l2), 0 0 .9em var(--l1); }
    .gk-sign span { display: block; width: max-content; margin: -.02em auto; padding: .02em .05em .02em 0; }
    .gk-lights :is(#gp-header, .gk-ev-lit) .hm-lit .gk-sign { text-shadow: none; color: transparent; background: radial-gradient(circle at var(--sx, 50%) var(--sy, 50%), #fff 0, #fff 45%, color-mix(in srgb, var(--l2) 13%, #fff) 100%); -webkit-background-clip: text; background-clip: text; }
    .gk-sign i { font-style: normal; }
    .hm-lit .gk-sign i { color: #fff; }

    {{-- by day, in one of the light page styles: ink letters, and the light is colour on the page --}}
    html:not(.dark) .gk-lights :is(#gp-header, .gk-ev-lit) .gk-sign { color: #0b0f1a; text-shadow: 0 0 .3em var(--l2), 0 0 .9em var(--l1); }
    html:not(.dark) .gk-lights :is(#gp-header, .gk-ev-lit) .hm-lit .gk-sign { color: #0b0f1a; background: none; text-shadow: none; }
    html:not(.dark) .hm-lit .gk-sign i { color: inherit; }
    @@media (max-width: 47.99rem) {
        .gk-mast-box { width: 91vw; height: clamp(110px, 25vh, 210px); }
    }
    {{-- a printer leaves the light out, and letters cut out of it would go with it. Plain ink: a
         browser that leaves the dark ground out as well darkens it by itself --}}
    @@media print {
        .gk-mast-gl { display: none; }
        .gk-mast-box { height: auto !important; }
        .gk-sign { background: none !important; color: #fff !important; text-shadow: none !important; font-size: 2.5rem !important; line-height: 1.05 !important; white-space: normal !important; }
        .gk-sign span { width: auto; }
        html:not(.dark) .gk-sign { color: #0b0f1a !important; }
    }
    @@media (prefers-reduced-motion: reduce) {
        .gk-mast-gl { transition: none; }
    }
