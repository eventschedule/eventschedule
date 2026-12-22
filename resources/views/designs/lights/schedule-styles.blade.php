{{-- A schedule's page: the name as a lit sign (sign-styles), the next events as posters. --}}
<style {!! nonce_attr() !!}>
    @include('designs.lights.sign-styles')
    .gk-lights #gp-header { position: relative; }
    .gk-lights .gk-head-body { padding-top: 0; }
    .gk-lights #gp-header .gk-head-wrap .gk-head-wrap { display: flex; flex-direction: column; align-items: center; gap: 0; text-align: center; }
    .gk-lights #gp-header .gk-head-logo { order: 1; width: 5rem; height: 5rem; margin: 0; border-radius: 1.25rem; box-shadow: 0 0 0 2px rgb(255 255 255 / .8), 0 0 50px 4px color-mix(in srgb, var(--l1) 60%, transparent); }
    .gk-lights #gp-header .gk-head-name { order: 2; margin-block: 0; }
    .gk-lights #gp-header .gk-head-tagline { order: 3; max-width: 44rem; margin: 0; font-size: 1.25rem; line-height: 1.45; color: var(--gk-stage-ink-2, #e6ebf5); text-wrap: balance; }
    .gk-lights #gp-header .gk-head-actions { order: 4; align-self: center; display: flex; flex-wrap: wrap; justify-content: center; margin: 1.5rem 0 0; }
    .gk-lights #gp-header .gk-head-more-actions { order: 5; justify-content: center; margin-top: .75rem; }
    .gk-lights #gp-header .gk-head-facts { order: 6; align-self: center; justify-content: center; margin: 1.25rem 0 0; }
    .gk-lights #gp-header .gk-head-social { order: 7; align-self: center; justify-content: center; margin: 1.25rem 0 0; }
    .gk-lights #gp-header :is(.gk-posters, .gk-dark-house) { order: 8; }
    .gk-lights #gp-header .gk-head-about { order: 9; width: 100%; max-width: 44rem; margin: 3rem auto 0; text-align: start; }
    .gk-lights #gp-header .gk-head-tools { order: 10; width: 100%; margin-top: 3rem; }
    .gk-lights:has(.is-whole-bill) #gp-header { padding-bottom: 3.5rem; }
    .gk-lights:has(.is-whole-bill) :is(.gk-head-tools, .gk-tools-band, #gp-calendar) { display: none; }

    {{-- everything else stands in front of the light --}}
    .gk-lights #gp-header :is(.gk-came-from, .gk-head-logo, .gk-head-tagline, .gk-head-actions, .gk-head-more-actions, .gk-head-facts, .gk-head-social, .gk-posters, .gk-dark-house, .gk-head-about) { position: relative; z-index: 1; }
    html:not(.dark) .gk-lights #gp-header .gk-head-logo { box-shadow: 0 0 0 3px #fff, 0 16px 44px -8px color-mix(in srgb, var(--l1) 70%, #0b0f1a); }

    @include('designs.lights.poster-styles')
    html:not(.dark) .gk-posters { --po-ink: #0b0f1a; --po-2: #262e3f; --po-3: #3a4356; --po-when: color-mix(in srgb, var(--l1) 32%, #0d1220); --po-pic: #fff; --po-ring: rgb(11 15 26 / .1); --po-glow: 0 24px 46px -20px rgb(11 15 26 / .5), 0 0 60px -6px color-mix(in srgb, var(--l1) 50%, transparent); --po-up: 0 34px 60px -22px rgb(11 15 26 / .55), 0 0 80px 0 color-mix(in srgb, var(--l2) 60%, transparent); --po-book: linear-gradient(160deg, color-mix(in srgb, var(--l1) 34%, #fff), color-mix(in srgb, var(--l1) 9%, #fff)); --po-slot: rgb(255 255 255 / .72); }
    .gk-lights #gp-header .gk-posters { align-self: flex-start; width: min(94vw, 100rem); margin: 3rem 0 0; margin-inline-start: calc(50% - min(47vw, 50rem)); }
    {{-- nothing on yet --}}
    .gk-dark-house { display: flex; flex-direction: column; align-items: center; gap: 1.5rem; margin: 3.5rem 0 1rem; }
    .gk-dark-house p { max-width: 24ch; margin: 0; font-size: clamp(1.5rem, 1.1rem + 1.6vw, 2.25rem); font-weight: 700; line-height: 1.2; letter-spacing: -.02em; color: var(--gk-stage-ink-2, #e6ebf5); text-wrap: balance; }

    {{-- a fourth would stand on a line of its own, and the list has it --}}
    @@media (max-width: 63.99rem) {
        .gk-posters:not(.is-whole-bill) .gk-poster:nth-child(4):last-child:not(.is-booking) { display: none; }
    }
    @@media (max-width: 47.99rem) {
        .gk-lights #gp-header .gk-head-tagline { font-size: 1.125rem; }
        .gk-lights #gp-header .gk-head-actions { width: 100%; }
        {{-- the first at the width of the page, the rest two by two --}}
        .gk-lights #gp-header .gk-posters { width: 100%; margin: 2.25rem 0 0; }
    }
</style>
