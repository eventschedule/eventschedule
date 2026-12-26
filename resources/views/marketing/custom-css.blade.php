<x-marketing-layout :hp="true">
    <x-slot name="title">Custom CSS for Your Event Pages: Recipes, Dark Mode and Limits</x-slot>
    <x-slot name="description">Style your schedule and event pages with custom CSS: where your rules land, what is stripped, safe habits, dark mode and six recipes that work. On Pro.</x-slot>
    <x-slot name="breadcrumbTitle">Custom CSS</x-slot>

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule - Custom CSS"
        description="Add your own CSS to your schedule page, event pages and embeds. Your rules are written into the same stylesheet as the built-in styles, immediately after them, so a tie in the cascade goes to you." />
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        .es-sheet2-hair { border-top: 1px solid rgba(17, 21, 28, 0.1); }
        .dark .es-sheet2-hair { border-top-color: rgba(233, 237, 244, 0.1); }

        /* --- The sheet: ruled monospace text, not a window --- */
        .es-sheet2-sheet {
            border: 1px solid rgba(17, 21, 28, 0.11);
            border-radius: 1rem;
            background: #ffffff;
            overflow: hidden;
        }
        .dark .es-sheet2-sheet {
            border-color: rgba(233, 237, 244, 0.12);
            background: #151a21;
        }
        .es-sheet2-sheet-head {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 0.6rem;
            padding: 0.7rem 1rem;
            border-bottom: 1px solid rgba(17, 21, 28, 0.09);
            background: rgba(17, 21, 28, 0.025);
        }
        .dark .es-sheet2-sheet-head {
            border-bottom-color: rgba(233, 237, 244, 0.1);
            background: rgba(233, 237, 244, 0.03);
        }
        /* The rail: a single hairline the whole sheet hangs off. */
        .es-sheet2-rail {
            padding: 0.85rem 1rem 0.85rem 0;
            margin-inline-start: 1rem;
            border-inline-start: 1px solid rgba(17, 21, 28, 0.13);
            overflow-x: auto;
        }
        .dark .es-sheet2-rail { border-inline-start-color: rgba(233, 237, 244, 0.14); }

        .es-sheet2-line {
            position: relative;
            padding: 0.16rem 0.6rem 0.16rem 0.9rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.78rem;
            line-height: 1.55;
            /* nowrap, not pre: the indent is done with padding, so template
               newlines must collapse instead of printing as whitespace. */
            white-space: nowrap;
            border-bottom: 1px solid rgba(17, 21, 28, 0.045);
        }
        .dark .es-sheet2-line { border-bottom-color: rgba(233, 237, 244, 0.05); }
        .es-sheet2-line:last-child { border-bottom: 0; }

        /* Token inks. Selector and value carry the page ink; the property is
           the accent, because the property is the thing being decided. */
        .es-sheet2-sel { color: #11151c; font-weight: 700; }
        .dark .es-sheet2-sel { color: #e9edf4; }
        .es-sheet2-prop { color: #1f50dc; }
        .dark .es-sheet2-prop { color: #95b3ff; }
        .es-sheet2-val { color: #11151c; }
        .dark .es-sheet2-val { color: #e9edf4; }
        .es-sheet2-com { color: #5b6472; }
        .dark .es-sheet2-com { color: #939cab; }
        .es-sheet2-bang { color: #1f50dc; font-weight: 700; }
        .dark .es-sheet2-bang { color: #95b3ff; }

        /* The seam: where one author hands over to the next. */
        .es-sheet2-seam {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            margin: 0.5rem 0.6rem 0.5rem 0;
            padding-inline-start: 0.9rem;
        }
        .es-sheet2-seam::after {
            content: "";
            flex: 1 1 auto;
            height: 1px;
            background: repeating-linear-gradient(90deg, rgba(31, 80, 220, 0.55) 0 5px, transparent 5px 10px);
        }
        .dark .es-sheet2-seam::after {
            background: repeating-linear-gradient(90deg, rgba(149, 179, 255, 0.55) 0 5px, transparent 5px 10px);
        }
        .es-sheet2-seam-label {
            flex: 0 0 auto;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.68rem;
            font-weight: 700;
            color: #1f50dc;
        }
        .dark .es-sheet2-seam-label { color: #95b3ff; }
        /* The finale is the same seam, centred: the page is the built-in half,
           and everything under the last rule is the reader's. */
        .es-sheet2-seam-center {
            justify-content: center;
            max-width: 34rem;
            margin-inline: auto;
            padding-inline-start: 0;
        }
        .es-sheet2-seam-center::before {
            content: "";
            flex: 1 1 auto;
            height: 1px;
            background: repeating-linear-gradient(90deg, rgba(31, 80, 220, 0.55) 0 5px, transparent 5px 10px);
        }
        .dark .es-sheet2-seam-center::before {
            background: repeating-linear-gradient(90deg, rgba(149, 179, 255, 0.55) 0 5px, transparent 5px 10px);
        }

        /* The winning declaration. The bar draws in on reveal and RESTS drawn,
           so no-JS and reduced-motion visitors see the finished state. */
        .es-sheet2-win { background: rgba(31, 80, 220, 0.07); }
        .dark .es-sheet2-win { background: rgba(149, 179, 255, 0.1); }
        .es-sheet2-win::before {
            content: "";
            position: absolute;
            inset-inline-start: 0;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #1f50dc;
            transform: scaleY(1);
            transform-origin: top;
            transition: transform 0.7s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .dark .es-sheet2-win::before { background: #95b3ff; }
        html.es-anim [data-reveal]:not(.is-revealed) .es-sheet2-win::before { transform: scaleY(0); }
        /* A trailing state label. Deliberately inline rather than floated right:
           these lines can scroll sideways on a narrow screen, and a float sits
           at the container edge where the code slides underneath it. */
        .es-sheet2-wintag {
            margin-inline-start: 1.4rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.6rem;
            font-weight: 800;
            color: #1f50dc;
        }
        .dark .es-sheet2-wintag { color: #95b3ff; }

        /* A removed fragment: labelled AND ruled, never colour alone. */
        .es-sheet2-off {
            color: #5b6472;
            text-decoration: line-through;
            text-decoration-style: solid;
            text-decoration-thickness: 1px;
        }
        .dark .es-sheet2-off { color: #939cab; }

        /* --- Inline code token --- */
        .es-sheet2-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.8em;
            white-space: nowrap;
            color: #11151c;
        }
        .dark .es-sheet2-code { color: #e9edf4; }

        /* --- Section mark: a mono eyebrow with a hairline lead-in --- */
        .es-sheet2-mark {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.7rem;
            font-weight: 700;
            color: #4a5260;
        }
        .dark .es-sheet2-mark { color: #98a2b3; }
        .es-sheet2-mark::before {
            content: "";
            width: 1.7rem;
            height: 2px;
            border-radius: 1px;
            background: #1f50dc;
        }
        .dark .es-sheet2-mark::before { background: #95b3ff; }
        .es-sheet2-num { font-variant-numeric: tabular-nums; color: #1f50dc; }
        .dark .es-sheet2-num { color: #95b3ff; }

        /* --- Plan chips --- */
        .es-sheet2-plan {
            display: inline-flex;
            align-items: center;
            flex: none;
            padding: 0.1rem 0.45rem;
            border-radius: 0.25rem;
            font-size: 0.6rem;
            font-weight: 800;
            border: 1px solid rgba(17, 21, 28, 0.3);
            color: #11151c;
        }
        .dark .es-sheet2-plan { border-color: rgba(233, 237, 244, 0.34); color: #e9edf4; }
        .es-sheet2-plan-pro { border-color: rgba(31, 80, 220, 0.45); color: #1f50dc; }
        .dark .es-sheet2-plan-pro { border-color: rgba(149, 179, 255, 0.45); color: #95b3ff; }

        /* --- Order pills for the ledger table --- */
        .es-sheet2-ord {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.1rem 0.5rem;
            border-radius: 0.25rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.62rem;
            font-weight: 700;
            border: 1px solid rgba(31, 80, 220, 0.35);
            color: #1f50dc;
        }
        .dark .es-sheet2-ord { border-color: rgba(149, 179, 255, 0.38); color: #95b3ff; }
        .es-sheet2-ord-under { border-color: rgba(17, 21, 28, 0.28); color: #4a5260; }
        .dark .es-sheet2-ord-under { border-color: rgba(233, 237, 244, 0.3); color: #98a2b3; }

        /* --- The character budget gauge --- */
        .es-sheet2-gauge {
            position: relative;
            height: 0.65rem;
            border-radius: 0.35rem;
            background: rgba(17, 21, 28, 0.08);
            overflow: hidden;
        }
        .dark .es-sheet2-gauge { background: rgba(233, 237, 244, 0.09); }
        .es-sheet2-gauge-fill {
            position: absolute;
            inset-block: 0;
            inset-inline-start: 0;
            width: var(--fill, 0%);
            min-width: 3px;
            border-radius: 0.35rem;
            background: #1f50dc;
            transition: width 1.1s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .dark .es-sheet2-gauge-fill { background: #95b3ff; }
        html.es-anim [data-reveal]:not(.is-revealed) .es-sheet2-gauge-fill { width: 0; }

        /* A two-column split whose children must be allowed to be narrower than
           their own content. A grid item defaults to `min-width: auto`, so the
           nowrap code lines inside a sheet set a min-content FLOOR on the track:
           measured at a 390px viewport, that pushed the whole document to
           407px and gave the page a horizontal scrollbar. The sheet's rail
           already scrolls on its own, so clamp the item instead. */
        .es-sheet2-duo > * { min-width: 0; }

        /* --- Tables. The min-widths live here, not in an arbitrary Tailwind
               class, so the horizontal scroll works without a rebuild. --- */
        .es-sheet2-table {
            width: 100%;
            min-width: 40rem;
            border-collapse: collapse;
        }
        /* th defaults to centre in the UA sheet, and a table-level text-align
           does not reach it, so say it on the cells. */
        .es-sheet2-table th,
        .es-sheet2-table td { text-align: start; }
        /* Inside a table the code column must wrap, or a long rule pushes the
           last column off the edge of the scroll container. */
        .es-sheet2-table .es-sheet2-code { white-space: normal; }
        .es-sheet2-table-sm { min-width: 28rem; }
        .es-sheet2-th {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.64rem;
            font-weight: 700;
            color: #4a5260;
        }
        .dark .es-sheet2-th { color: #98a2b3; }
        .es-sheet2-td { border-top: 1px solid rgba(17, 21, 28, 0.09); }
        .dark .es-sheet2-td { border-top-color: rgba(233, 237, 244, 0.09); }
        .hp-night .es-sheet2-code { color: #e9edf4; }
        .hp-night .es-sheet2-mark { color: #98a2b3; }
        .hp-night .es-sheet2-mark::before { background: #95b3ff; }
        .hp-night .es-sheet2-num { color: #95b3ff; }
        .hp-night .es-sheet2-plan { border-color: rgba(233, 237, 244, 0.34); color: #e9edf4; }
        .hp-night .es-sheet2-plan-pro { border-color: rgba(149, 179, 255, 0.45); color: #95b3ff; }
        .hp-night .es-sheet2-seam-label { color: #95b3ff; }
        .hp-night .es-sheet2-seam::before,
        .hp-night .es-sheet2-seam::after {
            background: repeating-linear-gradient(90deg, rgba(149, 179, 255, 0.55) 0 5px, transparent 5px 10px);
        }

        /* --- Marquee chips: real CSS property names --- */
        .es-sheet2-chip {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.3rem 0.75rem;
            border-radius: 0.4rem;
            border: 1px solid rgba(17, 21, 28, 0.14);
            background: rgba(255, 255, 255, 0.7);
            color: #4a5260;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.72rem;
            font-weight: 600;
        }
        .dark .es-sheet2-chip {
            border-color: rgba(233, 237, 244, 0.14);
            background: rgba(233, 237, 244, 0.05);
            color: #98a2b3;
        }

        /* --- Shared-system recolors (brand blue by default) --- */
        .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(31, 80, 220, 0.12), transparent 60%);
        }
        .dark .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(149, 179, 255, 0.1), transparent 60%);
        }

        @media (prefers-reduced-motion: reduce) {
            .es-sheet2-win::before,
            .es-sheet2-gauge-fill { transition: none !important; }
        }
    </style>

    @php
        // The hero sheet. Everything above the seam is generated by
        // layouts/app-guest.blade.php from the schedule's styling settings;
        // everything below it is the schedule owner's custom_css, emitted
        // immediately after. `ind` is the indent in ch, `win` marks the
        // declaration that renders because it is the later of two equals.
        $sheetTop = [
            [0, '<span class="es-sheet2-com">/* the guest layout and your styling settings */</span>', false],
            [0, '<span class="es-sheet2-sel">main</span> <span class="es-sheet2-com">{</span>', false],
            [2, '<span class="es-sheet2-prop">height</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">100%;</span>', false],
            [0, '<span class="es-sheet2-com">}</span>', false],
            [0, '<span class="es-sheet2-sel">body</span> <span class="es-sheet2-com">{</span>', false],
            [2, '<span class="es-sheet2-prop">color</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">#33383C</span> <span class="es-sheet2-bang">!important;</span>', false],
            [2, '<span class="es-sheet2-prop">font-family</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">-apple-system,</span> <span class="es-sheet2-com">&hellip;</span> <span class="es-sheet2-bang">!important;</span>', false],
            [2, '<span class="es-sheet2-prop">background-image</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">linear-gradient(&hellip;);</span>', false],
            [0, '<span class="es-sheet2-com">}</span>', false],
        ];
        $sheetYours = [
            [0, '<span class="es-sheet2-sel">#calendar-app</span> <span class="es-sheet2-com">{</span>', false],
            [2, '<span class="es-sheet2-prop">letter-spacing</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">-0.01em;</span>', false],
            [0, '<span class="es-sheet2-com">}</span>', false],
            [0, '<span class="es-sheet2-sel">body</span> <span class="es-sheet2-com">{</span>', false],
            [2, '<span class="es-sheet2-prop">color</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">#f5efe3</span> <span class="es-sheet2-bang">!important;</span><span class="es-sheet2-wintag">renders</span>', true],
            [0, '<span class="es-sheet2-com">}</span>', false],
        ];

        // What a submitted paste looks like after CssUtils::sanitizeCss().
        // Measured, not guessed: the patterns delete the matched FRAGMENT
        // only, so `@import url("theme.css");` really does leave
        // ` url("theme.css");` behind, and `url(https:` takes the `url(` with
        // it, leaving `background-image: //cdn.example.com/x.png);`. Both
        // remnants are invalid, so the browser drops them. @font-face is the
        // one pattern that removes a whole block.
        $filterDemo = [
            [0, '<span class="es-sheet2-off">@import</span> <span class="es-sheet2-val">url("theme.css");</span>', 'broken'],
            [0, '<span class="es-sheet2-off">@font-face { &hellip; }</span>', 'removed'],
            [0, '<span class="es-sheet2-sel">.gp-banner a</span> <span class="es-sheet2-com">{</span>', ''],
            [2, '<span class="es-sheet2-prop">background-image</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-off">url(https:</span><span class="es-sheet2-val">//&hellip;);</span>', 'broken'],
            [2, '<span class="es-sheet2-prop">text-decoration</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">none;</span>', 'kept'],
            [2, '<span class="es-sheet2-prop">border-radius</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">0.75rem;</span>', 'kept'],
            [0, '<span class="es-sheet2-com">}</span>', ''],
        ];

        // Every rule the guest layout already writes for the surfaces you are
        // restyling, and whether it sits above or below your block.
        // Source: the <style> block in resources/views/layouts/app-guest.blade.php
        // and partials/guest-background-css (rows 1-9 above your block, row 10 the
        // language switcher after it) and the later block in
        // resources/views/role/show-guest.blade.php (row 11).
        $ledger = [
            [
                'rule' => 'main { height: 100%; }',
                'from' => 'The guest layout, always',
                'order' => 'above',
                'beat' => 'A plain override. Yours is later, so yours renders.',
            ],
            [
                'rule' => 'body { min-height: 100vh; display: flex; flex-direction: column; }',
                'from' => 'The guest layout, always',
                'order' => 'above',
                'beat' => 'A plain override, but worth knowing the body is a flex column before you rework the layout.',
            ],
            [
                'rule' => '.gp-banner a { text-decoration: underline; font-weight: 600; }',
                'from' => 'The guest layout, always',
                'order' => 'above',
                'beat' => 'A plain override.',
            ],
            [
                'rule' => 'body { color: #33383C !important; }',
                'from' => 'The guest layout, for both colour schemes',
                'order' => 'above',
                'beat' => 'Repeat the !important. Same weight, lower down, so yours renders.',
            ],
            [
                'rule' => 'body { font-family: -apple-system, ... !important; }',
                'from' => 'The typeface setting',
                'order' => 'above',
                'beat' => 'Repeat the !important. You can restyle the type, but you cannot load a new font.',
            ],
            [
                'rule' => '.gp-bg { background-image: linear-gradient(...); }',
                'from' => 'Background set to Gradient',
                'order' => 'above',
                'beat' => 'A plain override. .gp-bg is the layer behind the page, fixed to the window.',
            ],
            [
                'rule' => 'body { background-color: #hex !important; }',
                'from' => 'Background set to Solid',
                'order' => 'above',
                'beat' => 'Repeat the !important.',
            ],
            [
                'rule' => '.gp-bg { background-image: url(...); background-size: cover; }',
                'from' => 'Background set to Image',
                'order' => 'above',
                'beat' => 'A plain override. On your schedule page this one is written for wide screens only.',
            ],
            [
                'rule' => '.gp-bg .gp-aurora { ... }',
                'from' => 'Background set to Aurora',
                'order' => 'above',
                'beat' => 'A plain override. Its colours are custom properties on .gp-bg, one set for light mode and one under .dark.',
            ],
            [
                'rule' => '.gp-lang-switcher { background-color: #f3f4f6; }',
                'from' => 'The guest layout, just after your block',
                'order' => 'below',
                'beat' => 'Written after you, so a plain rule loses. Add !important. The dark-mode variants are .dark-prefixed and already outrank a bare class.',
            ],
            [
                'rule' => '.calendar-panel-border { background: rgba(255,255,255,0.95) !important; }',
                'from' => 'The schedule page, in a later block',
                'order' => 'below',
                'beat' => 'The hardest one. Needs !important AND a more specific selector, such as #gp-calendar.calendar-panel-border.',
            ],
        ];

        // CssUtils::removeDangerousCss(), in the order it runs.
        $filters = [
            ['strip_tags()', 'Any HTML tag', 'Runs first, so the stylesheet cannot be closed early and a script tag smuggled in behind it.'],
            ['\\6a avascript', 'CSS escape sequences', 'Decoded before anything is matched, so an encoded version of a blocked word is caught too.'],
            ['expression( )', 'Legacy script execution', 'An old Internet Explorer hook for running script from a stylesheet.'],
            ['javascript:', 'Script URLs', 'Removed wherever it appears.'],
            ['@import', 'Pulling in another stylesheet', 'Which is also why custom CSS cannot import a font sheet.'],
            ['behavior: binding: -moz-binding:', 'Legacy browser code hooks', 'All three property names are stripped.'],
            ['url(http: https: data: //)', 'Anything fetched from elsewhere', 'External and protocol-relative URLs and data URIs, so nothing on your page phones out.'],
            ['image-set( )', 'Image sets', 'Removed, because an image set can name a picture to fetch.'],
            ['image( )', 'The image() function', 'Removed the same way, for the same reason.'],
            ['@font-face { }', 'Loading a typeface', 'The whole block is removed, not just the source line.'],
            ['@charset', 'Character-set switching', 'Removed outright.'],
        ];

        // Guest-facing surfaces rendered by layouts/app-guest.blade.php, which is
        // where custom_css is emitted, so one sheet covers all of them. The pages a
        // buyer reaches after paying (ticket/view, ticket/order, installment/pay) are
        // <x-app-layout> pages and never get it, which is why section 05 no longer
        // says "every guest page" and says where the sheet stops instead.
        $surfaces = [
            ['Your schedule page', 'The calendar or list your visitors land on.'],
            ['Every event page', 'One page per event, per date.'],
            ['The embedded calendar', 'The iframe on your own website.'],
            ['The ticket widget', 'The purchase or RSVP form you embed.'],
            ['The event request form', 'Where other people submit to your schedule.'],
            ['Booking, gallery and feedback pages', 'Appointments, fan photos, post-event feedback.'],
        ];

        // Every panel on the schedule page and the event pages carries a gp- id. These are the
        // ones people reach for first; the full table is in the user guide, which is also where
        // the hide-a-section recipe lives.
        $hooks = [
            ['#gp-header', 'The header card or bar'],
            ['#gp-calendar', 'The panel the calendar sits in'],
            ['#gp-subscribe', 'The follow and subscribe panel'],
            ['#gp-event-details', 'The main card on an event page'],
            ['#gp-event-interest', 'The "notify me when tickets go on sale" card'],
            ['#gp-talent-list', 'The compact list of performer names'],
            ['#gp-venue', 'The venue card, map included'],
            ['#gp-about', 'The event description panel'],
        ];

        $budget = [
            ['A colour and a corner radius', '180 characters', 2],
            ['A full re-skin: type scale, cards, spacing', '2,400 characters', 24],
            ['The ceiling', '10,000 characters', 100],
        ];

        $faqs = [
            [
                'q' => 'How do I add Custom CSS to my schedule?',
                'a' => 'Edit your schedule, open the Style section and then its Custom CSS row. Custom CSS is a plain text area there. It saves with the rest of your styling settings and applies from the next page load.',
            ],
            [
                'q' => 'Can I hide a section of my page?',
                'a' => 'Yes. Every panel on your schedule page and your event pages carries an id that begins with gp-, and one rule removes one panel: #gp-talent-list { display: none; }, which hides the compact list of performer names and is the rule most often asked for. Hiding a panel hides it and nothing more: the feature behind it still works, so where a real on/off setting exists, such as videos, fan photos, feedback, sponsors or the "notify me when tickets go on sale" card, use that instead. That card is off unless you switch it on in your schedule settings.',
            ],
            [
                'q' => 'Is Custom CSS secure?',
                'a' => 'Your CSS is sanitized on save, before it is stored. HTML tags are stripped first, then CSS escape sequences are decoded so an encoded blocked word cannot slip through, and then nine patterns are removed: expression(), javascript:, @import, behavior, binding and -moz-binding, url() pointing at http, https, a data URI or a protocol-relative //, image-set(), image(), @font-face blocks, and @charset. Everything else passes: there is no property allowlist.',
            ],
            [
                'q' => 'Why is my custom CSS not working?',
                'a' => 'Work through five checks. Is the schedule on Pro? Below Pro a saved stylesheet is kept but not applied. Are you looking at the real page? The preview beside the Style settings never draws your CSS, so save and use View Schedule. Is something more specific winning? An id beats a class wherever it is written, so anchor your rule on the panel\'s gp- id. Does the rule you are overriding carry !important? The body text colour and font family do, so yours needs it too. Was part of it removed on save? @import, @font-face, @charset, external url() addresses, image-set() and a few legacy patterns are stripped, and the rest of the rule is kept.',
            ],
            [
                'q' => 'Which plan includes Custom CSS?',
                'a' => 'Pro, and every schedule on a selfhosted install. Free plans keep the whole visual styling suite: accent colour, typeface, Aurora, solid, gradient or image backgrounds, header style and the list or calendar layout. If a hosted schedule stops being Pro, the CSS stays saved and stops rendering until the plan is active again.',
            ],
        ];

    @endphp

    <div>

    <!-- ============================================================ -->
    <!-- 1. Hero: the sheet, and the seam across it                   -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden py-16">
        <div class="absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 30% 30%, rgba(29, 78, 216, 0.2), rgba(29, 78, 216, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 70% 40%, rgba(138, 180, 255, 0.14), rgba(138, 180, 255, 0) 65%);"></div>
            <div class="es-spot absolute inset-0"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:60px_60px] [mask-image:radial-gradient(ellipse_75%_65%_at_50%_40%,black_25%,transparent_75%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="es-sheet2-duo grid items-center gap-14 lg:grid-cols-[1.05fr_1fr]">
                <div>
                    <div class="es-fade-up es-d-1 glass mb-8 inline-flex items-center gap-3 rounded-full px-5 py-2.5">
                        <svg aria-hidden="true" class="h-5 w-5 hp-accent" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                        </svg>
                        <span class="hp-muted text-sm font-medium tracking-wide">Custom CSS, on the Pro plan</span>
                    </div>

                    <h1 class="es-balance hp-ink mb-8 text-[2.4rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <span class="es-mask"><span class="es-mask-line">The built-in styles go first.</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="hp-accent">Custom CSS goes last.</span></span></span>
                    </h1>

                    <p class="es-fade-up es-d-2 hp-muted mb-10 max-w-xl text-lg sm:text-xl">
                        Your CSS is written into the same stylesheet as everything your styling settings generate, immediately after it. Equal specificity, lower down. In the cascade, that is the whole feature.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col items-start gap-4 sm:flex-row">
                        <a href="#cascade" class="glass group inline-flex items-center justify-center gap-2 rounded-2xl px-7 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
                            See the cascade
                            <svg aria-hidden="true" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                        </a>
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group inline-flex items-center justify-center gap-2 rounded-2xl px-8 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            Get started free
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- The sheet: one style block, two authors, one seam. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="es-sheet2-sheet">
                        <div class="es-sheet2-sheet-head">
                            <span class="es-sheet2-code hp-ink font-bold">&lt;style&gt;</span>
                            <span class="hp-muted text-xs">one block, on your schedule and event pages</span>
                        </div>
                        <div class="es-sheet2-rail" aria-hidden="true">
                            @foreach ($sheetTop as [$ind, $html, $win])
                                <div class="es-sheet2-line" style="padding-inline-start: {{ 0.9 + $ind * 0.55 }}rem;">{!! $html !!}</div>
                            @endforeach

                            <div class="es-sheet2-seam">
                                <span class="es-sheet2-seam-label">your Custom CSS starts here</span>
                            </div>

                            @foreach ($sheetYours as [$ind, $html, $win])
                                <div class="es-sheet2-line @if ($win) es-sheet2-win @endif" style="padding-inline-start: {{ 0.9 + $ind * 0.55 }}rem;">{!! $html !!}</div>
                            @endforeach
                        </div>
                    </div>
                    <p class="hp-muted mt-4 text-sm">
                        The same declaration, twice. Both carry <span class="es-sheet2-code">!important</span>, so the browser keeps the lower one, and the lower one is yours.
                    </p>
                </div>
            </div>

            <!-- Property marquee: real CSS, not decoration -->
            <div class="es-fade-up es-d-4 mx-auto mt-14 max-w-3xl">
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($chipCopy = 0; $chipCopy < 2; $chipCopy++)
                                @foreach (['border-radius', 'letter-spacing', 'box-shadow', 'clip-path', 'grid-template-columns', 'transition', 'backdrop-filter', 'text-transform', 'aspect-ratio', 'gap'] as $chip)
                                    <span @if ($chipCopy === 1) aria-hidden="true" @endif class="es-sheet2-chip">{{ $chip }}</span>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. The cascade (fixed-dark band)                             -->
    <!-- ============================================================ -->
    <section id="cascade" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative mx-auto max-w-7xl overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-20"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        Three rules decide it. <span class="hp-lit">Order is already yours.</span>
                    </h2>
                    <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                        Nothing here is special to Event Schedule. It is the ordinary CSS cascade, and knowing where your block sits in it is most of the job.
                    </p>
                </div>

                <div class="grid gap-6 md:grid-cols-3" data-reveal-group="110">
                    <div class="hp-tile p-6" data-reveal="panel">
                        <p class="es-sheet2-mark mb-4"><span class="es-sheet2-num">01</span> order</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">Later wins a tie</h3>
                        <p class="hp-muted text-sm">Two declarations of equal specificity: the browser keeps the one written further down. Your block is written after everything the styling settings generate, so you win every tie without doing anything.</p>
                    </div>
                    <div class="hp-tile p-6" data-reveal="panel">
                        <p class="es-sheet2-mark mb-4"><span class="es-sheet2-num">02</span> weight</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">Match an !important</h3>
                        <p class="hp-muted text-sm">The body text colour and font family are declared with <span class="es-sheet2-code">!important</span>, so a plain rule of yours will not take. Add <span class="es-sheet2-code">!important</span> and order takes over again, because yours is the later of two equals.</p>
                    </div>
                    <div class="hp-tile p-6" data-reveal="panel">
                        <p class="es-sheet2-mark mb-4"><span class="es-sheet2-num">03</span> specificity</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">Specificity still outranks order</h3>
                        <p class="hp-muted text-sm">An id beats a class no matter where it sits. If a rule refuses to apply, the usual answer is a more specific selector rather than a longer stylesheet.</p>
                    </div>
                </div>

                <p class="hp-muted mx-auto mt-10 max-w-3xl text-center text-sm" data-reveal>
                    One honest caveat: two things are written after you. The guest language switcher's own rules sit immediately below your block in the same sheet, and the calendar panel's frame is declared with <span class="es-sheet2-code">!important</span> further down the page. Both are in the table below, with what it takes to beat each one.
                    <a href="#ledger" class="hp-lit inline-flex items-center gap-1 font-semibold transition-all hover:gap-2">
                        Read the table
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                    </a>
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. The rules above yours: a real record                      -->
    <!-- ============================================================ -->
    <section id="ledger" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Everything you are <span class="hp-accent">overriding</span>, listed.
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Every rule in that sheet that can get between you and your design. Eight sit above your block, where source order already settles it. Two are written after you, and those two need a lever.
                </p>
            </div>

            <div class="hp-tile overflow-hidden p-2 sm:p-4" data-reveal="panel">
                <div class="overflow-x-auto">
                    <table class="es-sheet2-table">
                        <caption class="sr-only">Rules the guest layout already declares, where each comes from, whether it sits above or below your Custom CSS, and what it takes to override</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="es-sheet2-th px-3 pb-3">The rule already in the sheet</th>
                                <th scope="col" class="es-sheet2-th px-3 pb-3">Written by</th>
                                <th scope="col" class="es-sheet2-th px-3 pb-3">Order</th>
                                <th scope="col" class="es-sheet2-th px-3 pb-3">To override</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ledger as $row)
                                <tr>
                                    <th scope="row" class="es-sheet2-td es-sheet2-code hp-ink px-3 py-4 align-top font-normal">{{ $row['rule'] }}</th>
                                    <td class="es-sheet2-td hp-muted px-3 py-4 align-top text-sm">{{ $row['from'] }}</td>
                                    <td class="es-sheet2-td px-3 py-4 align-top">
                                        <span class="es-sheet2-ord @if ($row['order'] === 'below') es-sheet2-ord-under @endif">{{ $row['order'] }} yours</span>
                                    </td>
                                    <td class="es-sheet2-td hp-muted px-3 py-4 align-top text-sm">{{ $row['beat'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="hp-muted mt-3 px-3 text-xs sm:hidden">Scroll the table sideways for the order and the override.</p>
            </div>

            <p class="hp-muted mx-auto mt-6 max-w-3xl text-center text-sm" data-reveal>
                Worth saying plainly: the row about the typeface is a real limit, not a footnote. Custom CSS can restyle type but cannot load it, so the font itself is chosen in the styling settings.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. What the filter removes                                   -->
    <!-- ============================================================ -->
    <section id="filter" class="es-sheet2-hair scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Nine patterns out. <span class="hp-accent">No allowlist.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Your CSS is sanitized when you save it, before it is stored: two preparatory passes, then nine patterns removed. There is no list of approved properties to check your work against, which is the useful part. Grid, custom properties, container queries, <span class="es-sheet2-code">clip-path</span>, keyframes and transitions all pass through untouched.
                </p>
            </div>

            <div class="es-sheet2-duo grid gap-8 lg:grid-cols-[1.15fr_1fr] lg:items-start">
                <div class="hp-tile overflow-hidden p-2 sm:p-4" data-reveal="panel">
                    <div class="overflow-x-auto">
                        <table class="es-sheet2-table es-sheet2-table-sm">
                            <caption class="sr-only">Everything the sanitizer does when Custom CSS is saved, in order: two preparatory passes and nine removed patterns</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="es-sheet2-th px-3 pb-3">Step</th>
                                    <th scope="col" class="es-sheet2-th px-3 pb-3">What it is</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($filters as [$pattern, $what, $why])
                                    <tr>
                                        <th scope="row" class="es-sheet2-td es-sheet2-code hp-ink px-3 py-3.5 align-top font-normal">{{ $pattern }}</th>
                                        <td class="es-sheet2-td px-3 py-3.5 align-top">
                                            <span class="hp-ink block text-sm font-semibold">{{ $what }}</span>
                                            <span class="hp-muted block text-sm">{{ $why }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="hp-muted mt-3 px-3 text-xs sm:hidden">Scroll the table sideways for the full description.</p>
                </div>

                <div data-reveal>
                    <div class="es-sheet2-sheet">
                        <div class="es-sheet2-sheet-head">
                            <span class="es-sheet2-code hp-ink font-bold">after saving</span>
                            <span class="hp-muted text-xs">what your paste looks like once it is stored</span>
                        </div>
                        <div class="es-sheet2-rail" aria-hidden="true">
                            @foreach ($filterDemo as [$ind, $html, $tag])
                                <div class="es-sheet2-line" style="padding-inline-start: {{ 0.9 + $ind * 0.55 }}rem;">{!! $html !!}@if ($tag)<span class="es-sheet2-wintag">{{ $tag }}</span>@endif</div>
                            @endforeach
                        </div>
                    </div>
                    <p class="hp-muted mt-4 text-sm">
                        Only the matched fragment is deleted, not the rule around it, and what is left over is invalid, so the browser drops it: an <span class="es-sheet2-code">@import</span> without its at-keyword is not a rule, and a <span class="es-sheet2-code">background-image</span> without its <span class="es-sheet2-code">url(</span> is not a value. <span class="es-sheet2-code">@font-face</span> is the one pattern removed as a whole block. Everything else in the rule still applies.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. Where it lands, and how much of it there is               -->
    <!-- ============================================================ -->
    <section id="reach" class="es-sheet2-hair scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    One sheet. <span class="hp-accent">Every page in the guest layout.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Custom CSS is emitted by the guest layout, which draws your schedule page, every event page, both embeds and the forms and pages around them, so you write it once and it is already on all of them.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="80">
                @foreach ($surfaces as [$sName, $sBody])
                    <div class="hp-tile flex flex-col p-6" data-reveal>
                        <h3 class="hp-ink mb-2 text-base font-bold">{{ $sName }}</h3>
                        <p class="hp-muted text-sm">{{ $sBody }}</p>
                    </div>
                @endforeach
            </div>

            <p class="hp-muted mx-auto mt-6 max-w-3xl text-center text-sm" data-reveal>
                Where it stops: the pages a buyer reaches after paying, their tickets, the order summary and an installment plan's payment page, are drawn by the app's own layout rather than the guest one, so your sheet is not on them. No email carries it either.
            </p>

            <div class="es-sheet2-duo mt-8 grid gap-6 lg:grid-cols-2">
                <!-- What you select -->
                <div class="hp-tile p-7" data-reveal="panel">
                    <h3 class="hp-ink mb-2 text-xl font-bold">What you are selecting</h3>
                    <p class="hp-muted mb-5 text-sm">Every panel on your schedule page and your event pages carries an id beginning <span class="es-sheet2-code">gp-</span>, so one line removes one panel: <span class="es-sheet2-code">#gp-talent-list &#123; display: none; &#125;</span>. A few of them are below; the <a href="{{ route('marketing.docs.schedule_styling') }}#hiding-sections" class="hp-link underline">full list is in the user guide</a>.</p>
                    <dl class="space-y-2">
                        @foreach ($hooks as [$hSel, $hWhat])
                            <div class="es-sheet2-hair flex flex-wrap items-baseline gap-x-3 gap-y-1 pt-2">
                                <dt class="es-sheet2-code hp-accent font-semibold">{{ $hSel }}</dt>
                                <dd class="hp-muted text-sm">{{ $hWhat }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <!-- The budget -->
                <div class="hp-tile flex flex-col p-7" data-reveal="panel">
                    <h3 class="hp-ink mb-2 text-xl font-bold">How much you get</h3>
                    <p class="hp-muted mb-6 text-sm">10,000 characters per schedule, which is roughly 300 lines of ordinary CSS. For scale, here is what typical work costs against that ceiling.</p>
                    <div class="mt-auto space-y-5">
                        @foreach ($budget as [$bName, $bSize, $bPct])
                            <div>
                                <div class="mb-1.5 flex flex-wrap items-baseline justify-between gap-2">
                                    <span class="hp-ink text-sm font-semibold">{{ $bName }}</span>
                                    <span class="es-sheet2-code hp-muted">{{ $bSize }}</span>
                                </div>
                                <div class="es-sheet2-gauge" aria-hidden="true">
                                    <div class="es-sheet2-gauge-fill" style="--fill: {{ $bPct }}%;"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5a. A safe way to work                                       -->
    <!-- ============================================================ -->
    @php
        // The order to work in. Every hook named here is in the user guide's
        // gp- table (marketing/docs/schedule-styling, #hiding-sections), and the
        // breakpoints are the ones show-guest.blade.php itself uses (sm = 640px).
        $method = [
            ['settings first', 'Use the controls before the code', 'Accent colour, typeface, background and header style are free settings, kept working by the app itself rather than by rules you have to maintain. Write CSS only for what they do not reach: spacing, borders, shadows, type details, hiding a panel.'],
            ['find the hook', 'Inspect, then climb to a gp- id', 'Right-click the thing you want to change and choose Inspect. Walk up the tree to the nearest element whose id starts with gp-. That id is your anchor: #gp-about, #gp-venue, #gp-event-details.'],
            ['scope', 'Hang every rule off that id', 'A bare a, button or h2 rule reaches the ticket form, the calendar, the language switcher and both embeds at once. #gp-about a reaches the links in your description and nothing else.'],
            ['try it live', 'Test in the inspector, then save', 'The preview beside the Style settings never draws your CSS. Type the rule into the inspector\'s styles pane until it looks right, paste it into the box, save, and use View Schedule to open the real page.'],
            ['light and dark', 'Check both colour schemes', 'Each visitor gets the light or dark version of your page from their own device, and the page marks dark mode with a dark class on the html element. Any colour you set needs a .dark partner rule, as in the recipe below.'],
            ['phone width', 'Check at phone width', 'Below 640 pixels wide the panels run edge to edge with square corners, and the event page\'s buttons move into a bar pinned to the bottom of the screen (#gp-mobile-cta). Put rules meant for one width inside a @media query.'],
        ];

        // Small token helpers for the recipe sheets, so each line below reads as CSS.
        $cSel = fn ($s) => '<span class="es-sheet2-sel">'.e($s).'</span> <span class="es-sheet2-com">{</span>';
        $cDecl = fn ($p, $v) => '<span class="es-sheet2-prop">'.e($p).'</span><span class="es-sheet2-com">:</span> <span class="es-sheet2-val">'.e($v).';</span>';
        $cEnd = '<span class="es-sheet2-com">}</span>';
        $cMedia = fn ($q) => '<span class="es-sheet2-bang">@media</span> <span class="es-sheet2-val">'.e($q).'</span> <span class="es-sheet2-com">{</span>';
        $cNote = fn ($s) => '<span class="es-sheet2-com">/* '.e($s).' */</span>';

        // Each recipe: title, what it is for, lines [indent, html], and the catch.
        // Sources: ids and classes from event/show-guest.blade.php (#gp-event-title is
        // text-[28px] sm:text-[36px] lg:text-[44px]; #gp-about, #gp-venue and
        // #gp-event-details are bg-white/95 dark:bg-gray-900/95 sm:rounded-2xl), the
        // #gp-about p and .gp-bg examples from the user guide, and darkMode: 'class'
        // in tailwind.config.js, applied to <html> by partials/theme-script.
        $recipes = [
            [
                'Hide a panel',
                'The compact list of performer names, the example the user guide uses.',
                [
                    [0, $cSel('#gp-talent-list')],
                    [2, $cDecl('display', 'none')],
                    [0, $cEnd],
                ],
                'Hiding is not switching off. Where a panel has its own switch, such as the Notify me card, videos or sponsors, use the switch.',
            ],
            [
                'A panel colour, in both schemes',
                'A warmer description panel that still reads at night.',
                [
                    [0, $cSel('#gp-about')],
                    [2, $cDecl('background-color', '#fff8ec')],
                    [0, $cEnd],
                    [0, $cSel('.dark #gp-about')],
                    [2, $cDecl('background-color', '#241d12')],
                    [0, $cEnd],
                ],
                'The id outranks the page\'s own dark background. Without the second rule, dark-mode visitors get a cream panel under pale text.',
            ],
            [
                'Bigger description text',
                'Easier reading for a long programme note.',
                [
                    [0, $cSel('#gp-about p')],
                    [2, $cDecl('font-size', '1.125rem')],
                    [2, $cDecl('line-height', '1.7')],
                    [0, $cEnd],
                ],
                'Aim at the paragraphs, not the panel: the description sits in an inner block with its own text size, so a size set on #gp-about never reaches it.',
            ],
            [
                'A title in capitals, sized per screen',
                'A poster-style event title.',
                [
                    [0, $cSel('#gp-event-title')],
                    [2, $cDecl('text-transform', 'uppercase')],
                    [2, $cDecl('letter-spacing', '0.03em')],
                    [2, $cDecl('font-size', '26px')],
                    [0, $cEnd],
                    [0, $cMedia('(min-width: 1024px)')],
                    [2, $cSel('#gp-event-title')],
                    [4, $cDecl('font-size', '40px')],
                    [2, $cEnd],
                    [0, $cEnd],
                ],
                'The page sizes the title three times, at 28, 36 and 44 pixels as the screen widens. One id rule replaces all three, so set each width you care about.',
            ],
            [
                'Squarer cards, on wide screens only',
                'A sharper look for the event page\'s main panels.',
                [
                    [0, $cMedia('(min-width: 640px)')],
                    [2, '<span class="es-sheet2-sel">#gp-event-details, #gp-about, #gp-venue</span> <span class="es-sheet2-com">{</span>'],
                    [4, $cDecl('border-radius', '6px')],
                    [2, $cEnd],
                    [0, $cEnd],
                ],
                'On a phone these panels have no rounding at all, because they run to the edges of the screen. Keeping the rule inside the same width keeps it that way.',
            ],
            [
                'Move the background picture',
                'Keep a face or a stage in view when the picture is cropped.',
                [
                    [0, $cNote('the layer your background is drawn on')],
                    [0, $cSel('.gp-bg')],
                    [2, $cDecl('background-position', 'top')],
                    [0, $cEnd],
                ],
                'For an Aurora background, the lights are .gp-aurora inside the same layer.',
            ],
        ];
    @endphp
    <section id="method" class="es-sheet2-hair scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Six habits that keep <span class="hp-accent">custom CSS from breaking.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Most custom CSS that goes wrong was written against one screen: a laptop, in light mode, on the page the author happened to have open. These six habits cover the screens your visitors actually use.
                </p>
            </div>

            <ol class="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="90">
                @foreach ($method as $mIndex => [$mTag, $mTitle, $mBody])
                    <li class="hp-tile flex h-full flex-col p-6" data-reveal="panel">
                        <p class="es-sheet2-mark mb-4"><span class="es-sheet2-num">{{ str_pad($mIndex + 1, 2, '0', STR_PAD_LEFT) }}</span> {{ $mTag }}</p>
                        <h3 class="hp-ink mb-2 text-lg font-bold">{{ $mTitle }}</h3>
                        <p class="hp-muted text-sm">{{ $mBody }}</p>
                    </li>
                @endforeach
            </ol>

            <div class="hp-tile mt-6 p-6 sm:p-8" data-reveal="panel">
                <h3 class="hp-ink mb-2 text-lg font-bold">What happens when Event Schedule updates</h3>
                <p class="hp-muted text-sm">
                    Your CSS is stored with your schedule exactly as you saved it, and no update rewrites it. What can change is the markup it points at. The ids that begin with <span class="es-sheet2-code">gp-</span> are the hooks the
                    <x-link href="{{ route('marketing.docs.schedule_styling') }}#hiding-sections" class="text-blue-800 dark:text-blue-300 font-medium">user guide lists for you to use</x-link>.
                    The utility class names on the same elements, and older internal ids inside the calendar such as <span class="es-sheet2-code">#calendar-app</span>, describe how a panel is built today, and the guide says plainly that those may change. A rule written as <span class="es-sheet2-code">#gp-about p</span> survives a redesign of the panel; a rule written against its utility classes may quietly stop matching.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5b. Recipes                                                  -->
    <!-- ============================================================ -->
    <section id="recipes" class="es-sheet2-hair scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Six recipes, <span class="hp-accent">written against the real page.</span>
                </h2>
                <p class="hp-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Each one targets a hook that exists on your pages today, and each comes with the catch that the page's own styles put in your way.
                </p>
            </div>

            <div class="es-sheet2-duo grid gap-6 lg:grid-cols-2" data-reveal-group="90">
                @foreach ($recipes as [$rTitle, $rFor, $rLines, $rCatch])
                    <div class="flex h-full flex-col" data-reveal="panel">
                        <div class="es-sheet2-sheet">
                            <div class="es-sheet2-sheet-head">
                                <h3 class="hp-ink text-sm font-bold">{{ $rTitle }}</h3>
                                <span class="hp-muted text-xs">{{ $rFor }}</span>
                            </div>
                            <div class="es-sheet2-rail">
                                @foreach ($rLines as [$ind, $html])
                                    <div class="es-sheet2-line" style="padding-inline-start: {{ 0.9 + $ind * 0.55 }}rem;">{!! $html !!}</div>
                                @endforeach
                            </div>
                        </div>
                        <p class="hp-muted mt-3 text-sm">{{ $rCatch }}</p>
                    </div>
                @endforeach
            </div>

            <p class="hp-muted mx-auto mt-10 max-w-3xl text-center text-sm" data-reveal>
                Fonts are the one recipe that is not here, on purpose: the sanitizer removes <span class="es-sheet2-code">@font-face</span> and <span class="es-sheet2-code">@import</span>, so choose the typeface in the Style settings and use CSS for its size, weight and spacing.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 6. Everything else: bento                                    -->
    <!-- ============================================================ -->
    <section id="rest" class="es-sheet2-hair scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <h2 class="es-balance hp-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    The parts nobody tells you.
                </h2>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="110">
                <!-- 1 -->
                <div class="es-bento group relative md:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">The visual settings do the heavy lifting first</h3>
                                <span class="es-sheet2-plan">Free</span>
                            </div>
                            <p class="hp-muted mb-4">Accent colour, typeface, an Aurora, solid, gradient or image background, the header style and whether events show as a calendar or a list are all free and all ungated. They are what write the rules above your block.</p>
                            <p class="hp-muted text-sm">Which means the sensible order is: get as far as you can with the controls, then spend your CSS on the things they do not reach.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 2 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <h3 class="hp-ink mb-4 text-xl font-bold">The preview will not show it</h3>
                            <p class="hp-muted">The preview panel beside the styling settings redraws from the colour, typeface, background and header fields. It never reads the CSS box. Save, then open your own schedule page in another tab and reload as you go.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 3 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">It travels with your backup</h3>
                                <span class="es-sheet2-plan">Free</span>
                            </div>
                            <p class="hp-muted">Your stylesheet is part of the schedule export, and it is sanitized again on the way back in. Moving a schedule between installs does not mean re-authoring it.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 4 -->
                <div class="es-bento group relative md:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <h3 class="hp-ink mb-4 text-xl font-bold">Selfhosted installs have it already</h3>
                            <p class="hp-muted mb-4">The plan check returns true for every schedule on an install that is not the hosted service, so Custom CSS is simply on. Nothing to buy, nothing to switch on.</p>
                            <p class="hp-muted text-sm">
                                The sanitizer still runs there, which is deliberate: it also catches the paste that would have broken your own page.
                                <a href="{{ marketing_url('/selfhost') }}" class="hp-link font-medium hover:underline">How selfhosting works</a>
                            </p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 5 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-2">
                                <h3 class="hp-ink text-xl font-bold">It goes into the embeds too</h3>
                                <span class="es-sheet2-plan es-sheet2-plan-pro">Pro</span>
                            </div>
                            <p class="hp-muted">The embedded calendar and the ticket widget are rendered by the same guest layout, so your sheet is inside the iframe on your own site without a second copy to maintain.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 6 -->
                <div class="es-bento group relative lg:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner hp-tile relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <h3 class="hp-ink mb-4 text-xl font-bold">What it pairs with</h3>
                            <p class="hp-muted mb-4">CSS decides how the page looks. Two other settings decide whose page it reads as: removing the Event Schedule footer line, on Pro, and serving the whole thing from your own domain, on Enterprise.</p>
                            <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                                <a href="{{ marketing_url('/features/white-label') }}" class="hp-link font-medium hover:underline">White label</a>
                                <a href="{{ marketing_url('/features/custom-domain') }}" class="hp-link font-medium hover:underline">Custom domains</a>
                                <a href="{{ route('marketing.docs.schedule_styling') }}#custom-css" class="hp-link font-medium hover:underline">The styling guide</a>
                            </div>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. The plan (fixed-dark band)                                -->
    <!-- ============================================================ -->
    <section id="plan" class="relative scroll-mt-24 px-2 py-14 sm:px-4 lg:py-20">
        <div class="hp-night noise relative mx-auto max-w-7xl overflow-hidden rounded-[2.5rem] border border-white/[0.06] px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="grid-overlay absolute inset-0 opacity-25"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-5xl">
                <div class="mx-auto mb-12 max-w-3xl text-center">
                    <h2 class="es-balance text-3xl font-black tracking-tight text-white md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                        {{ plan_price($proMonthly) }} a month, <span class="hp-lit">or selfhost it.</span>
                    </h2>
                </div>

                <div class="grid gap-6 md:grid-cols-3" data-reveal-group="100">
                    <div class="hp-tile p-6" data-reveal="panel">
                        <div class="mb-2 flex flex-wrap items-center gap-2">
                            <h3 class="hp-ink text-lg font-bold">On Free</h3>
                            <span class="es-sheet2-plan">Free</span>
                        </div>
                        <p class="hp-muted text-sm">The whole visual styling suite. Accent colour, typeface, background, header style, layout, and the schedule itself with calendar sync, followers, newsletters and unlimited free registration.</p>
                    </div>
                    <div class="hp-tile p-6" data-reveal="panel">
                        <div class="mb-2 flex flex-wrap items-center gap-2">
                            <h3 class="hp-ink text-lg font-bold">On Pro</h3>
                            <span class="es-sheet2-plan es-sheet2-plan-pro">Pro</span>
                        </div>
                        <p class="hp-muted text-sm">Custom CSS, alongside paid ticket sales, the ticket widget and the removal of our footer line. One price for all of it.</p>
                    </div>
                    <div class="hp-tile p-6" data-reveal="panel">
                        <h3 class="hp-ink mb-2 text-lg font-bold">Selfhosted</h3>
                        <p class="hp-muted text-sm">Every schedule on your install has it, because the plan check is true off the hosted service. The app is open source and the styling is not held back.</p>
                    </div>
                </div>

                <p class="hp-muted mx-auto mt-10 max-w-3xl text-center text-sm" data-reveal>
                    Being straight about the edge case: on the hosted service, a stylesheet is only rendered while the schedule is on Pro. If a plan lapses your CSS stays saved and read-only, and the page falls back to your styling settings until the plan is active again.
                </p>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. Related features                                          -->
    <!-- ============================================================ -->
    <section class="es-sheet2-hair py-20">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 class="hp-ink mb-8 text-center text-2xl font-black tracking-tight md:text-3xl" data-reveal>Related features</h2>
            <div class="space-y-3" data-reveal-group="80">
                <div data-reveal>
                    <x-feature-link-card
                        name="White Label"
                        description="Remove Event Schedule branding for a fully branded experience"
                        :url="marketing_url('/features/white-label')"
                        icon-color="blue"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Embed Calendar"
                        description="Embed your schedule on any website with an iframe"
                        :url="marketing_url('/features/embed-calendar')"
                        icon-color="sky"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
                <div data-reveal>
                    <x-feature-link-card
                        name="Event Graphics"
                        description="Generate shareable images for social media"
                        :url="marketing_url('/features/event-graphics')"
                        icon-color="orange"
                    >
                        <x-slot:icon>
                            <svg aria-hidden="true" class="w-5 h-5 text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </x-slot:icon>
                    </x-feature-link-card>
                </div>
            </div>
            <div class="mt-6 text-center">
                <a href="{{ marketing_url('/features') }}" class="hp-link inline-flex items-center font-medium hover:underline">
                    See all features
                    <svg aria-hidden="true" class="ml-1 h-4 w-4 rtl:ml-0 rtl:mr-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                    </svg>
                </a>
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 9. FAQ                                                       -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="es-sheet2-hair scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <h2 class="es-balance hp-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Frequently asked questions
                </h2>
                <p class="hp-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    What designers ask before they start writing.
                </p>
            </div>

            <div class="space-y-3" data-reveal-group="80">
                @foreach ($faqs as $faqIndex => $faq)
                    <details name="faq" class="hp-lift hp-tile group p-6 transition-all duration-200" data-reveal>
                        <summary class="hp-ink flex cursor-pointer items-start gap-3 font-semibold">
                            <span class="hp-accent es-sheet2-code flex-none font-bold" aria-hidden="true">{{ str_pad($faqIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="hp-lift-title flex-1 transition-colors">{{ $faq['q'] }}</span>
                            <svg aria-hidden="true" class="hp-lift-arrow hp-muted mt-0.5 h-5 w-5 flex-none transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                        </summary>
                        <p class="faq-answer hp-muted mt-4 leading-relaxed ps-9">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 10. Finale                                                   -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="hp-night hp-last noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>
                <div class="relative z-10">
                    {{-- The hero's seam again, closing the page: everything above this
                         line is what we write for you, and everything below it is yours. --}}
                    <div class="es-sheet2-seam es-sheet2-seam-center mb-6">
                        <span class="hp-label">your Custom CSS starts here</span>
                    </div>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Claim the name. <span class="hp-lit">Then write the sheet.</span>
                    </h2>
                    <p class="hp-muted mx-auto mb-10 max-w-2xl text-lg">
                        Publishing a schedule is free forever. Custom CSS arrives with Pro at {{ plan_price($proMonthly) }} a month, and it is included on every selfhosted install.
                    </p>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-schedule" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-sm font-semibold text-white placeholder-gray-500 focus:outline-none focus:ring-0 sm:text-base">
                            <span class="shrink-0 select-none font-mono text-sm hp-muted sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="hp-cta group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-2xl px-8 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            <span class="relative z-10 flex items-center gap-2">
                                Get started free
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="hp-muted mt-6 text-sm">No credit card required</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Desktop dot nav -->
    </div>

    <x-marketing.related-pages />

    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
