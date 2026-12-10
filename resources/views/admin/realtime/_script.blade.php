<style {!! nonce_attr() !!}>
    @keyframes realtime-fresh { from { background-color: var(--brand-blue-a10); } to { background-color: transparent; } }
    .realtime-fresh { animation: realtime-fresh 2s ease-out 1; }
    @media (prefers-reduced-motion: reduce) { .realtime-fresh { animation: none; } }

    /* The Trends tiles: a recessed cell, pressed while it is the one the chart draws. On the --ap-*
       tokens, so every palette gets its own shade. */
    .realtime-stat { background: var(--ap-tint-sunken); }
    .realtime-stat:not(:disabled):hover { background: var(--ap-tint-2); }
    .realtime-stat:disabled { cursor: default; }
    .realtime-stat-on, .realtime-stat-on:not(:disabled):hover { background: var(--brand-blue-a10); box-shadow: var(--ap-inset-pressed); }
    /* The Activity counts: one row of chips, pressed while one filters the feed. Plain CSS, like
       every new look here: a utility the built stylesheet lacks draws nothing. */
    .realtime-chip {
        display: inline-flex; align-items: center; gap: 0.375rem;
        padding: 0.25rem 0.625rem; border-radius: 9999px;
        font-size: 0.875rem; line-height: 1.25rem; font-weight: 500;
        color: rgb(var(--ap-ink-2)); background: var(--ap-tint-sunken);
        transition: background-color 0.2s, box-shadow 0.2s;
    }
    .realtime-chip:not(:disabled):hover { background: var(--ap-tint-2); }
    .realtime-chip:disabled { cursor: default; opacity: 0.55; }
    .realtime-chip:focus-visible { outline: 2px solid var(--brand-blue); outline-offset: 1px; }
    .realtime-chip-on, .realtime-chip-on:not(:disabled):hover { color: rgb(var(--ap-ink)); background: var(--brand-blue-a10); box-shadow: var(--ap-inset-pressed); }
    /* One short pulse when a count grows, never a loop. */
    @keyframes realtime-bump { 0% { transform: scale(1); } 35% { transform: scale(1.04); } 100% { transform: scale(1); } }
    .realtime-bump { animation: realtime-bump 0.5s ease-out 1; }
    @media (prefers-reduced-motion: reduce) { .realtime-bump { animation: none; } }

    /* The Right now board (_now): a recessed column per part of the site, pressed while it is the
       Surface filter, and a row per page, tinted while it is the Page filter. */
    .realtime-area { background: var(--ap-tint-sunken); }
    .realtime-area-on { background: var(--brand-blue-a10); box-shadow: var(--ap-inset-pressed); }
    .realtime-area-head:hover { background: var(--ap-tint-2); }
    .realtime-area-on .realtime-area-head:hover { background: transparent; }
    /* While one part of the site is the filter, the others stay on the board, quieter. */
    .realtime-area-dim { opacity: 0.55; transition: opacity 0.2s; }
    .realtime-area-dim:hover, .realtime-area-dim:focus-within { opacity: 1; }
    .realtime-board-row { transition: background-color 0.2s; }
    .realtime-board-row:hover { background: var(--ap-tint-2); }
    .realtime-board-row-on, .realtime-board-row-on:hover { background: var(--brand-blue-a10); }
    /* Who is on a page: overlapping faces, each ringed in the card's colour so the overlap reads.
       Solid, never a translucent tint, or the face beneath shows through. */
    .realtime-face {
        display: inline-flex; align-items: center; justify-content: center; flex: none;
        width: 1.5rem; height: 1.5rem; border-radius: 9999px; overflow: hidden;
        font-size: 0.625rem; font-weight: 600; line-height: 1;
        color: rgb(var(--ap-ink-3)); background: rgb(var(--ap-surface));
        box-shadow: 0 0 0 2px rgb(var(--ap-surface));
    }
    .realtime-face + .realtime-face { margin-inline-start: -0.375rem; }
    /* Initials need their letters: beside a face that carries them, the overlap is a sliver. */
    .realtime-face-user + .realtime-face, .realtime-face + .realtime-face-user { margin-inline-start: -0.125rem; }
    .realtime-face-user { color: var(--brand-blue); background: linear-gradient(var(--brand-blue-a10), var(--brand-blue-a10)), rgb(var(--ap-surface)); }
    button.realtime-face { cursor: pointer; transition: box-shadow 0.2s; }
    button.realtime-face:hover, button.realtime-face:focus-visible { position: relative; z-index: 1; outline: none; box-shadow: 0 0 0 2px var(--brand-blue); }
    /* The board's columns (boardColumns: Sign up & log in stacks under the app, never a column of
       its own), and the Trends tiles: one line of them only where each still has room for a page's
       name or a figure and its change. In a column of two, the lower one takes what is left, so
       the column ends where the others do. */
    .realtime-board { grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 640px) { .realtime-board { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (min-width: 1024px) { .realtime-board.is-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    .realtime-board.is-1 { grid-template-columns: minmax(0, 1fr); }
    .realtime-board-col > .realtime-area:last-child { flex: 1 1 auto; }
    /* Three columns in a grid of two would leave the bottom right empty: there the last one runs
       across, its areas side by side. */
    @media (min-width: 640px) and (max-width: 1023.98px) {
        .realtime-board.is-3 > .realtime-board-col:last-child { grid-column: span 2 / span 2; flex-direction: row; }
        .realtime-board.is-3 > .realtime-board-col:last-child > .realtime-area { flex: 1 1 0; }
    }
    /* The Now card's head: the number, page views per minute, and what the number leaves out. One
       row where there is room; stacked below that, the consent split before the chart. */
    .realtime-now-head { display: grid; gap: 1rem 1.5rem; grid-template-columns: minmax(0, 1fr); align-items: center; }
    .realtime-now-consent { order: 1; }
    .realtime-now-chart { order: 2; }
    @media (min-width: 1024px) {
        .realtime-now-head { grid-template-columns: auto minmax(0, 1fr) minmax(0, 18rem); }
        .realtime-now-head.is-quiet { grid-template-columns: auto minmax(0, 1fr); }
        .realtime-now-consent { order: 2; }
        .realtime-now-chart { order: 1; }
    }
    /* The top, four panels: Visitors (the Now card, or what stands in its place) and Sign-ups,
       and on hosted Revenue and Active users in the corner. From md the corner two sit side by
       side under the other two; from xl they take the Today grid's three columns, two rows, so the
       corner stands over the Activity rail. Below md they follow one another. */
    @media (min-width: 768px) {
        .realtime-top[data-corner] { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .realtime-top[data-corner] > * { grid-column: 1 / -1; grid-row: 1; }
        .realtime-top[data-corner] > .realtime-panel-signups { grid-column: 1 / -1; grid-row: 2; }
        .realtime-top[data-corner] > .realtime-corner { grid-column: 1; grid-row: 3; }
        .realtime-top[data-corner] > .realtime-panel-active { grid-column: 2; grid-row: 3; }
    }
    @media (min-width: 1280px) {
        .realtime-top[data-corner] { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .realtime-top[data-corner] > * { grid-column: 1 / span 2; grid-row: 1; }
        .realtime-top[data-corner] > .realtime-panel-signups { grid-column: 1 / span 2; grid-row: 2; }
        .realtime-top[data-corner] > .realtime-corner { grid-column: 3; grid-row: 1; }
        .realtime-top[data-corner] > .realtime-panel-active { grid-column: 3; grid-row: 2; }
    }
    /* Tracking off: Visitors and Sign-ups are not drawn, so the corner two share one row the
       full width rather than standing beside an empty block where those two would be. */
    @media (min-width: 768px) {
        .realtime-top[data-corner].is-off { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .realtime-top[data-corner].is-off > .realtime-corner { grid-column: 1; grid-row: 1; }
        .realtime-top[data-corner].is-off > .realtime-panel-active { grid-column: 2; grid-row: 1; }
    }
    /* Beside Revenue, the Visitors panel stands as tall as Revenue's figures and MRR line. It
       spends that height on its own chart: the number with the consent split beside it, and page
       views per minute under both, the full width, taking what is left. In one row the chart was a
       sliver between the two, and the panel was half empty. */
    @media (min-width: 1280px) {
        .realtime-top[data-corner] #realtime-now { display: flex; flex-direction: column; }
        .realtime-top[data-corner] .realtime-now-head,
        .realtime-top[data-corner] .realtime-now-head.is-quiet { flex: 1 1 auto; grid-template-columns: auto minmax(0, 1fr); grid-template-rows: auto minmax(0, 1fr); }
        .realtime-top[data-corner] .realtime-now-consent { order: 1; grid-column: auto; }
        .realtime-top[data-corner] .realtime-now-chart { order: 2; grid-column: 1 / -1; align-self: stretch; display: flex; flex-direction: column; }
        .realtime-top[data-corner] .realtime-now-chart > .relative { flex: 1 1 auto; height: auto; min-height: 6rem; }
    }
    /* What stands in a card's place until its numbers arrive. */
    .realtime-skeleton { background: var(--ap-tint-sunken); }
    .realtime-skeleton-card { min-height: 100%; }
    @media (prefers-reduced-motion: no-preference) {
        .realtime-skeleton, .realtime-skeleton-card { animation: realtime-wait 1.6s ease-in-out infinite; }
    }
    @keyframes realtime-wait { 50% { opacity: 0.55; } }
    /* A first poll that was refused never fills the skeleton: the banner above says why, and the
       skeleton stops saying it is on its way. */
    .realtime-now-skeleton.is-still .realtime-skeleton { animation: none; }
    /* Today: Activity first in one column; from xl, Sign-ups over two columns and Activity the
       rail beside it, as tall as Sign-ups. */
    @media (min-width: 1280px) {
        .realtime-today { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .realtime-today > .realtime-signups { grid-column: 1 / span 2; grid-row: 1; }
        .realtime-today > .realtime-rail { grid-column: 3; grid-row: 1; }
        /* The whole feed open: Sign-ups keeps its own height rather than stretching empty beside it. */
        .realtime-today.is-open > .realtime-signups { align-self: start; }
    }
    /* At xl both lists keep their height; what does not fit fades out over "N more". */
    @media (min-width: 1280px) {
        .realtime-clip { overflow: hidden; }
        .realtime-capped { max-height: 26rem; overflow: hidden; }
    }
    .realtime-fade {
        position: absolute; inset-inline: 0; bottom: 0; height: 3.5rem; pointer-events: none;
        background: linear-gradient(to bottom, rgb(var(--ap-card-to) / 0), rgb(var(--ap-card-to)));
    }
    /* Three breakdowns: one column, then Top pages over two with Sources and Countries under it,
       then three in a row, so the grid never has a hole. Three only from 1440: beside the sidebar
       at 1280 a card of three cut every page name short. */
    .realtime-breakdowns { grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 768px) {
        .realtime-breakdowns { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .realtime-breakdowns > :first-child { grid-column: span 2 / span 2; }
    }
    @media (min-width: 1440px) {
        .realtime-breakdowns { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .realtime-breakdowns > :first-child { grid-column: auto; }
    }
    .realtime-now-pill { padding: 0 0.375rem; border-radius: 9999px; background: rgb(var(--ap-surface) / 0.85); }
    /* The Visitors list's columns: who, page, came from, active. */
    .realtime-row { grid-template-columns: minmax(0, 1fr) auto; }
    @media (min-width: 768px) { .realtime-row { grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) 8rem; } }
    @media (min-width: 1280px) { .realtime-row { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) 11rem 8rem; } }
    /* A name cut short keeps its own start: dir="auto" on the element decides which end is cut,
       and this keeps it on the page's side. With a <bdi> inside a right-to-left box, "Lisa
       Simpson Quartet" was cut to "... Simpson Quartet". */
    .realtime-cut { text-align: left; }
    [dir="rtl"] .realtime-cut { text-align: right; }
    .realtime-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    @media (min-width: 640px) { .realtime-tiles { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (min-width: 1440px) { .realtime-tiles { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
    /* A legend swatch takes the colour of its part of the site from surfaceTone()'s text class. */
    .realtime-swatch { background: currentColor; }

    /* So far today (_so-far, and its charts in resources/js/pages/admin-dashboard.js): every ink a --ap-* token, so each palette draws it in
       its own. Up is the brand blue and down an orange, never green and red (fairVerdict). */
    .so-far-grid-pair { gap: 2rem; }
    .so-far-skeleton { height: 18rem; }
    .so-far-how { max-width: 110ch; }
    .so-far-svg { overflow: visible; }
    .so-far-col { fill: rgb(var(--ap-ink)); opacity: 0.82; }
    .so-far-col.is-today { opacity: 0.4; }
    .so-far-hover { fill: rgb(var(--ap-ink)); opacity: 0.05; }
    .so-far-axis { font-size: 11px; font-variant-numeric: tabular-nums; }
    .so-far-label { font-size: 11px; paint-order: stroke; stroke: rgb(var(--ap-card-mid)); stroke-width: 3px; stroke-linejoin: round; }
    .so-far-strong { font-weight: 600; }
    .so-far-ink { stroke: rgb(var(--ap-ink)); }
    .so-far-ink-fill { fill: rgb(var(--ap-ink)); }
    .so-far-muted { stroke: rgb(var(--ap-ink-3)); }
    .so-far-muted-fill { fill: rgb(var(--ap-ink-3)); }
    .so-far-grid { stroke: rgb(var(--ap-border)); }
    .so-far-band { fill: rgb(var(--ap-ink-4)); opacity: 0.28; }
    .so-far-fan { fill: rgb(var(--ap-ink)); opacity: 0.08; }
    .so-far-dot { fill: rgb(var(--ap-ink)); stroke: rgb(var(--ap-card-mid)); }
    .so-far-ring { fill: rgb(var(--ap-card-mid)); stroke: rgb(var(--ap-ink)); }
    .so-far-rule { border-color: var(--ap-hairline); }
    .so-far-tip { background: rgb(var(--ap-surface)); color: rgb(var(--ap-ink)); border: 1px solid rgb(var(--ap-border)); width: max-content; max-width: min(18rem, 70%); z-index: 5; }
    .so-far-chip { display: inline-flex; align-items: center; gap: 0.25rem; white-space: nowrap; border-radius: 0.375rem; padding: 0.0625rem 0.5rem; font-size: 0.75rem; font-weight: 600; color: rgb(var(--ap-ink-3)); border: 1px solid rgb(var(--ap-border)); }
    .so-far-chip.is-up, .so-far-chip.is-new { color: rgb(var(--ap-ink)); border-color: transparent; background: color-mix(in srgb, var(--brand-blue) 16%, transparent); }
    .so-far-chip.is-down { color: rgb(var(--ap-ink)); border-color: transparent; background: color-mix(in srgb, var(--so-far-down) 18%, transparent); }
    .so-far-chip.is-none { border-color: transparent; padding-inline: 0; font-weight: 500; }
    .so-far-chip.is-up .so-far-arrow, .so-far-chip.is-new .so-far-arrow, .so-far-chip.is-maybeUp .so-far-arrow, .so-far-change.is-up, .so-far-change.is-new { color: var(--brand-blue); }
    .so-far-chip.is-down .so-far-arrow, .so-far-chip.is-maybeDown .so-far-arrow, .so-far-change.is-down { color: var(--so-far-down); }
    .so-far-change { color: rgb(var(--ap-ink-3)); }
    :root { --so-far-down: #c2570c; }
    .dark { --so-far-down: #f08a3c; }
    {{-- The Sign-ups panel's upgrade bars: the feed's green for money, 3:1 or more on the card in
         both modes (#16a34a on white, #22c55e on the dark card). --}}
    :root { --realtime-upgrade: #16a34a; }
    .dark { --realtime-upgrade: #22c55e; }
    .realtime-upgrade-fill { background-color: var(--realtime-upgrade); }
</style>
{{-- The page's script (this live part, its So far today charts and the cards under it) is
     resources/js/pages/admin-dashboard.js, named on the request so layouts/app loads it ahead of
     app.js; what the server tells it is this island. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/admin-dashboard.js']));
    $adminDashboardConfig = ['msg' => $realtimeMsg, 'config' => $realtimeConfig, 'payload' => $payload];
@endphp
<script {!! nonce_attr() !!}>
    window.AdminDashboardConfig = @json($adminDashboardConfig);
</script>
