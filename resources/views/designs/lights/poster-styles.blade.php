{{-- The posters of the Lights design: every flyer whole, standing on one line. Shared by a schedule's
     page (schedule-styles) and the homepage's preview of one (marketing/partials/
     home-preview-styles), so what a visitor is shown there is what they get. Expects --l1 and --l2,
     and --W, the width the posters may take. The --po-* are its inks at night and by day: the page's
     own html.dark decides, on both. --}}
    {{-- ---- The posters: every flyer whole, standing on one line ---- --}}
    .gk-posters { --po-ink: #fff; --po-2: #e6ebf5; --po-3: #d3dbe9; --po-when: color-mix(in srgb, var(--l2) 45%, #fff); --po-pic: #0b101c; --po-ring: rgb(255 255 255 / .14); --po-glow: 0 0 70px -4px color-mix(in srgb, var(--l1) 55%, transparent); --po-up: 0 0 90px 4px color-mix(in srgb, var(--l2) 60%, transparent); --po-book: #0e1524; --po-slot: rgb(255 255 255 / .1); }
    html:not(.dark) .gk-posters { --po-ink: #0b0f1a; --po-2: #262e3f; --po-3: #3a4356; --po-when: color-mix(in srgb, var(--l1) 32%, #0d1220); --po-pic: #fff; --po-ring: rgb(11 15 26 / .1); --po-glow: 0 24px 46px -20px rgb(11 15 26 / .5), 0 0 60px -6px color-mix(in srgb, var(--l1) 50%, transparent); --po-up: 0 34px 60px -22px rgb(11 15 26 / .55), 0 0 80px 0 color-mix(in srgb, var(--l2) 60%, transparent); --po-book: linear-gradient(160deg, color-mix(in srgb, var(--l1) 34%, #fff), color-mix(in srgb, var(--l1) 9%, #fff)); --po-slot: rgb(255 255 255 / .72); }
    .gk-posters { --H: clamp(280px, 44vh, 460px); display: flex; flex-wrap: wrap; justify-content: center; gap: 3rem clamp(1.25rem, 2.2vw, 2.5rem); }
    {{-- the list below was narrowed: these are not what it shows (schedule-calendar.js, leadFilterKey) --}}
    .gk-posters[hidden] { display: none; }
    {{-- up to four stand in one row, however wide they are: --sum is their widths in rows' heights --}}
    .gk-posters.is-row { --H: min(clamp(280px, 44vh, 460px), calc((var(--W) - 8rem) / var(--sum))); }
    {{-- (the event page's own .gk-poster, partials/guest-stage-styles, is a rounded box that clips) --}}
    .gk-poster { overflow: visible; border-radius: 0; box-shadow: none; flex: none; display: flex; flex-direction: column; width: max(13rem, calc(var(--H) * var(--t) * var(--r))); max-width: 100%; color: var(--po-ink); text-align: start; text-decoration: none; }
    .gk-poster-pic { display: flex; align-items: flex-end; height: calc(var(--H) * var(--top)); }
    .gk-poster-pic > * { width: calc(var(--H) * var(--t) * var(--r)); max-width: 100%; aspect-ratio: var(--r); border-radius: .5rem; box-shadow: 0 0 0 1px var(--po-ring), var(--po-glow); transition: transform .3s cubic-bezier(.2, .9, .25, 1.25), box-shadow .3s; }
    .gk-poster-pic img { object-fit: contain; background: var(--po-pic); }
    .gk-poster:hover .gk-poster-pic > * { transform: translateY(-6px); box-shadow: 0 0 0 2px var(--po-ink), var(--po-up); }
    .gk-poster:focus-visible { outline: 3px solid var(--po-ink); outline-offset: 6px; border-radius: .5rem; }
    .gk-poster-say { display: flex; flex-direction: column; align-items: flex-start; gap: .25rem; padding-top: 1rem; }
    .gk-poster-when { font-size: 1rem; line-height: 1.35; font-weight: 700; color: var(--po-when); }
    .gk-poster-time { font-size: 1rem; line-height: 1.35; color: var(--po-2); }
    .gk-poster-name { font-size: 1.3125rem; line-height: 1.18; font-weight: 800; letter-spacing: -.015em; color: var(--po-ink); display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; padding-bottom: .16em; margin-bottom: -.16em; }
    .gk-poster-where { font-size: 1rem; line-height: 1.35; color: var(--po-3); overflow-wrap: anywhere; }
    .gk-poster .gk-row-chips { margin-top: .375rem; }
    {{-- an event with no flyer: its date and its name are the poster --}}
    .gk-poster-made { container-type: inline-size; position: relative; display: flex; flex-direction: column; overflow: hidden; }
    .gk-poster-made > * { margin-inline: 8cqw; font-family: "Sign", "Red Hat Display", sans-serif; }
    .gk-poster-made b { margin-top: 6cqw; font-size: 62cqw; font-variation-settings: 'wght' 900; font-weight: 900; line-height: .84; letter-spacing: -.07em; }
    .gk-poster-made i { font-style: normal; font-size: 13cqw; font-variation-settings: 'wght' 800; font-weight: 800; line-height: 1.1; text-transform: uppercase; }
    .gk-poster-made strong { margin-block: auto 6.5cqw; margin-inline: calc(8cqw - .12em); font-size: 11cqw; font-variation-settings: 'wght' 850; font-weight: 800; line-height: 1.02; letter-spacing: -.02em; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; padding: .1em .12em .16em; }
    .gk-poster-made.is-0 { background: radial-gradient(120% 80% at 80% 0, color-mix(in srgb, var(--l2) 55%, #fff), transparent), color-mix(in srgb, var(--l1) 62%, #fff); color: #0b0f1a; }
    .gk-poster-made.is-1 { background: #f4efe4; color: #14110c; }
    .gk-poster-made.is-2 { background: radial-gradient(110% 70% at 50% 0, color-mix(in srgb, var(--l1) 50%, transparent), transparent), #0b101c; color: #fff; }
    .gk-poster-made.is-2 b { text-shadow: 0 0 .06em #fff, 0 0 .3em var(--l2), 0 0 .8em var(--l1); }
    {{-- what can be booked --}}
    .gk-poster-made.is-book { background: var(--po-book); color: var(--po-ink); }
    .gk-poster-made.is-book strong { margin-block: 9cqw 0; font-size: 15cqw; line-height: .94; }
    .gk-poster-times { display: flex; flex-direction: column; gap: 2.5cqw; margin-block: auto 8cqw; }
    .gk-poster-times span { display: flex; flex-direction: column; padding: 3cqw 4.5cqw; border-radius: .5rem; background: var(--po-slot); font-size: max(.9375rem, 5.4cqw); font-variation-settings: 'wght' 700; font-weight: 700; line-height: 1.2; }
    .gk-poster-times bdi { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .gk-poster-times small { font-size: .875rem; font-weight: 500; color: var(--po-3); }
    {{-- one event is the whole bill --}}
    .gk-posters.is-solo { --H: min(clamp(320px, 58vh, 600px), calc(var(--W) * .62)); }
    .is-solo .gk-poster { width: auto; flex-flow: row wrap; align-items: flex-start; gap: clamp(1.5rem, 3.5vw, 4rem); }
    .is-solo .gk-poster-pic { flex: none; max-width: 100%; height: auto; }
    .is-solo .gk-poster-say { flex: 1 1 13rem; max-width: 30rem; padding: 0; gap: .5rem; }
    .is-solo :is(.gk-poster-when, .gk-poster-time) { font-size: 1.25rem; }
    .is-solo .gk-poster-name { font-size: clamp(2rem, 3.6vw, 3.5rem); line-height: 1.02; letter-spacing: -.03em; -webkit-line-clamp: 5; }
    .is-solo .gk-poster-where { font-size: 1.125rem; }

    @@media (max-width: 47.99rem) {
        .gk-posters { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: end; gap: 2rem 1rem; }
        .gk-poster, .is-solo .gk-poster { width: 100%; flex-flow: column; align-items: stretch; gap: 0; align-self: start; }
        .gk-poster:first-child { grid-column: 1 / -1; }
        .gk-poster-pic { height: auto; }
        .gk-poster-pic > *, .is-solo .gk-poster-pic > * { width: 100%; }
        {{-- none alone beside a gap: it is in the list below, or it takes the row --}}
        .gk-poster:nth-child(even):last-child { grid-column: 1 / -1; }
        .gk-poster-say, .is-solo .gk-poster-say { flex: none; padding-top: .75rem; }
        .gk-poster-name { font-size: 1.125rem; }
        .gk-poster:first-child .gk-poster-name { font-size: 1.625rem; }
    }
    @@media (prefers-reduced-motion: reduce) {
        .gk-poster-pic > * { transition: none; }
    }
