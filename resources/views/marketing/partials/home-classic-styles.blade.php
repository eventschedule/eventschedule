{{-- The styles of the homepage before 2026-12-22 (home-classic), as they were. They go with it when the
     test ends. --}}
<style {!! nonce_attr() !!}>
    {{-- ==============================================================
       The homepage. One show, told in the film's three verbs (the
       headline names the two that make money, promote and sell, and
       the acts below tell all three): the hero stands
       between two walls of real posters, the features are that show's
       three acts (plan, promote, sell), and the page goes dark for the
       night of the show itself.

       Every class here is the page's own (hp-*) or is restated
       under #hp, and all of it is drawn with the page's own tokens,
       so nothing leaks into the shared chrome. The
       shared es-* motion system (marketing.css, marketing-home.js)
       still drives the entrances.
       ============================================================== --}}

    #hp {
        --hp-bg: #f4f6fb;
        --hp-bg-2: #ffffff;
        --hp-bg-3: #e9edf6;
        --hp-ink: #0a1020;
        --hp-ink-2: #36405a;
        --hp-ink-3: #56617c;
        --hp-line: rgba(10, 16, 32, 0.1);
        --hp-line-2: rgba(10, 16, 32, 0.17);
        --hp-blue: #2f66ea;
        --hp-soft: #4767b0;
        --hp-glow: rgba(78, 129, 250, 0.22);
        --hp-card-shadow: 0 1px 2px rgba(10, 16, 32, 0.05), 0 18px 40px -22px rgba(10, 16, 32, 0.28);
        --hp-pop-shadow: 0 2px 4px rgba(10, 16, 32, 0.06), 0 28px 60px -24px rgba(10, 16, 32, 0.4);
        --hp-display: 'Red Hat Display', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        --hp-mono: ui-monospace, 'SF Mono', SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
        position: relative;
        background: var(--hp-bg);
        color: var(--hp-ink);
        font-family: var(--hp-display);
        font-size: 1.0625rem;
        line-height: 1.6;
    }
    .dark #hp {
        --hp-bg: #070a14;
        --hp-bg-2: #0e1424;
        --hp-bg-3: #0a0f1c;
        --hp-ink: #eef2ff;
        --hp-ink-2: #c5cde2;
        --hp-ink-3: #97a3c0;
        --hp-line: rgba(255, 255, 255, 0.09);
        --hp-line-2: rgba(255, 255, 255, 0.17);
        --hp-blue: #8db0ff;
        --hp-soft: #9fb4e6;
        --hp-glow: rgba(78, 129, 250, 0.34);
        --hp-card-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05), 0 24px 50px -26px rgba(0, 0, 0, 0.9);
        --hp-pop-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.07), 0 30px 70px -24px rgba(0, 0, 0, 0.95);
    }

    {{-- The bar above takes the page's ground, so the hero starts at the top of the window. --}}
    body > header.sticky {
        background-color: rgba(244, 246, 251, 0.9);
        border-bottom-color: rgba(10, 16, 32, 0.08);
    }
    .dark body > header.sticky {
        background-color: rgba(7, 10, 20, 0.88);
        border-bottom-color: rgba(255, 255, 255, 0.08);
    }

    #hp ::selection { background: rgba(78, 129, 250, 0.32); }
    #hp a:focus-visible,
    #hp summary:focus-visible,
    #hp button:focus-visible {
        outline: 3px solid var(--hp-blue);
        outline-offset: 3px;
        border-radius: 0.5rem;
    }

    .hp-wrap { width: min(100% - 2.5rem, 76rem); margin-inline: auto; }
    {{-- An act hangs its tile in the margin where the window has one, so its text starts on
       the same line as every other section's. --}}
    @media (min-width: 99rem) {
        .hp-wrap.is-hung {
            width: auto;
            margin-inline-start: calc((100% - 76rem) / 2 - var(--hp-tile, 6.25rem) - 4rem);
            margin-inline-end: calc((100% - 76rem) / 2);
        }
        .hp-wrap.is-hung .hp-vrow,
        .hp-wrap.is-hung .hp-run,
        .hp-wrap.is-hung .hp-beat { column-gap: 4rem; }
        .hp-wrap.is-hung .hp-run::before,
        html.es-anim .hp-wrap.is-hung .hp-run::after { inset-inline-start: calc(var(--hp-tile) / 2); }
    }
    {{-- About a fifth less than the house kit's: this page is the longest on the site. --}}
    .hp-sec { position: relative; padding-block: clamp(3.75rem, 7vw, 6.75rem); }
    #hp section[id] { scroll-margin-top: 4.5rem; }
    .hp-alt { background: var(--hp-bg-2); }
    .dark .hp-alt { background: var(--hp-bg-3); }

    {{-- Type. One family; the display voice is the same file at a heavier cut. --}}
    .hp-h1,
    .hp-h2,
    .hp-h3,
    .hp-num {
        font-weight: 700;
        letter-spacing: -0.04em;
        text-wrap: balance;
    }
    .hp-h1 {
        font-variation-settings: 'wght' 840;
        font-size: clamp(2.45rem, 10.4vw, 4.25rem);
        line-height: 1.02;
    }
    .hp-h2 {
        font-variation-settings: 'wght' 820;
        font-size: clamp(2rem, 3.1vw + 0.9rem, 3.6rem);
        line-height: 1.04;
    }
    .hp-h3 {
        font-variation-settings: 'wght' 790;
        font-size: clamp(1.6rem, 1.4vw + 1.05rem, 2.25rem);
        line-height: 1.08;
        letter-spacing: -0.035em;
    }
    .hp-lead {
        font-size: clamp(1.1rem, 0.5vw + 1rem, 1.3rem);
        line-height: 1.55;
        color: var(--hp-ink-2);
        text-wrap: pretty;
    }
    .hp-kicker {
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        font-family: var(--hp-mono);
        font-size: 0.78rem;
        font-weight: 700; font-variation-settings: 'wght' 600;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: var(--hp-ink-3);
    }
    .hp-kicker::before {
        content: "";
        width: 0.5rem;
        height: 0.5rem;
        border-radius: 0.15rem;
        background: linear-gradient(135deg, #4e81fa, #22d3ee);
    }
    .hp-ink-grad {
        background: linear-gradient(100deg, #2f66ea 0%, #0b8fd8 55%, #0aa5c4 100%);
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        padding-inline-end: 0.06em;
    }
    .dark .hp-ink-grad { background-image: linear-gradient(100deg, #7da5ff 0%, #38bdf8 55%, #5eead4 100%); }
    {{-- The gradient is for the page's big moments (the headline, the three verbs, the night, the
       figures, the last panel). A heading's second sentence is the same ink, quieter. --}}
    .hp-soft { color: var(--hp-soft); }

    .hp-head { max-width: 46rem; }
    .hp-head.is-center { margin-inline: auto; text-align: center; }
    #open-source > .hp-wrap > .hp-head { max-width: 62rem; }
    #open-source > .hp-wrap > .hp-head .hp-lead { max-width: 46rem; margin-inline: auto; }
    .hp-head .hp-h2 { margin-top: 1rem; }
    .hp-head .hp-lead { margin-top: 1.1rem; }

    {{-- Buttons and links --}}
    .hp-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.6rem;
        min-height: 3.6rem;
        padding: 0 1.7rem;
        border-radius: 1rem;
        font-size: 1.0625rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        white-space: nowrap;
        transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease, border-color 0.2s ease;
    }
    .hp-btn svg { width: 1.15rem; height: 1.15rem; transition: transform 0.2s ease; }
    .hp-btn:hover svg { transform: translateX(3px); }
    [dir="rtl"] #hp .hp-btn svg,
    [dir="rtl"] #hp .hp-more svg { transform: scaleX(-1); }
    .hp-btn-primary {
        color: #fff;
        background: linear-gradient(100deg, #2b5fe3, #2f6fe9);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.28), 0 14px 34px -12px rgba(47, 102, 234, 0.75), 0 0 0 1px rgba(47, 102, 234, 0.5);
    }
    .hp-btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.28), 0 22px 44px -14px rgba(47, 102, 234, 0.9), 0 0 0 1px rgba(47, 102, 234, 0.6), 0 0 44px -6px rgba(34, 211, 238, 0.55);
    }
    .hp-btn-ghost {
        color: var(--hp-ink);
        background: var(--hp-bg-2);
        border: 1px solid var(--hp-line-2);
        box-shadow: var(--hp-card-shadow);
    }
    .hp-btn-ghost:hover { transform: translateY(-2px); border-color: var(--hp-blue); }
    .hp-more {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        min-height: 1.75rem;
        font-weight: 700;
        color: var(--hp-blue);
        transition: gap 0.2s ease;
    }
    .hp-more:hover { gap: 0.6rem; }
    .hp-more svg { width: 1rem; height: 1rem; }
    .hp-inline {
        font-weight: 700;
        color: var(--hp-blue);
        text-decoration: underline;
        text-decoration-thickness: 1px;
        text-underline-offset: 0.2em;
    }

    .hp-ico {
        display: inline-flex;
        flex: none;
        align-items: center;
        justify-content: center;
        width: 2.75rem;
        height: 2.75rem;
        border-radius: 0.85rem;
    }
    .hp-ico svg { width: 1.45rem; height: 1.45rem; }

    {{-- ---------------------------------------------------------------
       1. Hero: the headline between two walls of real posters
       --------------------------------------------------------------- --}}

    #hp .hp-hero {
        --hp-col: 40rem;
        position: relative;
        isolation: isolate;
        overflow: hidden;
        overflow: clip;
        padding-top: clamp(2.75rem, 7vh, 5.25rem);
    }
    @media (min-width: 1024px) {
        #hp .hp-hero { --hp-col: min(56vw, 62rem); }
    }
    {{-- A week of seven columns behind the headline: the page is about a calendar. --}}
    .hp-hero-sky {
        position: absolute;
        inset: 0;
        z-index: 0;
        pointer-events: none;
        background:
            radial-gradient(62rem 34rem at 50% -9rem, rgba(78, 129, 250, 0.2), transparent 70%),
            radial-gradient(36rem 26rem at 8% 18rem, rgba(34, 211, 238, 0.14), transparent 70%),
            radial-gradient(36rem 26rem at 92% 22rem, rgba(14, 165, 233, 0.13), transparent 70%);
    }
    .dark .hp-hero-sky {
        background:
            radial-gradient(62rem 34rem at 50% -9rem, rgba(78, 129, 250, 0.34), transparent 70%),
            radial-gradient(36rem 26rem at 8% 18rem, rgba(34, 211, 238, 0.14), transparent 70%),
            radial-gradient(36rem 26rem at 92% 22rem, rgba(14, 165, 233, 0.16), transparent 70%);
    }
    .hp-hero-sky::after {
        content: "";
        position: absolute;
        inset: 0 0 auto 0;
        height: 46rem;
        background-image:
            linear-gradient(var(--hp-line) 1px, transparent 1px),
            linear-gradient(90deg, var(--hp-line) 1px, transparent 1px);
        background-size: calc(var(--hp-col) / 7) 6.5rem;
        background-position: 50% 0;
        -webkit-mask-image: radial-gradient(ellipse 34rem 24rem at 50% 17rem, #000 10%, transparent 72%);
        mask-image: radial-gradient(ellipse 34rem 24rem at 50% 17rem, #000 10%, transparent 72%);
    }

    .hp-hero-copy {
        position: relative;
        z-index: 10;
        width: min(100% - 2.5rem, var(--hp-col));
        margin-inline: auto;
        text-align: center;
        pointer-events: none;
    }
    .hp-hero-copy a,
    .hp-hero-copy .es-claim,
    .hp-hero-copy .hp-strip,
    .hp-hero-copy .hp-claim-label { pointer-events: auto; }

    #hp .es-hero-eyebrow { font-family: var(--hp-display); font-variation-settings: normal; letter-spacing: normal; }
    .hp-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        margin-bottom: clamp(1.4rem, 3vh, 2rem);
        padding: 0.45rem 1rem 0.45rem 0.8rem;
        border: 1px solid var(--hp-line-2);
        border-radius: 999px;
        background: var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
        font-size: 0.92rem;
        font-weight: 400;
        color: var(--hp-ink-2);
        white-space: normal;
    }
    .hp-live { position: relative; display: inline-flex; width: 0.55rem; height: 0.55rem; }
    .hp-live i,
    .hp-live::before {
        content: "";
        position: absolute;
        inset: 0;
        border-radius: 999px;
        background: #16a34a;
    }
    .hp-live::before { animation: hp-ping 1.8s cubic-bezier(0, 0, 0.2, 1) infinite; opacity: 0.6; }
    @keyframes hp-ping { 75%, 100% { transform: scale(2.6); opacity: 0; } }

    @media (min-width: 1024px) {
        {{-- One line each: .es-mask raises a line as a block, so a wrapped line would rise as a slab.
           The size follows the window so the longer line always fits between the wings. --}}
        .hp-h1 { font-size: min(4.6vw, 5.2rem); white-space: nowrap; line-height: 1; }
    }
    #hp .hp-h1 .text-gradient {
        background-image: linear-gradient(100deg, #2f66ea 0%, #0b8fd8 50%, #06b0cf 100%);
        padding-inline-end: 0.05em;
    }
    .dark #hp .hp-h1 .text-gradient { background-image: linear-gradient(100deg, #6f9bff 0%, #38bdf8 50%, #67e8f9 100%); }
    {{-- The mask hides the line below its own foot while it rises; sideways it must cut nothing,
       so a line that runs a few pixels long in a fallback font is still whole. --}}
    #hp .hp-h1 .es-mask { padding-bottom: 0.16em; margin-bottom: -0.16em; overflow-x: visible; overflow-y: clip; }

    .hp-sub {
        max-width: 41rem;
        margin: clamp(1.1rem, 2.4vh, 1.6rem) auto 0;
        font-size: clamp(1.075rem, 0.55vw + 0.95rem, 1.32rem);
        line-height: 1.5;
        color: var(--hp-ink-2);
        text-wrap: pretty;
    }

    {{-- The claim box: the name you type rides into sign-up. --}}
    .hp-claimrow {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        max-width: 38rem;
        margin: clamp(1.6rem, 3.4vh, 2.3rem) auto 0;
    }
    {{-- The hero's box says what it is for. Its label used to be for screen readers only, and
       a name typed flush against the fixed ending read as a finished address, not a field.
       The typed text stays right-aligned so the name and the ending read as one address. --}}
    .hp-claimwrap { max-width: 38rem; margin: clamp(1.6rem, 3.4vh, 2.3rem) auto 0; }
    .hp-claimwrap .hp-claimrow { margin-top: 0; }
    .hp-claim-label {
        display: block;
        margin: 0 0 0.5rem;
        text-align: start;
        font-size: 0.9rem;
        font-weight: 700;
        letter-spacing: -0.005em;
        color: var(--hp-ink-2);
    }
    @media (min-width: 640px) {
        .hp-claimrow { flex-direction: row; }
    }
    #hp .hp-claim {
        display: flex;
        flex: 1 1 0;
        min-width: 0;
        align-items: center;
        padding: 1rem 1.2rem;
        border: 1px solid var(--hp-line-2);
        border-radius: 1rem;
        background: var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
        font-family: var(--hp-mono);
        font-size: 1rem;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    #hp .hp-claim input {
        flex: 1 1 0;
        width: 0;
        min-width: 0;
        border: 0;
        background: transparent;
        padding-inline: 0;
        box-shadow: none;
        outline: 0;
        text-align: right;
        font-family: inherit;
        font-size: inherit;
        font-weight: 700;
        color: var(--hp-ink);
    }
    #hp .hp-claim:focus-within { border-color: var(--hp-blue); box-shadow: 0 0 0 4px rgba(78, 129, 250, 0.3); }
    #hp .hp-finale .hp-claim:focus-within { border-color: #8db0ff; box-shadow: 0 0 0 4px rgba(141, 176, 255, 0.35); }
    #hp .hp-claim input::placeholder { color: var(--hp-ink-3); opacity: 1; font-weight: 400; }
    [data-claim-echo] { display: inline-block; max-width: 44vw; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
    #hp .hp-claim input:focus { box-shadow: none; outline: 0; border: 0; }
    .hp-claim-suffix { flex: none; color: var(--hp-ink-3); user-select: none; }
    @media (max-width: 479px) {
        {{-- Room for the name: the field keeps its 16px (a smaller one makes a phone zoom in), the
           ending it cannot change gives way. --}}
        #hp .hp-claim { padding-inline: 1rem; }
        .hp-claim-suffix { font-size: 0.84rem; }
    }

    .hp-hero-foot {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 0.4rem 1.4rem;
        margin-top: 1.15rem;
        font-size: 0.95rem;
        color: var(--hp-ink-3);
    }
    .hp-hero-import { flex-basis: 100%; text-align: center; }
    .hp-demo {
        display: inline-flex;
        align-items: center;
        gap: 0.55rem;
        min-height: 1.75rem;
        font-weight: 700;
        color: var(--hp-ink);
    }
    .hp-demo i {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.6rem;
        height: 1.6rem;
        border-radius: 999px;
        background: var(--hp-ink);
        color: var(--hp-bg);
        transition: transform 0.2s ease, background-color 0.2s ease;
    }
    .hp-demo i svg { width: 0.7rem; height: 0.7rem; margin-left: 0.1rem; }
    .hp-demo:hover i { transform: scale(1.12); background: var(--hp-blue); }

    {{-- Phones and tablets: the posters as one strip under the claim box. --}}
    .hp-strip { margin-top: 2.5rem; }
    .hp-strip a,
    .hp-strip div.hp-strip-card {
        display: block;
        flex: none;
        width: 6rem;
        overflow: hidden;
        border-radius: 0.6rem;
        box-shadow: 0 8px 20px -10px rgba(10, 16, 32, 0.5);
    }
    .hp-strip img { display: block; width: 100%; aspect-ratio: 3 / 4; object-fit: cover; }

    {{-- The wall (desktop): two wings hinged beside the headline, their outer edges nearer
       the reader, so nothing ever sits behind the words. --}}
    #hp .es-wall {
        z-index: 1;
        {{-- clip, where it exists: a hidden box can still be scrolled by focusing a link in it. --}}
        overflow: hidden;
        overflow: clip;
    }
    #hp .es-wall-tilt {
        position: absolute;
        inset: 0;
        transform: translate3d(var(--tx, 0px), var(--ty, 0px), 0);
        will-change: transform;
    }
    .hp-wing {
        position: absolute;
        top: -7rem;
        display: flex;
        gap: 1.25rem;
    }
    .hp-wing-l {
        right: calc(50% + var(--hp-col) / 2 + 2rem);
        transform-origin: 100% 26rem;
        {{-- The perspective is part of each wing's own transform: handed down from the wall
           through a preserve-3d parent, Safari drew the wings with no depth at all. --}}
        transform: perspective(1000px) rotateY(52deg);
        -webkit-mask-image: linear-gradient(to left, transparent 0, #000 38%);
        mask-image: linear-gradient(to left, transparent 0, #000 38%);
    }
    .hp-wing-r {
        left: calc(50% + var(--hp-col) / 2 + 2rem);
        transform-origin: 0% 26rem;
        transform: perspective(1000px) rotateY(-52deg);
        -webkit-mask-image: linear-gradient(to right, transparent 0, #000 38%);
        mask-image: linear-gradient(to right, transparent 0, #000 38%);
    }
    {{-- Doors open: the two walls swing in from flat against the sides as the page arrives. --}}
    html.es-anim .hp-wing-l { animation: hp-door-l 1.5s cubic-bezier(0.2, 0.8, 0.2, 1) 0.1s both; }
    html.es-anim .hp-wing-r { animation: hp-door-r 1.5s cubic-bezier(0.2, 0.8, 0.2, 1) 0.1s both; }
    html.es-anim .hp-mine-plane { animation: hp-door-l 1.5s cubic-bezier(0.2, 0.8, 0.2, 1) 0.1s both; }
    @keyframes hp-door-l {
        from { transform: perspective(1000px) rotateY(89deg); opacity: 0; }
        25%  { opacity: 1; }
        to   { transform: perspective(1000px) rotateY(52deg); opacity: 1; }
    }
    @keyframes hp-door-r {
        from { transform: perspective(1000px) rotateY(-89deg); opacity: 0; }
        25%  { opacity: 1; }
        to   { transform: perspective(1000px) rotateY(-52deg); opacity: 1; }
    }

    {{-- Your poster. A plane laid exactly over the left wall, so the poster is in the wall's
       perspective, but with no fade of its own, so it is never washed out at the inner edge. --}}
    .hp-mine-plane {
        position: absolute;
        top: -7rem;
        right: calc(50% + var(--hp-col) / 2 + 2rem);
        z-index: 2;
        width: 27.25rem;
        height: 64rem;
        transform-origin: 100% 26rem;
        transform: perspective(1000px) rotateY(52deg);
        pointer-events: none;
    }
    .hp-mine-plane .hp-mine { position: absolute; top: 21.5rem; right: 1.75rem; width: 14.5rem; pointer-events: auto; cursor: text; }
    @media (max-width: 1439px) {
        {{-- A laptop's wall is narrower and the film's frame stands higher. --}}
        .hp-mine-plane .hp-mine { --size: 1.95rem; top: 18rem; width: 11.5rem; }
    }
    .hp-mine {
        --fit: 1;
        --size: 2.5rem;
        position: relative;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        aspect-ratio: 3 / 4;
        padding: 1.1rem 1.15rem 1.2rem;
        border: 2px dashed rgba(47, 102, 234, 0.5);
        border-radius: 0.9rem;
        background: linear-gradient(160deg, #eef3ff, #e1eaff);
        color: #3559c7;
        box-shadow: 0 20px 44px -20px rgba(20, 40, 100, 0.5);
        transform: rotate(-3deg);
        transition: transform 0.5s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.5s ease, background-color 0.4s ease, border-color 0.4s ease, color 0.4s ease;
    }
    .hp-mine-top { display: flex; justify-content: space-between; gap: 0.5rem; font-family: var(--hp-mono); font-size: 0.6rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; }
    .hp-mine-top i { font-style: normal; }
    .hp-mine strong {
        display: block;
        overflow-wrap: break-word;
        font-size: calc(var(--size) * var(--fit));
        font-weight: 700;
        font-variation-settings: 'wght' 880;
        letter-spacing: -0.045em;
        line-height: 0.95;
        text-transform: uppercase;
    }
    .hp-mine-foot { font-family: var(--hp-mono); font-size: 0.62rem; font-weight: 700; line-height: 1.35; overflow-wrap: anywhere; }
    .dark .hp-mine { border-color: rgba(125, 165, 255, 0.55); background: linear-gradient(160deg, #111a38, #0d1430); color: #9fb7ee; box-shadow: 0 20px 44px -20px rgba(0, 0, 0, 0.9); }
    {{-- The empty poster wakes when the box beside it is being typed in. --}}
    #top:has(#es-claim-hero:focus) .hp-mine:not(.is-named) { border-color: #2f66ea; box-shadow: 0 0 0 4px rgba(78, 129, 250, 0.2), 0 0 54px -6px rgba(34, 211, 238, 0.7), 0 20px 44px -20px rgba(20, 40, 100, 0.5); transform: rotate(-3deg) scale(1.03); }
    #hp .hp-mine.is-named {
        border: 0;
        padding: calc(1.1rem + 2px) calc(1.15rem + 2px) calc(1.2rem + 2px);
        background: linear-gradient(150deg, #2b5fe3 0%, #0b8fd8 55%, #22d3ee 100%);
        color: #fff;
        transform: rotate(-3deg) scale(1.06);
        box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.25) inset, 0 26px 60px -18px rgba(47, 102, 234, 0.9), 0 0 70px -6px rgba(34, 211, 238, 0.7);
    }
    .hp-mine.is-named .hp-mine-top,
    .hp-mine.is-named .hp-mine-foot { color: rgba(255, 255, 255, 0.92); }
    .hp-mine-phone { display: grid; justify-items: center; }
    @media (min-width: 1024px) {
        {{-- From a laptop up the poster is on the wall; this one is the phone's. --}}
        #hp .hp-mine-phone { display: none; }
    }
    .hp-mine-phone .hp-mine { --size: 2.15rem; display: none; width: 12.5rem; margin-top: 1.75rem; text-align: start; }
    .hp-mine-phone .hp-mine.is-named { display: flex; animation: hp-paste 0.5s cubic-bezier(0.22, 1, 0.36, 1) both; }
    @keyframes hp-paste { from { opacity: 0; transform: rotate(4deg) scale(0.8) translateY(12px); } to { opacity: 1; transform: rotate(-3deg) scale(1.06); } }
    .hp-mine.is-large { --size: 3.3rem; width: min(100%, 19rem); }
    .hp-mine.is-large .hp-mine-top { font-size: 0.7rem; }
    .hp-mine.is-large .hp-mine-foot { font-size: 0.74rem; }

    @media (min-width: 2000px) {
        .hp-wing-l { -webkit-mask-image: linear-gradient(to left, transparent 0, #000 38%, #000 70%, transparent 100%); mask-image: linear-gradient(to left, transparent 0, #000 38%, #000 70%, transparent 100%); }
        .hp-wing-r { -webkit-mask-image: linear-gradient(to right, transparent 0, #000 38%, #000 70%, transparent 100%); mask-image: linear-gradient(to right, transparent 0, #000 38%, #000 70%, transparent 100%); }
    }
    .es-wall-col { flex: 0 0 auto; }
    .es-wall-track {
        display: flex;
        flex-direction: column;
        animation: es-wall-drift var(--dur, 90s) linear infinite;
        will-change: transform;
    }
    .es-wall-col:nth-child(even) .es-wall-track { animation-direction: reverse; }
    .es-wall-col:hover .es-wall-track { animation-play-state: paused; }
    @keyframes es-wall-drift {
        from { transform: translateY(0); }
        to   { transform: translateY(-50%); }
    }
    #hp .es-wall-card {
        position: relative;
        display: block;
        width: 13rem;
        margin-bottom: 1.25rem;
        overflow: hidden;
        border-radius: 0.9rem;
        background: var(--hp-bg-3);
        box-shadow: 0 22px 46px -22px rgba(10, 16, 32, 0.6);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }
    {{-- The wall rests a little washed back toward the page (most of its colour by day, some by
       night: until 2026-10-22 it was half by day and grey by night, and the real events on it
       read as texture rather than as proof that people use this). A
       poster comes fully up while a light is on it (the page's script switches .is-lit as
       the two lights move) and while it is pointed at. Each picture carries its own wash: one
       veil over the whole wall with a hole cut for the light only worked in Chrome, and had
       to be repainted on every frame. --}}
    #hp .es-wall-card img { display: block; width: 100%; aspect-ratio: 3 / 4; object-fit: cover; opacity: 0.8; filter: grayscale(0.15) contrast(0.97); transition: filter 0.6s ease, opacity 0.6s ease; }
    .dark #hp .es-wall-card img { opacity: 0.66; filter: grayscale(0.35) contrast(0.95); }
    #hp .es-wall-card.is-lit img,
    #hp a.es-wall-card:hover img { opacity: 1; filter: none; }
    #hp .es-wall-card.is-lit .hp-wall-cap { opacity: 1; }
    .hp-wall-cap {
        position: absolute;
        inset: auto 0 0 0;
        padding: 2.2rem 0.8rem 0.65rem;
        background: linear-gradient(to top, rgba(0, 0, 0, 0.85), transparent);
        color: #fff;
        opacity: 0;
        transition: opacity 0.25s ease;
    }
    .hp-wall-cap b { display: block; overflow: hidden; font-size: 0.78rem; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
    .hp-wall-cap span { display: block; font-size: 0.68rem; opacity: 0.8; }
    #hp a.es-wall-card:hover {
        transform: scale(1.05);
        outline: 0;
        box-shadow: 0 0 0 2px rgba(78, 129, 250, 0.95), 0 26px 60px -18px rgba(78, 129, 250, 0.55);
    }
    #hp a.es-wall-card:hover .hp-wall-cap { opacity: 1; }
    @media (max-width: 1199px) {
        {{-- A small laptop's walls stand close enough to the words that a name on a lit poster
           could run under them. --}}
        #hp .hp-wall-cap { display: none; }
    }
    {{-- Says what the wall is, only when it is mostly real events ($hpWallIsReal). Not "this
       week": the wall takes any upcoming date, and recurring events. --}}
    .hp-wall-label {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.4rem 0.8rem;
        border: 1px solid var(--hp-line-2);
        border-radius: 999px;
        background: var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
        font-family: var(--hp-mono);
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: var(--hp-ink-2);
        white-space: nowrap;
    }
    .hp-wall-label i { width: 0.45rem; height: 0.45rem; border-radius: 50%; background: #22c55e; }
    .es-wall > .hp-wall-label { position: absolute; z-index: 3; top: 5.25rem; inset-inline-end: 1.5rem; }
    {{-- Below a wide window the right wall stands close enough to the words that the label
       reached into the column the headline reads in. --}}
    @media (max-width: 1399px) {
        .es-wall > .hp-wall-label { display: none; }
    }
    .hp-strip > .hp-wall-label { margin: 0 auto 0.75rem; }
    .hp-strip:has(> .hp-wall-label) { text-align: center; }

    #hp .hp-hero::after {
        content: "";
        position: absolute;
        inset: auto 0 0 0;
        z-index: 3;
        height: 16rem;
        background: linear-gradient(to top, var(--hp-bg) 12%, transparent);
        pointer-events: none;
    }

    {{-- The screen: the showreel rises out of the hero, tilted until it is scrolled to. --}}
    .hp-stage {
        position: relative;
        z-index: 10;
        width: min(100% - 2rem, 72rem);
        margin: clamp(2.5rem, 6vh, 4.25rem) auto 0;
        padding-bottom: clamp(4rem, 8vw, 7rem);
        scroll-margin-top: 5.5rem;
    }
    .es-persp { perspective: 1200px; }
    .es-frame { transform-origin: 50% 10%; will-change: transform; transition: transform 0.18s linear; }
    @media (min-width: 1024px) {
        html.es-anim .es-frame { transform: perspective(1200px) rotateX(16deg) scale(0.93); }
    }
    .es-frame-glow {
        position: absolute;
        left: 10%; right: 10%; bottom: -34px;
        height: 80px;
        border-radius: 9999px;
        background: linear-gradient(90deg, #4E81FA, #0EA5E9, #22D3EE);
        filter: blur(52px);
        opacity: 0;
        pointer-events: none;
    }
    .hp-stage-cap {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.5rem;
        margin-top: clamp(2.5rem, 5vw, 4rem);
        text-align: center;
    }
    .hp-stage-cap .hp-h2 { font-size: clamp(1.7rem, 2vw + 0.9rem, 2.6rem); }

    {{-- ---------------------------------------------------------------
       2. The line-up: who it is for, set like the names on a bill
       --------------------------------------------------------------- --}}

    .hp-lineup {
        position: relative;
        overflow: hidden;
        padding-block: clamp(1.75rem, 3.5vw, 3rem);
        border-block: 1px solid var(--hp-line);
        background: var(--hp-bg-2);
    }
    .dark .hp-lineup { background: var(--hp-bg-3); }
    #hp .hp-lineup .es-marquee-track { gap: 0; padding-right: 0; align-items: center; }
    .hp-lineup .es-marquee + .es-marquee { margin-top: clamp(0.35rem, 1vw, 0.9rem); }
    .hp-act {
        display: inline-flex;
        flex: none;
        align-items: center;
        gap: clamp(1rem, 2.2vw, 2.25rem);
        padding-inline-end: clamp(1rem, 2.2vw, 2.25rem);
        font-size: clamp(1.7rem, 3.3vw, 3.3rem);
        font-weight: 700;
        font-variation-settings: 'wght' 820;
        letter-spacing: -0.04em;
        line-height: 1.15;
        white-space: nowrap;
        color: var(--hp-ink);
        transition: color 0.2s ease;
    }
    .hp-act:hover { color: var(--hp-blue); }
    {{-- The showreel's pause button is drawn small in the browser bar; its target is 44px. --}}
    #hp [data-showreel-toggle] { position: relative; }
    #hp [data-showreel-toggle]::after { content: ""; position: absolute; inset: -6px; }
    .hp-act i { flex: none; width: 0.3em; height: 0.3em; border-radius: 999px; }
    [data-marquee="-1"] .hp-act { color: var(--hp-ink-3); font-variation-settings: 'wght' 560; }
    [data-marquee="-1"] .hp-act:hover { color: var(--hp-blue); }

    {{-- ---------------------------------------------------------------
       3. Plan, promote, sell: one show in three acts
       --------------------------------------------------------------- --}}

    {{-- The switch: whose show the mock-ups tell. --}}
    .hp-casts { display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem; margin-top: clamp(1.75rem, 3vw, 2.5rem); }
    .hp-casts-label { flex-basis: 100%; margin-bottom: 0.15rem; font-size: 1.05rem; font-weight: 700; letter-spacing: -0.01em; color: var(--hp-ink); }
    .hp-casts button {
        min-height: 3.1rem;
        padding: 0 1.35rem;
        border: 1px solid var(--hp-line-2);
        border-radius: 999px;
        background: var(--hp-bg-2);
        font: inherit;
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--hp-ink-2);
        cursor: pointer;
        transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
    }
    .hp-casts:not([data-ready]) { display: none; }
    #hp .hp-casts button:focus-visible { border-radius: 999px; }
    .hp-casts button:hover { border-color: var(--hp-blue); color: var(--hp-ink); transform: translateY(-1px); }
    .hp-casts button[aria-pressed="true"] { border-color: transparent; background: var(--hp-ink); color: var(--hp-bg); box-shadow: 0 10px 24px -12px rgba(10, 16, 32, 0.6); }
    @media (max-width: 559px) {
        .hp-casts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .hp-casts-label { grid-column: 1 / -1; }
        .hp-casts button { padding: 0 0.5rem; font-size: 0.98rem; }
    }
    {{-- The show, introduced: its poster and its ticket, under the switch that re-casts them,
       so a press is answered right where it is made. From a laptop up the three stand beside
       the section's heading. The ticket is the one that is scanned at the door further down
       (same number), seen from its other side. The block is its own container, so the
       poster's type is set from the room the block has. --}}
    .hp-meet { display: grid; grid-template-columns: minmax(0, 1fr); row-gap: clamp(1.5rem, 2.6vw, 2.25rem); }
    @media (min-width: 96rem) {
        {{-- A wide window has the room for the show to stand larger. --}}
        .hp-meet { --hp-show: 41rem; }
    }
    .hp-meet > .hp-casts { margin-top: 0; }
    .hp-show { position: relative; container-type: inline-size; width: 100%; max-width: 34rem; min-width: 0; }
    @media (min-width: 640px) and (max-width: 1023px) {
        .hp-show { max-width: 42rem; }
    }
    .hp-show-in { display: grid; grid-template-columns: minmax(0, 0.86fr) minmax(0, 1fr); align-items: center; }
    .hp-show .hp-poster { z-index: 1; width: 100%; transform: rotate(-4deg); }
    .hp-show .hp-poster-top { font-size: clamp(0.44rem, 1.75cqi, 0.68rem); }
    #hp .hp-show .hp-poster-type small { overflow: visible; white-space: normal; }
    {{-- The ticket is paper in both modes, like the one in the night, so its colours are literal. --}}
    {{-- The tear is a bite cut out of both halves where they meet, so it falls right however
       tall the name makes the head; a cut would take a box shadow with it, so the shadow is
       the wrapper's. --}}
    .hp-stub { position: relative; margin-inline-start: -1.6rem; color: #0a1020; filter: drop-shadow(0 0 26px rgba(78, 129, 250, 0.34)) drop-shadow(0 22px 26px rgba(10, 16, 32, 0.26)); }
    .dark .hp-show .hp-poster { box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.14), 0 30px 70px -24px rgba(0, 0, 0, 0.95); }
    .dark .hp-stub { filter: drop-shadow(0 0 40px rgba(78, 129, 250, 0.6)) drop-shadow(0 24px 30px rgba(0, 0, 0, 0.8)); }
    .hp-stub-head { padding-block: clamp(0.9rem, 4cqi, 1.3rem) clamp(0.85rem, 3.6cqi, 1.2rem); padding-inline: calc(1.6rem + clamp(0.9rem, 4.2cqi, 1.5rem)) clamp(0.9rem, 4.2cqi, 1.5rem); border-radius: 1.2rem 1.2rem 0 0; background: linear-gradient(120deg, #2b5fe3, #0ea5e9 70%, #22d3ee); color: #fff; -webkit-mask-image: radial-gradient(circle 0.8rem at 0 100%, transparent 98%, #000), radial-gradient(circle 0.8rem at 100% 100%, transparent 98%, #000); mask-image: radial-gradient(circle 0.8rem at 0 100%, transparent 98%, #000), radial-gradient(circle 0.8rem at 100% 100%, transparent 98%, #000); -webkit-mask-composite: source-in; mask-composite: intersect; }
    .hp-stub-head small { display: block; font-family: var(--hp-mono); font-size: 0.6rem; font-weight: 700; letter-spacing: 0.2em; text-transform: uppercase; opacity: 0.88; }
    .hp-stub-head strong { display: block; margin-top: 0.3rem; font-size: clamp(1.45rem, 7.6cqi, 2.6rem); font-weight: 700; font-variation-settings: 'wght' 860; letter-spacing: -0.035em; line-height: 1.02; overflow-wrap: anywhere; }
    .hp-stub-head > span { display: block; margin-top: 0.3rem; font-size: clamp(0.78rem, 2.7cqi, 0.92rem); font-weight: 700; font-variation-settings: 'wght' 600; line-height: 1.35; opacity: 0.94; }
    .hp-stub-body { position: relative; padding-block: 0.35rem clamp(0.8rem, 3.4cqi, 1.1rem); padding-inline: calc(1.6rem + clamp(0.9rem, 4.2cqi, 1.5rem)) clamp(0.9rem, 4.2cqi, 1.5rem); border-top: 2px dashed rgba(10, 16, 32, 0.22); border-radius: 0 0 1.2rem 1.2rem; background: #f8fafc; -webkit-mask-image: radial-gradient(circle 0.8rem at 0 0, transparent 98%, #000), radial-gradient(circle 0.8rem at 100% 0, transparent 98%, #000); mask-image: radial-gradient(circle 0.8rem at 0 0, transparent 98%, #000), radial-gradient(circle 0.8rem at 100% 0, transparent 98%, #000); -webkit-mask-composite: source-in; mask-composite: intersect; }
    .hp-stub-rows { display: grid; }
    .hp-stub-rows > span { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; padding-block: clamp(0.42rem, 1.9cqi, 0.62rem); border-bottom: 1px solid rgba(10, 16, 32, 0.1); }
    .hp-stub-rows i { font-family: var(--hp-mono); font-style: normal; font-size: 0.64rem; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: #56617c; }
    .hp-stub-rows b { min-width: 0; overflow: hidden; font-size: clamp(0.9rem, 3.3cqi, 1.08rem); font-weight: 700; letter-spacing: -0.01em; text-align: end; text-overflow: ellipsis; white-space: nowrap; }
    .hp-stub-foot { display: flex; justify-content: space-between; margin-top: clamp(0.6rem, 2.4cqi, 0.85rem); font-family: var(--hp-mono); font-size: 0.68rem; font-weight: 700; letter-spacing: 0.06em; color: #56617c; }
    {{-- What the block is, said in a line a reader can read: a label of a few points did not carry it. --}}
    .hp-meet-note { max-width: 36rem; font-size: 1.02rem; line-height: 1.5; color: var(--hp-ink-2); text-wrap: balance; }
    @container (max-width: 25rem) {
        #hp .hp-show-in { grid-template-columns: minmax(0, 0.7fr) minmax(0, 1fr); }
        #hp .hp-show .hp-poster-top span:last-child { display: none; }
        #hp .hp-stub { margin-inline-start: -1.1rem; }
        #hp .hp-stub-head,
        #hp .hp-stub-body { padding-inline-start: 1.9rem; }
    }
    @media (min-width: 1024px) {
        .hp-meet { grid-template-columns: minmax(0, 1fr) minmax(0, min(var(--hp-show, 37rem), 55%)); grid-template-areas: "head casts" "head show"; align-items: start; column-gap: clamp(2.25rem, 4.6vw, 5rem); }
        .hp-meet > .hp-head { grid-area: head; align-self: center; }
        .hp-meet > .hp-casts { grid-area: casts; }
        .hp-meet > .hp-show { grid-area: show; max-width: none; }
        .hp-meet .hp-casts button { min-height: 2.9rem; padding: 0 1.05rem; font-size: 1rem; }
    }
    @media (min-width: 1024px) and (max-width: 1359px) {
        {{-- Four names do not fit one line beside the heading here: two and two, never three and one. --}}
        .hp-meet .hp-casts { display: grid; grid-template-columns: repeat(2, minmax(0, max-content)); }
        .hp-meet .hp-casts-label { grid-column: 1 / -1; }
    }
    {{-- A press of the switch is answered where it is pressed: the poster is pasted up again. --}}
    html.es-anim .hp-show.is-swap .hp-poster { animation: hp-swap 0.55s cubic-bezier(0.22, 1, 0.36, 1) both; }
    html.es-anim .hp-show.is-swap .hp-stub { animation: hp-swap-stub 0.45s ease-out both; }
    @keyframes hp-swap { from { opacity: 0; transform: rotate(5deg) scale(0.86) translateY(14px); } to { opacity: 1; transform: rotate(-4deg); } }
    @keyframes hp-swap-stub { from { opacity: 0.35; transform: translateX(-0.6rem); } to { opacity: 1; transform: none; } }
    {{-- A cast with no photograph of its own gets a poster that is drawn: a low moon over water. --}}
    .hp-poster.is-plain {
        background:
            radial-gradient(circle at 70% 27%, #fff7d6 0, #fde68a 11.5%, rgba(253, 230, 138, 0.3) 12.5%, rgba(253, 230, 138, 0) 36%),
            radial-gradient(130% 55% at 50% 112%, rgba(34, 211, 238, 0.6), transparent 62%),
            linear-gradient(165deg, #052536 0%, #0a4a66 52%, #0e7490 100%);
    }
    .hp-poster.is-plain img { display: none; }
    .hp-poster.is-plain::after { background: linear-gradient(to top, rgba(4, 30, 44, 0.78) 6%, rgba(4, 30, 44, 0) 58%); }
    .hp-slots-type .hp-slots-meta { display: block; font-size: 0.8rem; font-weight: 400; color: var(--hp-ink-3); }
    #hp #features { --hp-tile: 6.25rem; padding-bottom: 0; }
    @media (min-width: 102rem) {
        #hp #features { --hp-tile: 7.75rem; }
    }

    {{-- An act opens on the card the film cuts to: which act of three, three bars, and the
       verb. On the page the card is a band the width of the window with a ground of its own,
       so the page cuts to it as the film does. --}}
    .hp-verb { scroll-margin-top: 4.5rem; }
    .hp-vband {
        position: relative;
        isolation: isolate;
        margin-top: clamp(1.5rem, 4vw, 3.5rem);
        border-block: 1px solid var(--hp-line-2);
        box-shadow: 0 1.25rem 2rem -1.75rem rgba(10, 16, 32, 0.28);
        background: var(--hp-bg-2);
        overflow: hidden;
        overflow: clip;
    }
    .hp-wrap + .hp-verb > .hp-vband { margin-top: clamp(3rem, 6vw, 5rem); }
    {{-- One light, over the far end of the column the verb reads along, at any width. --}}
    .hp-vband::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -1;
        background: radial-gradient(48rem 26rem at calc(50% + min(30rem, 38vw)) -10%, var(--hp-glow), transparent 70%);
        pointer-events: none;
    }
    [dir="rtl"] #hp .hp-vband::before { transform: scaleX(-1); }
    {{-- The card is its own container: the bars span it, and the verb is sized from the room
       it has, so "Promote." fits a phone on one line and never meets the list beside it. --}}
    .hp-vcard {
        position: relative;
        container-type: inline-size;
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        grid-template-rows: auto auto minmax(1.5rem, 1fr) auto;
        grid-template-areas: "ix" "bars" "." "word";
        min-height: clamp(11rem, 24vh, 14rem);
        min-height: clamp(11rem, 24svh, 14rem);
        padding-block: clamp(1.75rem, 3.6vw, 2.75rem) clamp(1.2rem, 2.8vw, 2.1rem);
    }
    {{-- The wall's seven columns, drawn on the card's own width (so none of them stands just
       past the end of the bars) and fading toward the word. There is no line on the card's
       far edge: on a phone that was a hard rule down the side of the screen. --}}
    .hp-vcard::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -1;
        background: linear-gradient(90deg, var(--hp-line) 1px, transparent 1px) 0 0 / calc(100% / 7) 100%;
        -webkit-mask-image: linear-gradient(to left, #000, transparent 74%);
        mask-image: linear-gradient(to left, #000, transparent 74%);
        pointer-events: none;
    }
    [dir="rtl"] #hp .hp-vcard::before { transform: scaleX(-1); }
    .hp-vcard > * { --hp-verb-size: 23cqi; --hp-has-room: 17rem; }
    .hp-vcard-ix {
        grid-area: ix;
        font-family: var(--hp-mono);
        font-size: 0.82rem;
        font-weight: 700; font-variation-settings: 'wght' 600;
        letter-spacing: 0.16em;
        color: var(--hp-ink-3);
    }
    .hp-vbars { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: clamp(0.4rem, 1cqi, 0.9rem); }
    .hp-vcard > .hp-vbars { grid-area: bars; margin-top: 0.9rem; }
    .hp-vbars i { position: relative; height: 0.36rem; border-radius: 999px; background: var(--hp-line-2); overflow: hidden; }
    .hp-vbars i.is-done::after,
    .hp-vbars i.is-now::after { content: ""; position: absolute; inset: 0; border-radius: inherit; }
    .hp-vbars i.is-done { background: transparent; }
    .hp-vbars i.is-done::after { background: var(--hp-blue); opacity: 0.5; }
    .hp-vbars i.is-now::after { background: linear-gradient(90deg, #4e81fa, #22d3ee); }
    .hp-vcard-word {
        grid-area: word;
        {{-- A capital P stands in from its own edge and an S nearly on it: each is pulled to
           the line the bars start on. --}}
        margin-inline-start: -0.058em;
        font-weight: 700;
        font-variation-settings: 'wght' 880;
        font-size: clamp(4rem, 19vw, 9rem);
        line-height: 0.92;
        letter-spacing: -0.055em;
    }
    @supports (width: 1cqi) {
        {{-- Capped at 8.5rem: at 13.75rem each act opened on a screen of one word, three times
           on the way to the price. --}}
        .hp-vcard-word { font-size: clamp(4rem, var(--hp-verb-size), 8.5rem); }
    }
    .hp-verb:last-child .hp-vcard-word { margin-inline-start: -0.008em; }
    .hp-vcard-word .hp-ink-grad { display: inline-block; padding-block-end: 0.05em; }
    {{-- What the act holds, as its running order and two ways down the page. A phone has the
       first of them right under the card, so it shows from a tablet up. --}}
    .hp-vcard-has { display: none; }
    .hp-vcard-has a {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        min-height: 2.5rem;
        font-size: 1.2rem;
        font-weight: 700;
        letter-spacing: -0.015em;
        white-space: nowrap;
        color: var(--hp-ink);
        transition: color 0.2s ease;
    }
    .hp-vcard-has a:hover { color: var(--hp-blue); }
    .hp-vcard-has svg { width: 1.1rem; height: 1.1rem; color: var(--hp-blue); transform: rotate(90deg); transition: transform 0.2s ease; }
    .hp-vcard-has a:hover svg { transform: rotate(90deg) translateX(3px); }
    @media (min-width: 768px) {
        .hp-vcard {
            grid-template-columns: minmax(0, 1fr) auto;
            grid-template-areas: "ix ix" "bars bars" ". ." "word has";
            column-gap: 2.5rem;
            {{-- A band, not a screen: until 2026-10-22 it stood up to 30rem tall (44% of the
               window), and the three of them were most of what came before the price. --}}
            min-height: clamp(11rem, min(24vh, 18vw), 15rem);
            min-height: clamp(11rem, min(24svh, 18vw), 15rem);
        }
        {{-- The longest verb is 4.2 times its own size wide; the list is given its room first. --}}
        .hp-vcard > * { --hp-verb-size: calc((100cqi - var(--hp-has-room)) / 4.2); }
        .hp-vcard-has { grid-area: has; align-self: end; display: grid; justify-items: end; padding-bottom: calc(clamp(4rem, var(--hp-verb-size), 8.5rem) * 0.14 - 0.65rem); }
    }
    @media (min-width: 1280px) {
        .hp-vcard > * { --hp-has-room: 19.5rem; }
        .hp-vcard-has a { font-size: 1.4rem; }
    }
    @media (min-width: 1024px) {
        .hp-vrow { display: grid; grid-template-columns: var(--hp-tile) minmax(0, 1fr); column-gap: clamp(1.75rem, 3.4vw, 4rem); }
        .hp-vrow > .hp-vcard { grid-column: 2; }
    }
    {{-- The card arrives once: its bars draw to the act it has reached, and the verb rises. --}}
    html.es-anim #hp .hp-vcard[data-reveal] { opacity: 1; transform: none; }
    html.es-anim .hp-vcard[data-reveal] .hp-vbars i::after { transform: scaleX(0); transform-origin: 0 50%; transition: transform 0.7s cubic-bezier(0.2, 0.8, 0.2, 1); }
    html.es-anim[dir="rtl"] .hp-vcard .hp-vbars i::after { transform-origin: 100% 50%; }
    html.es-anim .hp-vcard .hp-vbars i:nth-child(1)::after { transition-delay: 0.15s; }
    html.es-anim .hp-vcard .hp-vbars i:nth-child(2)::after { transition-delay: 0.4s; }
    html.es-anim .hp-vcard .hp-vbars i:nth-child(3)::after { transition-delay: 0.65s; }
    html.es-anim .hp-vcard[data-reveal].is-revealed .hp-vbars i::after { transform: scaleX(1); }
    html.es-anim .hp-vcard .hp-vcard-word .hp-ink-grad,
    html.es-anim .hp-vcard .hp-vcard-has { transition: opacity 0.7s ease, transform 0.9s cubic-bezier(0.2, 0.8, 0.2, 1); }
    html.es-anim .hp-vcard[data-reveal]:not(.is-revealed) .hp-vcard-word .hp-ink-grad { opacity: 0; transform: translateY(0.3em); }
    html.es-anim .hp-vcard[data-reveal]:not(.is-revealed) .hp-vcard-has { opacity: 0; transform: translateY(0.8rem); }
    html.es-anim .hp-vcard .hp-vcard-has { transition-delay: 0.35s; }

    {{-- What an act holds: its tile in the margin, pinned for as long as the act is on
       screen, and its features one under the other beside it. --}}
    .hp-run { position: relative; }
    .hp-beat {
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.75rem;
        {{-- Seven features stand on this padding, so a little here is a screen over the page. --}}
        padding-block: clamp(1.9rem, 3.8vw, 3.4rem);
        scroll-margin-top: 5rem;
    }
    .hp-beat + .hp-beat { border-top: 1px solid var(--hp-line); }
    @media (min-width: 1024px) {
        .hp-run {
            display: grid;
            grid-template-columns: var(--hp-tile) minmax(0, 1fr);
            column-gap: clamp(1.75rem, 3.4vw, 4rem);
            align-items: start;
        }
        .hp-beat {
            grid-template-columns: minmax(0, 0.82fr) minmax(0, 1fr);
            column-gap: clamp(1.75rem, 3.4vw, 4rem);
            align-items: start;
        }
        .hp-beat + .hp-beat { border-top: 0; }
        {{-- The thread an act's features hang on. It comes down out of the card. --}}
        .hp-run::before {
            content: "";
            position: absolute;
            top: 0;
            bottom: 3rem;
            inset-inline-start: calc(var(--hp-tile) / 2);
            width: 2px;
            margin-inline-start: -1px;
            background: var(--hp-line-2);
        }
        .hp-step,
        .hp-objwrap { position: sticky; top: 6.25rem; }
        .hp-run > .hp-step { margin-top: clamp(1.9rem, 3.8vw, 3.4rem); }
    }
    @media (min-width: 1280px) {
        .hp-beat { grid-template-columns: minmax(0, 25rem) minmax(0, 1fr); }
    }
    @supports (animation-timeline: view()) {
        @media (min-width: 1024px) {
            html.es-anim .hp-run::after {
                content: "";
                position: absolute;
                top: 0;
                bottom: 3rem;
                inset-inline-start: calc(var(--hp-tile) / 2);
                width: 2px;
                margin-inline-start: -1px;
                background: linear-gradient(#4e81fa, #0ea5e9 60%, #22d3ee);
                transform-origin: top;
                animation: hp-thread linear both;
                animation-timeline: view();
                animation-range: entry 40% exit 60%;
            }
        }
    }
    @keyframes hp-thread { from { transform: scaleY(0); } to { transform: scaleY(1); } }
    @media (min-width: 1024px) {
        {{-- Sell is two pieces of markup, the evening and the night's band. The evening's
           thread runs on to the band and the band's own starts above it, so the act hangs on
           one line. --}}
        #hp .hp-eve .hp-run::before,
        #hp .hp-eve .hp-run::after { bottom: -4rem; }
        #hp .hp-night .hp-run::before,
        #hp .hp-night .hp-run::after { top: -12rem; }
    }

    {{-- The tile: the card again, small enough to ride the margin. It keeps the blue cap of the
       calendar page it replaces, with the three bars in it; a count in that cap ("01 / 03")
       read as a date. --}}
    .hp-step {
        z-index: 2;
        display: flex;
        flex-direction: column;
        width: var(--hp-tile);
        overflow: hidden;
        border: 1px solid var(--hp-line-2);
        border-radius: 1.1rem;
        background: var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
        text-align: center;
    }
    .hp-step .hp-vbars { gap: 0.22rem; padding: 0.62rem 0.7rem; background: linear-gradient(100deg, #2b5fe3, #2f6fe9); }
    .hp-step .hp-vbars i { height: 0.28rem; background: rgba(255, 255, 255, 0.34); }
    .hp-step .hp-vbars i.is-done::after { background: #fff; opacity: 0.6; }
    .hp-step .hp-vbars i.is-now::after { background: #fff; }
    .hp-step > i {
        padding-top: 0.75rem;
        font-style: normal;
        font-size: 1.2rem;
        font-weight: 700;
        font-variation-settings: 'wght' 860;
        letter-spacing: -0.04em;
        line-height: 1;
    }
    .hp-step b {
        padding: 0.45rem 0 0.7rem;
        font-family: var(--hp-mono);
        font-size: 0.7rem;
        font-weight: 700; font-variation-settings: 'wght' 600;
        letter-spacing: 0.14em;
        line-height: 1;
        color: var(--hp-ink-2);
    }
    @media (min-width: 102rem) {
        .hp-step { border-radius: 1.25rem; }
        .hp-step .hp-vbars { gap: 0.28rem; padding: 0.75rem 0.85rem; }
        .hp-step .hp-vbars i { height: 0.34rem; }
        .hp-step > i { padding-top: 0.9rem; font-size: 1.5rem; }
        .hp-step b { padding: 0.5rem 0 0.85rem; font-size: 0.76rem; }
    }
    {{-- While a card is still on screen it says all of this itself, so the tile under it comes
       in as the card leaves, and the night's tile as Sell's first piece (with a tile of its
       own) leaves. Where motion is allowed it fades and settles; otherwise it is simply not
       there and then there. Where a browser cannot tie the two, the tile is always there.
       The change is over by the time the card is 60% gone: a card's own link stops with the
       card's last 5rem still under the bar, and the tile has to have arrived by then. --}}
    @supports (animation-timeline: view()) and (timeline-scope: --hp-card) {
        @media (min-width: 1024px) {
            .hp-verb { timeline-scope: --hp-card, --hp-piece; }
            .hp-vband { view-timeline: --hp-card block; }
            .hp-eve { view-timeline: --hp-piece block; }
            .hp-vband + .hp-wrap > .hp-run > .hp-step { animation: hp-step-on steps(1, end) both; animation-timeline: --hp-card; animation-range: exit 10% exit 60%; }
            .hp-vband + .hp-eve .hp-run > .hp-step { animation: hp-step-on steps(1, end) both; animation-timeline: --hp-card; animation-range: exit 10% exit 60%; }
            .hp-night .hp-run > .hp-step { animation: hp-step-on steps(1, end) both; animation-timeline: --hp-piece; animation-range: exit 92% exit 100%; }
            html.es-anim .hp-vband + .hp-wrap > .hp-run > .hp-step,
            html.es-anim .hp-vband + .hp-eve .hp-run > .hp-step,
            html.es-anim .hp-night .hp-run > .hp-step { animation-name: hp-step-in; animation-timing-function: linear; }
        }
    }
    @keyframes hp-step-on { from { opacity: 0; } to { opacity: 1; } }
    @keyframes hp-step-in { from { opacity: 0; transform: translateY(0.75rem) scale(0.92); } to { opacity: 1; transform: none; } }
    {{-- Below a laptop there is no margin to ride. The card stands right above an act's first
       feature; the second says which act it belongs to in front of its own name. --}}
    .hp-kicker-act { display: none; }
    @media (max-width: 1023px) {
        .hp-beat { row-gap: 0; }
        .hp-beat-copy { display: contents; }
        .hp-beat-copy > * { order: 3; }
        .hp-beat-copy > .hp-h3,
        .hp-beat-copy > .hp-h3 + p { order: 1; }
        .hp-beat > .hp-objwrap { order: 2; margin-block: 1.75rem 0.25rem; }
        .hp-run > .hp-step { display: none; }
        {{-- No fill: a solid chip that says PLAN reads as a price plan on a page that sells
           some. Three bars and the verb are the card's own marks. --}}
        #hp .hp-kicker-act {
            display: inline;
            margin-inline-end: 0.3rem;
            font-family: var(--hp-mono);
            font-size: 0.72rem;
            font-variation-settings: 'wght' 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--hp-ink-2);
        }
        #hp .hp-kicker-act::after { content: "/"; margin-inline-start: 0.3rem; color: var(--hp-ink-3); }
        #hp .hp-kicker-act .hp-vbars { display: inline-grid; width: 2rem; gap: 0.14rem; margin-inline-end: 0.4rem; vertical-align: 0.14em; }
        #hp .hp-kicker-act .hp-vbars i { height: 0.22rem; }
        #hp .hp-kicker-act .hp-vbars i:not([class]) { background: rgba(10, 16, 32, 0.3); }
        .dark #hp .hp-kicker-act .hp-vbars i:not([class]) { background: rgba(255, 255, 255, 0.32); }
        #hp .hp-night .hp-kicker-act { color: #c5cde2; }
        #hp .hp-night .hp-kicker-act::after { color: #9fb1d6; }
        #hp .hp-night .hp-kicker-act .hp-vbars i:not([class]) { background: rgba(159, 177, 214, 0.45); }
        #hp .hp-night .hp-kicker-act .hp-vbars i.is-done { background: transparent; }
        #hp .hp-night .hp-kicker-act .hp-vbars i.is-done::after { background: #8db0ff; opacity: 0.65; }
    }

    .hp-beat-copy .hp-kicker { display: block; margin-bottom: 0.8rem; font-family: var(--hp-display); font-size: 0.92rem; font-weight: 700; font-variation-settings: normal; letter-spacing: 0.01em; line-height: 1.4; text-transform: none; color: var(--hp-blue); }
    .hp-beat-copy .hp-kicker::before { display: none; }
    .hp-night .hp-beat-copy .hp-kicker { color: #8db0ff; }
    .hp-btn.is-small { min-height: 3rem; padding-inline: 1.25rem; font-size: 0.98rem; border-radius: 0.85rem; }
    .hp-beat-copy .hp-actions { margin-top: 1.5rem; gap: 0.75rem 1.25rem; }
    .hp-beat-copy .hp-h3 { font-size: clamp(1.9rem, 1.9vw + 1.05rem, 2.9rem); }
    .hp-beat-copy .hp-h3 .hp-ink-grad,
    .hp-beat-copy .hp-h3 .hp-soft { display: block; }
    .hp-beat-copy > p { margin-top: 1rem; font-size: 1.125rem; color: var(--hp-ink-2); text-wrap: pretty; }
    .hp-blurbs { display: grid; gap: 1.5rem; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--hp-line); }
    .hp-blurb { display: grid; grid-template-columns: 2.75rem minmax(0, 1fr); gap: 1rem; }
    .hp-blurb h5 { font-size: 1.125rem; font-weight: 700; letter-spacing: -0.02em; line-height: 1.3; }
    .hp-blurb p { margin-top: 0.3rem; font-size: 0.98rem; line-height: 1.55; color: var(--hp-ink-2); }
    .hp-blurb .hp-more { margin-top: 0.45rem; font-size: 0.95rem; }
    .hp-fine { margin-top: 0.4rem; font-size: 0.84rem; color: var(--hp-ink-3); }
    .hp-paid {
        display: flex;
        align-items: flex-start;
        gap: 0.6rem;
        margin-top: 1.5rem;
        font-size: 0.92rem;
        color: var(--hp-ink-3);
    }
    .hp-paid svg { flex: none; width: 1.1rem; height: 1.1rem; margin-top: 0.2rem; }
    {{-- Under the line above, its text in line with that line's words (past the lock). --}}
    #hp .hp-paid-plan { margin-top: 0.5rem; padding-inline-start: 1.7rem; font-size: 0.92rem; font-weight: 700; color: var(--hp-ink-2); }
    html:not(.dark) #hp .hp-eve .hp-beat-copy > .hp-paid-plan { color: #eef2ff; }

    {{-- The stage each feature's object stands on. Its wrapper is a container, so what stands on the
       stage is laid out from the room the stage has, not from the window. --}}
    .hp-objwrap { container-type: inline-size; min-width: 0; }
    .hp-obj {
        position: relative;
        min-height: clamp(22rem, 36vw, 34rem);
        border: 1px solid var(--hp-line);
        border-radius: 1.9rem;
        background:
            radial-gradient(34rem 22rem at 78% 0%, var(--hp-glow), transparent 70%),
            var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
        overflow: hidden;
    }
    .hp-obj::before {
        content: "";
        position: absolute;
        inset: 0;
        background-image:
            linear-gradient(var(--hp-line) 1px, transparent 1px),
            linear-gradient(90deg, var(--hp-line) 1px, transparent 1px);
        background-size: calc(100% / 7) 5.5rem;
        -webkit-mask-image: linear-gradient(160deg, #000, transparent 62%);
        mask-image: linear-gradient(160deg, #000, transparent 62%);
        opacity: 0.8;
        pointer-events: none;
    }
    {{-- The light of the day the acts are told across. Plan is the morning: paper, with the
       first light at one corner. Promote is the middle of the day: the stage is the sky
       itself, and what stands on it is white. Sell is the evening, further down. --}}
    #plan .hp-obj {
        background:
            radial-gradient(80% 78% at 10% 116%, rgba(34, 211, 238, 0.5), transparent 70%),
            radial-gradient(64% 58% at 94% 112%, rgba(78, 129, 250, 0.28), transparent 70%),
            linear-gradient(to bottom, #ffffff 0%, #f1faff 50%, #dff4fc 100%);
    }
    {{-- Low light, long shadows. --}}
    #plan .hp-obj .hp-poster,
    #plan .hp-obj .hp-card { box-shadow: 0 2px 4px rgba(10, 16, 32, 0.05), 0 48px 60px -32px rgba(12, 74, 110, 0.55); }
    #promote { --hp-soft: var(--hp-blue); }
    #promote .hp-obj {
        border-color: transparent;
        background:
            radial-gradient(38rem 24rem at 88% -12%, rgba(165, 243, 252, 0.55), transparent 68%),
            linear-gradient(155deg, #2456dc 0%, #1f78e4 52%, #0e9fe0 100%);
        box-shadow: 0 2px 4px rgba(10, 16, 32, 0.06), 0 34px 70px -34px rgba(36, 86, 220, 0.75);
    }
    #promote .hp-obj::before { background-image: linear-gradient(rgba(255, 255, 255, 0.16) 1px, transparent 1px), linear-gradient(90deg, rgba(255, 255, 255, 0.16) 1px, transparent 1px); opacity: 1; }
    .dark #plan .hp-obj {
        background:
            radial-gradient(70% 62% at 10% 114%, rgba(34, 211, 238, 0.44), transparent 70%),
            radial-gradient(60% 50% at 94% 110%, rgba(78, 129, 250, 0.22), transparent 70%),
            var(--hp-bg-2);
    }
    .dark #plan .hp-obj .hp-poster,
    .dark #plan .hp-obj .hp-card { box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.07), 0 40px 60px -30px rgba(0, 0, 0, 0.95); }
    .dark #promote .hp-obj {
        border-color: rgba(125, 165, 255, 0.28);
        background:
            radial-gradient(38rem 24rem at 88% -12%, rgba(56, 189, 248, 0.42), transparent 68%),
            linear-gradient(155deg, #0f3f8f 0%, #0b63a8 55%, #0a86b8 100%);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08), 0 34px 70px -34px rgba(0, 0, 0, 0.9);
    }
    .hp-card {
        position: relative;
        border: 1px solid var(--hp-line);
        border-radius: 1.15rem;
        background: var(--hp-bg-2);
        box-shadow: var(--hp-pop-shadow);
    }
    .dark .hp-card { background: #131a2e; }
    .hp-tile {
        display: inline-flex;
        flex: none;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        width: 3rem;
        height: 3.15rem;
        border-radius: 0.7rem;
        background: rgba(78, 129, 250, 0.12);
        line-height: 1;
    }
    .hp-tile b { font-size: 0.6rem; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: var(--hp-blue); }
    .hp-tile i { margin-top: 0.15rem; font-style: normal; font-size: 1.2rem; font-weight: 700; font-variation-settings: 'wght' 820; letter-spacing: -0.03em; }
    .hp-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.28rem 0.65rem;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .hp-pill-green { background: #dcfce7; color: #166534; }
    .hp-pill-blue { background: #dbeafe; color: #1e40af; }
    .dark .hp-pill-green { background: rgba(34, 197, 94, 0.18); color: #86efac; }
    .dark .hp-pill-blue { background: rgba(78, 129, 250, 0.22); color: #bfd3ff; }
    .hp-chip {
        position: absolute;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.55rem 0.9rem;
        border: 1px solid var(--hp-line);
        border-radius: 0.9rem;
        background: var(--hp-bg-2);
        box-shadow: var(--hp-pop-shadow);
        font-size: 0.82rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .dark .hp-chip { background: #131a2e; }
    .hp-chip svg { width: 1rem; height: 1rem; }
    .hp-ok {
        display: inline-flex;
        flex: none;
        align-items: center;
        justify-content: center;
        width: 1.4rem;
        height: 1.4rem;
        border-radius: 999px;
        background: #dcfce7;
        color: #15803d;
    }
    .dark .hp-ok { background: rgba(34, 197, 94, 0.2); color: #86efac; }
    .hp-ok svg { width: 0.8rem; height: 0.8rem; }

    {{-- Plan: the poster, read into an event --}}
    .hp-obj-ai {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        justify-items: center;
        align-items: center;
        gap: clamp(0.75rem, 2vw, 1.75rem);
        padding: clamp(1.25rem, 2.8vw, 2.6rem);
    }
    .hp-obj-ai .hp-poster { width: min(64%, 15rem); }
    .hp-obj-ai .hp-flow svg { transform: rotate(90deg); }
    .hp-obj-ai .hp-event { width: 100%; }
    @container (min-width: 33rem) {
        #hp .hp-obj-ai { grid-template-columns: minmax(0, 0.9fr) auto minmax(0, 1.1fr); column-gap: clamp(0.6rem, 2.2cqi, 1.5rem); justify-items: stretch; }
        #hp .hp-obj-ai .hp-synced { gap: 0.45rem; font-size: 0.76rem; white-space: nowrap; }
        #hp .hp-obj-ai .hp-event-top span { white-space: nowrap; }
        #hp .hp-obj-ai .hp-poster,
        #hp .hp-obj-ai .hp-event { min-width: 0; }
        #hp .hp-obj-ai .hp-poster { width: auto; }
        #hp .hp-obj-ai .hp-flow svg { transform: none; }
    }
    @container (min-width: 43rem) {
        #hp .hp-obj-ai .hp-field { padding: 0.75rem 0.85rem; font-size: 0.95rem; }
        #hp .hp-obj-ai .hp-event-top strong { font-size: 1.25rem; }
    }
    .hp-poster {
        position: relative;
        aspect-ratio: 3 / 4.1;
        overflow: hidden;
        border-radius: 0.9rem;
        background: #1a0f0a;
        box-shadow: var(--hp-pop-shadow);
        color: #fff5e6;
        transform: rotate(-3deg);
    }
    .hp-poster img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .hp-poster::after { content: ""; position: absolute; inset: 0; background: linear-gradient(to top, rgba(18, 8, 4, 0.94) 6%, rgba(18, 8, 4, 0.78) 34%, rgba(18, 8, 4, 0.3) 62%, rgba(18, 8, 4, 0.6)); }
    .hp-poster-type { position: absolute; inset: auto 0 0 0; z-index: 1; padding: 0 9% 9%; }
    .hp-poster-type small { display: block; font-family: var(--hp-mono); font-size: clamp(0.5rem, 1.5cqi, 0.68rem); font-weight: 700; letter-spacing: 0.2em; text-transform: uppercase; color: #ffd28a; text-shadow: 0 1px 8px rgba(0, 0, 0, 0.7); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .hp-poster-type strong { display: block; margin-top: 0.3em; font-size: clamp(1.4rem, 5.6cqi, 2.9rem); font-weight: 700; font-variation-settings: 'wght' 880; letter-spacing: -0.05em; line-height: 0.92; text-transform: uppercase; }
    .hp-poster-type > span { display: block; margin-top: 0.7em; font-size: clamp(0.62rem, 1.75cqi, 0.82rem); font-weight: 700; line-height: 1.4; }
    .hp-poster-top { position: absolute; inset: 7% 9% auto 9%; z-index: 1; display: flex; justify-content: space-between; font-family: var(--hp-mono); font-size: clamp(0.5rem, 0.8vw, 0.68rem); font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; }
    .hp-scan {
        position: absolute;
        inset: 0 0 auto 0;
        z-index: 2;
        height: 34%;
        background: linear-gradient(to bottom, transparent, rgba(34, 211, 238, 0.22) 85%, rgba(34, 211, 238, 0.95) 100%);
        border-bottom: 2px solid #67e8f9;
        box-shadow: 0 6px 22px rgba(34, 211, 238, 0.7);
        transform: translateY(-100%);
    }
    html.es-anim [data-reveal].is-revealed .hp-scan { animation: hp-scan 3.4s cubic-bezier(0.45, 0, 0.3, 1) 0.3s 2 both; }
    @keyframes hp-scan {
        0% { transform: translateY(-100%); opacity: 1; }
        80% { transform: translateY(300%); opacity: 1; }
        100% { transform: translateY(300%); opacity: 0; }
    }
    {{-- A line of the poster that has been read: ringed, with its number at the corner. The
       ring is drawn outside the line's own box, so the poster's type does not move. --}}
    .hp-read { position: relative; z-index: 3; }
    #hp .hp-poster .hp-read { width: fit-content; max-width: 100%; overflow: visible; overflow-wrap: anywhere; white-space: normal; }
    [dir="rtl"] #hp .hp-read::after { transform: translate(-50%, -50%); }
    .hp-read::before { content: ""; position: absolute; inset: -0.32em -0.5em; border: 1.5px solid #67e8f9; border-radius: 0.5em; background: rgba(34, 211, 238, 0.14); box-shadow: 0 0 14px rgba(34, 211, 238, 0.45); pointer-events: none; }
    .hp-read::after { content: attr(data-n); position: absolute; top: -0.32em; inset-inline-end: -0.5em; display: grid; place-items: center; width: 1.25rem; height: 1.25rem; border-radius: 999px; background: #67e8f9; font-family: var(--hp-display); font-size: 0.7rem; font-weight: 700; letter-spacing: 0; line-height: 1; color: #04101f; transform: translate(50%, -50%); pointer-events: none; }
    .hp-read-n { display: grid; flex: none; place-items: center; width: 1.25rem; height: 1.25rem; margin-inline-start: auto; border-radius: 999px; background: var(--hp-blue); font-size: 0.7rem; font-weight: 700; line-height: 1; color: var(--hp-bg-2); }
    html.es-anim [data-reveal] .hp-read::before,
    html.es-anim [data-reveal] .hp-read::after { opacity: 0; transition: opacity 0.45s ease; transition-delay: calc(var(--i, 0) * 0.18s + 0.4s); }
    html.es-anim [data-reveal].is-revealed .hp-read::before,
    html.es-anim [data-reveal].is-revealed .hp-read::after { opacity: 1; }
    .hp-flow { display: flex; flex-direction: column; gap: 0.35rem; color: var(--hp-blue); }
    .hp-flow svg { width: 1.75rem; height: 1.75rem; }
    .hp-event { padding: clamp(0.9rem, 1.6vw, 1.35rem); }
    .hp-event-top { display: flex; align-items: center; gap: 0.8rem; }
    .hp-event-top strong { display: block; font-size: 1.1rem; letter-spacing: -0.02em; line-height: 1.2; }
    .hp-event-top span { font-size: 0.82rem; color: var(--hp-ink-3); }
    .hp-fields { display: grid; gap: 0.5rem; margin-top: 1rem; }
    .hp-field > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .hp-field {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid rgba(78, 129, 250, 0.3);
        border-radius: 0.7rem;
        background: rgba(78, 129, 250, 0.08);
        font-size: 0.88rem;
        font-weight: 700; font-variation-settings: 'wght' 600;
        white-space: nowrap;
    }
    .hp-field svg { flex: none; width: 1rem; height: 1rem; color: var(--hp-blue); }
    .hp-synced {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        margin-top: 0.9rem;
        padding-top: 0.9rem;
        border-top: 1px dashed var(--hp-line-2);
        font-size: 0.8rem;
        font-weight: 700; font-variation-settings: 'wght' 600;
        color: var(--hp-ink-3);
    }
    .hp-synced svg { width: 1.1rem; height: 1.1rem; }
    .hp-synced i { margin-inline-start: auto; width: 0.5rem; height: 0.5rem; border-radius: 999px; background: #22d3ee; box-shadow: 0 0 0 0 rgba(34, 211, 238, 0.7); animation: hp-pulse 2.4s ease-out infinite; }
    @keyframes hp-pulse { 70%, 100% { box-shadow: 0 0 0 0.6rem rgba(34, 211, 238, 0); } }

    {{-- Promote: one schedule in three places, each named on the thing itself. The calendar
       embedded in a site of their own, the page behind the link in a bio, and the poster that
       is printed with its code. One composition at every width: the browser at the back, the
       phone and the poster in front of it, in proportions that follow the stage's own room. --}}
    .hp-obj-share { display: flex; flex-direction: column; min-height: clamp(22rem, 31vw, 29.5rem); padding: clamp(3.6rem, 12cqi, 5rem) clamp(1rem, 3vw, 2.5rem) 0; }
    .hp-out { position: relative; }
    .hp-out > .hp-chip { z-index: 4; bottom: calc(100% + 0.55rem); inset-inline-start: 0; }
    .hp-out.is-site { width: 100%; margin-top: auto; }
    .hp-out.is-phone { position: absolute; z-index: 2; inset-inline-end: 4%; bottom: 0; width: 44%; }
    .hp-out.is-qr { position: absolute; z-index: 3; inset-inline-start: 4%; bottom: 6%; width: 32%; }
    .hp-site-nav { display: flex; align-items: center; gap: clamp(0.6rem, 2.4cqi, 1.25rem); padding: 0.7rem clamp(1rem, 2vw, 1.5rem); border-bottom: 1px solid var(--hp-line); font-size: 0.78rem; white-space: nowrap; color: var(--hp-ink-3); }
    .hp-site-nav b { flex: 0 1 auto; min-width: 0; margin-inline-end: auto; overflow: hidden; font-size: 0.98rem; font-variation-settings: 'wght' 840; letter-spacing: -0.02em; text-overflow: ellipsis; color: var(--hp-ink); }
    .hp-site-nav .is-on { font-weight: 700; color: var(--hp-blue); }
    .hp-site-nav span { flex: none; }
    {{-- The name is never the thing that gives way: the site's other pages are. --}}
    @container (max-width: 47rem) {
        #hp .hp-site-nav span:not(.is-on) { display: none; }
    }
    .hp-phone { padding: 0.4rem 0.4rem 0; border-radius: 1.75rem 1.75rem 0 0; background: #0a1020; box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.14), 0 34px 60px -22px rgba(4, 16, 31, 0.75); }
    .hp-phone-screen { display: flex; flex-direction: column; gap: 0.5rem; aspect-ratio: 9 / 17; padding: 0.8rem 0.65rem 1.9rem; border-radius: 1.4rem 1.4rem 0 0; background: var(--hp-bg-2); color: var(--hp-ink); }
    .dark .hp-phone-screen { background: #131a2e; }
    .hp-phone-bar { align-self: center; max-width: 100%; margin-bottom: 0.2rem; overflow: hidden; padding: 0.18rem 0.6rem; border-radius: 999px; background: var(--hp-bg); font-family: var(--hp-mono); font-size: 0.5rem; text-overflow: ellipsis; white-space: nowrap; color: var(--hp-ink-2); }
    .dark .hp-phone-bar { background: rgba(255, 255, 255, 0.07); }
    .hp-phone-who { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: 0.3rem 0.5rem; padding-bottom: 0.3rem; }
    .hp-phone-who .hp-avatar { width: 2rem; height: 2rem; border-radius: 0.65rem; font-size: 0.9rem; }
    .hp-phone-who b { overflow: hidden; font-size: 0.78rem; letter-spacing: -0.01em; line-height: 1.2; text-overflow: ellipsis; white-space: nowrap; }
    .hp-phone-who .hp-follow { grid-column: 1 / -1; padding: 0.3rem; font-size: 0.66rem !important; text-align: center; }
    .hp-phone-row { display: flex; align-items: center; gap: 0.5rem; min-width: 0; padding: 0.4rem; border: 1px solid var(--hp-line); border-radius: 0.7rem; }
    .hp-phone-row .hp-tile { width: 2.1rem; height: 2.2rem; border-radius: 0.5rem; }
    .hp-phone-row .hp-tile b { font-size: 0.46rem; }
    .hp-phone-row .hp-tile i { font-size: 0.86rem; }
    .hp-phone-row > span:last-child { min-width: 0; }
    .hp-phone-row > span:last-child b { display: block; overflow: hidden; font-size: 0.72rem; line-height: 1.25; text-overflow: ellipsis; white-space: nowrap; }
    .hp-phone-row > span:last-child i { display: block; font-style: normal; font-size: 0.62rem; color: var(--hp-ink-3); }
    .hp-phone-cta { margin-top: auto; padding: 0.5rem; border-radius: 0.65rem; background: linear-gradient(100deg, #2b5fe3, #2f6fe9); font-size: 0.7rem; font-weight: 700; text-align: center; color: #fff; }
    {{-- The printed poster is paper in both modes, so its colours are literal. --}}
    .hp-qrp { display: flex; flex-direction: column; align-items: center; gap: 0.5rem; padding: 0.9rem 0.7rem 0.75rem; border-radius: 0.4rem; background: #fdfcf8; color: #0a1020; box-shadow: 0 26px 50px -18px rgba(4, 16, 31, 0.7); text-align: center; transform: rotate(-7deg); }
    .hp-qrp-top { max-width: 100%; overflow: hidden; font-family: var(--hp-mono); font-size: 0.5rem; font-weight: 700; letter-spacing: 0.16em; text-overflow: ellipsis; text-transform: uppercase; white-space: nowrap; color: #56617c; }
    .hp-qrp strong { font-size: clamp(0.72rem, 2.7cqi, 1.3rem); font-weight: 700; font-variation-settings: 'wght' 880; letter-spacing: -0.04em; line-height: 0.95; text-transform: uppercase; }
    .hp-qrp svg { width: 76%; height: auto; }
    {{-- The address breaks before its dot or not at all, never at a hyphen inside the name. --}}
    .hp-qrp-url { display: none; max-width: 100%; overflow: hidden; font-family: var(--hp-mono); font-size: 0.5rem; font-weight: 700; line-height: 1.35; color: #36405a; }
    .hp-qrp-url [data-cast] { display: inline-block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
    {{-- A narrow stage (a phone, or the column beside the words on a small laptop) has no room
       to stand the three in front of each other: the browser stands whole at the top and the
       phone and the poster under it, so no name lies over another thing's words. --}}
    @container (max-width: 36.99rem) {
        #hp .hp-obj-share { min-height: 0; padding-bottom: 0; }
        #hp .hp-out.is-site { margin-top: 0; margin-bottom: clamp(14.5rem, 62cqi, 20rem); }
        {{-- The browser shows its first event whole; the phone and the poster hang side by
           side over its foot, each with its name on its own top edge. --}}
        #hp .hp-site { border-bottom: 1px solid var(--hp-line); border-radius: 1.15rem; }
        #hp .hp-site .hp-row:nth-child(n+2) { display: none; }
        #hp .hp-site .hp-sched { padding-bottom: 3.25rem; }
        #hp .hp-out > .hp-chip { padding: 0.42rem 0.7rem; font-size: 0.76rem; }
        #hp .hp-out.is-phone > .hp-chip { bottom: calc(100% - 0.95rem); inset-inline: auto -0.35rem; }
        #hp .hp-out.is-qr > .hp-chip { bottom: calc(100% - 0.7rem); inset-inline-start: -0.35rem; }
        #hp .hp-out.is-qr { bottom: 9%; width: 34%; }
    }
    @container (min-width: 37rem) {
        #hp .hp-out.is-site { width: 58%; margin-inline-start: 19.5%; }
        #hp .hp-out.is-phone { inset-inline-end: 4.5%; width: 26%; }
        #hp .hp-out.is-qr { inset-inline-start: 4.5%; bottom: 9%; width: 20%; }
        #hp .hp-qrp-url { display: block; }
    }
    {{-- Beside a stage that is the sky's own blue, a blue button is one more piece of sky. --}}
    #promote .hp-beat-copy .hp-btn-primary { background: var(--hp-ink); color: var(--hp-bg); box-shadow: 0 14px 30px -14px rgba(10, 16, 32, 0.75); }
    #promote .hp-beat-copy .hp-btn-primary:hover { box-shadow: 0 20px 38px -14px rgba(10, 16, 32, 0.85), 0 0 0 1px var(--hp-blue); }
    .hp-browser { overflow: hidden; border-bottom: 0; border-radius: 1.15rem 1.15rem 0 0; }
    .hp-browser-bar { display: flex; align-items: center; gap: 0.4rem; padding: 0.7rem 0.9rem; border-bottom: 1px solid var(--hp-line); background: var(--hp-bg); }
    .dark .hp-browser-bar { background: #0c1120; }
    .hp-browser-bar i { width: 0.65rem; height: 0.65rem; border-radius: 999px; background: #ff5f57; }
    .hp-browser-bar i:nth-child(2) { background: #febc2e; }
    .hp-browser-bar i:nth-child(3) { background: #28c840; }
    .hp-url { min-width: 0; margin-inline: auto; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: 0.2rem 0.9rem; border-radius: 0.5rem; background: var(--hp-bg-2); font-family: var(--hp-mono); font-size: 0.74rem; color: var(--hp-ink-2); box-shadow: inset 0 0 0 1px var(--hp-line); }
    .dark .hp-url { background: rgba(255, 255, 255, 0.07); }
    @container (max-width: 21rem) {
        #hp .hp-url { padding-inline: 0.5rem; font-size: 0.66rem; }
    }
    .hp-sched { padding: clamp(1rem, 2vw, 1.5rem); }
    .hp-sched-head { display: flex; align-items: center; gap: 0.85rem; padding-bottom: 1.1rem; }
    .hp-avatar { display: inline-flex; flex: none; align-items: center; justify-content: center; width: 3rem; height: 3rem; border-radius: 0.9rem; background: linear-gradient(135deg, #4e81fa, #22d3ee); font-size: 1.25rem; font-weight: 700; font-variation-settings: 'wght' 860; color: #fff; }
    .hp-sched-head strong { display: block; font-size: 1.1rem; letter-spacing: -0.02em; line-height: 1.2; overflow-wrap: anywhere; }
    .hp-sched-head div { min-width: 0; }
    .hp-sched-head div span { display: block; font-size: 0.82rem; line-height: 1.35; color: var(--hp-ink-3); text-wrap: balance; }
    .hp-follow { margin-inline-start: auto; padding: 0.4rem 1rem; border-radius: 999px; background: linear-gradient(100deg, #2b5fe3, #2f6fe9); font-size: 0.78rem !important; font-weight: 700; color: #fff !important; }
    .hp-rows { display: grid; gap: 0.6rem; }
    .hp-row { display: flex; align-items: center; gap: 0.8rem; padding: 0.65rem 0.75rem; border: 1px solid var(--hp-line); border-radius: 0.9rem; }
    .hp-row strong { display: block; font-size: 0.95rem; letter-spacing: -0.01em; line-height: 1.25; }
    .hp-row span { font-size: 0.8rem; color: var(--hp-ink-3); }
    .hp-row .hp-pill { margin-inline-start: auto; }
    html.es-anim [data-reveal] .hp-chip { opacity: 0; transform: translateY(10px) scale(0.94); transition: opacity 0.5s ease, transform 0.6s cubic-bezier(0.22, 1, 0.36, 1); transition-delay: calc(var(--i, 0) * 0.16s + 0.45s); }
    html.es-anim [data-reveal].is-revealed .hp-chip { opacity: 1; transform: none; }

    {{-- Sell: tickets on sale --}}
    .hp-obj-sell { display: grid; place-items: center; align-content: center; padding: 6.5rem clamp(1.25rem, 3vw, 2.75rem) clamp(1.25rem, 3vw, 2.75rem); }
    .hp-checkout { width: min(100%, 30rem); padding: clamp(1rem, 1.8vw, 1.6rem); }
    .hp-checkout-head { display: flex; align-items: center; gap: 0.8rem; padding-bottom: 1rem; border-bottom: 1px solid var(--hp-line); }
    .hp-checkout-head strong { display: block; font-size: 1.1rem; letter-spacing: -0.02em; line-height: 1.2; }
    .hp-checkout-head span { font-size: 0.82rem; color: var(--hp-ink-3); }
    .hp-tt { display: flex; align-items: center; gap: 0.75rem; padding: 0.8rem 0; border-bottom: 1px solid var(--hp-line); }
    .hp-tt strong { display: block; font-size: 0.95rem; line-height: 1.25; }
    .hp-tt small { font-size: 0.78rem; color: var(--hp-ink-3); }
    .hp-tt-price { margin-inline-start: auto; font-weight: 700; font-variant-numeric: tabular-nums; }
    .hp-qty { display: inline-flex; flex: none; align-items: center; gap: clamp(0.3rem, 1.4cqi, 0.55rem); padding: 0.2rem 0.3rem; border: 1px solid var(--hp-line-2); border-radius: 0.6rem; font-size: 0.85rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .hp-qty b { display: inline-flex; align-items: center; justify-content: center; width: 1.4rem; height: 1.4rem; border-radius: 0.4rem; background: var(--hp-bg-3); font-weight: 700; color: var(--hp-ink-2); }
    .hp-code { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.85rem; font-size: 0.82rem; color: var(--hp-ink-2); }
    .hp-code b { min-width: 6.5rem; min-height: 1.5rem; padding: 0.15rem 0.5rem; border: 1px dashed var(--hp-line-2); border-radius: 0.4rem; font-family: var(--hp-mono); font-size: 0.76rem; letter-spacing: 0.06em; }
    .hp-sum { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; padding-top: 0.7rem; font-size: 0.9rem; color: var(--hp-ink-2); }
    .hp-sum b { font-weight: 700; font-variant-numeric: tabular-nums; color: var(--hp-ink); }
    .hp-sum.is-zero b { color: #15803d; }
    .dark .hp-sum.is-zero b { color: #86efac; }
    .hp-code + .hp-sum { margin-top: 0.85rem; border-top: 1px solid var(--hp-line); }
    .hp-payout { position: relative; display: flex; align-items: center; justify-content: center; gap: 0.5rem; width: min(100%, 30rem); margin-top: 1rem; text-wrap: balance; font-size: 0.86rem; font-weight: 700; font-variation-settings: 'wght' 600; color: var(--hp-ink-2); text-align: center; }
    .hp-payout svg { flex: none; width: 1rem; height: 1rem; }
    .hp-pay { display: flex; align-items: center; justify-content: center; gap: 0.5rem; margin-top: 1rem; padding: 0.8rem; border-radius: 0.8rem; background: linear-gradient(100deg, #2b5fe3, #2f6fe9); font-size: 0.95rem; font-weight: 700; color: #fff; }
    .hp-zero {
        position: absolute;
        top: 0.7rem;
        right: 0.7rem;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        width: 5.6rem;
        aspect-ratio: 1;
        border-radius: 999px;
        background: var(--hp-ink);
        color: var(--hp-bg);
        box-shadow: var(--hp-pop-shadow);
        transform: rotate(10deg);
        text-align: center;
        line-height: 1;
    }
    @container (min-width: 33rem) {
        #hp .hp-obj-sell { padding-top: clamp(1.25rem, 3vw, 2.75rem); }
        #hp .hp-zero { top: 7%; right: 4.5%; width: clamp(5.5rem, 18cqi, 7.5rem); }
        #hp .hp-zero b { font-size: clamp(1.7rem, 6cqi, 2.5rem); }
        #hp .hp-zero span { font-size: clamp(0.5rem, 1.5cqi, 0.62rem); }
    }
    .hp-zero b { font-size: 1.7rem; font-weight: 700; font-variation-settings: 'wght' 880; letter-spacing: -0.05em; }
    .hp-zero span { margin-top: 0.3em; font-family: var(--hp-mono); font-size: 0.625rem; letter-spacing: 0.06em !important; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; }

    {{-- The evening: Sell's first piece, the full width of the window, and a thing of the day
       only. The sky over it runs from the page's own ground through the day's blue into blue
       hour, which the whole scene stands in, and reaches the night's black only at its foot,
       where the band takes over. What is written on it is light and what stands on it stands
       free, as the ticket does in the night, so every colour here is literal. At night, where
       the page is dark already, none of this applies: the scene is drawn as the other acts'
       are, and the band below it is the one lit room. --}}
    .hp-eve { position: relative; }
    html:not(.dark) #hp .hp-eve {
        isolation: isolate;
        padding-top: clamp(9.5rem, 17vh, 12.5rem);
        {{-- One line of the night first: the foot of the sky and the head of the band rarely
           meet on a whole pixel. The words start below the 11rem line at any width, where
           the sky is already the deep blue they are measured against. --}}
        background:
            linear-gradient(#050814, #050814) bottom / 100% 1px no-repeat,
            linear-gradient(to bottom, var(--hp-bg) 0, #cfe0ff 2rem, #8fb4fb 4.5rem, #4e81fa 7.25rem, #2a57cf 10rem, #183b9c 13.5rem, #102a78 18rem, #0c1e5a 25rem, #081340 calc(100% - 9rem), #050814 100%);
        color: #eef2ff;
    }
    html:not(.dark) #hp .hp-eve .hp-run::before { background: rgba(169, 198, 255, 0.34); }
    html:not(.dark) #hp .hp-eve .hp-beat-copy .hp-kicker { color: #e3ebff; }
    html:not(.dark) #hp .hp-eve .hp-soft { color: #a9c6ff; }
    html:not(.dark) #hp .hp-eve .hp-beat-copy > p { color: #dbe3f7; }
    html:not(.dark) #hp .hp-eve .hp-paid { color: #c9d6f5; }
    html:not(.dark) #hp .hp-eve .hp-more { color: #cfe0ff; }
    html:not(.dark) #hp .hp-eve .hp-obj { border: 0; background: transparent; box-shadow: none; overflow: visible; }
    html:not(.dark) #hp .hp-eve .hp-obj::before { display: none; }
    html:not(.dark) #hp .hp-eve .hp-card { color: var(--hp-ink); }
    html:not(.dark) #hp .hp-eve .hp-checkout { box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.14), 0 0 120px -14px rgba(141, 176, 255, 0.85), 0 40px 80px -30px rgba(2, 8, 32, 0.9); }
    html:not(.dark) #hp .hp-eve .hp-payout { color: #dbe3f7; }
    html:not(.dark) #hp .hp-eve .hp-zero { background: linear-gradient(135deg, #a5f3fc, #22d3ee); color: #04101f; box-shadow: 0 0 54px rgba(34, 211, 238, 0.6), 0 18px 40px -16px rgba(2, 8, 32, 0.9); }
    {{-- The night of the show, where Sell ends. The band is the full width of the window and
       dark in both modes (so its colours are literal). The page's light follows the story: by
       day the evening above it is its dusk, and a dawn below it breaks into the ground of the
       section that follows (--hp-dawn); at night, where the whole page is already dark, the
       band is the one lit room, with a dusk and a dawn of its own. Its lights are layers of
       their own, so the band itself is one flat colour under the text. --}}
    .hp-night {
        position: relative;
        isolation: isolate;
        z-index: 1;
        overflow: hidden;
        overflow: clip;
        --hp-dawn: var(--hp-bg-2);
        {{-- One pixel over the evening's foot, for the same reason as the line above. The
           door's own scene brings the room it needs above it. --}}
        margin-block: -1px 0;
        {{-- Room for the room of lights and the dawn under it, and little more: at 31rem the band
           ended on most of a screen of dark. --}}
        padding-block: 0 clamp(22rem, 12vw + 15rem, 26rem);
        {{-- The dark stops two pixels short of the band's bottom edge. The band rarely ends
           on a whole pixel, and a browser that draws the dark and then the dawn over it, each
           softened at that edge, leaves a grey hairline the width of the window. --}}
        background: linear-gradient(#050814, #050814) 0 0 / 100% calc(100% - 2px) no-repeat;
        color: #eef2ff;
    }
    .hp-night::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -1;
        background:
            linear-gradient(to bottom, #050814 0, rgba(5, 8, 20, 0) 9rem) top / 100% 9rem no-repeat,
            radial-gradient(60% 9rem at 50% 100%, var(--hp-dawn), rgba(255, 255, 255, 0) 72%) bottom / 100% 9rem no-repeat,
            linear-gradient(to top, var(--hp-dawn) 0, var(--hp-dawn) 2px, #bfe3f6 2.6rem, #4f9fd0 5.8rem, #16306a 9.6rem, rgba(5, 8, 20, 0) 14.5rem) bottom / 100% 14.5rem no-repeat,
            radial-gradient(52rem 30rem at 72% 26%, rgba(47, 102, 234, 0.42), transparent 70%),
            radial-gradient(34rem 22rem at 14% 78%, rgba(34, 211, 238, 0.16), transparent 70%);
    }
    .dark .hp-night {
        --hp-dawn: var(--hp-bg-3);
        margin-block: clamp(1.5rem, 4vw, 3.5rem) 0;
        padding-top: clamp(8rem, 15vh, 11rem);
        background: linear-gradient(#111d5a, #111d5a) 0 2px / 100% calc(100% - 4px) no-repeat;
    }
    .dark .hp-night::before {
        background:
            linear-gradient(to bottom, var(--hp-bg) 0, var(--hp-bg) 2px, rgba(17, 29, 90, 0) 9rem) top / 100% 9rem no-repeat,
            linear-gradient(to top, var(--hp-dawn) 0, var(--hp-dawn) 2px, rgba(17, 29, 90, 0) 9rem) bottom / 100% 9rem no-repeat,
            radial-gradient(60rem 34rem at 72% 30%, rgba(78, 129, 250, 0.95), transparent 72%),
            radial-gradient(40rem 26rem at 14% 78%, rgba(34, 211, 238, 0.42), transparent 70%),
            radial-gradient(70rem 20rem at 50% 100%, rgba(14, 165, 233, 0.35), transparent 75%);
    }
    .hp-night .hp-run::before { background: rgba(125, 165, 255, 0.3); }
    .hp-night .hp-beat-copy .hp-h3 { font-size: clamp(2.5rem, 4.6vw, 4.9rem); line-height: 0.98; }
    .hp-night .hp-beat-copy > p { font-size: clamp(1.125rem, 0.4vw + 1.05rem, 1.3rem); }
    .hp-night .hp-beat-copy > p { color: #c5cde2; }
    :is(.hp-night, html:not(.dark) .hp-eve) .hp-step { border-color: rgba(125, 165, 255, 0.5); background: #0d1430; color: #eef2ff; box-shadow: 0 0 0 4px rgba(78, 129, 250, 0.16), 0 0 44px rgba(34, 211, 238, 0.4); }
    :is(.hp-night, html:not(.dark) .hp-eve) .hp-step b { color: #9fb1d6; }
    :is(.hp-night, html:not(.dark) .hp-eve) .hp-step .hp-vbars { background: linear-gradient(100deg, #4e81fa, #22d3ee); }
    :is(.hp-night, html:not(.dark) .hp-eve) .hp-step .hp-vbars i { background: rgba(4, 16, 31, 0.26); }
    :is(.hp-night, html:not(.dark) .hp-eve) .hp-step .hp-vbars i.is-done::after { background: #04101f; opacity: 0.55; }
    :is(.hp-night, html:not(.dark) .hp-eve) .hp-step .hp-vbars i.is-now::after { background: #04101f; }
    {{-- The room under the band is not the tile's to ride over: it lets go with the words. --}}
    .hp-night .hp-run > .hp-step { margin-bottom: clamp(5rem, 9vw, 9rem); }
    .hp-night .hp-more { color: #a9c3ff; }
    .hp-night .hp-ink-grad { background-image: linear-gradient(100deg, #7da5ff 0%, #38bdf8 55%, #67e8f9 100%); }
    .hp-doors { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.6rem; margin-top: 1.75rem; }
    .hp-doors > span { display: flex; flex-direction: column; gap: 0.2rem; min-width: 0; padding: 0.8rem 0.85rem; border: 1px solid rgba(125, 165, 255, 0.24); border-radius: 0.9rem; background: rgba(13, 20, 48, 0.7); font-family: var(--hp-mono); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; white-space: nowrap; color: #9fb1d6; }
    .hp-doors b { font-family: var(--hp-display); font-size: clamp(1.1rem, 1.35vw, 1.5rem); font-weight: 700; font-variation-settings: 'wght' 840; letter-spacing: -0.03em; line-height: 1; text-transform: none; white-space: nowrap; color: #67e8f9; text-shadow: 0 0 22px rgba(34, 211, 238, 0.6); }
    .hp-obj-door {
        display: grid;
        place-items: center;
        background: transparent;
        box-shadow: none;
        overflow: visible;
    }
    .hp-obj-door::before { display: none; }
    .hp-beams {
        position: absolute;
        inset: -12% 0 0 0;
        background: conic-gradient(from 0deg at 50% -8%, transparent 150deg, rgba(103, 232, 249, 0.26) 163deg, transparent 172deg, rgba(125, 165, 255, 0.4) 180deg, transparent 188deg, rgba(103, 232, 249, 0.24) 197deg, transparent 210deg);
        -webkit-mask-image: linear-gradient(to bottom, #000 30%, transparent 92%);
        mask-image: linear-gradient(to bottom, #000 30%, transparent 92%);
        pointer-events: none;
    }
    .hp-obj-door { min-height: clamp(26rem, 40vw, 38rem); border: 0; }
    html.es-anim .hp-obj-door.is-revealed .hp-beams { transform-origin: 50% 0; animation: hp-beams 11s ease-in-out infinite alternate; }
    @keyframes hp-beams { from { transform: rotate(-4deg); } to { transform: rotate(4deg); } }
    {{-- The room. Five rows of thirty, the far row narrow and faint and the near one the width of
       the window, so the lights stand back from it without a 3D transform to flatten them. --}}
    .hp-room { position: absolute; inset-inline: 0; bottom: clamp(11rem, 9vw + 6.5rem, 13rem); pointer-events: none; }
    .hp-room-cap { margin-bottom: clamp(1.6rem, 2.8vw, 2.75rem); font-family: var(--hp-mono); font-size: 0.8rem; font-weight: 700; letter-spacing: 0.16em; text-align: center; text-transform: uppercase; color: #9fb1d6; }
    .hp-room-cap b { display: block; margin-bottom: 0.5rem; font-family: var(--hp-display); font-size: clamp(2.75rem, 5vw, 4.75rem); font-variation-settings: 'wght' 860; letter-spacing: -0.04em; line-height: 0.9; color: #67e8f9; text-shadow: 0 0 22px rgba(34, 211, 238, 0.6); vertical-align: -0.12em; }
    .hp-crowd { position: relative; display: grid; justify-items: center; }
    .hp-crowd::before { content: ""; position: absolute; top: -4.5rem; left: 50%; width: 52%; height: 7rem; background: radial-gradient(closest-side, rgba(103, 232, 249, 0.3), rgba(78, 129, 250, 0.12) 55%, transparent); transform: translateX(-50%); pointer-events: none; }
    .hp-crowd > span { display: flex; justify-content: space-between; width: var(--w); margin-top: var(--g); opacity: var(--o); }
    .hp-crowd > span:nth-child(1) { --w: 46%; --k: 0.4; --g: 0; --o: 0.45; }
    .hp-crowd > span:nth-child(2) { --w: 58%; --k: 0.53; --g: 0.7rem; --o: 0.6; }
    .hp-crowd > span:nth-child(3) { --w: 73%; --k: 0.68; --g: 1rem; --o: 0.78; }
    .hp-crowd > span:nth-child(4) { --w: 91%; --k: 0.84; --g: 1.4rem; --o: 0.92; }
    .hp-crowd > span:nth-child(5) { --w: 112%; --k: 1; --g: 1.9rem; --o: 1; }
    .hp-crowd i { width: calc(var(--k) * clamp(0.5rem, 1.3vw, 1.2rem)); aspect-ratio: 1; border-radius: 999px; background: #3a4a80; opacity: 0.55; }
    .hp-crowd i.is-in { background: #67e8f9; opacity: 1; box-shadow: 0 0 0.7rem rgba(34, 211, 238, 0.9); }
    html.es-anim .hp-room:not(.is-revealed) .hp-crowd i.is-in { background: #3a4a80; opacity: 0.55; box-shadow: none; }
    html.es-anim .hp-room.is-revealed .hp-crowd i.is-in { animation: hp-seat 0.6s ease-out both; animation-delay: calc(var(--i) * 14ms + 0.3s); }
    @keyframes hp-seat {
        0% { background: #3a4a80; opacity: 0.55; box-shadow: none; transform: scale(1); }
        50% { background: #fff; opacity: 1; transform: scale(1.9); }
        100% { background: #67e8f9; opacity: 1; box-shadow: 0 0 0.7rem rgba(34, 211, 238, 0.9); transform: scale(1); }
    }
    .hp-ticket-wrap { position: relative; transform: rotate(-4deg); filter: drop-shadow(0 0 46px rgba(78, 129, 250, 0.6)) drop-shadow(0 30px 40px rgba(0, 0, 0, 0.6)); }
    {{-- Foil: a band of light across the ticket that sits where the pointer is (the shared tilt
       script hands over --gx and --gy). Blue, cyan and white only. --}}
    .hp-ticket::after {
        content: "";
        position: absolute;
        inset: 0;
        border-radius: inherit;
        background: linear-gradient(115deg, transparent 22%, rgba(103, 232, 249, 0.5) 40%, rgba(255, 255, 255, 0.85) 50%, rgba(125, 165, 255, 0.5) 60%, transparent 78%);
        background-size: 260% 260%;
        background-position: var(--gx, 50%) var(--gy, 50%);
        mix-blend-mode: soft-light;
        opacity: 0;
        transition: opacity 0.35s ease;
        pointer-events: none;
    }
    .hp-ticket-wrap:hover .hp-ticket::after { opacity: 1; }
    html.es-anim [data-reveal] .hp-chip-in { transition-delay: 2.4s; }
    .hp-ticket {
        position: relative;
        width: clamp(14rem, 24vw, 23rem);
        border-radius: 1.3rem;
        background: #f8fafc;
        color: #0a1020;
        -webkit-mask-image: radial-gradient(circle 0.7rem at 0 var(--hp-tear), transparent 98%, #000), radial-gradient(circle 0.7rem at 100% var(--hp-tear), transparent 98%, #000);
        mask-image: radial-gradient(circle 0.7rem at 0 var(--hp-tear), transparent 98%, #000), radial-gradient(circle 0.7rem at 100% var(--hp-tear), transparent 98%, #000);
        -webkit-mask-composite: source-in;
        mask-composite: intersect;
        --hp-tear: 5.6rem;
    }
    .hp-ticket-head { padding: 1rem 1.15rem 1.1rem; border-radius: 1.3rem 1.3rem 0 0; background: linear-gradient(120deg, #2b5fe3, #0ea5e9 70%, #22d3ee); color: #fff; }
    .hp-ticket-head small { display: block; font-family: var(--hp-mono); font-size: 0.6rem; font-weight: 700; letter-spacing: 0.2em; text-transform: uppercase; opacity: 0.85; }
    .hp-ticket-head strong { display: block; margin-top: 0.25rem; font-size: 1.45rem; font-weight: 700; font-variation-settings: 'wght' 840; letter-spacing: -0.03em; line-height: 1.1; }
    .hp-ticket-head > span { display: block; margin-top: 0.2rem; font-size: 0.78rem; font-weight: 700; font-variation-settings: 'wght' 600; opacity: 0.92; }
    .hp-ticket-body { position: relative; padding: 1.3rem 1.15rem 1rem; border-top: 2px dashed rgba(10, 16, 32, 0.22); }
    .hp-ticket-qr { position: relative; width: 62%; margin-inline: auto; }
    .hp-ticket-qr svg { display: block; width: 100%; height: auto; }
    #hp .hp-ticket-qr .es-laser { left: -8%; right: -8%; }
    .hp-ticket-foot { display: flex; justify-content: space-between; margin-top: 0.9rem; font-family: var(--hp-mono); font-size: 0.7rem; font-weight: 700; letter-spacing: 0.06em; color: #56617c; }
    .hp-night .hp-chip { border-color: rgba(125, 165, 255, 0.28); background: #101833; color: #eef2ff; box-shadow: 0 18px 40px -16px rgba(0, 0, 0, 0.9), 0 0 30px -8px rgba(34, 211, 238, 0.5); }
    .hp-chip-in { top: 5%; right: 5%; }
    @container (min-width: 33rem) {
        #hp .hp-chip-in { top: 14%; right: 9%; }
    }

    {{-- Promote: the digest that goes out by itself, beside the schedule's follower count and the
       week's visits. The digest goes to confirmed subscribers; the followers are a second audience. --}}
    .hp-obj-grow { display: grid; grid-template-columns: minmax(0, 1fr); align-content: center; gap: 1.1rem; padding: clamp(1.25rem, 3vw, 2.75rem); }
    @container (min-width: 35rem) {
        #hp .hp-obj-grow { grid-template-columns: minmax(0, 1.08fr) minmax(0, 0.92fr); align-items: center; gap: 0; }
        {{-- The three stand as things on a table do: the count over the letter's corner, the chart below its foot. --}}
        #hp .hp-grow-side { position: relative; z-index: 1; margin-inline-start: -2rem; }
        #hp .hp-fans { transform: translateY(-1.1rem); }
        #hp .hp-chart { transform: translateY(0.9rem); }
    }
    {{-- Later the same day: the light has come down to the foot of the stage. --}}
    #grow .hp-obj { background: radial-gradient(42rem 22rem at 8% 118%, rgba(165, 243, 252, 0.62), transparent 68%), linear-gradient(175deg, #1b49cc 0%, #1c6fdf 55%, #16a9e6 100%); }
    .dark #grow .hp-obj { background: radial-gradient(42rem 22rem at 8% 118%, rgba(56, 189, 248, 0.45), transparent 68%), linear-gradient(175deg, #10286e 0%, #0d4a8e 55%, #0a7ab0 100%); }
    .hp-grow-side { display: grid; gap: 1.1rem; min-width: 0; }
    @container (min-width: 26rem) and (max-width: 34.99rem) {
        {{-- One column of stage, but wide enough for the two small cards to stand side by side. --}}
        #hp .hp-grow-side { grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr); align-items: start; }
        #hp .hp-fans { flex-direction: column; align-items: flex-start; }
    }
    .hp-mail { display: flex; flex-direction: column; padding: clamp(1rem, 1.8vw, 1.4rem); }
    .hp-mail-head { display: flex; align-items: center; gap: 0.7rem; padding-bottom: 0.9rem; border-bottom: 1px solid var(--hp-line); }
    .hp-mail-head .hp-avatar { width: 2.4rem; height: 2.4rem; border-radius: 0.75rem; font-size: 1.05rem; }
    .hp-mail-head > span:nth-child(2) { min-width: 0; }
    .hp-mail-head b { display: block; overflow: hidden; font-size: 0.92rem; line-height: 1.25; text-overflow: ellipsis; white-space: nowrap; }
    .hp-mail-head i { display: block; font-style: normal; font-size: 0.76rem; color: var(--hp-ink-3); }
    .hp-mail-subject { margin-top: 0.9rem; font-size: clamp(1.05rem, 3cqi, 1.5rem); white-space: nowrap; font-weight: 700; font-variation-settings: 'wght' 840; letter-spacing: -0.03em; line-height: 1.1; }
    .hp-mail-rows { display: grid; gap: 0.45rem; margin-top: 0.9rem; }
    .hp-mail-rows > span { display: flex; align-items: center; gap: 0.7rem; min-width: 0; padding: 0.5rem 0.6rem; border: 1px solid var(--hp-line); border-radius: 0.8rem; }
    .hp-mail-rows > span > span:last-child { min-width: 0; }
    .hp-mail-rows > span > span:last-child b { display: block; overflow: hidden; font-size: 0.9rem; line-height: 1.25; text-overflow: ellipsis; white-space: nowrap; }
    .hp-mail-rows > span > span:last-child i { display: block; font-style: normal; font-size: 0.76rem; color: var(--hp-ink-3); }
    .hp-mail .hp-pay { margin-top: 0.9rem; }
    .hp-mail-foot { display: flex; align-items: center; justify-content: center; gap: 0.45rem; margin-top: 0.75rem; font-size: 0.8rem; font-weight: 700; font-variation-settings: 'wght' 600; color: var(--hp-ink-3); }
    .hp-mail-foot .hp-ok { width: 1.15rem; height: 1.15rem; }
    .hp-chart { padding: clamp(0.9rem, 1.6vw, 1.25rem); }
    .hp-chart-head { display: flex; align-items: baseline; justify-content: space-between; gap: 0.75rem; }
    .hp-chart-head strong { font-size: clamp(1.4rem, 2.2vw, 1.9rem); font-weight: 700; font-variation-settings: 'wght' 840; letter-spacing: -0.04em; line-height: 1; }
    .hp-chart-head span { font-size: 0.72rem; line-height: 1.3; text-align: end; white-space: nowrap; color: var(--hp-ink-3); }
    .hp-bars { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); align-items: end; gap: clamp(0.3rem, 0.8vw, 0.6rem); height: clamp(4.75rem, 8vw, 6.75rem); margin-top: 1rem; }
    .hp-bars .es-bar { border-radius: 0.4rem 0.4rem 0.12rem 0.12rem; background: linear-gradient(to top, rgba(78, 129, 250, 0.35), rgba(78, 129, 250, 0.6)); }
    .hp-bars .es-bar.is-peak { background: linear-gradient(to top, #2f66ea, #22d3ee); box-shadow: 0 0 26px rgba(34, 211, 238, 0.5); }
    .hp-days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: clamp(0.3rem, 0.8vw, 0.6rem); margin-top: 0.45rem; text-align: center; font-family: var(--hp-mono); font-size: 0.58rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--hp-ink-3); }
    .hp-days .is-peak { color: var(--hp-blue); }
    .hp-fans { display: flex; align-items: center; gap: 0.9rem; padding: 0.9rem 1.1rem; }
    .hp-faces { display: flex; }
    .hp-faces i { display: inline-flex; align-items: center; justify-content: center; width: 2.4rem; height: 2.4rem; margin-inline-start: -0.6rem; border: 2px solid var(--hp-bg-2); border-radius: 999px; font-style: normal; font-size: 0.8rem; font-weight: 700; color: #fff; }
    .dark .hp-faces i { border-color: #131a2e; }
    .hp-faces i:first-child { margin-inline-start: 0; }
    .hp-faces i.is-more { width: auto; min-width: 2.4rem; padding-inline: 0.5rem; background: var(--hp-bg-3); font-size: 0.72rem; color: var(--hp-ink-2); }
    .hp-fans strong { display: block; font-size: 1.15rem; font-variation-settings: 'wght' 820; letter-spacing: -0.02em; line-height: 1.2; }
    .hp-fans span { font-size: 0.8rem; color: var(--hp-ink-3); }

    {{-- ---------------------------------------------------------------
       4. The booking page's stage (appointments are the second half of Plan, above)
       --------------------------------------------------------------- --}}

    .hp-obj-book { display: grid; place-items: center; padding: clamp(1.25rem, 3vw, 2.75rem) clamp(1rem, 2.6vw, 2.5rem) clamp(2rem, 3.4vw, 3rem); }
    .hp-obj-book .hp-book-wrap { width: 100%; max-width: 37rem; }
    .hp-beat-copy > p strong { color: var(--hp-ink); }
    .hp-beat-copy .hp-checks { margin-top: 1.5rem; font-size: 1rem; }
    .hp-checks { display: grid; gap: 0.85rem; margin-top: 1.75rem; }
    .hp-checks li { display: flex; align-items: flex-start; gap: 0.75rem; color: var(--hp-ink-2); }
    .hp-checks .hp-ok { margin-top: 0.15rem; background: rgba(78, 129, 250, 0.14); color: var(--hp-blue); }
    .hp-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem 1.5rem; margin-top: 2.25rem; }
    .hp-book-wrap { position: relative; }
    .hp-book { overflow: hidden; border-radius: 1.4rem; }
    .hp-book-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; padding: clamp(1.1rem, 2.4vw, 1.9rem); }
    @container (min-width: 31rem) {
        #hp .hp-book-grid { grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); }
    }
    .hp-month-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.8rem; }
    .hp-month-head strong { font-size: 1.1rem; letter-spacing: -0.02em; }
    .hp-month-head span { display: flex; gap: 0.35rem; }
    .hp-month-head i { display: inline-flex; align-items: center; justify-content: center; width: 1.7rem; height: 1.7rem; border: 1px solid var(--hp-line-2); border-radius: 0.5rem; font-style: normal; color: var(--hp-ink-3); }
    .hp-month { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 0.2rem; text-align: center; font-variant-numeric: tabular-nums; }
    .hp-month b { padding-bottom: 0.3rem; font-family: var(--hp-mono); font-size: 0.66rem; font-weight: 700; letter-spacing: 0.08em; color: var(--hp-ink-3); }
    .hp-month span { position: relative; display: flex; align-items: center; justify-content: center; aspect-ratio: 1; border-radius: 0.6rem; font-size: 0.88rem; font-weight: 700; font-variation-settings: 'wght' 600; }
    .hp-month .is-off { color: var(--hp-ink-3); opacity: 0.55; }
    .hp-month .is-open::after { content: ""; position: absolute; bottom: 12%; left: 50%; width: 0.28rem; height: 0.28rem; margin-left: -0.14rem; border-radius: 999px; background: #0ea5e9; }
    .hp-month .is-pick { background: linear-gradient(120deg, #2b5fe3, #2f6fe9); color: #fff; font-weight: 700; box-shadow: 0 8px 18px -8px rgba(47, 102, 234, 0.9); }
    .hp-legend { display: flex; flex-wrap: wrap; gap: 0.4rem 1rem; margin-top: 0.9rem; padding-top: 0.8rem; border-top: 1px solid var(--hp-line); font-size: 0.76rem; color: var(--hp-ink-3); }
    .hp-legend span { display: inline-flex; align-items: center; gap: 0.4rem; }
    .hp-legend i { width: 0.55rem; height: 0.55rem; border-radius: 999px; background: #0ea5e9; }
    .hp-slots { display: flex; flex-direction: column; gap: 0.5rem; }
    .hp-slots-type { display: block; margin-bottom: 0.35rem; font-size: 1rem; letter-spacing: -0.01em; line-height: 1.25; }
    .hp-slots small { font-family: var(--hp-mono); font-size: 0.72rem; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: var(--hp-ink-3); }
    .hp-slot { display: flex; align-items: center; justify-content: center; gap: 0.4rem; padding: 0.55rem; border: 1px solid var(--hp-line-2); border-radius: 0.7rem; font-size: 0.86rem; font-weight: 700; }
    .hp-slot.is-pick { border-color: transparent; background: rgba(78, 129, 250, 0.14); color: var(--hp-blue); box-shadow: inset 0 0 0 2px var(--hp-blue); }
    .hp-slot svg { width: 0.85rem; height: 0.85rem; }
    .hp-slots .hp-pay { margin-top: auto; }
    .hp-chip-booked { bottom: -1rem; left: -0.75rem; }
    @media (max-width: 639px) {
        .hp-chip-booked { left: 0.5rem; }
    }

    {{-- ---------------------------------------------------------------
       Quotes (only when the operator has added some)
       --------------------------------------------------------------- --}}

    #hp .hp-quotes-sec { padding-bottom: 0; }
    .hp-quotes { display: grid; gap: 1rem; margin-top: clamp(2rem, 4vw, 3rem); }
    .hp-quotes.is-1 { max-width: 44rem; margin-inline: auto; }
    .hp-quotes.is-2 { max-width: 64rem; margin-inline: auto; }
    @media (min-width: 768px) {
        .hp-quotes.is-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .hp-quotes.is-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    .hp-quote {
        display: flex;
        flex-direction: column;
        margin: 0;
        padding: clamp(1.5rem, 3vw, 2.1rem);
        border: 1px solid var(--hp-line);
        border-radius: 1.5rem;
        background: var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
    }
    .hp-quote blockquote { margin: 0; }
    .hp-quote blockquote p { margin: 0; white-space: pre-line; font-size: 1.12rem; font-weight: 600; line-height: 1.55; letter-spacing: -0.01em; color: var(--hp-ink); text-wrap: pretty; overflow-wrap: anywhere; }
    .hp-quotes.is-1 .hp-quote { padding: clamp(1.75rem, 4vw, 2.75rem); text-align: center; }
    .hp-quotes.is-1 .hp-quote blockquote p { font-size: clamp(1.3rem, 1vw + 1.05rem, 1.7rem); line-height: 1.45; }
    .hp-quotes.is-1 .hp-quote.is-long blockquote p { font-size: clamp(1.12rem, 0.6vw + 1rem, 1.38rem); line-height: 1.55; }
    .hp-quotes.is-1:has(.is-long) { max-width: 52rem; }
    .hp-quote.is-long blockquote p { font-size: 1.02rem; }
    @media (max-width: 767px) {
        {{-- A paragraph centred on a phone is a ragged column to read down; it starts on the edge. --}}
        .hp-quotes.is-1 .hp-quote.is-long { text-align: start; }
        .hp-quotes.is-1 .hp-quote.is-long figcaption { justify-content: flex-start; }
    }
    .hp-quote figcaption { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem 0.9rem; margin-top: auto; padding-top: 1.5rem; }
    .hp-quotes.is-1 .hp-quote figcaption { justify-content: center; }
    .hp-quote figcaption img,
    .hp-quote-initial { flex: none; width: 3rem; height: 3rem; border-radius: 999px; object-fit: cover; }
    .hp-quote-initial { display: grid; place-items: center; background: linear-gradient(135deg, #4e81fa, #22d3ee); font-weight: 700; color: #fff; }
    .hp-quote-who { display: flex; flex-direction: column; min-width: 0; text-align: start; }
    .hp-quote-who b { font-weight: 700; color: var(--hp-ink); overflow-wrap: anywhere; }
    .hp-quote-who i { font-style: normal; font-size: 0.88rem; color: var(--hp-ink-3); overflow-wrap: anywhere; }
    .hp-quote figcaption .hp-more { flex-basis: 100%; font-size: 0.95rem; }
    .hp-quotes.is-1 .hp-quote figcaption .hp-more { flex-basis: auto; }

    {{-- ---------------------------------------------------------------
       5. Everything else
       --------------------------------------------------------------- --}}

    .hp-bill {
        position: relative;
        padding: clamp(1.5rem, 4vw, 3.25rem) clamp(1.25rem, 5vw, 4.5rem) clamp(1.75rem, 4vw, 3.25rem);
        border: 1px solid var(--hp-line);
        border-radius: 1.9rem;
        background:
            radial-gradient(46rem 20rem at 50% 0%, var(--hp-glow), transparent 70%),
            var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
    }
    .hp-bill-top { display: flex; justify-content: space-between; gap: 1rem; padding-bottom: 0.9rem; border-bottom: 2px solid var(--hp-ink); font-family: var(--hp-mono); font-size: 0.72rem; font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; color: var(--hp-ink-3); }
    .hp-bill .hp-h2 { margin-top: clamp(1.5rem, 3vw, 2.5rem); font-size: clamp(1.2rem, 0.8vw + 1rem, 1.6rem); font-variation-settings: 'wght' 700; letter-spacing: -0.02em; line-height: 1.3; color: var(--hp-ink-2); }
    .hp-bill-list { margin-top: 1.25rem; }
    .hp-bill-list li { border-top: 1px solid var(--hp-line); }
    .hp-bill-list li.hp-bill-break { display: none; }
    .hp-bill-list a { display: block; padding-block: 0.95rem; }
    .hp-bill-name { display: block; font-size: 1.2rem; font-weight: 700; font-variation-settings: 'wght' 860; letter-spacing: -0.03em; line-height: 1.15; text-transform: uppercase; color: var(--hp-ink); transition: color 0.2s ease; }
    .hp-bill-desc { display: block; margin-top: 0.35rem; font-size: 0.95rem; line-height: 1.5; color: var(--hp-ink-2); }
    .hp-bill-list a:hover .hp-bill-name { color: var(--hp-blue); }
    .hp-bill-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem 1.5rem; margin-top: 1.25rem; }
    .hp-bill-more {
        min-height: 2.75rem;
        padding: 0 1.1rem;
        border: 1px solid var(--hp-line-2);
        border-radius: 999px;
        background: var(--hp-bg);
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--hp-ink);
        transition: border-color 0.2s ease, color 0.2s ease;
    }
    .hp-bill-more:hover { border-color: var(--hp-blue); color: var(--hp-blue); }
    .hp-bill-more:focus-visible { outline: 2px solid var(--hp-blue); outline-offset: 2px; }
    @media not all and (hover: hover) and (min-width: 768px) {
        .hp-bill-list.is-folded > li[data-fold] { display: none; }
    }
    @media (hover: hover) and (min-width: 768px) {
        #hp .hp-bill-more { display: none; }
        .hp-bill-foot { justify-content: center; margin-top: 0.5rem; }
    }
    {{-- Where there is a pointer and the room: the names set as a bill, in three sizes, and the
       sentence of the one being pointed at standing in one place under them. --}}
    @media (hover: hover) and (min-width: 768px) {
        .hp-bill { text-align: center; }
        .hp-bill-list {
            --b: clamp(1.5rem, 2.6vw, 2.75rem);
            position: relative;
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            justify-content: center;
            gap: 0.1rem 1.6rem;
            padding-bottom: 6.25rem;
        }
        .hp-bill-list li { border-top: 0; }
        .hp-bill-list li.hp-bill-break { display: block; flex-basis: 100%; height: 0.35rem; }
        .hp-bill-list a { padding-block: 0.1rem; }
        .hp-bill-name { font-size: var(--b); line-height: 1.12; white-space: nowrap; }
        .hp-bill-list li:nth-child(-n+3) .hp-bill-name { font-size: calc(var(--b) * 1.35); letter-spacing: -0.045em; }
        .hp-bill-list li:nth-child(n+9) .hp-bill-name { font-size: calc(var(--b) * 0.8); }
        .hp-bill-list li:nth-child(even) .hp-bill-name { color: var(--hp-blue); }
        .hp-bill-list a:hover .hp-bill-name,
        .hp-bill-list a:focus-visible .hp-bill-name { color: var(--hp-ink); text-decoration: underline; text-decoration-thickness: 0.07em; text-underline-offset: 0.12em; }
        .hp-bill-list li:nth-child(odd) a:hover .hp-bill-name,
        .hp-bill-list li:nth-child(odd) a:focus-visible .hp-bill-name { color: var(--hp-blue); }
        .hp-bill-list::after,
        .hp-bill-desc {
            position: absolute;
            inset-inline: 0;
            bottom: 0;
            display: grid;
            place-items: center;
            height: 4.75rem;
            margin: 0;
            border-top: 1px solid var(--hp-line);
        }
        .hp-bill-list::after { content: attr(data-hint); font-family: var(--hp-mono); font-size: 0.72rem; font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; color: var(--hp-ink-3); }
        .hp-bill-desc {
            z-index: 1;
            padding-inline: max(0rem, calc((100% - 46rem) / 2));
            background: var(--hp-bg-2);
            font-size: 1.05rem;
            text-wrap: balance;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s ease, visibility 0s linear 0.2s;
        }
        .hp-bill-list a:hover .hp-bill-desc,
        .hp-bill-list a:focus-visible .hp-bill-desc { opacity: 1; visibility: visible; transition-delay: 0s; }
    }

    {{-- ---------------------------------------------------------------
       6. Free and open source
       --------------------------------------------------------------- --}}

    .hp-figs {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        margin-top: clamp(2.25rem, 4vw, 3.5rem);
        border: 1px solid var(--hp-line);
        border-radius: 1.9rem;
        background:
            radial-gradient(40rem 18rem at 50% 0%, var(--hp-glow), transparent 70%),
            var(--hp-bg-2);
        box-shadow: var(--hp-card-shadow);
    }
    .hp-fig { padding: clamp(1.75rem, 3.4vw, 3rem); text-align: center; }
    .hp-fig + .hp-fig { border-top: 1px solid var(--hp-line); }
    @media (min-width: 768px) {
        .hp-figs { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .hp-fig + .hp-fig { border-top: 0; border-inline-start: 1px solid var(--hp-line); }
    }
    {{-- Plain type, not the rolling odometer: its digit columns are all as wide as a nought, which
       set "100%" as "1 00%" in a face whose one is narrow. --}}
    .hp-num { display: inline-block; font-variation-settings: 'wght' 880; font-size: clamp(3.75rem, 7.5vw, 6.5rem); letter-spacing: -0.04em; line-height: 1; padding-inline: 0.08em; font-variant-numeric: proportional-nums; }
    #hp .hp-num { background-image: linear-gradient(120deg, #2f66ea 0%, #0b8fd8 55%, #0aa5c4 100%); }
    .dark #hp .hp-num { background-image: linear-gradient(120deg, #7da5ff 0%, #38bdf8 55%, #5eead4 100%); }
    .hp-fig strong { display: block; margin-top: 1rem; font-size: 1.3rem; letter-spacing: -0.02em; }
    .hp-fig p { max-width: 17rem; margin: 0.4rem auto 0; font-size: 0.95rem; color: var(--hp-ink-3); }
    {{-- The calculator's two number fields are driven by the sliders above it and are not shown. --}}
    #fees { scroll-margin-top: 5.5rem; }
    .hp-keep { margin-top: clamp(3.5rem, 7vw, 6rem); }
    .hp-keep:not([data-fee-ready]) .hp-sliders { display: none; }
    .hp-keep-head { display: grid; grid-template-columns: minmax(0, 1fr); align-items: end; gap: 1.5rem 3rem; margin-bottom: clamp(2.75rem, 4.4vw, 3.5rem); }
    @media (min-width: 900px) {
        .hp-keep-head { grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr); }
    }
    .hp-sliders { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem 2rem; }
    @media (min-width: 560px) {
        .hp-sliders { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .hp-slider span { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; font-size: 0.95rem; color: var(--hp-ink-2); }
    .hp-slider output { font-size: 1.6rem; font-weight: 700; font-variation-settings: 'wght' 840; letter-spacing: -0.03em; font-variant-numeric: tabular-nums; color: var(--hp-ink); }
    #hp .hp-slider input[type="range"] { display: block; width: 100%; height: 2rem; margin-top: 0.35rem; accent-color: #2f66ea; cursor: pointer; }
    {{-- The sheet the slip and the calculator stand on, lit low like the morning it is. It is
       one grid: the slip, the caption, the rows, the calculator's closing sentence with its
       button, and its small print the full width of the sheet. The calculator is /compare's
       own component, left to do its sums and untouched; its boxes are dissolved here
       (display: contents) so its parts can take their places, and they are found by their
       order and by what they hold (the two number fields, the cards, the closing block). --}}
    .hp-after { --pad: clamp(1.25rem, 3.4vw, 3rem); display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; padding: var(--pad); border: 1px solid var(--hp-line); border-radius: 1.9rem; background: radial-gradient(60% 70% at 4% 112%, rgba(34, 211, 238, 0.3), transparent 70%), radial-gradient(44rem 18rem at 90% 0%, var(--hp-glow), transparent 70%), var(--hp-bg-2); box-shadow: var(--hp-card-shadow); }
    .hp-after-main,
    #hp .hp-calc,
    #hp .hp-calc > div:last-child { display: contents; }
    #hp .hp-calc > div:first-child { display: none; }
    {{-- The slip is paper in both modes, so its colours are literal. Its torn foot is a mask,
       which would cut a shadow off with it: the shadow is the wrapper's. It stands a little
       proud of the sheet's top edge, as a thing laid on it would. --}}
    .hp-slip-wrap { justify-self: center; width: min(100%, 20rem); margin-block: calc(-1 * var(--pad) - 1rem) 2.25rem; filter: drop-shadow(0 20px 22px rgba(10, 16, 32, 0.24)); transform: rotate(-2.5deg); }
    .dark .hp-slip-wrap { filter: drop-shadow(0 24px 30px rgba(0, 0, 0, 0.7)); }
    .hp-slip {
        display: flex;
        flex-direction: column;
        padding: 1.6rem 1.4rem 2.4rem;
        background: #fdfcf8;
        color: #0a1020;
        font-family: var(--hp-mono);
        -webkit-mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 0.85rem 100%;
        mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 0.85rem 100%;
    }
    .hp-slip-cap { font-size: 0.68rem; font-weight: 700; letter-spacing: 0.16em; text-align: center; text-transform: uppercase; color: #56617c; }
    .hp-slip-name { margin-top: 0.6rem; padding-bottom: 1.05rem; border-bottom: 1px dashed rgba(10, 16, 32, 0.32); font-family: var(--hp-display); font-size: 1.75rem; font-weight: 700; font-variation-settings: 'wght' 860; letter-spacing: -0.03em; line-height: 1.1; text-align: center; overflow-wrap: anywhere; }
    .hp-slip-row { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; padding-top: 0.8rem; font-size: 0.88rem; }
    .hp-slip-row i,
    .hp-slip-total i { font-style: normal; color: #56617c; }
    .hp-slip-row b { font-weight: 700; font-variant-numeric: tabular-nums; }
    .hp-slip-total { display: flex; flex-direction: column; gap: 0.35rem; margin-top: 1rem; padding-top: 1rem; border-top: 1px dashed rgba(10, 16, 32, 0.32); font-size: 0.88rem; }
    .hp-slip-total b { font-family: var(--hp-display); font-size: clamp(2.6rem, 3.6vw, 3.3rem); font-weight: 700; font-variation-settings: 'wght' 880; letter-spacing: -0.045em; line-height: 1; font-variant-numeric: tabular-nums; }
    .hp-after-cap { font-family: var(--hp-mono); font-size: 0.74rem; font-weight: 700; font-variation-settings: 'wght' 600; letter-spacing: 0.16em; text-transform: uppercase; color: var(--hp-ink-3); }
    {{-- Each card is drawn as one row: the platform and its rate, a bar as long as what
       selling there costs, and the figure. The bar is the comparison, so only our own bar is
       in colour and the other three figures step back. --}}
    #hp .hp-calc > div:nth-child(2) { display: block; margin-top: 0.4rem; }
    #hp .hp-calc > div:nth-child(2) > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0.2rem 1rem; padding: 0.95rem 0; border: 0; border-bottom: 1px solid var(--hp-line); border-radius: 0; background: none; box-shadow: none; }
    #hp .hp-calc > div:nth-child(2) > div > div:not(:has(> [data-fee-total])) { grid-column: 1; margin: 0; }
    #hp .hp-calc > div:nth-child(2) > div > div:nth-of-type(1) { grid-row: 1; font-size: 1.05rem; font-weight: 700; letter-spacing: -0.01em; color: var(--hp-ink); }
    #hp .hp-calc > div:nth-child(2) > div > div:nth-of-type(2) { grid-row: 2; font-size: 0.84rem; line-height: 1.4; color: var(--hp-ink-3); text-wrap: balance; }
    #hp .hp-calc > div:nth-child(2) > div > span { position: static; grid-column: 1; grid-row: 1; justify-self: start; align-self: center; padding: 0.2rem 0.55rem; background: linear-gradient(100deg, #2b5fe3, #2f6fe9); box-shadow: none; font-size: 0.62rem; letter-spacing: 0.1em; }
    #hp .hp-calc > div:nth-child(2) > div:has(> span) > div:nth-of-type(1) { padding-inline-start: 3.55rem; }
    #hp .hp-calc div:has(> [data-fee-total]) { display: contents; }
    #hp .hp-calc [data-fee-total] { grid-column: 2; grid-row: 1 / 3; align-self: center; justify-self: end; font-size: clamp(1.2rem, 0.6vw + 1.05rem, 1.6rem); font-weight: 700; font-variation-settings: 'wght' 820; letter-spacing: -0.03em; line-height: 1.1; color: var(--hp-ink-2); }
    #hp #fees .hp-calc [data-fee-total="eventschedule"] { font-variation-settings: 'wght' 880; color: var(--hp-ink); }
    #hp .hp-calc div:has(> [data-fee-total]) > div:last-child { grid-column: 1 / -1; grid-row: 3; height: 0.85rem; margin-top: 0.45rem; overflow: visible; border-radius: 0.3rem; background: none; }
    #hp .hp-calc [data-fee-bar] { min-width: 0.5rem; border-radius: 0.3rem; background: rgba(86, 97, 124, 0.42); transition: width 0.35s cubic-bezier(0.22, 1, 0.36, 1), transform 1.1s cubic-bezier(0.22, 1, 0.36, 1); transform-origin: left; }
    [dir="rtl"] #hp .hp-calc [data-fee-bar] { transform-origin: right; }
    .dark #hp .hp-calc [data-fee-bar] { background: rgba(151, 163, 192, 0.45); }
    #hp #fees .hp-calc [data-fee-bar="eventschedule"] { background: linear-gradient(90deg, #2f66ea, #22d3ee); box-shadow: 0 0 18px rgba(34, 211, 238, 0.45); }
    {{-- The shared bar grows upward where it is a column of a chart; here it is a length. --}}
    #hp .hp-calc .es-bar { transform: scaleX(0.02); }
    #hp .hp-calc [data-reveal].is-revealed .es-bar, html:not(.es-anim) #hp .hp-calc .es-bar { transform: none; }
    @media (min-width: 768px) {
        #hp .hp-calc > div:nth-child(2) > div { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) minmax(6rem, auto); grid-template-rows: auto auto; column-gap: 1.75rem; padding: 1.1rem 0; }
        #hp .hp-calc > div:nth-child(2) > div > div:nth-of-type(1) { grid-row: 1; align-self: end; }
        #hp .hp-calc > div:nth-child(2) > div > div:nth-of-type(2) { grid-row: 2; align-self: start; }
        #hp .hp-calc > div:nth-child(2) > div > span { align-self: end; margin-bottom: 0.2rem; }
        #hp .hp-calc div:has(> [data-fee-total]) > div:last-child { grid-column: 2; grid-row: 1 / 3; height: 1.5rem; margin-top: 0; }
        #hp .hp-calc [data-fee-total] { grid-column: 3; grid-row: 1 / 3; }
    }
    @media (min-width: 1280px) {
        #hp .hp-calc > div:nth-child(2) > div { grid-template-columns: minmax(0, 17rem) minmax(0, 1fr) minmax(6rem, auto); }
    }
    {{-- The calculator's closing sentence is its answer: it stands under the bars with the
       button beside it, and the small print runs the width of the sheet under everything.
       Order and place only: the component's words are untouched. --}}
    #hp .hp-calc > div:last-child > p:first-child { margin: clamp(1.5rem, 3vw, 2.25rem) 0 0; font-size: clamp(1.15rem, 0.6vw + 1rem, 1.4rem); font-weight: 700; letter-spacing: -0.02em; text-align: start; color: var(--hp-ink); }
    #hp .hp-calc > div:last-child > a { justify-self: start; margin: 1.25rem 0 0; border-radius: 1rem; background: linear-gradient(100deg, #2b5fe3, #2f6fe9); }
    #hp .hp-calc > div:last-child > p:last-of-type { max-width: none; margin: clamp(1.5rem, 3vw, 2.25rem) 0 0; padding-top: 1.25rem; border-top: 1px solid var(--hp-line); font-size: 0.8rem; line-height: 1.6; text-align: start; text-wrap: pretty; color: var(--hp-ink-3); }
    @media (min-width: 900px) {
        .hp-after { grid-template-columns: minmax(0, 20rem) minmax(0, 1fr) auto; grid-template-areas: "slip cap cap" "slip rows rows" "slip say btn" "note note note"; column-gap: clamp(2rem, 4vw, 4rem); }
        .hp-slip-wrap { grid-area: slip; margin-bottom: 0; }
        .hp-after-cap { grid-area: cap; }
        #hp .hp-calc > div:nth-child(2) { grid-area: rows; }
        #hp .hp-calc > div:last-child > p:first-child { grid-area: say; align-self: center; }
        #hp .hp-calc > div:last-child > a { grid-area: btn; align-self: center; justify-self: end; margin-top: clamp(1.5rem, 3vw, 2.25rem); }
        #hp .hp-calc > div:last-child > p:last-of-type { grid-area: note; }
    }
    .hp-figs-links { display: flex; flex-direction: column; align-items: center; gap: 1.1rem; margin-top: 2.25rem; }
    .hp-figs-note { max-width: 40rem; margin: clamp(1.5rem, 3vw, 2.25rem) auto 0; font-size: 1.05rem; color: var(--hp-ink-2); text-align: center; text-wrap: balance; }
    .hp-figs-more { display: flex; flex-wrap: wrap; justify-content: center; gap: 0.4rem 1.75rem; }
    .hp-switch {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 0.35rem 0.8rem;
        padding: 0.85rem 1.35rem;
        border: 1px solid var(--hp-line-2);
        border-radius: 999px;
        background: var(--hp-bg);
        font-size: 1.02rem;
        font-weight: 700;
        color: var(--hp-ink);
        text-align: center;
    }
    .dark .hp-switch { background: var(--hp-bg-2); }
    .hp-switch small { padding: 0.15rem 0.55rem; border-radius: 999px; background: var(--hp-bg-3); font-size: 0.78rem; font-weight: 700; color: var(--hp-ink-2); }
    .dark .hp-switch small { background: rgba(125, 165, 255, 0.16); color: #cfe0ff; }
    .hp-figs-compare { display: flex; flex-wrap: wrap; justify-content: center; align-items: baseline; gap: 0.3rem 1.1rem; font-size: 0.92rem; color: var(--hp-ink-3); }
    .hp-figs-compare > span { font-family: var(--hp-mono); font-size: 0.72rem; font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; }
    .hp-figs-compare a { color: var(--hp-ink-2); text-decoration: underline; text-decoration-color: var(--hp-line-2); text-underline-offset: 0.2em; transition: color 0.2s ease; }
    .hp-figs-compare a:hover { color: var(--hp-blue); text-decoration-color: currentColor; }

    {{-- ---------------------------------------------------------------
       7. Discover: the pinned rail of real events
       --------------------------------------------------------------- --}}

    .hp-discover { padding: 0.5rem clamp(0.5rem, 1vw, 1rem); }
    .hp-discover-head { margin-bottom: 2rem; padding-inline: 1.25rem; }
    .es-gallery-pin { padding-block: clamp(3.5rem, 7vw, 5.5rem); }
    .hp-discover-band { position: relative; border-radius: 2.5rem; background: var(--hp-bg-2); box-shadow: var(--hp-card-shadow), 0 0 0 1px var(--hp-line); }
    .hp-discover-foot { display: flex; flex-direction: column; align-items: center; gap: 0.75rem; margin-top: 2rem; padding-inline: 1rem; color: var(--hp-ink-3); }
    .hp-discover-ask { margin: 0; font-size: 1.02rem; font-weight: 700; color: var(--hp-ink); text-align: center; }
    .hp-discover-browse { display: flex; flex-wrap: wrap; justify-content: center; gap: 0.25rem 0.6rem; }
    .hp-discover-foot a.hp-plain { display: inline-flex; align-items: center; min-height: 1.75rem; font-size: 0.92rem; color: var(--hp-ink-3); text-decoration: underline; text-underline-offset: 0.2em; }

    {{-- A platform admin's note after a discovery pill (Hide schedule, Hide event): it sits
         above the band, never inside .es-gallery-pin, whose panel is clipped to the window's
         height and would lose the heading to two more lines. The schedule pill on a card is
         light so it does not read as one control with the dark event pill beside it; like the
         card under it, it keeps one look in both themes. --}}
    #hp .hp-admin-note { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 0.5rem 0.9rem; max-width: 46rem; margin: 0.75rem auto 1.25rem; padding: 0.7rem 1rem; border: 1px solid var(--hp-line-2); border-radius: 0.9rem; background: var(--hp-bg-2); color: var(--hp-ink); font-size: 0.92rem; line-height: 1.45; text-align: center; box-shadow: var(--hp-card-shadow); }
    #hp .hp-admin-note p { margin: 0; }
    #hp .hp-admin-note form { display: contents; }
    #hp .hp-admin-note :is(button, a) { display: inline-flex; align-items: center; min-height: 2rem; padding: 0.25rem 0.85rem; border: 1px solid var(--hp-line-2); border-radius: 999px; background: var(--hp-bg); color: var(--hp-ink); font-size: 0.82rem; font-weight: 700; text-decoration: none; cursor: pointer; transition: border-color 0.2s; }
    #hp .hp-admin-note :is(button, a):hover { border-color: var(--hp-blue); }
    #hp .hp-admin-note :is(button, a):focus-visible { outline: 2px solid var(--hp-blue); outline-offset: 2px; }
    #hp .hp-admin-note.is-bad { border-color: #fca5a5; background: #fef2f2; color: #7f1d1d; }
    .dark #hp .hp-admin-note.is-bad { border-color: rgba(248, 113, 113, 0.45); background: #3b1418; color: #fecaca; }
    #hp .hp-pill-schedule { background-color: rgba(255, 255, 255, 0.9); color: #0a1020; }
    #hp .hp-pill-schedule:hover { background-color: #ffffff; }
    #hp .hp-pill-schedule:focus-visible { outline: 2px solid #4e81fa; outline-offset: 2px; }
    .es-rail-clip { overflow-x: auto; -webkit-overflow-scrolling: touch; scroll-snap-type: x proximity; scrollbar-width: none; }
    .es-rail-clip::-webkit-scrollbar { display: none; }
    .es-rail { display: flex; width: max-content; will-change: transform; }
    .es-shot { scroll-snap-align: center; }
    .es-rail-progress-wrap { display: none; }
    {{-- Pinned only where the window is tall enough to hold the heading, the rail and the buttons
       under the site header: on a 720px laptop the pin used to cut its own heading off. --}}
    @media (min-width: 1024px) and (min-height: 700px) {
        html.es-anim .es-gallery { height: 240vh; }
        html.es-anim .es-gallery .es-gallery-pin {
            position: sticky;
            top: 4rem;
            height: calc(100vh - 4rem);
            padding-block: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
            {{-- clip, where it exists: focusing a card must not scroll the band sideways. --}}
            overflow: hidden;
            overflow: clip;
        }
        html.es-anim .es-gallery .es-rail-clip { overflow: visible; }
        html.es-anim .es-gallery .es-rail-progress-wrap { display: block; }
    }
    #hp .es-shot .bg-gradient-to-t { background-image: linear-gradient(to top, rgba(0, 0, 0, 0.92) 0%, rgba(0, 0, 0, 0.74) 58%, rgba(0, 0, 0, 0) 100%); }
    {{-- Inside the pin everything is sized from the window's height, so the heading, the rail
       and the buttons always fit under the site header together. --}}
    @media (min-width: 1024px) and (min-height: 700px) {
        html.es-anim #hp .es-gallery .hp-discover-head { margin-bottom: 2.4vh; }
        html.es-anim #hp .es-gallery .hp-h2 { margin-top: 1.2vh; font-size: clamp(1.9rem, 5vh, 3.6rem); }
        html.es-anim #hp .es-gallery .hp-lead { margin-top: 1.2vh; font-size: clamp(1rem, 2vh, 1.3rem); }
        html.es-anim #hp .es-gallery .es-shot { width: clamp(15rem, 31vh, 20rem); }
        html.es-anim #hp .es-gallery .es-rail-progress-wrap { margin-top: 2.4vh; }
        html.es-anim #hp .es-gallery .hp-discover-foot { margin-top: 2vh; gap: 1vh; }
    }
    @media (min-width: 1024px) and (min-height: 700px) and (max-height: 839px) {
        html.es-anim #hp .es-gallery .hp-kicker,
        html.es-anim #hp .es-gallery .hp-lead { display: none; }
    }
    @media (min-width: 1024px) and (min-height: 700px) {
        html.es-anim #hp .es-gallery .es-shot { scale: var(--cs, 1); transition: scale 0.25s ease-out; }
    }
    .es-rail-progress { transform: scaleX(0); transform-origin: left; background: linear-gradient(90deg, #4E81FA, #0EA5E9, #22D3EE); }
    .hp-rail-end {
        position: relative;
        display: flex;
        width: 100%;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        padding: 2rem;
        border-radius: 1rem;
        background: radial-gradient(18rem 14rem at 50% 0%, rgba(47, 102, 234, 0.55), transparent 70%), #050814;
        color: #eef2ff;
        text-align: center;
    }
    .hp-rail-end strong { font-size: 1.6rem; font-weight: 700; font-variation-settings: 'wght' 840; letter-spacing: -0.03em; line-height: 1.1; }
    .hp-rail-end p { margin: 0.75rem 0 1.5rem; font-size: 0.92rem; color: #c5cde2; }

    {{-- ---------------------------------------------------------------
       8. Integrations: six names in a row
       --------------------------------------------------------------- --}}

    .hp-plug-grid { display: grid; grid-template-columns: minmax(0, 1fr); align-items: center; gap: clamp(2rem, 4vw, 3rem); }
    @media (min-width: 1024px) {
        .hp-plug-grid { grid-template-columns: minmax(0, 0.64fr) minmax(0, 1.36fr); gap: clamp(2rem, 3.4vw, 3.5rem); }
    }
    {{-- The wiring. Three columns from a tablet up: the calendars, the schedule, the money.
       Each name is a plug with a lead to a rail, and the rail meets the schedule at its
       middle; every line is a straight border, so the drawing holds at any width. On a
       phone the schedule stands first and the two groups under it, with no lines. --}}
    .hp-wire { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; }
    .hp-wire-cap { margin-bottom: 0.7rem; font-family: var(--hp-mono); font-size: 0.72rem; font-weight: 700; font-variation-settings: 'wght' 600; letter-spacing: 0.14em; text-transform: uppercase; color: var(--hp-ink); }
    .hp-wire-cap span { margin-inline-start: 0.5rem; color: var(--hp-ink-3); }
    {{-- On a phone there are no wires to carry the direction, so each caption carries its mark. --}}
    .hp-wire-cap svg { display: inline-block; width: 1.05rem; height: 1.05rem; margin-inline-end: 0.5rem; vertical-align: -0.22em; color: var(--hp-blue); }
    [dir="rtl"] #hp .hp-wire-cap svg { transform: scaleX(-1); }
    @media (max-width: 639px) {
        .hp-wire { gap: 0; }
        .hp-wire-side { position: relative; padding-top: 1.75rem; }
        .hp-wire-side::before { content: ""; position: absolute; top: 0; inset-inline-start: 0.48rem; height: 1.4rem; border-inline-start: 2px solid rgba(78, 129, 250, 0.5); }
        .hp-plug { gap: 0.55rem; padding: 0.6rem 0.7rem; font-size: 0.9rem; }
        .hp-plug-logo { width: 1.7rem; height: 1.7rem; }
    }
    .hp-plugs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.6rem; }
    {{-- An odd one out in a pair of columns takes the row (the payments are three). --}}
    .hp-plugs > li:last-child:nth-child(odd) { grid-column: 1 / -1; }
    .hp-plug {
        display: flex;
        align-items: center;
        gap: 0.7rem;
        min-height: 4rem;
        padding: 0.7rem 1rem;
        border: 1px solid var(--hp-line);
        border-radius: 1rem;
        background: var(--hp-bg);
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--hp-ink-2);
        transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease, color 0.2s ease;
    }
    .dark .hp-plug { background: var(--hp-bg-2); }
    .hp-plug:hover { transform: translateY(-2px); border-color: var(--hp-blue); box-shadow: var(--hp-card-shadow); color: var(--hp-ink); }
    .hp-plug-logo { flex: none; width: 2rem; height: 2rem; }
    .hp-hub { order: -1; display: flex; flex-direction: column; align-items: center; gap: 0.3rem; padding: clamp(1.5rem, 3vw, 2.5rem) 1.25rem; border-radius: 1.5rem; background: radial-gradient(18rem 12rem at 50% -20%, rgba(78, 129, 250, 0.6), transparent 70%), #0a1020; color: #eef2ff; box-shadow: 0 0 0 1px rgba(125, 165, 255, 0.25), 0 30px 60px -28px rgba(47, 102, 234, 0.8); text-align: center; }
    .hp-hub .hp-avatar { width: 3.4rem; height: 3.4rem; margin-bottom: 0.5rem; border-radius: 1.05rem; font-size: 1.45rem; box-shadow: 0 0 34px rgba(34, 211, 238, 0.55); }
    .hp-hub strong { max-width: 100%; font-size: 1.15rem; letter-spacing: -0.02em; line-height: 1.2; overflow-wrap: anywhere; }
    {{-- The address breaks before its dot or not at all, never at a hyphen inside the name. --}}
    .hp-hub-url { max-width: 100%; overflow: hidden; font-family: var(--hp-mono); font-size: 0.68rem; line-height: 1.45; color: #9fb1d6; }
    .hp-hub-url [data-cast] { display: inline-block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
    .hp-hub-row { display: flex; align-items: center; gap: 0.6rem; width: 100%; max-width: 15rem; margin-top: 0.95rem; padding: 0.5rem 0.6rem; border: 1px solid rgba(125, 165, 255, 0.26); border-radius: 0.85rem; background: rgba(255, 255, 255, 0.06); text-align: start; }
    .hp-hub-row .hp-tile { width: 2.5rem; height: 2.6rem; background: rgba(125, 165, 255, 0.2); }
    .hp-hub-row .hp-tile b { color: #a9c3ff; }
    .hp-hub-row .hp-tile i { font-size: 1.05rem; }
    .hp-hub-row > span:last-child { min-width: 0; }
    .hp-hub-row > span:last-child b { display: block; overflow: hidden; font-size: 0.88rem; line-height: 1.25; text-overflow: ellipsis; white-space: nowrap; }
    .hp-hub-row > span:last-child i { display: block; font-style: normal; font-size: 0.72rem; color: #9fb1d6; }
    .hp-wire-mark { display: none; }
    @media (min-width: 640px) {
        .hp-wire { --lead: clamp(1.1rem, 2.4vw, 1.9rem); grid-template-columns: minmax(0, 1fr) minmax(12.5rem, 0.95fr) minmax(0, 1fr); align-items: center; column-gap: calc(var(--lead) * 2); }
        .hp-wire-side { position: relative; }
        .hp-wire-cap { position: absolute; bottom: calc(100% + 0.2rem); inset-inline: 0 auto; margin: 0; white-space: nowrap; }
        .hp-wire-cap svg { display: none; }
        {{-- Hung from the far edge, so a caption longer than its column grows toward the middle. --}}
        .hp-wire-side.is-out .hp-wire-cap { inset-inline: auto 0; text-align: end; }
        .hp-plugs { position: relative; grid-template-columns: minmax(0, 1fr); }
        .hp-plugs li { position: relative; }
        .hp-hub { order: 0; position: relative; }
        {{-- A lead from each plug to the rail, the rail, and the rail's own lead to the schedule. --}}
        .hp-plugs li::after { content: ""; position: absolute; top: 50%; width: var(--lead); border-top: 2px solid rgba(78, 129, 250, 0.5); }
        .hp-wire-side.is-in .hp-plugs li::after { inset-inline-start: 100%; }
        .hp-wire-side.is-out .hp-plugs li::after { inset-inline-end: 100%; }
        .hp-plugs::after { content: ""; position: absolute; top: 2rem; bottom: 2rem; border-inline-start: 2px solid rgba(78, 129, 250, 0.5); }
        .hp-wire-side.is-in .hp-plugs::after { inset-inline-start: calc(100% + var(--lead) - 2px); }
        .hp-wire-side.is-out .hp-plugs::after { inset-inline-end: calc(100% + var(--lead)); }
        .hp-hub::before,
        .hp-hub::after { content: ""; position: absolute; top: 50%; width: var(--lead); height: 2px; background: linear-gradient(90deg, #4e81fa, #22d3ee); }
        .hp-hub::before { inset-inline-end: 100%; }
        .hp-hub::after { inset-inline-start: 100%; }
        {{-- Which way each wire carries: both ways on the calendars' side, one way on the money's. --}}
        .hp-wire-mark { position: absolute; top: 50%; z-index: 1; display: grid; place-items: center; width: 1.7rem; height: 1.7rem; border: 2px solid #4e81fa; border-radius: 999px; background: var(--hp-bg-2); color: var(--hp-blue); transform: translateY(-50%); }
        .dark .hp-wire-mark { background: var(--hp-bg-3); }
        .hp-wire-mark svg { width: 0.95rem; height: 0.95rem; }
        .hp-wire-mark.is-in { inset-inline-end: calc(100% + var(--lead) / 2 - 0.85rem); }
        .hp-wire-mark.is-out { inset-inline-start: calc(100% + var(--lead) / 2 - 0.85rem); border-color: #22d3ee; }
        [dir="rtl"] #hp .hp-wire-mark.is-out svg { transform: scaleX(-1); }
    }
    @media (min-width: 640px) and (max-width: 1179px) {
        {{-- Three columns in little room: smaller plugs, and a caption on two lines. --}}
        .hp-plug { gap: 0.5rem; min-height: 3.5rem; padding: 0.55rem 0.65rem; font-size: 0.82rem; }
        .hp-plug-logo { width: 1.6rem; height: 1.6rem; }
        .hp-wire-cap span { display: block; margin-inline-start: 0; }
        .hp-wire { grid-template-columns: minmax(0, 1fr) minmax(11rem, 0.9fr) minmax(0, 1fr); }
    }

    {{-- ---------------------------------------------------------------
       9. Questions
       --------------------------------------------------------------- --}}

    .hp-faq-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: clamp(2rem, 4vw, 4rem); }
    @media (min-width: 1024px) {
        .hp-faq-grid { grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr); align-items: start; }
        .hp-faq-grid .hp-head { position: sticky; top: 7rem; }
    }
    .hp-faq { border-bottom: 1px solid var(--hp-line-2); }
    .hp-faq:first-child { border-top: 1px solid var(--hp-line-2); }
    .hp-faq summary { display: flex; cursor: pointer; align-items: center; justify-content: space-between; gap: 1.5rem; padding: 1.35rem 0.25rem; }
    .hp-faq h3 { font-size: clamp(1.1rem, 0.5vw + 1rem, 1.3rem); font-weight: 700; letter-spacing: -0.02em; line-height: 1.3; transition: color 0.2s ease; }
    .hp-faq summary:hover h3 { color: var(--hp-blue); }
    .hp-faq summary i { position: relative; flex: none; width: 2rem; height: 2rem; border: 1px solid var(--hp-line-2); border-radius: 999px; transition: transform 0.3s ease, background-color 0.2s ease, border-color 0.2s ease; }
    .hp-faq summary i::before,
    .hp-faq summary i::after { content: ""; position: absolute; top: 50%; left: 50%; width: 0.7rem; height: 2px; margin: -1px 0 0 -0.35rem; border-radius: 2px; background: currentColor; }
    .hp-faq summary i::after { transform: rotate(90deg); transition: transform 0.3s ease; }
    .hp-faq[open] summary i { background: var(--hp-ink); border-color: var(--hp-ink); color: var(--hp-bg); transform: rotate(180deg); }
    .hp-faq[open] summary i::after { transform: rotate(0deg); }
    .hp-faq .faq-answer { max-width: 44rem; padding: 0 0.25rem 1.5rem; color: var(--hp-ink-2); }

    {{-- ---------------------------------------------------------------
       10. Finale: claim your name (dark in both modes, literal colours)
       --------------------------------------------------------------- --}}

    .hp-finale {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        padding: clamp(3.5rem, 8vw, 7rem) clamp(1.25rem, 5vw, 4rem);
        border-radius: 2.5rem;
        background:
            radial-gradient(52rem 30rem at 50% -6rem, rgba(47, 102, 234, 0.62), transparent 70%),
            radial-gradient(30rem 20rem at 8% 100%, rgba(34, 211, 238, 0.2), transparent 70%),
            radial-gradient(30rem 20rem at 92% 100%, rgba(14, 165, 233, 0.2), transparent 70%),
            #050814;
        color: #eef2ff;
        text-align: center;
        box-shadow: 0 40px 100px -40px rgba(47, 102, 234, 0.7);
    }
    .hp-finale::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -1;
        background-image:
            linear-gradient(rgba(255, 255, 255, 0.07) 1px, transparent 1px),
            linear-gradient(90deg, rgba(255, 255, 255, 0.07) 1px, transparent 1px);
        background-size: calc(100% / 7) 6rem;
        -webkit-mask-image: radial-gradient(ellipse at 50% 0%, #000, transparent 72%);
        mask-image: radial-gradient(ellipse at 50% 0%, #000, transparent 72%);
    }
    .hp-finale { display: grid; grid-template-columns: minmax(0, 1fr); align-items: center; gap: clamp(2rem, 5vw, 4.5rem); }
    .hp-finale-poster { position: relative; display: grid; justify-items: center; }
    .hp-finale-poster .hp-mine { cursor: text; box-shadow: 0 30px 70px -20px rgba(0, 0, 0, 0.9); }
    #hp .hp-finale-poster .hp-mine:not(.is-named) { border-color: rgba(159, 177, 214, 0.6); background: #0d1430; color: #9fb1d6; box-shadow: 0 30px 70px -20px rgba(0, 0, 0, 0.9); }
    @media (max-width: 899px) {
        {{-- On a phone an empty poster would be a whole screen before the headline, and the wall
           behind it would sit under the words. The poster arrives once it has a name. --}}
        #hp .hp-finale-wall,
        #hp .hp-finale-poster:not(:has(.is-named)) { display: none; }
        .hp-finale-poster .hp-mine.is-large { --size: 2.25rem; width: 13rem; }
    }
    {{-- The wall behind it: the same posters as the hero, standing back in the dark. --}}
    .hp-finale-wall {
        position: absolute;
        inset: -12% auto -12% -2%;
        z-index: -1;
        display: grid;
        grid-template-columns: repeat(4, 8.5rem);
        gap: 0.9rem;
        align-content: center;
        opacity: 0.2;
        transform: rotate(-6deg);
        -webkit-mask-image: radial-gradient(ellipse 70% 60% at 40% 50%, #000 30%, transparent 100%);
        mask-image: radial-gradient(ellipse 70% 60% at 40% 50%, #000 30%, transparent 100%);
        pointer-events: none;
    }
    .hp-finale-wall img { display: block; width: 100%; aspect-ratio: 3 / 4; object-fit: cover; border-radius: 0.6rem; filter: grayscale(0.4); }
    .hp-finale .hp-h2 { max-width: 16em; margin-inline: auto; font-size: clamp(2.3rem, 3.4vw + 0.8rem, 4.2rem); }
    .hp-finale .hp-ink-grad { background-image: linear-gradient(100deg, #7da5ff 0%, #38bdf8 55%, #67e8f9 100%); }
    .hp-finale .hp-lead { max-width: 40rem; margin-top: 1.4rem; margin-inline: auto; color: #c5cde2; }
    {{-- The phone's dock (see the markup after the finale). Off screen and out of reach until
       the script raises it; never drawn from a tablet up. --}}
    .hp-dock {
        position: fixed;
        inset-inline: 0;
        bottom: 0;
        z-index: 40;
        display: flex;
        align-items: center;
        gap: 0.85rem;
        padding: 0.7rem 1rem max(0.7rem, env(safe-area-inset-bottom));
        border-top: 1px solid var(--hp-line-2);
        background: var(--hp-bg-2);
        box-shadow: 0 -12px 30px -18px rgba(10, 16, 32, 0.45);
        transform: translateY(110%);
        visibility: hidden;
        transition: transform 0.25s ease, visibility 0s linear 0.25s;
    }
    .hp-dock.is-on { transform: none; visibility: visible; transition: transform 0.25s ease, visibility 0s; }
    .hp-dock .hp-btn { flex: 1 1 auto; min-height: 3.1rem; padding: 0 1.1rem; font-size: 1rem; }
    .hp-dock .hp-btn span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .hp-dock-note { flex: none; font-size: 0.74rem; font-weight: 600; line-height: 1.35; color: var(--hp-ink-3); }
    @media (min-width: 768px) {
        .hp-dock { display: none; }
    }
    @media (prefers-reduced-motion: reduce) {
        .hp-dock, .hp-dock.is-on { transition: none; }
    }
    {{-- What else lives at the foot of the screen stands on the dock while it is up. --}}
    html.hp-dock-on [data-cookie-consent] { bottom: calc(var(--hp-dock-h, 4.5rem) + 0.75rem); }

    {{-- The new homepage (a page round of App\Services\Marketing\HeroExperiment): which of the two pages
       is on show, and the new one's own look. Here, in the head, so the rules are in force
       before either page is parsed; and above "Motion off", which stays the sheet's last
       block. --}}
    html.hp-dock-on .es-head-start { display: none !important; }
    {{-- The calculator's footnote, folded to two lines on a phone by the script. --}}
    .hp-calc-note-open { display: none; }
    @media (max-width: 767px) {
        #hp .hp-calc-note.is-folded { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
        .hp-calc-note-open { display: inline-flex; align-items: center; min-height: 2.75rem; margin-top: 0.25rem; padding: 0; background: none; border: 0; font-size: 0.9rem; font-weight: 700; color: var(--hp-blue); text-decoration: underline; text-underline-offset: 0.2em; }
        .hp-calc-note-open[hidden] { display: none; }
    }
    #hp .hp-finale .hp-claim { border-color: rgba(125, 165, 255, 0.4); background: #101831; box-shadow: none; }
    #hp .hp-finale .hp-claim input { color: #fff; }
    #hp .hp-finale .hp-claim input::placeholder,
    .hp-finale .hp-claim-suffix { color: #b9c6e6; }
    .hp-finale .hp-btn-primary { background: linear-gradient(100deg, #3a6df0, #1f8fe0); }
    .hp-finale-foot { margin-top: 1.4rem; font-size: 0.92rem; color: #d3dcf2; }
    .dark .hp-finale { box-shadow: 0 0 0 1px rgba(125, 165, 255, 0.22), 0 40px 100px -40px rgba(47, 102, 234, 0.7); }
    @media (min-width: 900px) {
        .hp-finale { grid-template-columns: minmax(0, 0.62fr) minmax(0, 1fr); text-align: start; }
        #hp .hp-finale .hp-claimrow,
        #hp .hp-finale .hp-h2,
        #hp .hp-finale .hp-lead { margin-inline: 0; }
    }

    {{-- ---------------------------------------------------------------
       Motion off
       --------------------------------------------------------------- --}}

    @media (prefers-reduced-motion: reduce) {
        {{-- marketing.css lays a still marquee out as wrapped rows; the copy that only exists to
           make the loop seamless would then show everything twice, and the phone's poster
           strip would stand 2,400px tall between the claim box and the film. --}}
        #hp .es-marquee-track > [data-loop-copy] { display: none; }
        #hp .hp-strip .es-marquee { overflow-x: auto; scrollbar-width: none; }
        #hp .hp-strip .es-marquee-track { width: max-content; flex-wrap: nowrap; justify-content: flex-start; }
        .es-frame { transition: none; }
        .es-wall-track,
        .hp-live::before,
        .hp-synced i,
        .hp-scan,
        .hp-beams,
        .hp-wing-l,
        .hp-wing-r,
        .hp-mine-plane,
        .hp-crowd i {
            animation: none !important;
        }
        .hp-mine { transition: none; }
        #hp .hp-calc [data-fee-bar] { transition: none; }
        .hp-mine-phone .hp-mine.is-named { animation: none; }
        #hp .es-wall-card img { transition: none; }
        .hp-btn,
        .hp-btn svg,
        .hp-plug,
        .hp-bill-desc,
        #hp .es-wall-card { transition: none; }
    }
</style>
