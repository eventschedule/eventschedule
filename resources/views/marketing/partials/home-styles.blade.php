{{-- The homepage's own styles. Everything is under #hp .hm-*, or .hm for an element with no class.

     THE LIGHT. --l1 to --l3 are the three colours of the light the visitor's name stands in, --f1 and
     --f2 the same light as a flat colour that carries black type: the buttons, the dates, the bright
     section of the fees. The script sets them (App\View\Marketing\HomePage::LOOKS); the first look is
     written here. A button is --f1 or white, and nothing on the page is the brand's blue.

     THE GROUND. Night on any site (.hm-night), but for the poster (.hm-field), which is pale on a light
     one. The fees stand on the light itself.

     THE SIGN. The letters are drawn twice (designs/lights/sign-font). An element with .hm-lit has its light running; without it the letters glow by
     text-shadow, which is all a browser with no WebGL gets. --}}
<style {!! nonce_attr() !!}>
    @include('designs.lights.sign-font')

    #hp .hm { --l1: {{ $home['looks'][array_key_first($home['looks'])]['lights'][0] }}; --l2: {{ $home['looks'][array_key_first($home['looks'])]['lights'][1] }}; --l3: {{ $home['looks'][array_key_first($home['looks'])]['lights'][2] }}; --f1: {{ $home['looks'][array_key_first($home['looks'])]['day'][0] }}; --f2: {{ $home['looks'][array_key_first($home['looks'])]['day'][1] }}; --night: #04060c; --edge: clamp(20px, 7.8vw, 112px); --pad: max(var(--edge), (100% - 76rem) / 2); --hm-top: 65px; font-size: 17px; line-height: 1.55; -webkit-font-smoothing: antialiased; }
    #hp .hm :is(h1, h2, h3) { font-weight: 700; }
    #hp .hm :is(.hm-sign, .hm-nm) { font-family: "Sign", var(--hp-display); }
    #hp .hm button { cursor: pointer; }

    {{-- ---- The base: the light, the sign, the button, the name box and the bar ---- --}}
    #hp .hm :focus-visible { outline: 3px solid var(--on, #fff); outline-offset: 3px; }
    #hp :is(.hm-frame, .hm-tk, .hm-cinema, .hm-bar) :focus-visible { outline-color: var(--ink, #fff); }
    #hp .hm-vh { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    {{-- button and name box --}}
    #hp .hm-btn { position: relative; display: inline-flex; align-items: center; justify-content: center; min-height: 60px; padding: 0 28px; border: 0; border-radius: 12px; background: var(--f1); color: #05070d; text-decoration: none; font-size: 19px; font-variation-settings: 'wght' 700; white-space: nowrap; cursor: pointer; transition: background .2s, box-shadow .2s; }
    #hp .hm-btn:hover { background: color-mix(in srgb, var(--f1) 78%, #fff); box-shadow: 0 0 34px -4px var(--f1); }
    #hp .hm-btn:has(:focus-visible) { outline: 3px solid var(--on, #fff); outline-offset: 3px; }
    {{-- the site header's own, on this page alone --}}
    header a[href*="/sign_up"] { background: #05070d; color: #fff; box-shadow: none; }
    header a[href*="/sign_up"]:hover { background: #2b3549; }
    .dark header a[href*="/sign_up"] { background: #fff; color: #05070d; }
    .dark header a[href*="/sign_up"]:hover { background: #c9d3e3; }
    {{-- the sign --}}
    #hp .hm-sign { font-variation-settings: 'wght' 900; font-weight: 900; text-transform: uppercase; letter-spacing: -.045em; line-height: .86; text-align: center; color: #fff; white-space: nowrap; padding-block: .24em; margin-block: -.24em; }
    #hp .hm-sign span { display: block; width: max-content; margin: 0 auto; padding: .02em .05em .02em 0; margin-block: -.02em; }
    #hp .hm-sign { text-shadow: 0 0 .06em #fff, 0 0 .3em var(--l2), 0 0 .9em var(--l1); }
    #hp .hm-lit .hm-sign { text-shadow: none; color: transparent; background: radial-gradient(circle at var(--sx, 50%) var(--sy, 50%), #fff 0, #fff 45%, color-mix(in srgb, var(--l2) 13%, #fff) 100%); -webkit-background-clip: text; background-clip: text; }
    {{-- a new look opens from the swatch that was pressed (homepage.js, relight()) --}}
    html.hm-relight::view-transition-old(root),
    html.hm-relight::view-transition-new(root) { animation: none; mix-blend-mode: normal; }
    #hp .hm-w { padding-inline: var(--pad); }
    #hp .hm-field { --on: #05070d; --on2: #3d485c; --rule: #c3ccda; --edge2: #69758a; background: #f4f6fb; color: var(--on); }
    #hp .hm-night, .dark #hp .hm-field { --on: #fff; --on2: #c9d3e3; --rule: #3a465d; --edge2: #5d6b83; background: var(--night); color: #fff; }
    #hp .hm h2 { font-size: clamp(36px, 4vw, 56px); line-height: 1.05; letter-spacing: -.035em; font-variation-settings: 'wght' 800; text-wrap: balance; }
    #hp .hm-nm { font-weight: 900; font-variation-settings: 'wght' 900; text-transform: uppercase; letter-spacing: -.045em; line-height: .86; white-space: nowrap; }
    #hp .hm-nm b { display: block; width: max-content; font-weight: 900; font-variation-settings: 'wght' 900; }
    #hp .hm-tl { min-height: 44px; display: inline-flex; align-items: center; gap: 10px; border: 0; background: none; padding: 0; cursor: pointer; color: inherit; font-variation-settings: 'wght' 750; text-decoration: underline; text-underline-offset: 4px; }
    #hp .hm-nb { display: flex; gap: 10px; }
    #hp .hm-nb input { flex: 1; min-width: 0; height: 60px; border-radius: 12px; border: 2px solid #8896ad; background: #0b0f19; color: #fff; padding: 0 20px; font-size: 19px; font-variation-settings: 'wght' 600; outline-offset: 2px; caret-color: var(--f1); }
    #hp .hm-nb input::placeholder { color: #a9b5c8; opacity: 1; font-variation-settings: 'wght' 400; }
    #hp .hm-nb input:focus { border-color: #fff; outline: 4px solid color-mix(in srgb, var(--f1) 55%, transparent); }
    #hp .hm-under { display: flex; align-items: center; justify-content: space-between; gap: 4px 16px; font-size: 16px; color: #b3bfd1; min-width: 0; }
    #hp .hm-under>span { min-width: 0; overflow-wrap: anywhere; }
    #hp .hm-under b { color: #fff; font-variation-settings: 'wght' 700; }
    #hp .hm-lamps { display: flex; }
    #hp .hm-lamp { width: 44px; height: 44px; border: 0; background: none; padding: 0; display: grid; place-items: center; cursor: pointer; border-radius: 50%; }
    #hp .hm-lamp i { width: 22px; height: 22px; border-radius: 50%; background: var(--a); transition: transform .25s, box-shadow .25s; }
    #hp .hm-lamp:hover i { transform: scale(1.18); }
    #hp .hm-lamp[aria-pressed=true] i { box-shadow: 0 0 0 3px var(--night), 0 0 0 6px #fff; }
    #hp .hm canvas.hm-gl { display: none; position: absolute; inset: 0; width: 100%; height: 100%; }
    #hp .hm-sign i { font-style: normal; }
    #hp .hm-lit .hm-sign i { color: #fff; }
    #hp .hm-lit canvas.hm-gl { display: block; }
    {{-- the bar: name, light, button. Script hides it whenever it would be in the way. --}}
    #hp .hm-bar { position: fixed; z-index: 30; right: 100px; bottom: 20px; transform: translateY(160%); visibility: hidden; display: flex; align-items: center; gap: 14px; padding: 7px 7px 7px 20px; border-radius: 18px; background: #161c2a; color: #fff; border: 1px solid #3a465d; box-shadow: 0 20px 44px -14px rgba(4, 8, 20, .8); transition: transform .3s, visibility 0s .3s; }
    #hp .hm-bar.hm-on { transform: none; visibility: visible; transition: transform .45s cubic-bezier(.2, .9, .25, 1.1); }
    #hp .hm-bar>b { max-width: 190px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; letter-spacing: -.02em; font-variation-settings: 'wght' 800; }
    #hp .hm-bar .hm-btn { min-height: 46px; font-size: 16px; padding: 0 18px; border-radius: 12px; }
    #hp .hm-cy { width: 46px; height: 46px; border: 0; background: none; display: grid; place-items: center; cursor: pointer; margin-inline: -8px; }
    #hp .hm-cy i { width: 24px; height: 24px; border-radius: 50%; background: var(--f1); }
    @@media (max-width: 760px) {
        #hp .hm-nb { flex-direction: column; }
        #hp .hm-nb input,
        #hp .hm-nb .hm-btn { height: 58px; min-height: 58px; flex: none; width: 100%; }
        #hp .hm-bar { left: 0; right: 0; bottom: 0; border-radius: 0; border-width: 1px 0 0; padding: 8px 12px 8px 18px; transform: translateY(110%); }
        #hp .hm-bar>b { flex: 1; max-width: none; }
        #hp .hm-bar .hm-btn { min-height: 50px; }
    }

    {{-- ---- 1. The headline and the box ---- --}}
    #hp .hm-hero { position: relative; padding-block: clamp(32px, 4.2vw, 60px) clamp(22px, 2.6vw, 36px); }
    #hp .hm-foh { position: relative; z-index: 1; display: grid; grid-template-columns: minmax(0, 1.16fr) minmax(0, 1fr); gap: 32px clamp(32px, 4.4vw, 64px); align-items: center; padding-inline: var(--pad); }
    #hp .hm-claim { min-width: 0; }
    #hp .hm h1 { font-size: clamp(38px, 4.2vw, 62px); line-height: 1.02; letter-spacing: -.04em; font-variation-settings: 'wght' 800; }
    #hp .hm h1 span { display: block; }
    #hp .hm h1 .hm-free { margin-bottom: 14px; font-size: 18px; line-height: 1.4; letter-spacing: 0; font-variation-settings: 'wght' 600; color: var(--f1); }
    #hp .hm-lead p { font-size: 20px; line-height: 1.5; color: #c9d3e3; margin-top: 22px; max-width: 32em; text-wrap: pretty; }
    #hp .hm-claim label { display: block; font-variation-settings: 'wght' 700; margin-bottom: 10px; }
    #hp .hm-claim .hm-under { flex-wrap: wrap; margin-top: 14px; }
    #hp .hm-claim .hm-lamps { margin-right: -11px; }
    {{-- the flyer: the second way in, and it looks like the second --}}
    #hp .hm-claim .hm-drop { position: relative; display: flex; align-items: center; gap: 18px; margin: 14px 0 0; padding: 14px 18px; border: 2px dashed #5d6b83; border-radius: 12px; line-height: 1.5; cursor: pointer; transition: border-color .2s, background .2s; }
    #hp .hm-drop:hover { border-color: #8896ad; background: rgba(136, 150, 173, .1); }
    #hp .hm-drop:has(:focus-visible) { outline: 3px solid #fff; outline-offset: 3px; }
    #hp .hm-drop-art { flex: none; width: 44px; height: 58px; display: grid; place-items: center; border-radius: 4px; background: var(--f1); color: #05070d; transform: rotate(-5deg); transition: transform .25s; }
    #hp .hm-drop:hover .hm-drop-art { transform: rotate(3deg) translateY(-2px); }
    #hp .hm-drop-art svg { width: 22px; height: 22px; }
    #hp .hm-drop-say { flex: 1; min-width: 0; }
    #hp .hm-drop-say > * { display: block; }
    #hp .hm-drop-say span { font-size: 16px; font-variation-settings: 'wght' 400; color: #b3bfd1; }
    #hp .hm-drop-say strong { margin-top: 4px; font-size: 16px; }
    #hp .hm-drop-pick { flex: none; font-size: 16px; text-decoration: underline; text-underline-offset: 4px; }
    @@media (max-width: 940px) {
        #hp .hm-foh { grid-template-columns: minmax(0, 1fr); }
    }
    @@media (max-width: 760px) {
        {{-- while a name is typed, the sign it lights stands right under the box, clear of the keyboard --}}
        #hp .is-naming :is(.hm-lead, .hm-foh .hm-drop),
        #hp .hm:has(#hm-name:focus) :is(.hm-foh .hm-under, .hm-top) { display: none; }
        #hp .is-naming .hm-hero { padding-block: 14px 6px; }
        #hp .is-naming .hm-foh .hm-nb { flex-direction: row; }
        #hp .is-naming .hm-foh .hm-nb input { flex: 1; width: auto; }
        #hp .is-naming .hm-foh .hm-nb .hm-btn { width: auto; padding: 0 16px; font-size: 17px; }
        {{-- a first visit's cookie question waits until the page is moved (home-hero-picker) --}}
        html.hm-first-look [data-cookie-consent] { display: none; }
        #hp .hm h1 { font-size: clamp(28px, 8.4vw, 36px); }
        #hp .hm h1 .hm-free { margin-bottom: 8px; font-size: 16px; }
        #hp .hm-hero { padding-block: 22px 8px; }
        #hp .hm-foh { gap: 20px; }
        #hp .hm-lead p { font-size: 18px; margin-top: 10px; }
        #hp .hm-claim .hm-lamps { margin-inline: -11px; }
        #hp .hm-drop-pick,
        #hp .hm-drop-say > span { display: none; }
        #hp .hm-claim .hm-drop { gap: 14px; margin-top: 8px; padding: 8px 14px; }
        #hp .hm-drop-art { width: 28px; height: 36px; }
    }

    {{-- a flyer held over the page: the whole window is the box --}}
    #hp .hm-over { position: fixed; z-index: 90; inset: 0; display: grid; place-items: center; background: var(--f1); color: #05070d; pointer-events: none; }
    #hp .hm-over::before { content: ""; position: absolute; inset: clamp(14px, 2vw, 26px); border: 5px dashed #05070d; border-radius: 28px; }
    #hp .hm-over b { font-family: "Sign", var(--hp-display); font-size: min(21vw, 38vh); line-height: .86; letter-spacing: -.05em; text-transform: uppercase; font-variation-settings: 'wght' 900; }
    @@media (scripting: none) {
        #hp :is(.hm-drop, .hm-acts .hm-btn) { display: none !important; }
    }

    @include('marketing.partials.home-preview-styles')
    @include('marketing.partials.home-skin-styles')

    {{-- ---- 3. Real events: flyers whole, all --H high and as wide as they are ---- --}}
    #hp .hm-street { --H: 340px; background: #0d121e; padding-block: clamp(56px, 6.6vw, 96px) clamp(48px, 6vw, 88px); }
    #hp .hm-st-hd { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 32px; margin-bottom: clamp(24px, 3.3vw, 48px); }
    #hp .hm-st-hd p { font-size: 18px; color: #c9d3e3; }
    #hp .hm-st-hd a { display: inline; min-height: 0; color: #fff; }
    #hp .hm-st-stage { display: flex; gap: 40px; }
    #hp .hm-st-run { flex: 1; min-width: 0; display: flex; gap: 40px; list-style: none; overflow-x: auto; overscroll-behavior-x: contain; scrollbar-width: none; margin: -8px; padding: 8px; -webkit-mask: linear-gradient(to left, transparent, #000 56px); mask: linear-gradient(to left, transparent, #000 56px); }
    #hp .hm-st-run.is-on-its-way { -webkit-mask: linear-gradient(to left, transparent, #000 56px, #000 calc(100% - 56px), transparent); mask: linear-gradient(to left, transparent, #000 56px, #000 calc(100% - 56px), transparent); }
    #hp .hm-st-run.is-end { -webkit-mask: linear-gradient(to right, transparent, #000 56px); mask: linear-gradient(to right, transparent, #000 56px); }
    #hp .hm-st-run.is-whole { -webkit-mask: none; mask: none; }
    #hp .hm-st-run::-webkit-scrollbar { display: none; }
    #hp .hm-st-one { position: relative; flex: none; width: max(190px, calc(var(--H) * var(--r))); }
    {{-- a platform admin's pills (home-discovery-pills), one under the other --}}
    #hp .hm-st-one > div { flex-direction: column; align-items: flex-end; }
    #hp .hp-pill-schedule { background: rgb(255 255 255 / 0.92); color: #05070d; }
    #hp .hm-st-one[hidden] { display: none; }
    #hp :is(.hm-st-one a, .hm-st-mine) { display: block; color: inherit; text-decoration: none; }
    #hp .hm-st-one img { display: block; width: auto; max-width: none; height: var(--H); aspect-ratio: var(--r); border-radius: 6px; background: #161c2a; transition: box-shadow .2s; }
    #hp .hm-st-one a:hover img { box-shadow: 0 0 0 3px #fff; }
    #hp .hm-st-when { display: block; margin-top: 18px; font-size: 16px; line-height: 1.5; font-variation-settings: 'wght' 700; color: var(--f1); }
    #hp :is(.hm-st-one, .hm-st-say) strong { margin-top: 4px; font-size: 18px; line-height: 1.3; font-variation-settings: 'wght' 750; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
    #hp .hm-st-one small { display: block; margin-top: 4px; font-size: 16px; line-height: 1.5; color: #b3bfd1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    {{-- theirs --}}
    #hp .hm-st-mine { flex: none; width: 241px; }
    #hp .hm-st-card { display: block; height: var(--H); padding: 20px; border-radius: 6px; background: var(--f1); overflow: hidden; transition: box-shadow .2s; }
    #hp .hm-st-mine:hover .hm-st-card { box-shadow: 0 0 0 3px #fff; }
    #hp .hm-st-card .hm-hold { height: 100%; display: flex; align-items: center; justify-content: center; }
    #hp .hm-st-card .hm-nm { font-size: 68px; text-align: center; color: #05070d; }
    #hp .hm-st-card .hm-nm b { margin-inline: auto; }
    #hp .hm-st-card img { display: none; }
    #hp .is-own .hm-st-card { padding: 0; background: var(--night); }
    #hp .is-own .hm-st-card .hm-hold { display: none; }
    #hp .is-own .hm-st-card img { display: block; width: 100%; height: 100%; object-fit: contain; }
    #hp .hm-st-mine .hm-tl { min-height: 32px; font-size: 16px; }
    #hp .hm-st-go { display: flex; gap: 8px; margin-top: 24px; }
    #hp .hm-st-go button { width: 48px; height: 48px; display: grid; place-items: center; border-radius: 50%; border: 2px solid #8896ad; background: none; color: #fff; transition: background .15s, opacity .2s; }
    #hp .hm-st-go button:hover { background: #1b2436; }
    #hp .hm-st-go button[aria-disabled=true] { opacity: .35; cursor: default; }
    #hp .hm-st-go svg { width: 20px; height: 20px; }
    @@media (max-width: 760px) {
        {{-- Every flyer of the row is one swipe away, and theirs stands under it, on the screen. --}}
        #hp .hm-street { --H: 280px; }
        #hp .hm-st-stage { flex-direction: column; gap: 32px; }
        #hp .hm-st-run { gap: 24px; margin: -8px calc(-1 * var(--pad)); padding: 8px var(--pad); }
        #hp .hm-st-run.hm-st-run { -webkit-mask: none; mask: none; }
        #hp .hm-st-one { width: max(170px, calc(var(--H) * var(--r))); }
        #hp .hm-st-mine { width: auto; display: flex; align-items: center; gap: 24px; }
        #hp .hm-st-card { flex: none; width: 128px; height: 172px; padding: 10px; }
        #hp .hm-st-card .hm-nm { font-size: 36px; }
        #hp .hm-st-say .hm-st-when { margin-top: 0; }
        #hp .hm-st-go { display: none; }
    }

    {{-- ---- 4. The poster reads itself ---- --}}
    #hp .hm-poster { padding-block: clamp(56px, 9vw, 128px); }
    {{-- two sentences, two lines --}}
    #hp .hm-poster h2 span { display: block; }
    #hp .hm-read { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: clamp(36px, 5vw, 72px); align-items: center; position: relative; }
    #hp .hm-flyer { container-type: inline-size; position: relative; width: min(100%, 470px, 62vh); margin-inline: auto; aspect-ratio: 3/4; transform: rotate(-2.4deg); border-radius: 8px; overflow: hidden; color: #fff; background: #0a0c12; box-shadow: 0 0 0 1px #2b3549, 0 30px 80px -10px rgba(4, 8, 20, .8); }
    #hp .hm-flyer img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    #hp .hm-flyer>span { position: absolute; left: 7cqw; }
    #hp .hm-flyer .hm-t { top: 5cqw; font-size: 33cqw; line-height: .8; letter-spacing: -.065em; font-variation-settings: 'wght' 900; }
    #hp .hm-flyer .hm-s { bottom: 6.5cqw; font-size: 7.4cqw; line-height: 1.16; letter-spacing: -.02em; font-variation-settings: 'wght' 800; }
    #hp .hm-flyer .hm-s [data-hm-word] { display: block; width: max-content; max-width: 82cqw; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #hp .hm-flyer .hm-sh { inset: 55% 0 0; background: linear-gradient(transparent, rgba(4, 6, 12, .86)); }
    #hp .hm-flyer>i { position: absolute; inset: 0 0 auto; height: 24%; background: linear-gradient(transparent, color-mix(in srgb, var(--f1) 70%, transparent)); border-bottom: 3px solid #fff; opacity: 0; }
    #hp .hm [data-hm-word] { border-radius: .12em; transition: box-shadow .2s, background .2s; }
    #hp .hm-hot { outline: 3px solid #fff; outline-offset: .07em; }
    #hp .hm-got { margin: clamp(22px, 2.6vw, 36px) 0 clamp(20px, 2.4vw, 32px); }
    #hp .hm-got div { display: grid; grid-template-columns: 84px minmax(0, 1fr); gap: 16px; align-items: baseline; border-top: 1px solid var(--rule); padding: 12px 0; }
    #hp .hm-got dt { color: var(--on2); font-size: 16px; }
    #hp .hm-got dd { font-size: clamp(28px, 2.9vw, 40px); line-height: 1.2; letter-spacing: -.03em; font-variation-settings: 'wght' 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #hp .hm-read.is-reading .hm-got dd:not(.hm-in) { opacity: .25; }
    #hp .hm-got dd { transition: opacity .15s; }
    #hp .hm-chip { position: absolute; z-index: 3; left: 0; top: 0; white-space: nowrap; letter-spacing: -.03em; line-height: 1.2; font-variation-settings: 'wght' 800; transform-origin: 0 0; pointer-events: none; background: #fff; color: #05070d; border-radius: .14em; box-shadow: 0 12px 30px -8px rgba(4, 8, 20, .7), 0 0 0 .1em #fff; }
    #hp .hm-also { font-size: 19px; line-height: 1.5; color: var(--on2); text-wrap: pretty; }
    #hp .hm-also b { color: var(--on); font-variation-settings: 'wght' 700; }
    #hp .hm-acts { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 24px; margin-top: 28px; font-size: 17px; }
    #hp .hm-acts .hm-btn { min-height: 56px; padding: 0 26px; font-size: 18px; }
    #hp .hm-trouble { display: block; margin-top: 12px; }
    @@media (max-width: 760px) {
        #hp .hm-read { grid-template-columns: minmax(0, 1fr); gap: 22px; }
        #hp .hm-read h2 { order: -1; }
        #hp .hm-read .hm-txt { display: contents; }
        {{-- small enough that its words land in fields that are on the same screen --}}
        #hp .hm-flyer { width: 56%; }
        #hp .hm-got { margin: 0; }
        #hp .hm-got div { padding: 8px 0; }
        #hp .hm-acts { margin-top: 0; }
        #hp .hm-trouble { margin-top: -10px; }
    }

    {{-- ---- 5. The fees: the one section in the full light ---- --}}
    #hp .hm-room { --on: #05070d; background: var(--f1); color: #05070d; padding-bottom: clamp(56px, 6.6vw, 96px); }
    {{-- The photograph is printed in the light; the script perforates the same print (homepage/room.js). --}}
    #hp .hm-sheet { position: relative; height: clamp(180px, 25vw, 380px); overflow: hidden; background: var(--f1); }
    #hp .hm-sheet img { display: block; width: 100%; height: 100%; object-fit: cover; object-position: 50% 62%; filter: grayscale(1) contrast(1.25) brightness(1.35); mix-blend-mode: multiply; }
    #hp .hm-sheet canvas { position: absolute; inset: 0; width: 100%; height: 100%; }
    #hp .hm-sheet.is-cut { background: #05070d; }
    #hp .hm-sheet.is-cut img { visibility: hidden; }
    #hp .hm-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 40px clamp(36px, 5vw, 72px); padding-top: clamp(44px, 5vw, 72px); }
    #hp .hm-room h2 { font-size: clamp(36px, 4.2vw, 60px); line-height: 1.02; font-variation-settings: 'wght' 900; text-wrap: wrap; }
    #hp .hm-room h2 > span { display: block; text-wrap: balance; }
    #hp .hm-sum-up { margin: 20px 0 32px; font-size: 20px; line-height: 1.5; font-variant-numeric: tabular-nums; text-wrap: pretty; }
    #hp .hm-room b { font-variation-settings: 'wght' 750; }
    #hp .hm-two label { display: flex; justify-content: space-between; margin-top: 8px; font-size: 18px; font-variation-settings: 'wght' 700; font-variant-numeric: tabular-nums; }
    #hp .hm-two input { display: block; width: 100%; height: 44px; margin: 0; accent-color: #05070d; color-scheme: light; cursor: pointer; }
    #hp .hm-two input::-moz-range-thumb { border: 0; background: #05070d; }
    #hp .hm-room table { width: 100%; border-collapse: collapse; text-align: left; font-variant-numeric: tabular-nums; }
    #hp .hm-room tr + tr, #hp .hm-room tbody { border-top: 2px solid color-mix(in srgb, #05070d 32%, var(--f1)); }
    #hp .hm-room thead th { padding-bottom: 12px; font-size: 16px; font-variation-settings: 'wght' 500; }
    #hp .hm-room tbody th { width: 72%; padding: 16px 0; font-size: 18px; font-variation-settings: 'wght' 700; }
    #hp .hm-room th i { display: block; width: calc(var(--w) * .94); height: 14px; margin-top: 8px; background: #05070d; }
    #hp .hm-room .is-ours i { background: #fff; }
    #hp .hm-room thead th:last-child, #hp .hm-room td { text-align: right; }
    #hp .hm-room td { padding: 16px 0; vertical-align: bottom; font-size: 30px; line-height: 1; letter-spacing: -.02em; font-variation-settings: 'wght' 800; }
    #hp .hm-room .is-ours td { font-size: 44px; line-height: .8; font-variation-settings: 'wght' 900; }
    #hp .hm-fine { margin-top: 16px; font-size: 15px; line-height: 1.5; }
    #hp .hm-fine a { white-space: nowrap; color: inherit; font-variation-settings: 'wght' 700; text-decoration: underline; text-underline-offset: 3px; }
    #hp .hm-room .hm-true { --on2: #05070d; margin-top: clamp(44px, 5vw, 72px); }
    @@media (max-width: 760px) {
        #hp .hm-two { grid-template-columns: minmax(0, 1fr); }
        #hp .hm-room h2 { font-size: clamp(28px, 8.4vw, 36px); }
    }

    {{-- ---- 6. Prices and questions ---- --}}
    #hp .hm-cost { position: relative; padding-block: clamp(64px, 9vw, 128px) clamp(56px, 7vw, 112px); }
    #hp .hm-sum { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 56px clamp(40px, 5vw, 72px); align-items: end; }
    #hp .hm-lum { display: block; color: #fff; font-variation-settings: 'wght' 900; letter-spacing: -.075em; line-height: .84; font-variant-numeric: lining-nums; }
    #hp .hm-sum .hm-free .hm-lum { margin-inline-start: -.03em; font-size: clamp(190px, 25vw, 350px); text-shadow: 0 0 60px var(--f1); }
    #hp .hm-sum h3 { text-wrap: balance; font-size: 26px; line-height: 1.15; letter-spacing: -.02em; font-variation-settings: 'wght' 800; }
    #hp .hm-sum p { margin-top: 10px; font-size: 17px; line-height: 1.5; color: #c9d3e3; text-wrap: pretty; max-width: 31em; }
    #hp .hm-sum .hm-free h3 { margin-top: 32px; font-size: clamp(28px, 2.6vw, 36px); letter-spacing: -.03em; }
    #hp .hm-sum .hm-free p { font-size: 18px; margin-top: 14px; }
    #hp .hm-sum .hm-btn { margin-top: 28px; }
    #hp .hm-sum .hm-more>div { display: grid; grid-template-columns: 156px minmax(0, 1fr); gap: 12px 28px; padding-bottom: 36px; }
    #hp .hm-sum .hm-more>div + div { padding-top: 36px; border-top: 1px solid var(--rule); }
    #hp .hm-sum .hm-more .hm-lum { font-size: 104px; }
    #hp .hm-sum .hm-more .hm-tl { color: #fff; font-size: 18px; }
    #hp .hm-faq { display: grid; grid-template-columns: 1fr 1fr; gap: 0 clamp(32px, 5vw, 72px); margin-top: clamp(56px, 7.6vw, 112px); align-items: start; }
    #hp .hm-faq details { border-top: 1px solid var(--rule); }
    #hp .hm-faq summary { list-style: none; cursor: pointer; min-height: 62px; padding: 12px 0; display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 19px; line-height: 1.3; font-variation-settings: 'wght' 750; }
    #hp .hm-faq summary::-webkit-details-marker { display: none; }
    #hp .hm-faq summary::after { content: "+"; font-size: 28px; line-height: 1; font-variation-settings: 'wght' 400; }
    #hp .hm-faq [open] summary::after { content: "\2212"; }
    #hp .hm-faq details p { padding: 0 40px 24px 0; font-size: 18px; color: #c9d3e3; }
    @@media (max-width: 900px) {
        #hp .hm-sum,
        #hp .hm-faq { grid-template-columns: minmax(0, 1fr); }
    }
    @@media (max-width: 760px) {
        #hp .hm-sum .hm-free .hm-lum { font-size: 52vw; }
        #hp .hm-sum .hm-free .hm-btn { width: 100%; }
        #hp .hm-sum .hm-more>div { grid-template-columns: minmax(0, 1fr); gap: 16px; }
    }

    {{-- ---- 7. Leave the lights on ---- --}}
    #hp .hm-close { padding: clamp(72px, 10vw, 150px) 0 clamp(80px, 11vw, 164px); border-top: 1px solid var(--rule); }
    #hp .hm-close .hm-claim { width: min(640px, 100% - 40px); margin-inline: auto; }
    #hp .hm-close h2 { font-size: clamp(44px, 6.4vw, 92px); line-height: .98; letter-spacing: -.045em; font-variation-settings: 'wght' 900; text-align: center; margin: 0 -100px 36px; }
    @@media (max-width: 900px) {
        #hp .hm-close h2 { margin-inline: 0; }
    }

    {{-- ---- The film ---- --}}
    #hp .hm-film { padding-block: clamp(44px, 4.4vw, 68px) 0; }
    #hp .hm-film-hd { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 32px; margin-bottom: clamp(18px, 1.8vw, 26px); }
    #hp .hm-film-hd p { font-size: 18px; color: #c9d3e3; }
    #hp .hm-reel { position: relative; aspect-ratio: 16/9; border-radius: 18px; overflow: hidden; background: #05070d; box-shadow: 0 0 0 1px #2b3549, 0 0 110px -30px var(--f1); }
    #hp .hm-reel :is(img, video) { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    #hp .hm-reel video { opacity: 0; transition: opacity .3s; }
    #hp .hm-reel.is-playing video { opacity: 1; }
    #hp .hm-reel a { position: absolute; inset: 0; display: flex; align-items: flex-end; justify-content: center; padding: clamp(12px, 2.4vw, 32px); border-radius: inherit; text-decoration: none; }
    #hp .hm-reel a:focus-visible { outline-offset: -6px; }
    #hp .hm-reel a span { display: inline-flex; align-items: center; gap: 10px; min-height: 56px; padding: 0 26px 0 18px; border-radius: 12px; background: #fff; color: #05070d; font-size: 18px; font-variation-settings: 'wght' 700; box-shadow: 0 14px 40px -8px rgba(0, 0, 0, .8); transition: background .2s; }
    #hp .hm-reel a:hover span { background: var(--f1); }
    #hp .hm-reel a svg { width: 26px; height: 26px; }
    #hp .hm-reel button { position: absolute; top: 14px; inset-inline-end: 14px; width: 44px; height: 44px; display: grid; place-items: center; border: 0; border-radius: 12px; background: rgba(5, 7, 13, .72); color: #fff; }
    #hp .hm-reel button[hidden] { display: none; }
    #hp .hm-reel button:hover { background: #2b3549; }
    #hp .hm-reel button svg { width: 20px; height: 20px; }
    #hp .hm-reel button:not(.is-held) .is-go,
    #hp .hm-reel button.is-held .is-hold { display: none; }
    @@media (max-width: 760px) {
        {{-- on a phone the picture is small, so its button stands under it --}}
        #hp .hm-film { padding-bottom: 72px; }
        #hp .hm-reel { overflow: visible; }
        #hp .hm-reel :is(img, video) { border-radius: 14px; }
        #hp .hm-reel a { padding: 0; }
        #hp .hm-reel a span { width: 100%; justify-content: center; transform: translateY(calc(100% + 12px)); box-shadow: none; }
        #hp .hm-reel button { top: 8px; inset-inline-end: 8px; }
    }

    {{-- ---- What it does ---- --}}
    #hp .hm-bill { padding-block: clamp(64px, 9vw, 128px); }
    #hp .hm-bill h2 { margin-bottom: clamp(32px, 4.4vw, 64px); }
    #hp .hm-act { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: 24px clamp(32px, 4.4vw, 64px); padding-block: clamp(32px, 3.6vw, 52px); border-top: 1px solid var(--rule); }
    #hp .hm-act h3 { font-size: clamp(56px, 7.4vw, 108px); line-height: .84; letter-spacing: -.06em; font-variation-settings: 'wght' 900; color: var(--f1); }
    #hp .hm-act ul { list-style: none; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 32px clamp(24px, 3vw, 44px); }
    #hp .hm-act h4 { font-size: 22px; line-height: 1.25; letter-spacing: -.02em; font-variation-settings: 'wght' 800; }
    #hp .hm-act h4 a { color: #fff; text-decoration: underline; text-decoration-color: #5d6b83; text-decoration-thickness: 1px; text-underline-offset: 5px; }
    #hp .hm-act h4 a:hover { text-decoration-color: var(--f1); text-decoration-thickness: 2px; }
    #hp .hm-act h4 small { margin-inline-start: 6px; font-size: 15px; letter-spacing: 0; font-variation-settings: 'wght' 600; color: var(--f1); white-space: nowrap; }
    #hp .hm-act p { margin-top: 8px; font-size: 17px; line-height: 1.5; color: #c9d3e3; text-wrap: pretty; }
    #hp .hm-also-on { padding-top: clamp(32px, 3.6vw, 52px); border-top: 1px solid var(--rule); text-align: center; }
    #hp .hm-also-on h3 { font-size: 20px; font-variation-settings: 'wght' 700; }
    #hp .hm-also-on ul { list-style: none; display: flex; flex-wrap: wrap; justify-content: center; align-items: baseline; gap: 0 .5em; margin: clamp(16px, 2vw, 28px) auto; font-size: clamp(22px, 2.5vw, 36px); line-height: 1.24; letter-spacing: -.035em; text-transform: uppercase; }
    #hp .hm-also-on li { font-variation-settings: 'wght' 900; }
    #hp .hm-also-on li:nth-child(-n+2) { font-size: 1.7em; line-height: 1.06; }
    #hp .hm-also-on li a { display: block; padding-block: 2px; color: #fff; text-decoration: none; }
    #hp .hm-also-on li:nth-child(even) a { color: var(--f1); }
    #hp .hm-also-on li a:hover { text-decoration: underline; text-decoration-thickness: .08em; text-underline-offset: .14em; }
    #hp .hm-also-on p { color: #c9d3e3; }
    #hp .hm-also-on p a { display: inline; color: #fff; }
    @@media (max-width: 900px) {
        #hp .hm-act { grid-template-columns: minmax(0, 1fr); }
    }
    @@media (max-width: 760px) {
        #hp .hm-act ul { grid-template-columns: minmax(0, 1fr); gap: 22px; }
        #hp .hm-also-on ul { font-size: 24px; gap: 0 .42em; line-height: 1.35; }
        #hp .hm-also-on li:nth-child(-n+2) { font-size: min(1.35em, 7.6vw); line-height: 1.25; }
    }

    {{-- ---- The tour, in a window of its own ---- --}}
    #hp .hm-cinema { width: min(1100px, calc(100vw - 32px)); max-width: none; margin: auto; padding: 0; border: 0; border-radius: 16px; background: #04060c; color: #fff; overflow: hidden; }
    #hp .hm-cinema::backdrop { background: rgba(4, 6, 12, .86); }
    #hp .hm-cinema > div { aspect-ratio: 16/9; max-height: calc(100svh - 110px); width: 100%; }
    #hp .hm-cinema iframe { display: block; width: 100%; height: 100%; border: 0; }
    #hp .hm-cinema form { display: flex; justify-content: flex-end; padding: 6px 20px; }

    {{-- ---- What organizers say (home-quotes) ---- --}}
    #hp .hm-quotes-sec { --hp-ink: #fff; --hp-ink-2: #d3dbe9; --hp-ink-3: #b6c0d2; --hp-line: rgba(255, 255, 255, .22); --hp-blue: #fff; --hp-bg-2: rgba(255, 255, 255, .07); --hp-card-shadow: none; padding-block: clamp(56px, 6vw, 92px) clamp(36px, 4vw, 60px); }
    .hp-quotes { display: grid; gap: 1rem; margin-top: clamp(2rem, 4vw, 3rem); }
    .hp-quotes.is-1 { max-width: 54rem; }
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
    .hp-quotes.is-1 .hp-quote { padding: 0; border: 0; background: none; }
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
    .hp-quotes.is-1 .hp-quote figcaption { justify-content: flex-start; }
    .hp-quote figcaption img,
    .hp-quote-initial { flex: none; width: 3rem; height: 3rem; border-radius: 999px; object-fit: cover; }
    .hp-quote-initial { display: grid; place-items: center; background: var(--f1, #22d3ee); font-weight: 700; color: #05070d; }
    .hp-quote-who { display: flex; flex-direction: column; min-width: 0; text-align: start; }
    .hp-quote-who b { font-weight: 700; color: var(--hp-ink); overflow-wrap: anywhere; }
    .hp-quote-who i { font-style: normal; font-size: 0.88rem; color: var(--hp-ink-3); overflow-wrap: anywhere; }
    .hp-quote figcaption .hp-more { flex-basis: 100%; font-size: 0.95rem; }
    .hp-quotes.is-1 .hp-quote figcaption .hp-more { flex-basis: auto; }

    {{-- ---- Everything else at the foot of the screen stands on a phone's bar while it is up ---- --}}
    html.hm-dock-on [data-cookie-consent] { bottom: calc(var(--hm-dock-h, 4.5rem) + 0.75rem); }
    @@media (max-width: 760px) {
        html.hm-dock-on .es-head-start { display: none !important; }
    }
    @@media (prefers-reduced-motion: reduce) {
        #hp .hm *,
        #hp .hm *::before,
        #hp .hm *::after { transition: none !important; }
    }
</style>
