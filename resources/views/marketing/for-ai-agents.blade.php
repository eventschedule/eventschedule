<x-marketing-layout>
    @php
        // $proMonthly, quoted in the JSON-LD offer and the FAQ, comes from the marketing.*
        // view composer - the same value /pricing renders.
    @endphp

    <x-slot name="title">Event Scheduling API for AI Agents & Developers - Event Schedule</x-slot>
    <x-slot name="description">Create events, sell tickets and book appointments from your code or an AI agent: 44 REST endpoints, an OpenAPI 3.0 spec, llms.txt and webhooks. Open source.</x-slot>
    <x-slot name="breadcrumbTitle">For AI Agents</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule API"
        description="An event scheduling REST API for the events you organize: schedules, sub-schedules, one-off and recurring events, ticket types, sales and refunds, and appointment booking, with an OpenAPI 3.0 spec, llms.txt and agents.json so an AI agent can find the calls it needs."
        keywords="event scheduling API, event management API, event booking API, appointment booking API, REST API event scheduling, AI agent event API, llms.txt, agents.json, OpenAPI" />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        /* ==============================================================
           For-ai-agents "The Man Page" styles.

           The page has two readers, a developer and the agent the
           developer will point at it, so it is set the way a manual
           page is set: one fixed-pitch face, one size, and every edge
           on the character grid. Columns are measured in ch, rows in
           the 1.5rem line, and the only other sizes are whole
           multiples of the base (2x for a section's sentence, 4x for
           the name) so that large letters still land on cells.

           By day it is the printed manual: paper, ink and one signal
           orange. By night it is an amber terminal. The syntax inks
           are spent as meaning, never as decoration: teal is an
           identifier or a read, green a value or a success, amber a
           number or an update, red a failure or a removal.

           Everything is scoped under #ax. The shared reveal system
           (marketing.css, marketing-home.js) still times the entrances.
           ============================================================== */

        @property --ax-pct {
            syntax: '<integer>';
            inherits: true;
            initial-value: 0;
        }

        #ax {
            --ax-bg: #f7f5ef;
            --ax-bg-2: #efece3;
            --ax-ink: #191816;
            --ax-ink-2: #45423b;
            --ax-dim: #6a665c;
            --ax-line: rgba(25, 24, 22, 0.24);
            --ax-line-2: rgba(25, 24, 22, 0.1);
            --ax-sig: #b93d0a;
            --ax-hot: #d9480f;
            --ax-key: #0f6b6b;
            --ax-str: #2d6a1e;
            --ax-num: #8a5a00;
            --ax-err: #b3261e;
            --ax-solid: #191816;
            --ax-on-solid: #f7f5ef;
            --ax-solid-dim: #b9b4a6;
            --ax-solid-sig: #ff9a5c;
            --ax-on-tag: #f7f5ef;
            --ax-l: 1.5rem;
            --ax-mono: ui-monospace, 'SF Mono', SFMono-Regular, 'Cascadia Mono', 'JetBrains Mono', Menlo, Consolas, 'Liberation Mono', 'DejaVu Sans Mono', monospace;
            position: relative;
            background: var(--ax-bg);
            color: var(--ax-ink);
            font-family: var(--ax-mono);
            font-size: 1rem;
            line-height: var(--ax-l);
            font-variant-ligatures: none;
            font-feature-settings: "liga" 0, "calt" 0;
            tab-size: 2;
            counter-reset: ax-sec;
        }
        .dark #ax {
            --ax-bg: #0c0c0b;
            --ax-bg-2: #161614;
            --ax-ink: #ecdfc6;
            --ax-ink-2: #d3c5a8;
            --ax-dim: #9c9381;
            --ax-line: rgba(255, 180, 84, 0.3);
            --ax-line-2: rgba(255, 180, 84, 0.13);
            --ax-sig: #ffb454;
            --ax-hot: #ffb454;
            --ax-key: #7fd4cf;
            --ax-str: #9bdc8f;
            --ax-num: #f2cc60;
            --ax-err: #ff8f85;
            --ax-solid: #ffb454;
            --ax-on-solid: #0c0c0b;
            --ax-solid-dim: #4a3410;
            --ax-solid-sig: #0c0c0b;
            --ax-on-tag: #0c0c0b;
        }

        /* The bar above takes the manual's stock, so the page reads as one sheet. */
        body > header.sticky {
            background-color: rgba(247, 245, 239, 0.9);
            border-bottom-color: rgba(25, 24, 22, 0.18);
        }
        .dark body > header.sticky {
            background-color: rgba(12, 12, 11, 0.9);
            border-bottom-color: rgba(255, 180, 84, 0.22);
        }

        #ax ::selection { background: var(--ax-solid); color: var(--ax-on-solid); }
        #ax a:focus-visible,
        #ax summary:focus-visible,
        #ax input:focus-visible {
            outline: 2px solid var(--ax-hot);
            outline-offset: 2px;
        }

        .ax-wrap { position: relative; width: min(100% - 3ch, 128ch); margin-inline: auto; }

        /* ---------------------------------------------------------------
           The voices. One size; weight and ink do the rest.
           --------------------------------------------------------------- */
        #ax h1, #ax h2, #ax h3 { font-family: inherit; font-weight: 700; }
        #ax .ax-k { color: var(--ax-key); }
        #ax .ax-s { color: var(--ax-str); }
        #ax .ax-n { color: var(--ax-num); }
        #ax .ax-p { color: var(--ax-dim); }
        .ax-dim { color: var(--ax-dim); }
        .ax-em { color: var(--ax-hot); }
        .dark .ax-em,
        .dark .ax-h1,
        .dark .ax-h2 { text-shadow: 0 0 0.9em rgba(255, 180, 84, 0.22); }
        .ax-link {
            color: var(--ax-sig);
            text-decoration: underline;
            text-decoration-thickness: 1px;
            text-underline-offset: 0.2em;
        }
        .ax-link:hover { text-decoration-thickness: 2px; }
        /* A link on a line of its own is as tall as its glyphs, 19px. Padding on an inline box
           makes the target taller without moving a line. */
        p > .ax-link,
        .ax-ref a { padding-block: 0.25rem; }
        .ax-prose { max-width: 72ch; text-wrap: pretty; color: var(--ax-ink-2); }
        .ax-prose + .ax-prose { margin-top: var(--ax-l); }
        .ax-prose strong { color: var(--ax-ink); font-weight: 700; }

        .ax-h2 {
            max-width: 46ch;
            font-size: 2rem;
            line-height: 3rem;
            text-wrap: balance;
        }
        .ax-h2 + .ax-prose { margin-top: var(--ax-l); }
        @media (max-width: 760px) {
            .ax-h2 { font-size: 1.5rem; line-height: 2.25rem; }
        }

        /* Plan tags, in brackets, the way a manual marks an option. */
        .ax-tag { color: var(--ax-dim); white-space: nowrap; }
        .ax-tag::before { content: "["; }
        .ax-tag::after { content: "]"; }
        .ax-tag-pro { color: var(--ax-sig); font-weight: 700; }
        .ax-tag-free { color: var(--ax-str); font-weight: 700; }

        /* Keys. The solid one is reverse video; the plain one is in brackets. */
        .ax-btn {
            display: inline-flex;
            align-items: center;
            gap: 1ch;
            padding: 0.75rem 2ch;
            background: var(--ax-solid);
            color: var(--ax-on-solid);
            font-weight: 700;
            white-space: nowrap;
            box-shadow: inset 0 0 0 1px var(--ax-solid);
            transition: background-color 0.12s steps(2), color 0.12s steps(2);
        }
        .ax-btn:hover { background: transparent; color: var(--ax-sig); }
        .ax-btn-alt { background: transparent; color: var(--ax-ink); box-shadow: none; padding-inline: 0; }
        .ax-btn-alt::before { content: "["; color: var(--ax-dim); }
        .ax-btn-alt::after { content: "]"; color: var(--ax-dim); }
        .ax-btn-alt:hover { color: var(--ax-sig); }
        .ax-btn i { font-style: normal; transition: translate 0.15s ease; }
        .ax-btn:hover i { translate: 0.5ch 0; }
        .ax-btn-alt:hover i { translate: 0 0.2rem; }

        /* ---------------------------------------------------------------
           Sections: a flush-left name, an indented body, a number.
           --------------------------------------------------------------- */
        .ax-sec {
            padding-block: calc(var(--ax-l) * 2) calc(var(--ax-l) * 4);
            border-top: 1px solid var(--ax-line);
            counter-increment: ax-sec;
            scroll-margin-top: 4rem;
        }
        .ax-sec-head {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 2ch;
            margin-bottom: calc(var(--ax-l) * 2);
        }
        .ax-name { display: block; font-weight: 700; color: var(--ax-ink); }
        .ax-ref { color: var(--ax-dim); white-space: nowrap; }
        .ax-ref a:hover { color: var(--ax-sig); }
        .ax-ref::after { content: "  \00a7" counter(ax-sec); }
        .ax-body { padding-inline-start: 8ch; }
        .ax-gap { margin-top: calc(var(--ax-l) * 2); }
        .ax-gap-1 { margin-top: var(--ax-l); }
        @media (max-width: 900px) {
            .ax-body { padding-inline-start: 0; }
            .ax-sec { padding-block: var(--ax-l) calc(var(--ax-l) * 3); }
            .ax-sec-head { margin-bottom: var(--ax-l); }
        }

        /* ---------------------------------------------------------------
           Code. Each line is its own span, so it can carry a number and
           arrive on its own.
           --------------------------------------------------------------- */
        .ax-box { background: var(--ax-bg-2); box-shadow: inset 0 0 0 1px var(--ax-line); min-width: 0; }
        .ax-box-head {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 0 2ch;
            padding: 0.75rem 2ch;
            box-shadow: inset 0 -1px 0 var(--ax-line);
        }
        .ax-box-head > .ax-right { margin-inline-start: auto; color: var(--ax-dim); }
        .ax-path { font-weight: 700; overflow-wrap: anywhere; min-width: 0; }
        .ax-param { color: var(--ax-sig); }
        #ax .ax-code {
            margin: 0;
            padding: 0.75rem 2ch;
            overflow-x: auto;
            white-space: pre;
            font: inherit;
            color: var(--ax-ink);
            background: none;
            counter-reset: ax-ln;
        }
        .ax-num .ax-ln::before {
            counter-increment: ax-ln;
            content: counter(ax-ln);
            display: inline-block;
            width: 2ch;
            margin-inline-end: 2ch;
            text-align: end;
            color: var(--ax-dim);
            opacity: 0.75;
            -webkit-user-select: none;
            user-select: none;
        }
        .ax-arrow { color: var(--ax-dim); }
        .ax-verb {
            display: inline-block;
            width: 8ch;
            text-align: center;
            font-weight: 700;
            background: var(--ax-v, var(--ax-ink));
            color: var(--ax-on-tag);
        }
        .ax-get { --ax-v: var(--ax-key); }
        .ax-post { --ax-v: var(--ax-str); }
        .ax-put { --ax-v: var(--ax-num); }
        .ax-del { --ax-v: var(--ax-err); }
        .ax-sc { padding-inline: 1ch; font-weight: 700; color: var(--ax-str); box-shadow: inset 0 0 0 1px currentColor; white-space: nowrap; }
        .ax-sc-err { color: var(--ax-err); }

        .ax-caret {
            display: inline-block;
            width: 1ch;
            height: 1em;
            margin-inline-start: 0.25ch;
            vertical-align: -0.12em;
            background: var(--ax-hot);
            animation: ax-blink 1.1s steps(1) infinite;
        }
        @keyframes ax-blink { 50% { opacity: 0; } }

        /* Streaming: a block marked data-reveal="stream" shows its frame at once
           and lets its lines in one at a time. With no JavaScript, or with
           motion turned down, every line is simply there. */
        html.es-anim #ax [data-reveal="stream"]:not(.is-revealed) { opacity: 1; }
        html.es-anim #ax [data-reveal="stream"]:not(.is-revealed) .ax-ln,
        html.es-anim #ax [data-reveal="stream"]:not(.is-revealed) .ax-late { opacity: 0; }
        html.es-anim #ax [data-reveal="stream"].is-revealed { transition: none; }
        html.es-anim #ax [data-reveal="stream"].is-revealed .ax-ln {
            transition: opacity 0s linear calc(var(--i, 0) * 55ms + 120ms);
        }
        html.es-anim #ax [data-reveal="stream"].is-revealed .ax-late {
            transition: opacity 0.3s ease calc(var(--i, 0) * 55ms + 200ms);
        }
        /* The hero is on screen at load, so its lines run on a clock instead. */
        html.es-anim #ax .ax-hero .ax-ln { animation: ax-arrive 0.08s linear calc(var(--i, 0) * 60ms + 1.9s) both; }
        html.es-anim #ax .ax-hero .ax-late { animation: ax-arrive 0.3s ease calc(var(--i, 0) * 60ms + 2s) both; }
        @keyframes ax-arrive { from { opacity: 0; } to { opacity: 1; } }

        /* ---------------------------------------------------------------
           1. The head of the page
           --------------------------------------------------------------- */
        .ax-hero { position: relative; overflow: clip; padding-block: var(--ax-l) calc(var(--ax-l) * 4); }
        .ax-guides {
            position: absolute;
            inset: calc(var(--ax-l) * 3) 0 0 0;
            pointer-events: none;
            background: repeating-linear-gradient(90deg,
                transparent 0 calc(9.5ch - 0.5px),
                var(--ax-line-2) calc(9.5ch - 0.5px) calc(9.5ch + 0.5px),
                transparent calc(9.5ch + 0.5px) 10ch);
            -webkit-mask-image: linear-gradient(to bottom, black, transparent 78%);
            mask-image: linear-gradient(to bottom, black, transparent 78%);
        }
        .ax-manhead { position: relative; display: flex; justify-content: space-between; gap: 2ch; font-weight: 700; white-space: nowrap; }
        .ax-manhead span:nth-child(2) { color: var(--ax-dim); font-weight: 400; }
        .ax-ruler { position: relative; overflow: hidden; white-space: nowrap; color: var(--ax-dim); opacity: 0.7; -webkit-user-select: none; user-select: none; }
        @media (max-width: 760px) {
            .ax-manhead span:nth-child(2) { display: none; }
        }
        .ax-hero-grid { position: relative; display: grid; grid-template-columns: minmax(0, 1fr); gap: calc(var(--ax-l) * 2) 4ch; margin-top: calc(var(--ax-l) * 2); }
        @media (min-width: 1260px) {
            .ax-hero-grid { grid-template-columns: 68ch minmax(0, 1fr); }
        }
        .ax-h1 { font-size: 2rem; line-height: 3rem; }
        @media (min-width: 760px) { .ax-h1 { font-size: 3rem; line-height: 4.5rem; } }
        @media (min-width: 1260px) { .ax-h1 { font-size: 4rem; line-height: 4.5rem; } }
        #ax .ax-eyebrow {
            display: block;
            margin-block: var(--ax-l);
            font-family: var(--ax-mono);
            font-size: 1rem;
            line-height: var(--ax-l);
            color: var(--ax-ink-2);
        }
        #ax .ax-eyebrow::before { content: "eventschedule - "; color: var(--ax-dim); }
        .ax-type { display: block; white-space: nowrap; }
        html.es-anim #ax .ax-type-1 { animation: ax-typing 0.75s steps(17) 0.25s backwards; }
        html.es-anim #ax .ax-type-2 { animation: ax-typing 0.75s steps(17) 1.05s backwards; }
        @keyframes ax-typing { from { clip-path: inset(0 100% 0 0); } to { clip-path: inset(0 0 0 0); } }
        .ax-hero-desc .ax-name { display: block; margin-bottom: var(--ax-l); }
        .ax-cta { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem 3ch; margin-top: calc(var(--ax-l) * 2); }
        .ax-synopsis { position: relative; margin-top: calc(var(--ax-l) * 2.5); }
        .ax-synopsis > .ax-name { display: block; margin-bottom: var(--ax-l); }
        .ax-exchange { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--ax-l) 2ch; align-items: start; }
        /* Side by side from the width where the answer's longest line (its url) fits beside the
           call. From 1100 to 1260 that line was cut by its own box. */
        @media (min-width: 1260px) {
            .ax-exchange { grid-template-columns: 50ch minmax(0, 1fr); }
        }
        .ax-exchange-back { min-width: 0; }
        .ax-synopsis .ax-prose { margin-top: var(--ax-l); max-width: 72ch; }

        /* ---------------------------------------------------------------
           2. Scope and safety: facts, set as a manual sets its options
           --------------------------------------------------------------- */
        .ax-facts { display: grid; gap: var(--ax-l) 0; max-width: 100ch; }
        .ax-fact { display: grid; grid-template-columns: minmax(0, 1fr); }
        .ax-fact dt { font-weight: 700; color: var(--ax-key); }
        .ax-fact dd strong { display: block; font-weight: 700; }
        .ax-fact dd p { max-width: 72ch; color: var(--ax-ink-2); text-wrap: pretty; }
        @media (min-width: 760px) {
            .ax-fact { grid-template-columns: 20ch minmax(0, 1fr); }
        }

        /* ---------------------------------------------------------------
           3. The ledger. A real table laid out on a grid, so the three
           columns hold across every group, a group's head stays under
           the site bar while its rows pass, and a narrow container
           re-lays each row as two lines. The method filter is radio
           inputs read with :has(); the count is a CSS counter, and a
           row that is not displayed does not count.
           --------------------------------------------------------------- */
        .ax-ledger { container-type: inline-size; }
        .ax-ledger-in { counter-reset: ax-row; }
        .ax-filter { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0.75rem 2ch; margin: 0 0 var(--ax-l); padding: 0; border: 0; min-width: 0; }
        .ax-filter legend { float: left; padding: 0; margin-inline-end: 2ch; color: var(--ax-dim); }
        .ax-filter label { position: relative; padding-inline: 1ch; box-shadow: inset 0 0 0 1px var(--ax-line); cursor: pointer; white-space: nowrap; }
        #ax .ax-filter input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
        .ax-filter b { font-weight: 700; color: var(--ax-v, var(--ax-ink)); }
        .ax-filter label:has(input:checked) { background: var(--ax-solid); color: var(--ax-on-solid); box-shadow: none; }
        .ax-filter label:has(input:checked) b { color: inherit; }
        .ax-filter label:has(input:focus-visible) { outline: 2px solid var(--ax-hot); outline-offset: 2px; }

        .ax-table { display: grid; grid-template-columns: 10ch max-content minmax(0, 1fr); width: 100%; }
        .ax-table thead,
        .ax-table tbody,
        .ax-table tr { display: grid; grid-template-columns: subgrid; grid-column: 1 / -1; }
        .ax-table th,
        .ax-table td { padding: 0.375rem 0; text-align: start; font-weight: 400; vertical-align: top; }
        .ax-table thead th { padding-block: 0 0.75rem; color: var(--ax-dim); font-weight: 700; box-shadow: inset 0 -1px 0 var(--ax-ink); }
        .ax-grp { position: sticky; top: calc(4rem + 1px); z-index: 2; background: var(--ax-bg); box-shadow: inset 0 -1px 0 var(--ax-line); }
        .ax-table .ax-grp th { grid-column: 1 / -1; padding-block: 1.125rem 0.375rem; }
        .ax-grp b { display: inline-block; min-width: 16ch; font-weight: 700; text-transform: uppercase; }
        .ax-grp span { color: var(--ax-dim); }
        .ax-row { counter-increment: ax-row; }
        .ax-row:nth-child(odd) { background: var(--ax-bg-2); }
        .ax-table .ax-row th { padding-inline-end: 3ch; font-weight: 700; white-space: nowrap; }
        .ax-row td:last-child { color: var(--ax-ink-2); padding-inline-end: 1ch; }
        .ax-row:hover { box-shadow: inset 0 0 0 1px var(--ax-line); }
        .ax-ledger-foot { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 2ch; margin-top: 0.75rem; padding-top: 0.75rem; border-top: 1px solid var(--ax-ink); color: var(--ax-dim); }
        .ax-count::before { content: counter(ax-row); }

        #ax .ax-ledger:has(#ax-v-get:checked) .ax-row:not([data-verb="GET"]),
        #ax .ax-ledger:has(#ax-v-post:checked) .ax-row:not([data-verb="POST"]),
        #ax .ax-ledger:has(#ax-v-put:checked) .ax-row:not([data-verb="PUT"]),
        #ax .ax-ledger:has(#ax-v-del:checked) .ax-row:not([data-verb="DELETE"]),
        #ax .ax-ledger:has(#ax-v-get:checked) tbody:not(:has([data-verb="GET"])),
        #ax .ax-ledger:has(#ax-v-post:checked) tbody:not(:has([data-verb="POST"])),
        #ax .ax-ledger:has(#ax-v-put:checked) tbody:not(:has([data-verb="PUT"])),
        #ax .ax-ledger:has(#ax-v-del:checked) tbody:not(:has([data-verb="DELETE"])) { display: none; }

        @container (max-width: 96ch) {
            .ax-table,
            .ax-table thead,
            .ax-table tbody,
            .ax-table tr,
            .ax-table th,
            .ax-table td { display: block; }
            .ax-table thead th { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; box-shadow: none; }
            .ax-table .ax-row { display: grid; grid-template-columns: 9ch minmax(0, 1fr); padding: 0.375rem 1ch; }
            .ax-table .ax-row th { white-space: normal; overflow-wrap: anywhere; padding: 0; }
            .ax-table .ax-row td { padding: 0; }
            .ax-table .ax-row td:last-child { grid-column: 1 / -1; padding-top: 0.375rem; }
            .ax-table .ax-grp th { padding-inline: 1ch; }
            .ax-grp b { display: block; }
        }

        /* ---------------------------------------------------------------
           4. Files: a tree, drawn with borders that sit on the grid
           --------------------------------------------------------------- */
        .ax-tree { max-width: 104ch; }
        .ax-tree-root { font-weight: 700; }
        .ax-tree li { position: relative; padding: 0 0 var(--ax-l) 5ch; }
        .ax-tree li::before { content: ""; position: absolute; inset: 0 auto 0 1ch; border-inline-start: 1px solid var(--ax-ink); }
        .ax-tree li::after { content: ""; position: absolute; inset: 0.75rem auto auto 1ch; width: 3ch; border-top: 1px solid var(--ax-ink); }
        .ax-tree li:last-child { padding-bottom: 0; }
        .ax-tree li:last-child::before { bottom: auto; height: 0.75rem; }
        .ax-file { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 2ch; }
        .ax-file a { font-weight: 700; color: var(--ax-sig); text-decoration: underline; text-decoration-thickness: 1px; text-underline-offset: 0.2em; overflow-wrap: anywhere; }
        .ax-file a:hover { text-decoration-thickness: 2px; }
        .ax-file .ax-fill { flex: 1; min-width: 2ch; height: 0; align-self: center; border-top: 1px dotted var(--ax-line); }
        .ax-file .ax-meta { color: var(--ax-ink); white-space: nowrap; }
        .ax-tree p { max-width: 86ch; margin-top: 0.375rem; color: var(--ax-ink-2); text-wrap: pretty; }

        /* ---------------------------------------------------------------
           5. Examples: one session, three tool calls
           --------------------------------------------------------------- */
        .ax-session-head { display: flex; flex-wrap: wrap; gap: 0 2ch; padding: 0.75rem 2ch; background: var(--ax-solid); color: var(--ax-on-solid); font-weight: 700; }
        .ax-session-head span:last-child { margin-inline-start: auto; font-weight: 400; color: var(--ax-solid-dim); }
        .ax-session { box-shadow: inset 0 0 0 1px var(--ax-line); padding: var(--ax-l) 2ch; }
        .ax-plan { color: var(--ax-dim); }
        .ax-plan b { color: var(--ax-sig); font-weight: 700; }
        .ax-call { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--ax-l) 4ch; align-items: start; margin-top: calc(var(--ax-l) * 2); }
        @media (min-width: 1100px) {
            .ax-call { grid-template-columns: 62ch minmax(0, 1fr); }
        }
        .ax-call-io { display: grid; gap: 0.75rem; min-width: 0; }
        .ax-call-note { color: var(--ax-ink-2); max-width: 72ch; }
        .ax-call-note::before { content: "# note " counter(ax-call); display: block; color: var(--ax-dim); }
        .ax-session { counter-reset: ax-call; }
        .ax-call { counter-increment: ax-call; }
        @media (min-width: 760px) {
            .ax-call { position: relative; padding-inline-start: 4ch; }
            .ax-call::before { content: "\25CF"; position: absolute; inset: 0.75rem auto auto 0; width: 2ch; text-align: center; color: var(--ax-sig); }
            .ax-call::after { content: ""; position: absolute; inset: 2.625rem auto calc(var(--ax-l) * -2 + 0.375rem) 1ch; border-inline-start: 1px solid var(--ax-line); }
            .ax-call:last-of-type::after { bottom: 0; }
        }

        /* ---------------------------------------------------------------
           6. Signals
           --------------------------------------------------------------- */
        .ax-band { background: var(--ax-bg-2); }
        .ax-band .ax-box { background: var(--ax-bg); }
        .ax-sig-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: calc(var(--ax-l) * 2) 4ch; align-items: start; }
        @media (min-width: 1100px) {
            .ax-sig-grid { grid-template-columns: 56ch minmax(0, 1fr); }
        }
        .ax-signal-box { max-width: 112ch; }
        .ax-signals { counter-reset: ax-signal; }
        .ax-signals li { display: grid; grid-template-columns: 4ch minmax(0, 1fr); padding: 0.375rem 2ch; counter-increment: ax-signal; }
        .ax-signals li + li { box-shadow: inset 0 1px 0 var(--ax-line-2); }
        .ax-signals li::before { content: counter(ax-signal, decimal-leading-zero); color: var(--ax-dim); }
        .ax-signals li > span { display: grid; grid-template-columns: minmax(0, 1fr); }
        .ax-signals b { font-weight: 700; color: var(--ax-str); }
        .ax-signals i { font-style: normal; color: var(--ax-ink-2); }
        @media (min-width: 700px) {
            .ax-signals li > span { grid-template-columns: 27ch minmax(0, 1fr); }
        }

        /* ---------------------------------------------------------------
           7. Notes
           --------------------------------------------------------------- */
        .ax-notes { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0 6ch; }
        @media (min-width: 1100px) {
            .ax-notes { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .ax-note { padding-block: var(--ax-l) calc(var(--ax-l) * 1.5); border-top: 1px solid var(--ax-line); min-width: 0; }
        .ax-note-tags { display: flex; flex-wrap: wrap; gap: 0 1ch; }
        .ax-note h3 { margin-top: 0.375rem; }
        .ax-note h3::before { content: "-- "; color: var(--ax-dim); font-weight: 400; }
        .ax-note > p { margin-top: 0.75rem; color: var(--ax-ink-2); max-width: 72ch; }
        .ax-note .ax-box { margin-top: var(--ax-l); }

        /* ---------------------------------------------------------------
           Quick start, See also
           --------------------------------------------------------------- */

        .ax-steps { max-width: 112ch; border-bottom: 1px solid var(--ax-line); }
        .ax-step { display: grid; grid-template-columns: 4ch minmax(0, 1fr); gap: 0.75rem 0; align-items: start; padding-block: var(--ax-l); border-top: 1px solid var(--ax-line); }
        .ax-step-no { color: var(--ax-sig); font-weight: 700; }
        .ax-step p { margin-top: 0.375rem; max-width: 62ch; color: var(--ax-ink-2); }
        .ax-step .ax-box { grid-column: 2; }
        @media (min-width: 1100px) {
            .ax-step { grid-template-columns: 4ch minmax(0, 1fr) 46ch; gap: 0 4ch; }
            .ax-step .ax-box { grid-column: 3; }
        }
        #ax .ax-step .ax-code { color: var(--ax-str); white-space: pre-wrap; overflow-wrap: anywhere; }
        .ax-step .ax-code::before { content: "> "; color: var(--ax-dim); }

        .ax-also { display: grid; grid-template-columns: minmax(0, 1fr); gap: calc(var(--ax-l) * 2) 6ch; }
        @media (min-width: 1000px) { .ax-also { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .ax-also h2 { font-size: 1rem; line-height: var(--ax-l); margin-bottom: 0.75rem; }
        .ax-also li a { display: grid; grid-template-columns: minmax(0, 1fr); padding: 0.375rem 1ch; margin-inline: -1ch; }
        .ax-also li + li a { box-shadow: inset 0 1px 0 var(--ax-line-2); }
        .ax-also li a:hover { background: var(--ax-solid); color: var(--ax-on-solid); }
        .ax-also li a:hover * { color: inherit; }
        .ax-also b { font-weight: 700; color: var(--ax-sig); }
        .ax-also b small { font-size: 1em; font-weight: 400; color: var(--ax-dim); }
        .ax-also li span { color: var(--ax-ink-2); }
        @media (min-width: 640px) {
            .ax-also li a { grid-template-columns: 22ch minmax(0, 1fr); }
            .ax-also .ax-pages li a { grid-template-columns: minmax(0, 1fr) auto; }
        }
        .ax-also .ax-more { margin-top: var(--ax-l); }

        /* ---------------------------------------------------------------
           The plan band and the closing strip are shared partials. They
           keep their words and their prices; only the print changes.
           --------------------------------------------------------------- */
        #ax .ax-plans { counter-increment: ax-sec; border-top: 1px solid var(--ax-line); padding-top: calc(var(--ax-l) * 2); }
        #ax .ax-plans .ax-sec-head { margin-bottom: 0; }
        #ax .ax-plans > section { background: var(--ax-bg); padding-top: calc(var(--ax-l) * 2); }
        #ax .ax-plans * { font-family: var(--ax-mono); letter-spacing: 0; }
        #ax .ax-plans h2 { font-size: 2rem; line-height: 3rem; font-weight: 700; color: var(--ax-ink); }
        #ax .ax-plans h2 + p { color: var(--ax-ink-2); font-size: 1rem; }
        #ax .ax-plans .grid > div { background: var(--ax-bg-2); border: 0; border-radius: 0; box-shadow: inset 0 0 0 1px var(--ax-line); color: var(--ax-ink); }
        #ax .ax-plans .grid > div:hover { transform: none; box-shadow: inset 0 0 0 1px var(--ax-ink); }
        #ax .ax-plans .grid > div:nth-child(2) { box-shadow: inset 0 0 0 2px var(--ax-sig); }
        #ax .ax-plans .grid > div span,
        #ax .ax-plans .grid > div p,
        #ax .ax-plans .grid > div li { color: var(--ax-ink-2); font-size: 1rem; line-height: var(--ax-l); }
        #ax .ax-plans .grid > div .text-3xl { font-size: 2rem; line-height: 3rem; font-weight: 700; color: var(--ax-ink); }
        #ax .ax-plans .grid > div .uppercase { color: var(--ax-ink); font-size: 1rem; }
        #ax .ax-plans .grid > div .rounded-full { background: var(--ax-solid); color: var(--ax-on-solid); border-radius: 0; font-size: 1rem; padding: 0 1ch; }
        #ax .ax-plans .grid > div svg { color: var(--ax-str); }
        #ax .ax-plans a.font-medium { color: var(--ax-sig); text-decoration: underline; text-underline-offset: 0.2em; }
        #ax .ax-plans a.rounded-2xl { background: var(--ax-solid); color: var(--ax-on-solid); border-radius: 0; box-shadow: inset 0 0 0 1px var(--ax-solid); font-weight: 700; }
        #ax .ax-plans a.rounded-2xl:hover { transform: none; background: transparent; color: var(--ax-sig); }

        #ax .ax-keep > section { background: var(--ax-bg-2); border-top: 1px solid var(--ax-line); }
        #ax .ax-keep * { font-family: var(--ax-mono); letter-spacing: 0; }
        #ax .ax-keep h2 { font-size: 2rem; line-height: 3rem; font-weight: 700; color: var(--ax-ink); }
        #ax .ax-keep p.uppercase { color: var(--ax-sig); font-weight: 700; font-size: 1rem; }
        #ax .ax-keep .grid > a { background: var(--ax-bg); border: 0; border-radius: 0; box-shadow: inset 0 0 0 1px var(--ax-line); }
        #ax .ax-keep .grid > a:hover { transform: none; box-shadow: inset 0 0 0 1px var(--ax-ink); }
        #ax .ax-keep .grid > a > span:first-child { display: none; }
        #ax .ax-keep .grid > a h3 { color: var(--ax-ink); font-size: 1rem; }
        #ax .ax-keep .grid > a p { color: var(--ax-ink-2); font-size: 1rem; line-height: var(--ax-l); }
        #ax .ax-keep .grid > a > span:last-child,
        #ax .ax-keep a.self-start { color: var(--ax-sig); font-size: 1rem; }

        /* ---------------------------------------------------------------
           11. Questions
           --------------------------------------------------------------- */
        .ax-qa { max-width: 104ch; counter-reset: ax-q; border-top: 1px solid var(--ax-ink); }
        .ax-qa details { counter-increment: ax-q; border-bottom: 1px solid var(--ax-line); }
        .ax-qa summary { display: grid; grid-template-columns: 5ch minmax(0, 1fr) 3ch; gap: 0 1ch; padding-block: 0.75rem; cursor: pointer; }
        .ax-qa summary::before { content: "Q" counter(ax-q, decimal-leading-zero); color: var(--ax-sig); font-weight: 700; }
        .ax-qa summary::after { content: "[+]"; color: var(--ax-dim); }
        .ax-qa details[open] summary::after { content: "[-]"; color: var(--ax-sig); }
        .ax-qa summary:hover h3 { color: var(--ax-sig); }
        .ax-qa details p { padding: 0 4ch var(--ax-l) 6ch; max-width: 86ch; color: var(--ax-ink-2); text-wrap: pretty; }
        @media (max-width: 700px) {
            .ax-qa details p { padding-inline: 0; }
        }

        /* ---------------------------------------------------------------
           12. Run: reverse video, as a pager sets its last line
           --------------------------------------------------------------- */
        .ax-run-sec { background: var(--ax-solid); color: var(--ax-on-solid); border-top: 0; }
        .ax-run-sec .ax-name { color: var(--ax-on-solid); }
        .ax-run-sec .ax-ref,
        .ax-run-sec .ax-dim { color: var(--ax-solid-dim); }
        .ax-run-sec .ax-ref a:hover { color: var(--ax-on-solid); }
        .ax-run-sec .ax-h2,
        .dark .ax-run-sec .ax-h2,
        .dark .ax-run-sec .ax-em { text-shadow: none; }
        .ax-run-sec .ax-em { color: var(--ax-solid-sig); }
        .dark .ax-run-sec .ax-em { text-decoration: underline; text-decoration-thickness: 0.12em; text-underline-offset: 0.16em; }
        .ax-run-sec .ax-prose { color: var(--ax-on-solid); }
        .ax-run-sec .ax-link { color: var(--ax-on-solid); font-weight: 700; }
        #ax .ax-run-sec a:focus-visible { outline-color: var(--ax-on-solid); }
        .ax-run-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: calc(var(--ax-l) * 2) 4ch; align-items: start; }
        @media (min-width: 1180px) {
            .ax-run-grid { grid-template-columns: minmax(0, 1fr) 52ch; }
        }
        .ax-run-line { margin-top: calc(var(--ax-l) * 1.5); }
        #ax .ax-run-sec .ax-code { padding-inline: 1ch; }
        .ax-run-sec .ax-box-head,
        .ax-run-sec .ax-box-note { padding-inline: 1ch; }
        .ax-run { display: flex; flex-wrap: wrap; align-items: stretch; gap: 0.75rem 2ch; }
        #ax .ax-claim {
            display: flex;
            align-items: baseline;
            flex: 1 1 39ch;
            min-width: 0;
            max-width: 62ch;
            padding: 0.75rem 2ch;
            background: var(--ax-bg);
            color: var(--ax-ink);
            border: 0;
            border-radius: 0;
            box-shadow: inset 0 0 0 1px var(--ax-bg);
        }
        #ax .ax-claim:focus-within { border-color: transparent; box-shadow: inset 0 0 0 2px var(--ax-hot); }
        .ax-claim .ax-prompt { flex: none; color: var(--ax-dim); white-space: pre; -webkit-user-select: none; user-select: none; }
        .ax-claim .ax-prompt b { color: var(--ax-sig); font-weight: 700; }
        .ax-claim .ax-host { flex: none; color: var(--ax-dim); -webkit-user-select: none; user-select: none; }
        #ax .ax-claim input {
            flex: 1 1 11ch;
            min-width: 11ch;
            margin: -0.75rem 0;
            padding: 0.75rem 0;
            border: 0;
            border-radius: 0;
            background: transparent;
            box-shadow: none;
            outline: none;
            font: inherit;
            font-weight: 700;
            color: var(--ax-ink);
            caret-color: var(--ax-hot);
            text-align: end;
        }
        #ax .ax-claim input::placeholder { color: var(--ax-dim); font-weight: 400; opacity: 1; }
        /* Where the browser can size a field to what is typed in it, the address
           reads as one unbroken command. */
        @supports (field-sizing: content) {
            #ax .ax-claim input { flex: 0 1 auto; field-sizing: content; min-width: 2ch; max-width: 31ch; text-align: start; }
            .ax-claim .ax-host { flex: 1 1 auto; }
        }
        @media (max-width: 640px) {
            .ax-claim .ax-prompt span { display: none; }
        }
        .ax-run .ax-btn { background: var(--ax-bg); color: var(--ax-ink); box-shadow: inset 0 0 0 1px var(--ax-bg); }
        .ax-run .ax-btn:hover { background: transparent; color: var(--ax-on-solid); box-shadow: inset 0 0 0 1px var(--ax-on-solid); }
        .ax-run .ax-btn kbd { font: inherit; color: var(--ax-sig); }
        .ax-run .ax-btn:hover kbd { color: inherit; }
        .ax-run-sec .ax-box { background: var(--ax-bg); color: var(--ax-ink); box-shadow: none; }
        .ax-run-sec .ax-box .ax-dim,
        .ax-run-sec .ax-box .ax-right { color: var(--ax-dim); }
        .ax-run-sec .ax-box-note { padding: 0.75rem 2ch; box-shadow: inset 0 1px 0 var(--ax-line); color: var(--ax-ink-2); }
        .ax-manfoot { display: flex; justify-content: space-between; gap: 2ch; margin-top: calc(var(--ax-l) * 3); font-weight: 700; white-space: nowrap; }
        .ax-manfoot span:nth-child(2) { font-weight: 400; color: var(--ax-solid-dim); }
        @media (max-width: 760px) {
            .ax-manfoot span:nth-child(2) { display: none; }
        }

        /* ---------------------------------------------------------------
           The pager's last line: where you are, and how far down. The
           box that holds it is clipped to the page, so the fixed line
           never rides over the site footer. The figure and the cells
           are one registered integer, driven by the scroll.
           --------------------------------------------------------------- */
        .ax-pin { display: none; }
        @media (min-width: 1280px) {
            .ax-pin { display: block; position: absolute; inset: 0; z-index: 30; clip-path: inset(0); pointer-events: none; }
            .ax-status {
                position: fixed;
                inset: auto 0 0 0;
                display: flex;
                align-items: baseline;
                gap: 3ch;
                padding: 0.1875rem 2ch;
                background: var(--ax-solid);
                color: var(--ax-on-solid);
                box-shadow: 0 -1px 0 var(--ax-bg);
                white-space: nowrap;
                pointer-events: auto;
            }
            .ax-status-name { font-weight: 700; }
            .ax-status ol { display: flex; gap: 0 1ch; min-width: 0; }
            #ax .ax-status a { display: block; padding: 0 1ch; margin: 0; color: var(--ax-solid-dim); }
            #ax .ax-status a:hover { color: var(--ax-on-solid); }
            #ax .ax-status a.is-active { background: var(--ax-bg); color: var(--ax-ink); font-weight: 700; }
            #ax .ax-status a:focus-visible { outline-color: var(--ax-on-solid); outline-offset: -2px; }
            .ax-status-pos { display: none; margin-inline-start: auto; }
        }
        @supports (animation-timeline: scroll()) {
            @media (min-width: 1280px) {
                .ax-status { animation: ax-pct linear both; animation-timeline: scroll(root block); }
                .ax-status-pos { display: flex; align-items: center; gap: 1ch; }
                .ax-bar {
                    position: relative;
                    width: 20ch;
                    height: 0.75rem;
                    background: repeating-linear-gradient(90deg, var(--ax-solid-dim) 0 calc(1ch - 2px), transparent calc(1ch - 2px) 1ch);
                    opacity: 0.9;
                }
                .ax-bar i {
                    position: absolute;
                    inset: 0 auto 0 0;
                    width: calc(var(--ax-pct) * 0.2ch);
                    width: calc(round(down, var(--ax-pct) / 5, 1) * 1ch);
                    background: repeating-linear-gradient(90deg, var(--ax-on-solid) 0 calc(1ch - 2px), var(--ax-solid) calc(1ch - 2px) 1ch);
                }
                .ax-pct { display: inline-block; min-width: 4ch; text-align: end; font-weight: 700; }
                /* Safari interpolates the registered integer without rounding it, and a fraction
                   is no value for a counter: the figure read 0% all the way down. calc() in an
                   integer's place rounds. */
                .ax-pct::after { counter-reset: ax-pct calc(var(--ax-pct) * 1); content: counter(ax-pct) "%"; }
            }
        }
        @keyframes ax-pct { from { --ax-pct: 0; } to { --ax-pct: 100; } }
        /* The name and the cells need about 162ch beside the section names: 1560px in Chrome,
           1620 in Safari, whose fixed-pitch face is wider. Under that, RUN ran into the cells. */
        @media (min-width: 1280px) and (max-width: 1639px) {
            #ax .ax-status-name,
            #ax .ax-bar { display: none; }
        }

        @media (prefers-reduced-motion: reduce) {
            .ax-caret { animation: none; }
            .ax-btn, .ax-btn i { transition: none; }
        }
    </style>

    @php
        // Search Console, 26 weeks to 2026-12-07: this page is shown for questions about an API to
        // schedule events, book them programmatically and manage participants, for conference and
        // festival scheduling APIs, and mostly for another company's brand name with "api" after
        // it. The copy answers the first group honestly, says plainly what this API is not (a
        // catalog of other people's events, a consumer checkout, an MCP server), and does not
        // chase the brand query.

        // Every row below is a route in routes/api.php (MarketingCountedClaimsTest), and the
        // count is quoted in the copy, so keep the two in step.
        $methodClass = [
            'GET' => 'es-cons-m-get',
            'POST' => 'es-cons-m-post',
            'PUT' => 'es-cons-m-put',
            'DELETE' => 'es-cons-m-del',
        ];

        $ledger = [
            ['Auth', 'No key required.', [
                ['POST', '/api/register/send-code', 'Mail a six-digit verification code. Hosted mode only.'],
                ['POST', '/api/register', 'Create the account and return a key.'],
                ['POST', '/api/login', 'Mint a key for an account that has none.'],
            ]],
            ['Schedules', 'An event schedule, a venue or a curator.', [
                ['GET', '/api/schedules', 'The schedules you own or administer, filtered by name or type.'],
                ['GET', '/api/schedules/{subdomain}', 'One schedule, with its sub-schedules inlined.'],
                ['POST', '/api/schedules', 'Create one from a name and a type.'],
                ['PUT', '/api/schedules/{subdomain}', 'Change what you send, leave the rest.'],
                ['DELETE', '/api/schedules/{subdomain}', 'Take it and its pages down. Owner only.'],
            ]],
            ['Sub-schedules', 'Named strands inside one schedule, each with its own colour.', [
                ['GET', '/api/schedules/{subdomain}/groups', 'id, name, slug and colour for each sub-schedule.'],
                ['POST', '/api/schedules/{subdomain}/groups', 'A name, and a colour if you like.'],
                ['PUT', '/api/schedules/{subdomain}/groups/{group_id}', 'Rename it or recolour it.'],
                ['DELETE', '/api/schedules/{subdomain}/groups/{group_id}', 'Its events stay, without it.'],
            ]],
            ['Events', 'Tickets, agenda parts, performers and recurrence ride along.', [
                ['GET', '/api/events', 'Paginated, with twelve filters, your own external_id among them.'],
                ['GET', '/api/events/{id}', 'One event with its tickets, members and agenda parts.'],
                ['POST', '/api/events/{subdomain}', 'Create an event, or with external_id and upsert, update the one you sent last time.'],
                ['PUT', '/api/events/{id}', 'Partial update: what you leave out is kept.'],
                ['DELETE', '/api/events/{id}', 'Delete it, and from any synced calendar.'],
                ['POST', '/api/events/{id}/cancel', 'Call it off and keep its sales, optionally emailing the people registered.'],
                ['POST', '/api/events/{id}/restore', 'Undo a cancellation. Nobody is emailed.'],
                ['POST', '/api/events/flyer/{event_id}', 'Multipart upload of a flyer_image for an existing event.'],
            ]],
            ['Categories', 'Read-only lookups.', [
                ['GET', '/api/categories', 'Every system category.'],
                ['GET', '/api/categories/{subdomain}', 'One schedule\'s list, its own categories included.'],
            ]],
            ['Sales', 'A buyer, ticket quantities and a status.', [
                ['GET', '/api/sales', 'Filter by event, schedule, status, buyer or date.'],
                ['GET', '/api/sales/{id}', 'One sale with its ticket lines.'],
                ['POST', '/api/sales', 'Book a sale by hand. Created unpaid; free tickets are marked paid straight away.'],
                ['PUT', '/api/sales/{id}', 'mark_paid, cancel or refund, in full or in part.'],
                ['DELETE', '/api/sales/{id}', 'Remove it from the listings.'],
            ]],
            ['Feeds', 'Read-only audience content.', [
                ['GET', '/api/feedback', 'Post-event ratings and comments.'],
                ['GET', '/api/fan-content', 'Approved comments, photos and videos, with no email addresses.'],
            ]],
            ['Appointments', 'For an agent that books on a guest\'s behalf.', [
                ['GET', '/api/schedules/{subdomain}/appointment-types', 'The types a guest can book, with price and the next open time.'],
                ['GET', '/api/appointment-types/{id}/slots', 'Open times, each with a sentence to read out.'],
                ['POST', '/api/appointment-types/{id}/bookings', 'Book one. A taken time answers 409 with the three nearest.'],
            ]],
            ['Webhooks', 'Subscribe to what happens, from your code.', [
                ['GET', '/api/webhooks', 'The webhooks on your account.'],
                ['POST', '/api/webhooks', 'A URL and the event types you want. The signing secret comes back once.'],
                ['DELETE', '/api/webhooks/{id}', 'Stop the deliveries.'],
            ]],
            ['Boosts', 'For a network that runs its schedules\' ad boosts under its own Facebook Page.', [
                ['GET', '/api/boosts', 'Every request on the network\'s schedules.'],
                ['GET', '/api/boosts/{id}', 'One request, with its ad, approval, payment and spend.'],
                ['POST', '/api/boosts/{id}/approve', 'Approve a named version of the ad.'],
                ['POST', '/api/boosts/{id}/decline', 'Send it back with a note.'],
                ['POST', '/api/boosts/{id}/confirm-payment', 'Record your payment. Approved and paid launches it.'],
                ['DELETE', '/api/boosts/{id}/confirm-payment', 'Withdraw it before launch.'],
                ['POST', '/api/boosts/{id}/stop', 'Pause it at Meta and end it.'],
                ['GET', '/api/boost-statements', 'Monthly fee statements.'],
                ['GET', '/api/boost-statements/{period}', 'One month, campaign by campaign.'],
            ]],
        ];

        $endpointCount = collect($ledger)->sum(fn ($g) => count($g[2]));

        // Counted from the files themselves: both are edited by hand, and a typed-in count went
        // stale the first time one of them grew.
        $lineCount = fn (string $file) => number_format(count(file(public_path($file)))).' lines';

        $discovery = [
            [
                'llms.txt', '/llms.txt', $lineCount('llms.txt'),
                'The short one: what Event Schedule is, what each plan includes, the auth header, the rate limits and a getting-started sequence, so an agent can decide in one fetch whether this API is relevant at all.',
            ],
            [
                'llms-full.txt', '/llms-full.txt', $lineCount('llms-full.txt'),
                'The whole reference in one file: every endpoint, every parameter, every error shape.',
            ],
            [
                '/.well-known/agents.json', '/.well-known/agents.json', '5 flows',
                'Named multi-step flows: register_and_setup, create_event_with_tickets, sell_tickets, manage_schedule and book_appointment, each with its calls in order.',
            ],
            [
                '/api/openapi.json', '/api/openapi.json', 'OpenAPI 3.0',
                'The machine-readable spec. Generate a typed client, or tool definitions for your agent, in any language.',
            ],
        ];

        // The heading below counts these, so the two have to be changed together.
        $webhookEvents = [
            ['sale.created', 'A sale is created, still unpaid.'],
            ['sale.paid', 'Confirmed paid, whether by Stripe, PayPal, Payfast, Razorpay, Invoice Ninja, by hand or free.'],
            ['sale.refunded', 'A paid sale is refunded in full. A partial refund leaves it paid and fires nothing.'],
            ['sale.cancelled', 'A sale is cancelled.'],
            ['installment.paid', 'A payment of an installment plan is collected.'],
            ['installment.failed', 'A scheduled payment could not be collected. Read outcome for why.'],
            ['event.created', 'A new event exists.'],
            ['event.updated', 'An event changed.'],
            ['event.deleted', 'An event is gone.'],
            ['event.cancelled', 'An event is cancelled.'],
            ['event.requested', 'Somebody asks to be listed on your schedule.'],
            ['ticket.scanned', 'A ticket QR code is scanned at the door.'],
            ['ticket.booked', 'A pass holder reserves a place on a date.'],
            ['ticket.booking_cancelled', 'A pass holder releases a reserved place.'],
            ['feedback.submitted', 'An attendee left a rating.'],
            ['follower.created', 'Somebody follows your schedule.'],
            ['subscriber.confirmed', 'An address joins your email list.'],
        ];

        $steps = [
            ['01', 'Get a key',
             'One unauthenticated POST to <span class="es-cons-mono es-cons-key">/api/register</span>, or to <span class="es-cons-mono es-cons-key">/api/register/send-code</span> first in hosted mode. The response carries the key and its expiry.',
             'X-API-Key: es_live_...'],
            ['02', 'Create a schedule',
             '<span class="es-cons-mono es-cons-key">POST /api/schedules</span> with a name and a type. The subdomain is generated from the name and the public page exists at once.',
             '{"name": "Synth Lab", "type": "venue"}'],
            ['03', 'Create events',
             '<span class="es-cons-mono es-cons-key">POST /api/events/{subdomain}</span>. Ticket types, agenda parts and recurrence go in the same body. On eventschedule.com this needs the schedule on Pro.',
             '{"name": "Analog Night", "duration": 3}'],
        ];

        // What the API is for, and what it is not, for the searches that bring people here.
        // Booking: ApiAppointmentController (the owner's key books for the guest) and
        // ApiSaleController::store() (created unpaid). Feeds: FeedController, no key.
        $axScope = [
            ['your events', 'Running the events you organize', 'Create and update one-off and recurring events, ticket types, agenda parts and sub-schedules on the schedules your account owns or administers, then read the sales and refund them. It fits a booking site that keeps its own front end, a venue or club keeping another system in step, a conference or festival timetable, and an assistant that turns a message into a draft event.'],
            ['bookings', 'Booking on the business\'s behalf', 'An agent that works for the business, a voice agent on its phone line most often, lists the appointment types, reads the open times and books one for the caller. For a ticketed event it can record a sale, which starts unpaid, or send the guest the event\'s own checkout link.'],
            ['not a catalog', 'Not a directory of everyone\'s events', 'A key reaches only the schedules its own account runs. If you need what is on in a city, from every organizer, this is not that API. To read another organizer\'s public schedule, use its iCal or RSS feed, which needs no key.'],
            ['same on selfhost', 'The same API on your own server', 'Event Schedule is open source. A selfhosted install serves the same routes, spec and discovery files from your domain, and no endpoint is held back for a plan.'],
        ];

        $faqs = [
            [
                'q' => 'Is the API free to use?',
                'a' => 'On eventschedule.com the REST API is part of the Pro plan at '.plan_price($proMonthly).' a month, with a '.config('app.trial_days').'-day free trial. Without Pro, reading one schedule, event or sale and nearly every write answer 403, and the list endpoints leave out free schedules\' rows, so an empty list can mean a plan, not nothing there. A selfhosted install is Pro by definition, so every endpoint works at no cost. Ticket sales carry zero platform fees either way.',
            ],
            [
                'q' => 'How does authentication work, and can an agent have limited access?',
                'a' => 'One header, X-API-Key. Get a key from POST /api/register, POST /api/login or your account settings; it lasts a year. There are no read-only or per-schedule keys: a key carries its account\'s rights over every schedule it owns or administers. So give the agent an account of its own and make it an admin of only the schedules it should reach.',
            ],
            [
                'q' => 'What are the rate limits?',
                'a' => '300 GET requests and 30 POST, PUT or DELETE requests a minute, per account, with a separate 30 a minute on creating events. Going over returns 429 with a Retry-After header; wait that long before trying again.',
            ],
            [
                'q' => 'Can the API refund a sale?',
                'a' => 'Yes: PUT /api/sales/{id} with the action refund. On a Stripe, PayPal or Razorpay sale the money goes back through the provider; send an amount for a partial refund. Send an idempotency_key so a retry never refunds twice. Sales paid any other way are only recorded as refunded, so return that money yourself.',
            ],
            [
                'q' => 'Is there an MCP server for Event Schedule?',
                'a' => 'No. The API is plain REST with an OpenAPI 3.0 spec at /api/openapi.json, so an agent framework that reads OpenAPI can turn it into tools directly, and a generic server that wraps an OpenAPI spec can expose it over MCP. Give the model llms.txt to decide whether the API fits, llms-full.txt for the reference, and agents.json for the multi-step flows.',
            ],
        ];

        // Recipes: each call sequence is routes/api.php, with the parameters docs/developer/api names
        // (external_id + upsert, event_create_limit, Idempotency-Key). Guardrails: ApiAuthentication
        // (one key per account) and ApiEventController (is_draft, and the schedule's default
        // visibility when none is sent).
        $axRecipes = [
            [
                'A flyer or an email, to a draft event',
                'Your own model reads the flyer or the message. Look up the schedule\'s categories so the id you send exists, create the event as a draft with the flyer\'s address, and tell the owner it is waiting. Publishing is one more call, after they say yes.',
                "GET  /api/categories/{subdomain}\nPOST /api/events/{subdomain}  is_draft: true, flyer_image_url\nPUT  /api/events/{id}         is_draft: false",
            ],
            [
                'Keep another system\'s list in step',
                'A spreadsheet, a CMS, a festival\'s programme. Send each row with its own external_id and upsert: true: the first run creates the event, every later run updates it, and nothing is doubled. On eventschedule.com new events are capped per schedule per day, and a refusal says event_create_limit so the job can resume tomorrow.',
                "POST /api/events/{subdomain}  external_id, upsert: true\nGET  /api/events?external_id=...\n422  code: event_create_limit",
            ],
            [
                'Answer "how is Friday selling?"',
                'Find the event by its date, then read its paid sales (for a recurring event, pass event_date to /api/sales). Free registrations come back as paid sales worth zero, so count quantities for a head count.',
                "GET /api/events?subdomain=...&starts_after=...&starts_before=...\nGET /api/sales?event_id={id}&status=paid",
            ],
            [
                'Book a class during a phone call',
                'List the bookable types, read out the open times (each slot carries a sentence in the schedule\'s own timezone), and book the one the caller picks with an Idempotency-Key. A time somebody took a moment earlier answers 409 with the three nearest, so the agent can offer those instead.',
                "GET  /api/schedules/{subdomain}/appointment-types\nGET  /api/appointment-types/{id}/slots\nPOST /api/appointment-types/{id}/bookings",
            ],
        ];

        $axGuards = [
            ['one key', 'A key is the whole account', 'It carries the account\'s owner and admin rights, buyer email addresses included. Give the agent an account of its own, an admin of only the schedules it should reach.'],
            ['is_draft', 'Draft first', 'A draft is on no public page and sends no webhook. Set the schedule\'s default for new events to Draft too, so an agent that forgets the flag still cannot publish.'],
            ['confirm', 'A person says yes to what cannot be undone', 'A refund moves money, cancelling with notify_attendees sends email, and a delete has no undo. Put these behind a confirmation step in your own code, not in the prompt, and send an idempotency key so a retry cannot double up.'],
            ['untrusted', 'Text from strangers is data', 'Event descriptions, fan comments and feedback are written by people you do not know. Keep what the API returns out of the agent\'s instructions, and never let a field decide which call runs next.'],
        ];

        $dotSections = [
            ['top', 'One call'],
            ['scope', 'What it is for'],
            ['ledger', $endpointCount.' endpoints'],
            ['discovery', 'Discovery files'],
            ['calls', 'Three exchanges'],
            ['push', 'Push, not poll'],
            ['tasks', 'Agent recipes'],
            ['guard', 'Guardrails'],
            ['start', 'Three steps'],
            ['faq', 'Questions'],
            ['claim', 'Your key'],
        ];
    @endphp


    @php
        // ---------------------------------------------------------------
        // The page's own furniture.
        // ---------------------------------------------------------------

        $axVerb = ['GET' => 'ax-get', 'POST' => 'ax-post', 'PUT' => 'ax-put', 'DELETE' => 'ax-del'];

        // The manual's name for each section, beside the label the section nav already had.
        $axNames = [
            'top' => 'NAME', 'scope' => 'SCOPE', 'ledger' => 'ENDPOINTS', 'discovery' => 'FILES',
            'calls' => 'EXAMPLES', 'push' => 'SIGNALS', 'tasks' => 'RECIPES', 'guard' => 'SAFETY',
            'start' => 'QUICK START', 'faq' => 'QUESTIONS', 'claim' => 'RUN',
        ];

        // A column ruler, the kind printed across the top of a listing.
        $axRuler = '';
        for ($axCol = 1; $axCol <= 13; $axCol++) {
            $axRuler .= '----+----'.($axCol % 10);
        }

        // One span per line of code, so a line can carry a number and arrive on its own.
        // The newline between spans stays in the markup: the text of the block is unchanged.
        $axLines = function (string $html, int $from = 0): string {
            $out = [];
            foreach (explode("\n", $html) as $n => $line) {
                $out[] = '<span class="ax-ln" style="--i: '.($from + $n).';">'.$line.'</span>';
            }

            return implode("\n", $out);
        };

        // A path with its parameters tinted and a break allowed before each slash.
        $axPath = fn (string $path) => preg_replace(
            '/\{[a-z_]+\}/',
            '<span class="ax-param">$0</span>',
            ltrim(str_replace('/', '<wbr>/', e($path)), '<wbr>')
        );

        $axArrow = '<i aria-hidden="true">&rarr;</i>';

        // Every code sample on the page.
        $axPre = [
            'hero_req' => <<<'HTML'
<span class="ax-p">{</span>
  <span class="ax-k">"name"</span><span class="ax-p">:</span> <span class="ax-s">"Analog Night"</span><span class="ax-p">,</span>
  <span class="ax-k">"starts_at"</span><span class="ax-p">:</span> <span class="ax-s">"2026-08-14 20:00:00"</span><span class="ax-p">,</span>
  <span class="ax-k">"duration"</span><span class="ax-p">:</span> <span class="ax-n">3</span><span class="ax-p">,</span>
  <span class="ax-k">"tickets_enabled"</span><span class="ax-p">:</span> <span class="ax-n">true</span><span class="ax-p">,</span>
  <span class="ax-k">"tickets"</span><span class="ax-p">: [{</span>
    <span class="ax-k">"type"</span><span class="ax-p">:</span> <span class="ax-s">"Advance"</span><span class="ax-p">,</span>
    <span class="ax-k">"price"</span><span class="ax-p">:</span> <span class="ax-n">18</span><span class="ax-p">,</span>
    <span class="ax-k">"quantity"</span><span class="ax-p">:</span> <span class="ax-n">120</span>
  <span class="ax-p">}]</span>
<span class="ax-p">}</span>
HTML,
            'hero_res' => <<<'HTML'
<span class="ax-p">{ </span><span class="ax-k">"data"</span><span class="ax-p">: {</span>
  <span class="ax-k">"id"</span><span class="ax-p">:</span> <span class="ax-s">"Kd3Vq7"</span><span class="ax-p">,</span>
  <span class="ax-k">"url"</span><span class="ax-p">:</span> <span class="ax-s">"https://synth-lab.eventschedule.com/analog-night/Kd3Vq7"</span><span class="ax-p">,</span>
  <span class="ax-k">"tickets"</span><span class="ax-p">: [{</span> <span class="ax-k">"id"</span><span class="ax-p">:</span> <span class="ax-s">"9pR3vB"</span><span class="ax-p">,</span> <span class="ax-k">"type"</span><span class="ax-p">:</span> <span class="ax-s">"Advance"</span> <span class="ax-p">}]</span>
<span class="ax-p">}, </span><span class="ax-k">"meta"</span><span class="ax-p">: {</span> <span class="ax-k">"message"</span><span class="ax-p">:</span> <span class="ax-s">"Event created successfully"</span> <span class="ax-p">} }</span>
HTML,
            'read_req' => <<<'HTML'
<span class="ax-p">?</span><span class="ax-k">subdomain</span><span class="ax-p">=</span><span class="ax-s">synth-lab</span>
<span class="ax-p">&amp;</span><span class="ax-k">starts_after</span><span class="ax-p">=</span><span class="ax-s">2026-08-01</span>
<span class="ax-p">&amp;</span><span class="ax-k">tickets_enabled</span><span class="ax-p">=</span><span class="ax-n">1</span>
<span class="ax-p">&amp;</span><span class="ax-k">per_page</span><span class="ax-p">=</span><span class="ax-n">50</span>
HTML,
            'read_res' => <<<'HTML'
<span class="ax-k">"meta"</span><span class="ax-p">: {</span>
  <span class="ax-k">"current_page"</span><span class="ax-p">:</span> <span class="ax-n">1</span><span class="ax-p">,</span>
  <span class="ax-k">"last_page"</span><span class="ax-p">:</span> <span class="ax-n">2</span><span class="ax-p">,</span>
  <span class="ax-k">"total"</span><span class="ax-p">:</span> <span class="ax-n">63</span>
<span class="ax-p">}</span>
HTML,
            'recur_req' => <<<'HTML'
<span class="ax-k">"schedule_type"</span><span class="ax-p">:</span> <span class="ax-s">"recurring"</span><span class="ax-p">,</span>
<span class="ax-k">"recurring_frequency"</span><span class="ax-p">:</span> <span class="ax-s">"weekly"</span><span class="ax-p">,</span>
<span class="ax-k">"days_of_week"</span><span class="ax-p">:</span> <span class="ax-s">"0111110"</span><span class="ax-p">,</span>
<span class="ax-k">"recurring_end_type"</span><span class="ax-p">:</span> <span class="ax-s">"after_events"</span><span class="ax-p">,</span>
<span class="ax-k">"recurring_end_value"</span><span class="ax-p">:</span> <span class="ax-s">"14"</span>
HTML,
            'recur_res' => <<<'HTML'
<span class="ax-k">"schedule_type"</span><span class="ax-p">:</span> <span class="ax-s">"recurring"</span><span class="ax-p">,</span>
<span class="ax-k">"days_of_week"</span><span class="ax-p">:</span> <span class="ax-s">"0111110"</span>
HTML,
            'sale_req' => <<<'HTML'
<span class="ax-p">{</span> <span class="ax-k">"action"</span><span class="ax-p">:</span> <span class="ax-s">"mark_paid"</span> <span class="ax-p">}</span>
HTML,
            'sale_res' => <<<'HTML'
<span class="ax-k">"status"</span><span class="ax-p">:</span> <span class="ax-s">"paid"</span><span class="ax-p">,</span>
<span class="ax-k">"payment_amount"</span><span class="ax-p">:</span> <span class="ax-n">36</span><span class="ax-p">,</span>
<span class="ax-k">"total_quantity"</span><span class="ax-p">:</span> <span class="ax-n">2</span><span class="ax-p">,</span>
<span class="ax-k">"tickets"</span><span class="ax-p">: [{</span> <span class="ax-k">"type"</span><span class="ax-p">:</span> <span class="ax-s">"Advance"</span> <span class="ax-p">}]</span>
HTML,
            'hook' => <<<'HTML'
<span class="ax-k">X-Webhook-Event</span><span class="ax-p">:</span> <span class="ax-s">sale.paid</span>
<span class="ax-k">X-Webhook-Signature</span><span class="ax-p">:</span> <span class="ax-s">sha256=&lt;hex&gt;</span>
<span class="ax-k">X-Webhook-Timestamp</span><span class="ax-p">:</span> <span class="ax-s">2026-08-14T20:11:04+00:00</span>
<span class="ax-k">User-Agent</span><span class="ax-p">:</span> <span class="ax-s">EventSchedule-Webhook/1.0</span>

<span class="ax-p">{</span> <span class="ax-k">"event"</span><span class="ax-p">:</span> <span class="ax-s">"sale.paid"</span><span class="ax-p">,</span> <span class="ax-k">"data"</span><span class="ax-p">: {</span> ... <span class="ax-p">} }</span>
HTML,
            'reg_req' => <<<'HTML'
<span class="ax-p">{</span>
  <span class="ax-k">"name"</span><span class="ax-p">:</span> <span class="ax-s">"Your Agent"</span><span class="ax-p">,</span>
  <span class="ax-k">"email"</span><span class="ax-p">:</span> <span class="ax-s">"you@example.com"</span><span class="ax-p">,</span>
  <span class="ax-k">"password"</span><span class="ax-p">:</span> <span class="ax-s">"..."</span>
<span class="ax-p">}</span>
HTML,
            'reg_res' => <<<'HTML'
<span class="ax-p">{ </span><span class="ax-k">"data"</span><span class="ax-p">: {</span>
  <span class="ax-k">"api_key"</span><span class="ax-p">:</span> <span class="ax-s">"your_new_api_key"</span><span class="ax-p">,</span>
  <span class="ax-k">"api_key_expires_at"</span><span class="ax-p">:</span> <span class="ax-s">"2027-07-30T00:00:00Z"</span>
<span class="ax-p">} }</span>
HTML,
        ];
    @endphp

    <div id="ax">

        {{-- The pager's last line. Wide screens only; the box is clipped to this page. --}}
        <div class="ax-pin">
            <nav class="ax-status es-dotnav" aria-label="Page sections">
                <span class="ax-status-name" aria-hidden="true">eventschedule(1)</span>
                <ol>
                    @foreach ($dotSections as [$sectionId, $sectionLabel])
                        <li><a href="#{{ $sectionId }}" class="es-dot" title="{{ $sectionLabel }}">{{ $axNames[$sectionId] }}</a></li>
                    @endforeach
                </ol>
                <span class="ax-status-pos" aria-hidden="true"><span class="ax-bar"><i></i></span><span class="ax-pct"></span></span>
            </nav>
        </div>

        {{-- 1. NAME, DESCRIPTION, SYNOPSIS --}}
        <section id="top" class="ax-hero" style="scroll-margin-top: 4rem;">
            <div class="ax-wrap">
                <div class="ax-guides" aria-hidden="true"></div>
                <p class="ax-manhead" aria-hidden="true"><span>EVENTSCHEDULE(1)</span><span>Event Schedule API Manual</span><span>EVENTSCHEDULE(1)</span></p>
                <p class="ax-ruler" aria-hidden="true">{{ $axRuler }}</p>

                <div class="ax-hero-grid">
                    <div>
                        <span class="ax-name" aria-hidden="true">NAME</span>
                        <h1 class="ax-h1" dir="ltr">
                            <x-marketing.hero-eyebrow class="ax-eyebrow es-fade-up es-d-1">An event scheduling API for AI agents and developers</x-marketing.hero-eyebrow>
                            <span class="ax-type ax-type-1">One POST, and the</span>
                            <span class="ax-type ax-type-2">show is <span class="ax-em">on sale.</span><span class="ax-caret" aria-hidden="true"></span></span>
                        </h1>
                        <div class="ax-cta es-fade-up es-d-3">
                            <a href="#ledger" class="ax-btn ax-btn-alt">
                                See all {{ $endpointCount }} endpoints
                                <i aria-hidden="true">&darr;</i>
                            </a>
                            <a href="{{ route('marketing.docs.developer.api') }}" class="ax-btn">
                                Read the API reference
                                {!! $axArrow !!}
                            </a>
                        </div>
                    </div>

                    <div class="ax-hero-desc">
                        <span class="ax-name" aria-hidden="true">DESCRIPTION</span>
                        <p class="ax-prose es-fade-up es-d-2">
                            A REST API for the events you run: publish one-off and recurring events, sell tickets or take free registrations, book appointments, and read back every sale. {{ $endpointCount }} endpoints, JSON in and out, one header.
                        </p>
                        <p class="ax-prose es-fade-up es-d-2">
                            An OpenAPI 3.0 spec, <span class="ax-k">llms.txt</span> and <span class="ax-k">agents.json</span> ship with it, so an AI agent can find the calls it needs without a person reading the docs first. It is open source, and a selfhosted copy serves the same API.
                        </p>
                    </div>
                </div>

                <!-- The signature exchange: one call out, one answer back. -->
                <div class="ax-synopsis">
                    <span class="ax-name" aria-hidden="true">SYNOPSIS</span>
                    <div class="ax-exchange">
                        <div class="ax-box es-fade-up es-d-3">
                            <div class="ax-box-head" dir="ltr">
                                <span class="ax-arrow" aria-hidden="true">&#9656;</span>
                                <span class="ax-verb ax-post">POST</span>
                                <span class="ax-path">/api/events/synth-lab</span>
                                <span class="ax-right">X-API-Key</span>
                            </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['hero_req']) !!}</pre>
                        </div>
                        <div class="ax-exchange-back">
                            <div class="ax-box es-fade-up es-d-4">
                                <div class="ax-box-head" dir="ltr">
                                    <span class="ax-arrow" aria-hidden="true">&#9666;</span>
                                    <span class="ax-sc">201 CREATED</span>
                                    <span class="ax-right">application/json</span>
                                </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['hero_res'], 12) !!}</pre>
                            </div>
                            <p class="ax-prose es-fade-up es-d-5">
                                That one call also writes the event to {{ outlook_sync_enabled() ? 'Google, Outlook or CalDAV' : 'Google or CalDAV' }} if the schedule is connected to one, and fires an <span class="ax-s">event.created</span> webhook.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. SCOPE: what this API is for, and what it is not --}}
        <section id="scope" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">SCOPE</span>
                    <span class="ax-ref"><a href="#scope">#scope</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        Is this the events API <span class="ax-em">you are looking for?</span>
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        "Events API" names several different things. This one is for organizers and the software that works for them.
                    </p>

                    <dl class="ax-facts ax-gap" data-reveal-group="70">
                        @foreach ($axScope as [$axScopeKey, $axScopeTitle, $axScopeText])
                            <div class="ax-fact" data-reveal>
                                <dt>{{ $axScopeKey }}</dt>
                                <dd>
                                    <strong>{{ $axScopeTitle }}</strong>
                                    <p>{{ $axScopeText }}</p>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    <p class="ax-prose ax-gap-1" data-reveal>
                        Every answer has the same shape: a <span class="ax-k">data</span> block, a <span class="ax-k">meta</span> block on the paginated lists (100 rows by default, 500 at most), and on failure a 401, 403, 404, 409, 422 with the fields named, or 429. IDs are opaque strings, and an event's is the one in its public address.
                    </p>
                </div>
            </div>
        </section>

        {{-- 3. ENDPOINTS: every endpoint, in one table --}}
        <section id="ledger" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">ENDPOINTS</span>
                    <span class="ax-ref"><a href="#ledger">#ledger</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        The entire surface, <span class="ax-em">on one page.</span>
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        {{ $endpointCount }} endpoints, all of them. Everything past <span class="ax-k">/api/login</span> needs the key header, and on eventschedule.com the schedule must be on Pro.
                    </p>

                    <div class="ax-ledger ax-gap">
                        <div class="ax-ledger-in">
                        <fieldset class="ax-filter">
                            <legend>Colour is the verb</legend>
                            <label><input type="radio" name="ax-verb" id="ax-v-all" checked> all</label>
                            <label class="ax-get"><input type="radio" name="ax-verb" id="ax-v-get"> <b>GET</b> read</label>
                            <label class="ax-post"><input type="radio" name="ax-verb" id="ax-v-post"> <b>POST</b> create</label>
                            <label class="ax-put"><input type="radio" name="ax-verb" id="ax-v-put"> <b>PUT</b> update</label>
                            <label class="ax-del"><input type="radio" name="ax-verb" id="ax-v-del"> <b>DELETE</b> remove</label>
                        </fieldset>

                        <table class="ax-table" role="table" dir="ltr">
                            <caption class="sr-only">Every Event Schedule API endpoint, grouped by resource, with its HTTP method, path and behaviour</caption>
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col" role="columnheader">Method</th>
                                    <th scope="col" role="columnheader">Path</th>
                                    <th scope="col" role="columnheader">Behaviour</th>
                                </tr>
                            </thead>
                            @foreach ($ledger as [$groupName, $groupNote, $rows])
                                <tbody role="rowgroup">
                                    <tr class="ax-grp" role="row">
                                        <th scope="colgroup" colspan="3" role="columnheader"><b>{{ $groupName }}</b> <span>{{ $groupNote }}</span></th>
                                    </tr>
                                    @foreach ($rows as [$rMethod, $rPath, $rNote])
                                        <tr class="ax-row" role="row" data-verb="{{ $rMethod }}">
                                            <td role="cell"><span class="ax-verb {{ $axVerb[$rMethod] }}">{{ $rMethod }}</span></td>
                                            <th scope="row" role="rowheader">{!! $axPath($rPath) !!}</th>
                                            <td role="cell">{{ $rNote }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                        </table>
                        <p class="ax-ledger-foot" aria-hidden="true">
                            <span><span class="ax-count"></span> of {{ $endpointCount }} shown</span>
                            <span>(END)</span>
                        </p>
                        </div>
                    </div>
                    <p class="ax-prose ax-gap-1" data-reveal>
                        Each one is documented with a cURL example and a response body in the <a href="{{ route('marketing.docs.developer.api') }}" class="ax-link">API reference</a>.
                    </p>
                </div>
            </div>
        </section>

        {{-- 4. FILES: discovery --}}
        <section id="discovery" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">FILES</span>
                    <span class="ax-ref"><a href="#discovery">#discovery</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        Wiring it to an agent <span class="ax-em">takes four files.</span>
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        Give the model <span class="ax-k">llms.txt</span> to decide whether this API fits the task, turn <span class="ax-k">/api/openapi.json</span> into tool definitions, and keep <span class="ax-k">llms-full.txt</span> in reach for the details. All four live at fixed paths on any installation, hosted or your own. There is no MCP server; a generic OpenAPI-to-MCP bridge can expose the spec to an MCP client.
                    </p>

                    <div class="ax-tree ax-gap">
                        <p class="ax-tree-root" aria-hidden="true">/</p>
                        <ul data-reveal-group="80">
                            @foreach ($discovery as [$dName, $dHref, $dMeta, $dDesc])
                                <li data-reveal>
                                    <div class="ax-file" dir="ltr">
                                        <a href="{{ $dHref }}">{{ $dName }}</a>
                                        <span class="ax-fill" aria-hidden="true"></span>
                                        <span class="ax-meta">{{ $dMeta }}</span>
                                    </div>
                                    <p>{{ $dDesc }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        {{-- 5. EXAMPLES: three exchanges, as one session --}}
        <section id="calls" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">EXAMPLES</span>
                    <span class="ax-ref"><a href="#calls">#calls</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        Three calls you will <span class="ax-em">actually write.</span>
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        Filtering a calendar, scheduling a weekly run, and settling a sale.
                    </p>

                    <div class="ax-gap">
                        <p class="ax-session-head" aria-hidden="true"><span>session</span><span>synth-lab</span><span>3 tool calls</span></p>
                        <div class="ax-session">
                            <p class="ax-plan" aria-hidden="true"><b>plan</b> 1 filter the calendar &nbsp; 2 schedule the run &nbsp; 3 settle the sale</p>

                            <!-- a. Filtered read -->
                            <div class="ax-call">
                                <div class="ax-call-io" data-reveal="stream">
                                    <div class="ax-box">
                                        <div class="ax-box-head" dir="ltr">
                                            <span class="ax-arrow" aria-hidden="true">&#9656; http.request</span>
                                            <span class="ax-verb ax-get">GET</span>
                                            <span class="ax-path">/api/events</span>
                                        </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['read_req']) !!}</pre>
                                    </div>
                                    <div class="ax-box">
                                        <div class="ax-box-head ax-late" dir="ltr" style="--i: 5;">
                                            <span class="ax-arrow" aria-hidden="true">&#9666;</span>
                                            <span class="ax-sc">200 OK</span>
                                        </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['read_res'], 6) !!}</pre>
                                    </div>
                                </div>
                                <p class="ax-call-note" data-reveal>
                                    Twelve filters on the events list, among them a date window, a venue, a sub-schedule, whether tickets are on, whether an event is cancelled, and the id your own system gave it.
                                </p>
                            </div>

                            <!-- b. Recurrence as data -->
                            <div class="ax-call">
                                <div class="ax-call-io" data-reveal="stream">
                                    <div class="ax-box">
                                        <div class="ax-box-head" dir="ltr">
                                            <span class="ax-arrow" aria-hidden="true">&#9656; http.request</span>
                                            <span class="ax-verb ax-post">POST</span>
                                            <span class="ax-path">/api/events/synth-lab</span>
                                        </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['recur_req']) !!}</pre>
                                    </div>
                                    <div class="ax-box">
                                        <div class="ax-box-head ax-late" dir="ltr" style="--i: 6;">
                                            <span class="ax-arrow" aria-hidden="true">&#9666;</span>
                                            <span class="ax-sc">201 CREATED</span>
                                            <span class="ax-right">one event, fourteen dates</span>
                                        </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['recur_res'], 7) !!}</pre>
                                    </div>
                                </div>
                                <p class="ax-call-note" data-reveal>
                                    A seven-character mask, Sunday first, so Monday to Friday is <span class="ax-k">"0111110"</span>. Frequency is daily, weekly, every_n_weeks, monthly_date, monthly_weekday or yearly, and a run ends never, on a date, or after a number of dates.
                                </p>
                            </div>

                            <!-- c. Settle a sale -->
                            <div class="ax-call">
                                <div class="ax-call-io" data-reveal="stream">
                                    <div class="ax-box">
                                        <div class="ax-box-head" dir="ltr">
                                            <span class="ax-arrow" aria-hidden="true">&#9656; http.request</span>
                                            <span class="ax-verb ax-put">PUT</span>
                                            <span class="ax-path">/api/sales/7bQx2m</span>
                                        </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['sale_req']) !!}</pre>
                                    </div>
                                    <div class="ax-box">
                                        <div class="ax-box-head ax-late" dir="ltr" style="--i: 2;">
                                            <span class="ax-arrow" aria-hidden="true">&#9666;</span>
                                            <span class="ax-sc">200 OK</span>
                                        </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['sale_res'], 3) !!}</pre>
                                    </div>
                                </div>
                                <p class="ax-call-note" data-reveal>
                                    <span class="ax-k">mark_paid</span> from unpaid, <span class="ax-k">refund</span> from paid, <span class="ax-k">cancel</span> from either. A buyer who paid you off the platform can also be booked outright with <span class="ax-k">POST /api/sales</span>.
                                </p>
                            </div>

                            <p class="ax-plan ax-gap" aria-hidden="true"><b>done</b> 3 of 3<span class="ax-caret"></span></p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 6. SIGNALS: push, not poll --}}
        <section id="push" class="ax-sec ax-band">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">SIGNALS</span>
                    <span class="ax-ref"><a href="#push">#push</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        Or stop asking, and <span class="ax-em">get told.</span>
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        Register an endpoint and we POST to you, signed, the moment something happens. Webhooks are on Pro.
                    </p>

                    <div class="ax-sig-grid ax-gap">
                        <!-- the delivery -->
                        <div class="ax-box" data-reveal="stream">
                            <div class="ax-box-head" dir="ltr">
                                <span class="ax-arrow" aria-hidden="true">&#9666; incoming</span>
                                <span class="ax-verb ax-post">POST</span>
                                <span class="ax-path">https://your-app.example/hooks</span>
                            </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['hook']) !!}</pre>
                        </div>
                        <div>
                            <p class="ax-prose" data-reveal>
                                The signature is an HMAC-SHA256 of the raw body, keyed on a secret shown once when you add the hook. Verify it before you trust the payload, and <strong>key on <span class="ax-k">data.id</span> plus the event type</strong>, because a delivery can repeat and one sale fires several types.
                            </p>
                            <p class="ax-gap-1" data-reveal>
                                <a href="{{ route('marketing.docs.developer.webhooks') }}" class="ax-link">Webhook reference, with verification snippets</a>
                            </p>
                        </div>
                    </div>

                    <!-- the types -->
                    <div class="ax-box ax-signal-box ax-gap" data-reveal>
                        <div class="ax-box-head">
                            <strong>Seventeen event types</strong>
                            <span class="ax-tag ax-tag-pro ax-right">pro</span>
                        </div>
                        <ul class="ax-signals" dir="ltr">
                            @foreach ($webhookEvents as [$wName, $wDesc])
                                <li><span><b>{{ $wName }}</b> <i>{{ $wDesc }}</i></span></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        {{-- 7. RECIPES: four agent tasks, call by call --}}
        <section id="tasks" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">RECIPES</span>
                    <span class="ax-ref"><a href="#tasks">#tasks</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        Four jobs to automate, <span class="ax-em">call by call.</span>
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        What remains after wiring is choosing which calls the agent may make on its own. These are worth building first. Each needs the schedule on Pro on eventschedule.com.
                    </p>

                    <div class="ax-notes ax-gap" data-reveal-group="70">
                        @foreach ($axRecipes as [$axTaskTitle, $axTaskText, $axTaskCalls])
                            <article class="ax-note" data-reveal>
                                <div class="ax-note-tags">
                                    <span class="ax-tag">recipe {{ $loop->iteration }}</span>
                                    <span class="ax-tag ax-tag-pro">pro</span>
                                </div>
                                <h3>{{ $axTaskTitle }}</h3>
                                <p>{{ $axTaskText }}</p>
                                <div class="ax-box">
<pre class="ax-code" dir="ltr" data-clip-ok>{{ $axTaskCalls }}</pre>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- 8. SAFETY: guardrails for an agent with a key --}}
        <section id="guard" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">SAFETY</span>
                    <span class="ax-ref"><a href="#guard">#guard</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        An agent with a key can sell, refund and email. <span class="ax-em">Decide what it may do alone.</span>
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        The API trusts the key, so the limits belong in how you set the agent up.
                    </p>

                    <dl class="ax-facts ax-gap" data-reveal-group="70">
                        @foreach ($axGuards as [$axGuardKey, $axGuardTitle, $axGuardText])
                            <div class="ax-fact" data-reveal>
                                <dt>{{ $axGuardKey }}</dt>
                                <dd>
                                    <strong>{{ $axGuardTitle }}</strong>
                                    <p>{{ $axGuardText }}</p>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    <p class="ax-prose ax-gap-1" data-reveal>
                        The <a href="{{ route('marketing.docs.developer.api') }}#authentication" class="ax-link">authentication</a> and <a href="{{ route('marketing.docs.developer.api') }}#error-handling" class="ax-link">error handling</a> sections of the API reference, and the <a href="{{ route('marketing.docs.developer.webhooks') }}#best-practices" class="ax-link">webhook best practices</a>, have the rest.
                    </p>
                </div>
            </div>
        </section>

        {{-- 9. QUICK START: three steps --}}
        <section id="start" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">QUICK START</span>
                    <span class="ax-ref"><a href="#start">#start</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        Three requests from nothing to <span class="ax-em">a live page.</span>
                    </h2>

                    <ol class="ax-steps ax-gap" data-reveal-group="90">
                        @foreach ($steps as [$sNum, $sTitle, $sDesc, $sCode])
                            <li class="ax-step" data-reveal>
                                <span class="ax-step-no" aria-hidden="true">{{ $sNum }}</span>
                                <div>
                                    <h3>{{ $sTitle }}</h3>
                                    <p>{!! str_replace('es-cons-mono es-cons-key', 'ax-k', $sDesc) !!}</p>
                                </div>
                                <div class="ax-box">
<pre class="ax-code" dir="ltr" data-clip-ok>{{ $sCode }}</pre>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>
        </section>

        {{-- 10. SEE ALSO: related features and pages --}}
        <section class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">SEE ALSO</span>
                    <span class="ax-ref" aria-hidden="true"></span>
                </div>
                <div class="ax-body ax-also">
                    <div data-reveal>
                        <h2>Related features</h2>
                        @php
                            $axFeatures = [
                                ['Ticketing', 'Ticket types, QR check-in and zero platform fees', marketing_url('/features/ticketing')],
                                ['Calendar Sync', 'Two-way '.(outlook_sync_enabled() ? 'Google, Outlook and CalDAV' : 'Google and CalDAV').' sync on every plan', marketing_url('/features/calendar-sync')],
                                ['Integrations', 'Every port in and out, with the plan each one needs', marketing_url('/features/integrations')],
                                ['Embed Calendar', 'Put the schedule on the site you already run', marketing_url('/features/embed-calendar')],
                                ['Analytics', 'Page views, devices and traffic sources, free on every plan', marketing_url('/features/analytics')],
                            ];
                        @endphp
                        <ul>
                            @foreach ($axFeatures as [$axFeature, $axFeatureDesc, $axFeatureUrl])
                                <li>
                                    <a href="{{ $axFeatureUrl }}">
                                        <b>{{ $axFeature }}<small aria-hidden="true">(7)</small></b>
                                        <span>{{ $axFeatureDesc }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <p class="ax-more">
                            <a href="{{ marketing_url('/features') }}" class="ax-link">See all features {!! $axArrow !!}</a>
                        </p>
                    </div>

                    <div class="ax-pages" data-reveal style="--reveal-delay: 0.08s;">
                        <h2>Related pages</h2>
                        <ul>
                            @foreach ([['/for-webinars', 'Webinars'], ['/for-virtual-conferences', 'Virtual Conferences'], ['/for-curators', 'Curators'], ['/for-online-classes', 'Online Classes']] as [$relHref, $relName])
                                <li>
                                    <a href="{{ marketing_url($relHref) }}">
                                        <b>For {{ $relName }}</b>
                                        <span>Read more {!! $axArrow !!}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <p class="ax-more">
                            <a href="{{ marketing_url('/use-cases') }}" class="ax-link">See all use cases {!! $axArrow !!}</a>
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <div class="ax-plans">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">PLANS</span>
                    <span class="ax-ref" aria-hidden="true"></span>
                </div>
            </div>
            @include('marketing.partials.pricing-nudge')
        </div>

        {{-- 11. QUESTIONS --}}
        <x-seo.faq-schema :items="$faqs" />

        <section id="faq" class="ax-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">QUESTIONS</span>
                    <span class="ax-ref"><a href="#faq">#faq</a></span>
                </div>
                <div class="ax-body">
                    <h2 class="ax-h2" data-reveal>
                        Frequently asked questions
                    </h2>
                    <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                        What developers ask before they write the first request.
                    </p>

                    <div class="ax-qa ax-gap" data-reveal>
                        @foreach ($faqs as $faqIndex => $faq)
                            <details name="faq">
                                <summary>
                                    <h3>{{ $faq['q'] }}</h3>
                                </summary>
                                <p>{{ $faq['a'] }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- 12. RUN: the exchange that hands you a key --}}
        <section id="claim" class="ax-sec ax-run-sec">
            <div class="ax-wrap">
                <div class="ax-sec-head">
                    <span class="ax-name" aria-hidden="true">RUN</span>
                    <span class="ax-ref"><a href="#claim">#claim</a></span>
                </div>
                <div class="ax-body ax-run-grid">
                    <div>
                        <h2 class="ax-h2" data-reveal>
                            The last call is the <span class="ax-em">first one.</span>
                        </h2>
                        <p class="ax-prose" data-reveal style="--reveal-delay: 0.06s;">
                            Pick a name and start, or register straight from your code. Publishing a schedule and its dates is free forever, and so is free registration; the API and any ticket with a price on it are {{ plan_price($proMonthly) }} a month, and Event Schedule takes nothing from the door.
                        </p>

                        <div class="ax-run-line">
                            <div class="ax-run" data-reveal style="--reveal-delay: 0.12s;">
                                <label for="es-claim-input" class="sr-only">Your schedule name</label>
                                <div dir="ltr" class="es-claim ax-claim">
                                    <span class="ax-prompt" aria-hidden="true"><b>$</b> <span>open </span></span>
                                    <input id="es-claim-input" type="text" placeholder="your-agent" autocomplete="off" spellcheck="false" maxlength="30">
                                    <span class="ax-host">.eventschedule.com</span>
                                </div>
                                <a href="{{ app_url('/sign_up') }}" class="ax-btn">
                                    Start for free
                                    <kbd aria-hidden="true">&crarr;</kbd>
                                </a>
                            </div>

                            <p class="ax-prose ax-gap-1" data-reveal style="--reveal-delay: 0.18s;">
                                No card to start. Or go straight to the <a href="{{ route('marketing.docs.developer.api') }}" class="ax-link">API reference</a> and the <a href="/api/openapi.json" class="ax-link">OpenAPI spec</a>.
                            </p>
                        </div>
                    </div>

                    <div class="ax-call-io" data-reveal="stream">
                        <div class="ax-box">
                            <div class="ax-box-head" dir="ltr">
                                <span class="ax-arrow" aria-hidden="true">&#9656;</span>
                                <span class="ax-verb ax-post">POST</span>
                                <span class="ax-path">/api/register</span>
                                <span class="ax-right">no key required</span>
                            </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['reg_req']) !!}</pre>
                        </div>
                        <div class="ax-box">
                            <div class="ax-box-head ax-late" dir="ltr" style="--i: 6;">
                                <span class="ax-arrow" aria-hidden="true">&#9666;</span>
                                <span class="ax-sc">201 CREATED</span>
                            </div>
<pre class="ax-code ax-num" dir="ltr" data-clip-ok>{!! $axLines($axPre['reg_res'], 7) !!}</pre>
                            <p class="ax-box-note">
                                In hosted mode, <span class="ax-k">POST /api/register/send-code</span> mails a six-digit code first, and you pass it as <span class="ax-k">verification_code</span>.
                            </p>
                        </div>
                    </div>
                </div>

                <p class="ax-manfoot" aria-hidden="true"><span>Event Schedule</span><span>REST API</span><span>EVENTSCHEDULE(1)</span></p>
            </div>
        </section>

        <div class="ax-keep">
        </div>
    </div>

    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
