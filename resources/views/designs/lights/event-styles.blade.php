{{-- An event's page: the schedule page's own sign, and the flyer standing in its light. --}}
<style {!! nonce_attr() !!}>
    @include('designs.lights.sign-styles')
    .gk-ev-lit { display: flex; flex-direction: column; align-items: center; min-width: 0; text-align: center; }
    .gk-lights .gk-event > .gk-topline { position: relative; z-index: 1; }
    .gk-lights .gk-crumbs { color: var(--gk-ink); }
    .gk-ev-lit > p { position: relative; z-index: 1; }
    .gk-ev-lit .gk-dateline { justify-content: center; font-size: 1.1875rem; font-weight: 700; color: var(--gk-ink); }
    .gk-ev-lit .gk-subtitle { max-width: 44rem; text-wrap: balance; }
    .gk-ev-lit .gk-mast-box { height: clamp(120px, 26vh, 280px); margin-block: 1rem; }
    .gk-lights :is(.gk-event-main, .gk-event-side) { position: relative; z-index: 1; }
    {{-- the flyer: whole, lit from behind in the sign's colours --}}
    .gk-lights .gk-poster { border-radius: .625rem; box-shadow: 0 0 0 1px rgb(255 255 255 / .14), 0 0 90px -2px color-mix(in srgb, var(--l1) 60%, transparent); }
    html:not(.dark) .gk-lights .gk-poster { box-shadow: 0 0 0 1px rgb(11 15 26 / .1), 0 30px 56px -22px rgb(11 15 26 / .5), 0 0 80px -4px color-mix(in srgb, var(--l1) 55%, transparent); }
    @@media (min-width: 64rem) {
        .gk-stage.gk-lights .gk-event { grid-template-columns: minmax(0, 1fr) 27.5rem; }
        .gk-ev-lit { margin-bottom: 2.5rem; }
    }
    @@media (max-width: 47.99rem) {
        .gk-ev-lit { margin-bottom: 1.25rem; }
        .gk-ev-lit .gk-dateline { font-size: 1.0625rem; }
        .gk-ev-lit .gk-mast-box { height: clamp(100px, 22vh, 190px); margin-block: .75rem; }
    }
</style>
