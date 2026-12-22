{{-- A schedule's page: the name as a lit sign (sign-styles), the next events as posters. --}}
<style {!! nonce_attr() !!}>
    @include('designs.lights.sign-styles')
    .gk-lights #gp-header { position: relative; }
    .gk-lights .gk-head-body { padding-top: 0; }
    {{-- the name starts the page, and what can be done stands at the end of its line --}}
    .gk-lights #gp-header .gk-head-wrap .gk-head-wrap { display: flex; flex-direction: column; align-items: stretch; gap: 0; }
    .gk-lights #gp-header .gk-mast { width: 100%; margin: 0; }
    .gk-lights #gp-header .gk-mast-gl { right: auto; left: calc(50% - 50vw); width: 100vw; }
    .gk-lights #gp-header .gk-mast-box { justify-content: flex-start; width: 100%; max-width: 44rem; height: clamp(104px, 15vh, 148px); margin: 1.5rem 0 1rem; }
    .gk-lights #gp-header .gk-sign { font-size: min(calc(78vw / var(--n) / .68), 13vh, 7rem); text-align: start; }
    .gk-lights #gp-header .gk-sign span { margin-inline: 0; }
    .gk-lights #gp-header .gk-head-logo { order: 1; align-self: flex-start; width: 4.5rem; height: 4.5rem; margin: .5rem 0 0; border-radius: 1.125rem; box-shadow: 0 0 0 2px rgb(255 255 255 / .8), 0 0 50px 4px color-mix(in srgb, var(--l1) 60%, transparent); }
    .gk-lights #gp-header .gk-head-name { order: 2; margin-block: 0; }
    .gk-lights #gp-header .gk-head-tagline { order: 3; max-width: 40rem; margin: 0; font-size: 1.25rem; line-height: 1.45; color: var(--gk-stage-ink-2, #e6ebf5); text-wrap: pretty; }
    .gk-lights #gp-header .gk-head-facts { order: 4; margin: .5rem 0 0; }
    .gk-lights #gp-header .gk-head-social { order: 5; margin: 1.25rem 0 0; }
    .gk-lights #gp-header .gk-head-actions { order: 6; align-self: flex-start; display: flex; flex-wrap: wrap; margin: 1.25rem 0 0; }
    .gk-lights #gp-header .gk-head-more-actions { order: 7; margin-top: .75rem; }
    .gk-lights #gp-header :is(.gk-posters, .gk-dark-house) { order: 8; }
    .gk-lights #gp-header .gk-head-about { order: 9; width: 100%; max-width: 44rem; margin: 3rem 0 0; }
    .gk-lights #gp-header .gk-head-tools { order: 10; width: 100%; margin-top: 3rem; }
    .gk-lights:has(.is-whole-bill) #gp-header { padding-bottom: 3.5rem; }
    .gk-lights:has(.is-whole-bill) :is(.gk-head-tools, .gk-tools-band, #gp-calendar) { display: none; }

    {{-- everything else stands in front of the light --}}
    .gk-lights #gp-header :is(.gk-came-from, .gk-head-logo, .gk-head-tagline, .gk-head-actions, .gk-head-more-actions, .gk-head-facts, .gk-head-social, .gk-posters, .gk-dark-house, .gk-head-about) { position: relative; z-index: 1; }
    html:not(.dark) .gk-lights #gp-header .gk-head-logo { box-shadow: 0 0 0 3px #fff, 0 16px 44px -8px color-mix(in srgb, var(--l1) 70%, #0b0f1a); }

    @include('designs.lights.poster-styles')
    html:not(.dark) .gk-posters { --po-ink: #0b0f1a; --po-3: #3a4356; --po-when: color-mix(in srgb, var(--l1) 32%, #0d1220); --po-pic: #fff; --po-ring: rgb(11 15 26 / .1); --po-glow: 0 24px 46px -20px rgb(11 15 26 / .5), 0 0 60px -6px color-mix(in srgb, var(--l1) 50%, transparent); --po-up: 0 34px 60px -22px rgb(11 15 26 / .55), 0 0 80px 0 color-mix(in srgb, var(--l2) 60%, transparent); --po-book: linear-gradient(160deg, color-mix(in srgb, var(--l1) 34%, #fff), color-mix(in srgb, var(--l1) 9%, #fff)); --po-slot: rgb(255 255 255 / .72); }
    .gk-lights { --W: min(100vw - 4rem, 60rem); }
    .gk-lights #gp-header .gk-posters { justify-content: flex-start; column-gap: 2rem; width: 100%; margin: 2.75rem 0 0; }
    {{-- more than one row of them: three posters to a row --}}
    .gk-lights .gk-posters:not(.is-row, .is-solo) { --H: calc((var(--W) - 4.25rem) / 2.25); }
    @@media (min-width: 64rem) {
        .gk-lights #gp-header .gk-head-wrap .gk-head-wrap { display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "logo logo" "name social" "tag acts" "facts more" "bill bill" "about about" "tools tools"; column-gap: 2.5rem; }
        .gk-lights #gp-header .gk-head-wrap .gk-head-wrap > * { grid-column: 1 / -1; }
        .gk-lights #gp-header .gk-head-wrap .gk-head-logo { grid-area: logo; }
        .gk-lights #gp-header .gk-head-wrap .gk-head-name { grid-area: name; }
        {{-- the name has a column of its own here, and its light still runs from edge to edge --}}
        .gk-lights #gp-header .gk-mast-gl { inset-inline: calc((60rem - 100vw) / 2) auto; }
        .gk-lights .is-solo .gk-poster-pic { max-width: calc(100% - 24rem); }
        .gk-lights #gp-header .gk-head-wrap .gk-head-tagline { grid-area: tag; }
        .gk-lights #gp-header .gk-head-wrap .gk-head-facts { grid-area: facts; }
        .gk-lights #gp-header .gk-head-wrap .gk-head-social { grid-area: social; align-self: end; justify-content: flex-end; margin: 0 0 1rem; }
        .gk-lights #gp-header .gk-head-wrap .gk-head-actions { grid-area: acts; align-self: end; justify-content: flex-end; margin: 0; }
        .gk-lights #gp-header .gk-head-wrap .gk-head-more-actions { grid-area: more; justify-content: flex-end; }
        .gk-lights #gp-header .gk-head-wrap :is(.gk-posters, .gk-dark-house) { grid-area: bill; }
    }
    {{-- nothing on yet --}}
    .gk-dark-house { display: flex; flex-direction: column; align-items: flex-start; gap: 1.5rem; margin: 3.5rem 0 1rem; }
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
