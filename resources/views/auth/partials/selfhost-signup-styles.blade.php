{{-- What the setup wizard adds to the sign-in pages' look (partials/auth-split-styles). --}}
@include('auth.partials.setup-more-styles')
<style {!! nonce_attr() !!}>
    #selfhost-signup [hidden] { display: none !important; }
    #selfhost-signup :is(h1, h2):focus { outline: none; }
    .auth-split-title.is-setup { font-size: clamp(1.75rem, 8vw, 2.25rem); }
    .setup-welcome { font-size: 1.0625rem; font-weight: 700; line-height: 1.625rem; color: rgb(var(--ap-ink)); }
    .setup-welcome-text { color: var(--as-quiet); line-height: 1.5rem; }
    .setup-step { margin-bottom: 1.25rem; font-size: .9375rem; color: var(--brand-blue-dark); }
    .setup-welcome-text + .setup-step { margin-top: 1.75rem; }
    {{-- Once something was refused they have been welcomed, and the button is wanted on the screen. --}}
    .is-told .setup-welcome { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .is-told .setup-welcome-text { display: none; }
    .is-told .setup-welcome-text + .setup-step { margin-top: 0; }
    .setup-step b { font-weight: 600; }
    .setup-bars { display: flex; gap: .375rem; margin-top: .5rem; }
    .setup-bars i { width: 3rem; height: .25rem; border-radius: 1rem; background: var(--as-rule); }
    .setup-bars .is-on { background: var(--brand-button-bg); }

    .setup-alert { margin-top: 1.25rem; padding: .875rem 1rem; border: 1px solid #fca5a5; border-radius: .625rem; background: #fef2f2; color: #7f1d1d; font-size: .9375rem; line-height: 1.5rem; overflow-wrap: anywhere; }
    .dark .setup-alert { border-color: rgb(248 113 113 / .4); background: rgb(127 29 29 / .25); color: #fecaca; }
    .setup-alert b:empty { display: none; }
    .setup-warning { display: flex; gap: .5rem; margin-bottom: 1rem; padding: .75rem; border: 1px solid #fcd34d; border-radius: .625rem; background: #fffbeb; color: #78350f; font-size: .875rem; line-height: 1.375rem; }
    .dark .setup-warning { border-color: #b45309; background: rgb(120 53 15 / .2); color: #fde68a; }
    .setup-warning a { text-decoration: underline; font-weight: 500; }

    #connect-database:disabled { opacity: .5; cursor: not-allowed; }
    .setup-more-fields { display: grid; grid-template-columns: minmax(0, 1fr) 6rem; gap: .75rem; margin-top: .5rem; }

    .setup-tick { width: 1.375rem; height: 1.375rem; flex: none; margin-top: .0625rem; border-color: var(--as-line); border-radius: .375rem; color: var(--brand-button-bg); background-color: var(--as-ground); }
    .setup-tick:checked { background-color: currentColor; }
    .setup-tick-label { font-size: .9375rem; line-height: 1.5rem; color: var(--as-quiet); }
    .setup-tick-label a { color: rgb(var(--ap-ink)); text-decoration: underline; text-underline-offset: 3px; }
    .setup-quiet { display: inline-flex; align-items: center; min-height: 2.75rem; margin-top: .5rem; font-size: .9375rem; font-weight: 600; color: var(--brand-blue-dark); border-radius: .25rem; }
    .setup-alert .setup-quiet { margin-top: 0; color: inherit; text-decoration: underline; text-underline-offset: 3px; }
    .setup-alert a { font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
    .setup-quiet:hover { text-decoration: underline; }
    #selfhost-signup .setup-help { margin-top: .5rem; font-size: .875rem; line-height: 1.375rem; color: var(--as-quiet); }
    .setup-how { white-space: nowrap; font-weight: 600; color: var(--brand-blue-dark); border-radius: .25rem; }
    .setup-how:hover { text-decoration: underline; }
    {{-- The one that is wrong has the cursor, so it keeps its colour under the ring until it is edited. --}}
    #selfhost-signup input[aria-invalid="true"] { border-color: var(--as-bad); }
    :is(#password-help, #email-help) { color: var(--as-quiet); }

    .setup-progress { height: .625rem; margin-top: 2rem; border-radius: 1rem; background: var(--as-rule); overflow: hidden; }
    .setup-progress i { display: block; width: 0; height: 100%; border-radius: inherit; background: var(--brand-button-bg); transition: width .4s; animation: setup-pulse 2s ease-in-out infinite; }
    @keyframes setup-pulse { 50% { opacity: .55; } }
    .setup-progress-line { display: flex; justify-content: space-between; gap: 1rem; margin-top: .625rem; font-size: .9375rem; color: var(--as-quiet); }
    @media (prefers-reduced-motion: reduce) { .setup-progress i { transition: none; animation: none; } }
</style>
