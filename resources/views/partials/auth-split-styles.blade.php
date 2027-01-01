{{--
    The sign-in pages in two halves (the 2026-12 redesign): the form on white, a blue panel beside
    it (partials/auth-split-panel), and no card. Included by layouts/auth for a page that has a top bar (log in, the
    hosted sign-up, forgot password and the pages that ask for a password or a code); a schedule's own mail pages and the selfhost install form
    keep the card. Plain CSS after the app's stylesheet, so a tie goes to this file and no build
    has to know its classes. The panel says nothing, so below 60rem, where it could only stand
    under the form, it is not drawn at all.
--}}
<style {!! nonce_attr() !!}>
    .auth-split { --as-ground: #ffffff; --as-line: #868fa1; --as-rule: #d9dee7; --as-quiet: #4b5263; --as-bad: #b3261e; --as-hover: #f2f5fb; display: flex; min-height: 100vh; min-height: 100dvh; background: var(--as-ground); }
    .dark .auth-split { --as-ground: rgb(var(--ap-surface)); --as-line: #757d8f; --as-rule: rgb(var(--ap-border-strong)); --as-quiet: rgb(var(--ap-ink-2)); --as-bad: #f87171; --as-hover: rgb(255 255 255 / .06); }
    {{-- clip: the code step's transparent input is wider than its boxes (see .code-input), and
         without it a phone scrolls sideways. --}}
    .auth-split-side { flex: 1 1 27.5rem; min-width: 0; overflow-x: clip; display: flex; flex-direction: column; align-items: center; gap: 2.5rem; padding: 1.75rem 1.5rem; }
    .auth-split-side > * { width: 100%; max-width: 25rem; }
    .auth-split-panel { display: none; overflow: hidden; }
    .auth-split-panel svg { position: absolute; inset: 0; width: 100%; height: 100%; -webkit-mask-image: linear-gradient(to right, rgb(0 0 0 / .15), #000 45%); mask-image: linear-gradient(to right, rgb(0 0 0 / .15), #000 45%); }
    [dir="rtl"] .auth-split-panel svg { transform: scaleX(-1); }
    .dark .auth-split-panel svg { opacity: .7; }
    @media (min-width: 60rem) {
        .auth-split-panel { display: block; position: relative; flex: 2.2 1 32.5rem; background: linear-gradient(155deg, #3a6cf4 0%, #2456e6 48%, #1a44c2 100%); }
        .dark .auth-split-panel { background: linear-gradient(155deg, #2650c4 0%, #1b3f9f 48%, #132c72 100%); }
    }

    .auth-split-bar { display: flex; align-items: center; justify-content: space-between; gap: 1rem; min-height: 2.75rem; }
    {{-- The light logo carries the dark one's empty roundel; this lines its letters up with the column. --}}
    .auth-split-bar img { height: 2rem; width: auto; }
    html[dir="ltr"]:not(.dark) .auth-split-bar img { margin-inline-start: -.3125rem; }
    .auth-split-switch { display: flex; align-items: center; gap: .5rem; font-size: .9375rem; color: var(--as-quiet); }
    .auth-split-switch :is(a, button) { padding-block: .6875rem; font-weight: 600; white-space: nowrap; color: var(--brand-blue); border-radius: .25rem; }
    .auth-split-switch .is-question { text-align: end; }
    .auth-split-switch :is(a, button):hover { text-decoration: underline; }
    @media (max-width: 35rem) { .auth-split-switch .is-question { display: none; } }

    .auth-split-body { margin-block: auto; }
    .auth-split-title { font-size: clamp(2.25rem, 10vw, 3rem); font-weight: 800; line-height: 1.08; letter-spacing: -.028em; word-spacing: .04em; color: rgb(var(--ap-ink)); text-wrap: balance; overflow-wrap: break-word; }
    {{-- A sentence, or one long word in some languages. --}}
    .auth-split-title.is-long { font-size: clamp(1.75rem, 8vw, 2.25rem); }
    [dir="rtl"] .auth-split-title { letter-spacing: 0; }
    .auth-split-lead { margin-top: .75rem; font-size: 1.0625rem; line-height: 1.625rem; color: var(--as-quiet); text-wrap: pretty; }

    .auth-split-body label { font-size: .9375rem; }
    .auth-split-body :is(input[type="email"], input[type="text"]:not(.code-input), input[type="password"]) { height: 3.25rem; margin-top: .5rem; padding-inline: 1rem; border: 1px solid var(--as-line); border-radius: .625rem; background: var(--as-ground); box-shadow: none; font-size: 1rem; }
    .auth-split-body input[readonly] { background: var(--as-hover); }
    .auth-split-body [data-password-toggle] { color: var(--as-quiet); }
    .auth-split-body :is(input[type="email"], input[type="text"]:not(.code-input), input[type="password"]):focus { border-color: var(--brand-blue); box-shadow: 0 0 0 3px var(--ap-focus-ring); outline: none; }
    .auth-split-body input[aria-invalid="true"]:not(:focus) { border-color: var(--as-bad); }

    .auth-split-body [data-social-login] { position: relative; min-height: 3.25rem; border: 1px solid var(--as-line); border-radius: .625rem; background: var(--as-ground); color: rgb(var(--ap-ink)); font-size: 1rem; }
    .auth-split-body [data-social-login]:hover { background: var(--as-hover); }
    .auth-split-body [data-social-login] > span { position: absolute; top: -.75rem; inset-inline-end: .875rem; border-radius: .375rem; background: #e4ecff; color: #1a44c2; font-weight: 600; }
    .auth-split-body :is(#signup-code-hint, #password-help, #code-help-note, #code-resend-row > span) { color: var(--as-quiet); }
    .auth-split-pass { display: grid; grid-template-columns: minmax(0, 1fr) auto; column-gap: 1rem; align-items: baseline; }
    .auth-split-pass .is-field { grid-column: 1 / -1; grid-row: 2; }
    .auth-split-pass .is-link { grid-column: 2; grid-row: 1; margin-block: -.75rem -.5rem; padding-block: .75rem .5rem; font-size: .9375rem; font-weight: 500; color: var(--brand-blue); }
    .auth-split-pass .is-link:hover { text-decoration: underline; }
    .auth-split-or { display: flex; align-items: center; gap: 1rem; margin-block: 1.5rem; font-size: .875rem; color: var(--as-quiet); }
    .auth-split-or::before, .auth-split-or::after { content: ''; flex: 1; height: 1px; background: var(--as-rule); }

    .auth-split-go { display: inline-flex; width: 100%; min-height: 3.25rem; align-items: center; justify-content: center; gap: .625rem; padding: .75rem 1rem; border: 0; border-radius: .625rem; background: var(--brand-button-bg); color: #ffffff; font-size: 1rem; font-weight: 600; transition: background .2s; }
    .auth-split-go:hover { background: var(--brand-button-bg-hover); }
    .auth-split-go[aria-busy="true"] { opacity: .65; cursor: wait; }
    .auth-split :is(a, button):focus-visible { outline: 3px solid #7fa2f7; outline-offset: 2px; }

    .auth-split-terms { margin-top: 1.5rem; font-size: .875rem; line-height: 1.375rem; color: var(--as-quiet); text-wrap: balance; }
    .auth-split-terms a { white-space: nowrap; color: rgb(var(--ap-ink)); text-decoration: underline; text-underline-offset: 3px; }
    .auth-split-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 0 1.25rem; min-height: 2.75rem; font-size: .875rem; color: var(--as-quiet); }
    .auth-split-foot :is(a, button) { padding-block: .75rem; }
    .auth-split-foot :is(a, button):hover { color: rgb(var(--ap-ink)); text-decoration: underline; }
</style>
