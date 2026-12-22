{{-- The homepage's own styles. Everything is under #hp .hm-*, or .hm for an element with no class.

     THE LIGHT. --l1 to --l3 are the three colours of the light the visitor's name stands in, --f1 and
     --f2 the same light by day, on a bright section. The script sets them (App\View\Marketing\
     HomePage::LOOKS); the first look is written here. Text is never one of them: it is white on the
     dark sections and --on, near black or white, on the bright ones.

     THE SIGN. The letters are drawn twice (designs/lights/sign-font). An element with .hm-lit has its light running; without it the letters glow by
     text-shadow, which is all a browser with no WebGL gets. --}}
<style {!! nonce_attr() !!}>
    @include('designs.lights.sign-font')

    #hp .hm { --l1: {{ $home['looks'][array_key_first($home['looks'])]['lights'][0] }}; --l2: {{ $home['looks'][array_key_first($home['looks'])]['lights'][1] }}; --l3: {{ $home['looks'][array_key_first($home['looks'])]['lights'][2] }}; --f1: {{ $home['looks'][array_key_first($home['looks'])]['day'][0] }}; --f2: {{ $home['looks'][array_key_first($home['looks'])]['day'][1] }}; --night: #04060c; --edge: clamp(20px, 7.8vw, 112px); --pad: max(var(--edge), (100% - 76rem) / 2); --hm-top: 65px; font-size: 17px; line-height: 1.55; -webkit-font-smoothing: antialiased; }
    #hp .hm :is(h1, h2, h3) { font-weight: 700; }
    #hp .hm :is(.hm-sign, .hm-nm) { font-family: "Sign", var(--hp-display); }
    #hp .hm button { cursor: pointer; }
    #hp .hm-night .hm-fine a { text-decoration: underline; text-underline-offset: 3px; }

    {{-- ---- The base: the light, the sign, the button, the name box and the bar ---- --}}
    #hp .hm :focus-visible { outline: 3px solid #4e81fa; outline-offset: 3px; }
    {{-- the bright sections: the brand's blue is 1.5 to 2.6:1 on them --}}
    #hp .hm-field :focus-visible { outline-color: var(--on); }
    #hp .hm-field :is(.hm-tk, .hm-cinema) :focus-visible { outline-color: #fff; }
    #hp .hm-field .hm-frame :focus-visible { outline-color: var(--ink); }
    #hp .hm-vh { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    {{-- button and name box --}}
    #hp .hm-btn { display: inline-flex; align-items: center; justify-content: center; gap: 12px; min-height: 60px; padding: 0 28px; border-radius: 16px; background: #2f66ea; color: #fff; text-decoration: none; font-size: 18px; font-variation-settings: 'wght' 700; white-space: nowrap; transition: background .2s, transform .2s, box-shadow .2s; box-shadow: 0 14px 34px -12px rgba(47, 102, 234, .8); }
    #hp .hm-btn:hover { background: #2456d6; transform: translateY(-2px); }
    #hp .hm-btn:active { transform: none; }
    #hp .hm-btn svg { width: 18px; height: 18px; transition: transform .2s; }
    #hp .hm-btn:hover svg { transform: translateX(4px); }
    {{-- the sign --}}
    #hp .hm-sign { font-variation-settings: 'wght' 900; font-weight: 900; text-transform: uppercase; letter-spacing: -.045em; line-height: .86; text-align: center; color: #fff; white-space: nowrap; padding-block: .24em; margin-block: -.24em; }
    #hp .hm-sign span { display: block; width: max-content; margin: 0 auto; padding: .02em .05em .02em 0; margin-block: -.02em; }
    #hp .hm-sign { text-shadow: 0 0 .06em #fff, 0 0 .3em var(--l2), 0 0 .9em var(--l1); }
    #hp .hm-lit .hm-sign { text-shadow: none; color: transparent; background: radial-gradient(circle at var(--sx, 50%) var(--sy, 50%), #fff 0, #fff 45%, color-mix(in srgb, var(--l2) 13%, #fff) 100%); -webkit-background-clip: text; background-clip: text; }
    {{-- a new look opens from the swatch that was pressed (homepage.js, relight()) --}}
    html.hm-relight::view-transition-old(root),
    html.hm-relight::view-transition-new(root) { animation: none; mix-blend-mode: normal; }
    {{-- shared: the light a section stands in. Vivid by day, deep by night. --}}
    #hp .hm-w { padding-inline: var(--pad); }
    #hp .hm-field { --on: #0b0f1a; --on2: #0e1420; background: radial-gradient(90% 620px at 50% 0, color-mix(in srgb, var(--f2) 45%, #fff), transparent), linear-gradient(115deg, var(--f1), var(--f2)); color: var(--on); }
    .dark #hp .hm-field { --on: #fff; --on2: #d3dbe9; background: radial-gradient(75% 620px at 50% 0, color-mix(in srgb, var(--l1) 46%, transparent), transparent), radial-gradient(60% 44% at 100% 54%, color-mix(in srgb, var(--l2) 24%, transparent), transparent), #060912; }
    #hp .hm-night { background: var(--night); color: #fff; }
    #hp .hm h2 { font-size: clamp(38px, 5vw, 76px); line-height: .98; letter-spacing: -.045em; font-variation-settings: 'wght' 850; text-wrap: balance; }
    #hp .hm-nm { font-weight: 900; font-variation-settings: 'wght' 900; text-transform: uppercase; letter-spacing: -.045em; line-height: .86; white-space: nowrap; }
    #hp .hm-nm b { display: block; width: max-content; font-weight: 900; font-variation-settings: 'wght' 900; }
    #hp .hm-bill .hm-nm { font-size: 12cqw; }
    #hp .hm-tl { min-height: 44px; display: inline-flex; align-items: center; gap: 10px; border: 0; background: none; padding: 0; cursor: pointer; color: inherit; font-variation-settings: 'wght' 750; text-decoration: underline; text-underline-offset: 5px; text-decoration-thickness: 2px; }
    #hp .hm-nb { display: flex; gap: 10px; }
    #hp .hm-nb input { flex: 1; min-width: 0; height: 60px; border-radius: 16px; border: 2px solid rgba(255, 255, 255, .55); background: rgba(4, 6, 12, .74); color: #fff; padding: 0 20px; font-size: 20px; font-variation-settings: 'wght' 600; outline-offset: 2px; caret-color: var(--l2); }
    #hp .hm-nb input::placeholder { color: #c3ccdd; opacity: 1; font-variation-settings: 'wght' 400; }
    #hp .hm-nb input:focus { border-color: #fff; outline: 4px solid color-mix(in srgb, var(--l1) 60%, transparent); }
    #hp .hm-under { display: flex; align-items: center; justify-content: space-between; gap: 4px 16px; font-size: 15px; color: #d3dbe9; min-width: 0; }
    #hp .hm-under>span { min-width: 0; overflow-wrap: anywhere; }
    #hp .hm-under b { color: #fff; font-variation-settings: 'wght' 700; }
    #hp .hm-lamps { display: flex; }
    #hp .hm-lamp { width: 44px; height: 44px; border: 0; background: none; padding: 0; display: grid; place-items: center; cursor: pointer; border-radius: 50%; }
    #hp .hm-lamp i { width: 22px; height: 22px; border-radius: 50%; background: linear-gradient(135deg, var(--a), var(--b)); transition: transform .25s, box-shadow .25s; }
    #hp .hm-lamp:hover i { transform: scale(1.18); }
    #hp .hm-lamp[aria-pressed=true] i { box-shadow: 0 0 0 3px var(--night), 0 0 0 5px #fff, 0 0 26px 6px var(--a); }
    #hp .hm canvas.hm-gl { display: none; position: absolute; inset: 0; width: 100%; height: 100%; }
    #hp .hm-sign i { font-style: normal; }
    #hp .hm-lit .hm-sign i { color: #fff; }
    #hp .hm-lit canvas.hm-gl { display: block; }
    {{-- the bar: name, light, button. Script hides it whenever it would be in the way. --}}
    #hp .hm-bar { position: fixed; z-index: 30; right: 100px; bottom: 20px; transform: translateY(160%); visibility: hidden; display: flex; align-items: center; gap: 14px; padding: 7px 7px 7px 20px; border-radius: 18px; background: #0b0f1a; color: #fff; border: 1px solid rgba(255, 255, 255, .2); box-shadow: 0 20px 44px -14px rgba(4, 8, 20, .8); transition: transform .3s, visibility 0s .3s; }
    #hp .hm-bar.hm-on { transform: none; visibility: visible; transition: transform .45s cubic-bezier(.2, .9, .25, 1.1); }
    #hp .hm-bar>b { max-width: 190px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; letter-spacing: -.02em; font-variation-settings: 'wght' 800; }
    #hp .hm-bar .hm-btn { min-height: 46px; font-size: 16px; padding: 0 18px; border-radius: 12px; box-shadow: none; }
    #hp .hm-cy { width: 46px; height: 46px; border: 0; background: none; display: grid; place-items: center; cursor: pointer; margin-inline: -8px; }
    #hp .hm-cy i { width: 24px; height: 24px; border-radius: 50%; background: linear-gradient(135deg, var(--l1), var(--l2)); box-shadow: 0 0 18px 2px var(--l1); }
    @@media (max-width: 760px) {
        #hp .hm-nb { flex-direction: column; }
        #hp .hm-nb input,
        #hp .hm-nb .hm-btn { height: 58px; min-height: 58px; flex: none; width: 100%; }
        #hp .hm-bar { left: 0; right: 0; bottom: 0; border-radius: 0; border-width: 1px 0 0; padding: 8px 12px 8px 18px; transform: translateY(110%); }
        #hp .hm-bar>b { flex: 1; max-width: none; }
        #hp .hm-bar .hm-btn { min-height: 50px; }
    }

    {{-- ---- 1. The sign ---- --}}
    #hp .hm-hero { position: relative; overflow: hidden; height: calc(100svh - var(--hm-top) - 96px); min-height: 530px; max-height: 900px; display: flex; flex-direction: column; }
    #hp .hm-hero .hm-box { position: relative; z-index: 1; flex: 1; min-height: 0; margin: clamp(18px, 3.8vh, 40px) var(--edge) clamp(22px, 5vh, 56px); display: flex; align-items: center; justify-content: center; }
    {{-- What the script's fitName() comes to for "Your name" (2.884em and 5.761em wide, lines of .86em), so
         that the sign does not move when it takes over: two lines, or one where the box is wide enough. --}}
    #hp .hm-hero .hm-box { container-type: size; }
    #hp .hm-hero .hm-sign { font-size: min(58.14cqh, 34.15cqw); }
    @@container (min-aspect-ratio: 17/5) {
        #hp .hm-hero .hm-sign:not([style]) { font-size: min(116.28cqh, 17.1cqw); }
        #hp .hm-hero .hm-sign:not([style]) span { display: inline; }
        #hp .hm-hero .hm-sign:not([style]) span + span::before { content: " "; }
    }
    #hp .hm-foh { position: relative; z-index: 1; display: grid; grid-template: "lead drop" auto "claim drop" 1fr / minmax(0, 1fr) minmax(0, 1.12fr); gap: 20px clamp(28px, 4vw, 60px); align-items: end; padding: 0 var(--pad) clamp(20px, 3.6vh, 38px); }
    #hp .hm-foh::before { content: ""; position: absolute; z-index: -1; inset: -60px 0 0; background: linear-gradient(transparent, rgba(4, 6, 12, .46) 66px, rgba(4, 6, 12, .76) 62%, rgba(4, 6, 12, .9)); }
    #hp .hm-lead { grid-area: lead; }
    #hp .hm-claim { min-width: 0; }
    #hp .hm-foh .hm-claim { grid-area: claim; }
    #hp .hm-drop { grid-area: drop; align-self: stretch; }
    #hp .hm h1 { font-size: clamp(32px, 3.5vw, 50px); line-height: 1.02; letter-spacing: -.035em; font-variation-settings: 'wght' 800; }
    #hp .hm h1 span { display: block; }
    #hp .hm-foh p { font-size: 19px; line-height: 1.45; color: #d3dbe9; margin-top: 14px; max-width: 30em; text-wrap: balance; }
    #hp .hm-claim label { display: block; font-variation-settings: 'wght' 700; margin-bottom: 9px; }
    #hp .hm-foh .hm-under { margin-top: 6px; font-size: 14.5px; }
    #hp .hm-foh .hm-lamps { margin-right: -11px; }
    #hp .hm-foh .hm-note { font-size: 15px; margin: 0; max-width: none; }
    @@media (max-width: 1180px) {
        #hp .hm-foh .hm-under { flex-wrap: wrap; }
        #hp .hm-foh .hm-lamps { margin-left: -11px; }
    }
    @@media (min-width: 761px) and (max-width: 900px) {
        #hp .hm-foh { grid-template: "lead" "drop" "claim" / minmax(0, 1fr); gap: 20px; }
        #hp .hm-hero { height: auto; max-height: none; }
        #hp .hm-hero .hm-box { flex: none; height: 30svh; }
        #hp .hm h1 { font-size: 44px; }
    }
    #hp .hm-see { display: none; }
    @@media (max-width: 760px) {
        {{-- while a name is typed, the sign it lights stands right over the box, clear of the keyboard --}}
        #hp .is-naming :is(.hm-lead, .hm-foh .hm-drop) { display: none; }
        #hp .hm-see:not([hidden]) { display: inline-flex; font-size: 17px; margin-top: 8px; }
        {{-- a first visit's cookie question waits until the page is moved (home-hero-picker) --}}
        html.hm-first-look [data-cookie-consent] { display: none; }
        #hp .hm h1 { font-size: clamp(26px, 8.2vw, 34px); }
        {{-- short, so that the button stands above the cookie banner of a first visit --}}
        #hp .hm-hero { height: auto; min-height: 0; max-height: none; }
        #hp .hm-hero .hm-box { flex: none; height: clamp(140px, 20svh, 172px); margin: 14px 14px 12px; }
        #hp .hm-foh { grid-template: "lead" "drop" "claim" / minmax(0, 1fr); gap: 14px; padding-bottom: 18px; }
        #hp .hm-foh p { font-size: 17px; margin-top: 8px; }
        #hp .hm-foh .hm-under { flex-wrap: wrap; }
        #hp .hm-foh .hm-lamps { margin-left: -11px; }
        #hp .hm-foh .hm-note { font-size: 14px; }
        #hp .hm-foh::before { inset: -8px 0 0; background: linear-gradient(transparent, rgba(4, 6, 12, .52) 40px, rgba(4, 6, 12, .72) 150px, rgba(4, 6, 12, .9) 64%); }
    }

    @include('marketing.partials.home-preview-styles')
    @include('marketing.partials.home-skin-styles')

    {{-- ---- 3. The room ---- --}}
    #hp .hm-room { position: relative; }
    #hp .hm-room .hm-stage { position: relative; }
    #hp .hm-pin { position: relative; overflow: hidden; display: grid; grid-template-rows: clamp(96px, 15vh, 150px) clamp(250px, 46vh, 520px) auto; }
    #hp .hm-pin .hm-box { position: relative; z-index: 1; margin: clamp(14px, 2.6vh, 28px) auto clamp(12px, 2vh, 22px); width: min(60%, 860px); display: flex; align-items: center; justify-content: center; min-height: 0; }
    #hp .hm-pin .hm-sign { font-size: min(8vw, 100px); }
    #hp .hm-sheet { position: relative; min-height: 0; }
    #hp .hm-sheet img { width: 100%; height: 100%; object-fit: cover; }
    #hp .hm-pin.is-cut .hm-sheet img { visibility: hidden; }
    #hp .hm canvas.hm-tix { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
    #hp .hm-tale { position: relative; z-index: 1; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 20px 48px; align-items: end; padding: clamp(16px, 2.8vh, 30px) var(--pad) clamp(20px, 3.4vh, 40px); }
    #hp .hm-tale h2 { font-size: clamp(34px, min(3.9vw, 7.4vh), 58px); }
    #hp .hm-tale>div:first-child p { font-size: clamp(17px, 1.4vw, 20px); line-height: 1.45; color: #d3dbe9; margin-top: 12px; max-width: 36em; }
    #hp .hm-who { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
    #hp .hm-who button { min-height: 46px; border-radius: 12px; border: 2px solid rgba(255, 255, 255, .5); background: rgba(4, 6, 12, .6); padding: 0 16px; cursor: pointer; font-variation-settings: 'wght' 700; color: #fff; transition: .15s; }
    #hp .hm-who button:hover { border-color: #fff; }
    #hp .hm-who button[aria-pressed=true] { background: #fff; color: #0b0f1a; border-color: #fff; }
    #hp .hm-sold { padding-inline: var(--pad); margin-top: clamp(10px, 1.4vw, 20px); color: #d3dbe9; }
    #hp .hm-sold b { color: #fff; }
    #hp .hm-room>.hm-fine { font-size: 14px; line-height: 1.5; color: #b6c0d2; padding: 14px var(--pad) 0; text-wrap: pretty; }
    #hp .hm-take { display: flex; align-items: flex-end; gap: clamp(22px, 3.4vw, 56px); justify-content: flex-end; text-align: right; }
    #hp .hm-heap { width: clamp(150px, 13vw, 220px); height: clamp(110px, 16vh, 150px); }
    #hp .hm-take p { white-space: nowrap; font-size: 18px; color: #d3dbe9; font-variation-settings: 'wght' 700; }
    {{-- its room is kept while it is empty: the heap beside it is measured before the line is said --}}
    #hp .hm-take .hm-ours { display: block; width: 17em; max-width: 100%; margin-left: auto; min-height: 2.6em; white-space: normal; text-wrap: balance; margin-top: 4px; font-size: clamp(17px, 1.3vw, 20px); line-height: 1.3; font-variation-settings: 'wght' 800; color: color-mix(in srgb, var(--l2) 55%, #fff); }
    #hp .hm-take p b { display: block; color: #fff; font-size: clamp(64px, min(8.4vw, 14vh), 124px); line-height: .92; letter-spacing: -.05em; font-variation-settings: 'wght' 900; font-variant-numeric: tabular-nums; min-width: 2.2em; }
    @@media (min-width: 761px) and (max-width: 1040px) {
        #hp .hm-heap { display: none; }
        #hp .hm-tale { gap: 20px 28px; }
        #hp .hm-who button { padding: 0 11px; font-size: 15px; }
    }
    #hp .hm-switch { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 16px 60px; align-items: center; padding: clamp(34px, 4vw, 56px) var(--pad) clamp(44px, 5vw, 72px); }
    #hp .hm-switch h2 { font-size: clamp(32px, 3.5vw, 52px); }
    #hp .hm-switch p { font-size: clamp(18px, 1.5vw, 21px); line-height: 1.45; color: #d3dbe9; max-width: 32em; text-wrap: pretty; }
    #hp .hm-switch b { color: #fff; font-variation-settings: 'wght' 750; }
    @@media (max-width: 760px) {
        #hp .hm-pin { grid-template-rows: 92px clamp(210px, 34vh, 300px) auto; }
        #hp .hm-pin .hm-box { width: 86%; }
        #hp .hm-tale { grid-template-columns: minmax(0, 1fr); gap: 12px; padding: 12px var(--pad) 20px; }
        #hp .hm-take { justify-content: space-between; align-items: center; text-align: left; flex-direction: row-reverse; }
        #hp .hm-take p { font-size: 16px; }
        #hp .hm-take p b { font-size: 58px; }
        #hp .hm-take p { flex: 1; min-width: 0; }
        #hp .hm-take .hm-ours { width: auto; min-height: 5.2em; margin: 4px 0 0; }
        #hp .hm-heap { width: 150px; height: 84px; }
        #hp .hm-tale h2 { font-size: 32px; }
        #hp .hm-tale>div:first-child p { margin-top: 8px; }
        #hp .hm-who { flex-wrap: nowrap; gap: 5px; margin-inline: -8px; }
        #hp .hm-who button { flex: 1 0 auto; min-height: 44px; padding: 0 5px; font-size: clamp(12.5px, 3.6vw, 15px); white-space: nowrap; }
        #hp .hm-switch { grid-template-columns: minmax(0, 1fr); }
    }

    {{-- ---- 4. The poster reads itself ---- --}}
    {{-- two sentences, two lines --}}
    #hp .hm-poster h2 { font-size: clamp(38px, 4.25vw, 64px); }
    #hp .hm-poster h2 span { display: block; }
    #hp .hm-poster { padding-block: clamp(48px, 5.4vw, 84px); }
    #hp .hm-read { display: grid; grid-template-columns: minmax(300px, min(40vw, 62vh, 580px)) minmax(0, 1fr); gap: clamp(36px, 6vw, 100px); align-items: center; position: relative; }
    #hp .hm-flyer { container-type: inline-size; position: relative; aspect-ratio: 3/4; transform: rotate(-2.4deg); border-radius: 5px; overflow: hidden; color: #fff; background: #0a0c12; box-shadow: 0 50px 90px -30px rgba(4, 8, 20, .85); }
    .dark #hp .hm-flyer { box-shadow: 0 0 0 1px rgba(255, 255, 255, .16), 0 50px 90px -30px rgba(4, 8, 20, .85); }
    #hp .hm-flyer img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    #hp .hm-flyer>span { position: absolute; left: 7cqw; }
    #hp .hm-flyer .hm-t { top: 5cqw; font-size: 33cqw; line-height: .8; letter-spacing: -.065em; font-variation-settings: 'wght' 900; }
    #hp .hm-flyer .hm-s { bottom: 6.5cqw; font-size: 7.4cqw; line-height: 1.16; letter-spacing: -.02em; font-variation-settings: 'wght' 800; }
    #hp .hm-flyer .hm-s [data-hm-word] { display: block; width: max-content; max-width: 82cqw; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #hp .hm-flyer .hm-sh { inset: 55% 0 0; background: linear-gradient(transparent, rgba(4, 6, 12, .86)); }
    #hp .hm-flyer>i { position: absolute; inset: 0 0 auto; height: 24%; background: linear-gradient(transparent, color-mix(in srgb, var(--l2) 70%, transparent)); border-bottom: 3px solid #fff; opacity: 0; }
    #hp .hm [data-hm-word] { border-radius: .12em; transition: box-shadow .2s, background .2s; }
    #hp .hm-hot { outline: 3px solid #fff; outline-offset: .07em; }
    #hp .hm-got { margin: clamp(24px, 3vw, 44px) 0 clamp(20px, 2.4vw, 32px); }
    #hp .hm-got div { display: grid; grid-template-columns: 84px minmax(0, 1fr); align-items: baseline; border-top: 2px solid color-mix(in srgb, var(--on) 26%, transparent); padding: clamp(5px, .7vw, 10px) 0; }
    #hp .hm-got dt { color: var(--on2); font-size: 17px; }
    #hp .hm-got dd { font-size: clamp(28px, 3.7vw, 54px); line-height: 1.12; letter-spacing: -.04em; font-variation-settings: 'wght' 850; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #hp .hm-read.is-reading .hm-got dd:not(.hm-in) { opacity: .25; }
    #hp .hm-got dd { transition: opacity .15s; }
    #hp .hm-chip { position: absolute; z-index: 3; left: 0; top: 0; white-space: nowrap; letter-spacing: -.04em; line-height: 1.12; font-variation-settings: 'wght' 850; transform-origin: 0 0; pointer-events: none; background: #fff; color: #0b0f1a; border-radius: .14em; box-shadow: 0 12px 30px -8px rgba(4, 8, 20, .7), 0 0 0 .1em #fff; }
    #hp .hm-poster .hm-also { font-size: clamp(18px, 1.5vw, 21px); line-height: 1.45; color: var(--on2); max-width: 32em; text-wrap: pretty; }
    #hp .hm-poster .hm-also b { color: var(--on); font-variation-settings: 'wght' 800; }
    #hp .hm-try { margin-top: clamp(16px, 1.8vw, 26px); }
    #hp .hm-try .hm-btn { position: relative; width: fit-content; cursor: pointer; }
    #hp .hm-try .hm-btn:has(:focus-visible) { outline: 3px solid var(--on); outline-offset: 3px; }
    #hp .hm-try strong { display: block; margin-top: 10px; font-size: 17px; color: var(--on); }
    #hp .hm-poster .hm-acts { display: flex; flex-wrap: wrap; gap: 4px 30px; margin-top: 12px; font-size: 17px; }
    @@media (max-width: 760px) {
        #hp .hm-read { grid-template-columns: minmax(0, 1fr); gap: 22px; }
        #hp .hm-read h2 { order: -1; }
        #hp .hm-read .hm-txt { display: contents; }
        {{-- small enough that its words land in fields that are on the same screen --}}
        #hp .hm-flyer { width: 56%; margin: 0 auto; }
        #hp .hm-got { margin: 0; }
        #hp .hm-got div { grid-template-columns: 62px minmax(0, 1fr); }
        #hp .hm-poster h2 { font-size: 38px; }
        #hp .hm-poster .hm-acts { margin-top: -20px; }
        #hp .hm-got dt { font-size: 16px; }
        #hp .hm-got dd { font-size: 31px; }
    }

    {{-- ---- 3. The street ----
         Real posters stand on wet ground at night, each lit by its own colours: a few pixels of the
         picture, stretched, are the glow behind it and its reflection (homepage/street.js). --H is a
         full poster's height, --k its own share of it, --M the height of theirs. --}}
    #hp .hm-street { --H: clamp(300px, min(45vh, 25.6vw), 520px); --gap: clamp(24px, 2.1vw, 40px); --foot: 172px; --M: calc(var(--H) * 1.1); --side: min(var(--pad), var(--edge)); --mine: calc(var(--M) * .75 + var(--side)); position: relative; overflow: clip; padding-top: clamp(44px, 6.4vh, 76px); background: linear-gradient(#04060c, #070b16 62%, #04060c); }
    #hp .hm-st-hd { position: relative; z-index: 3; display: flex; align-items: flex-end; gap: 10px 56px; }
    #hp .hm-st-hd h2 { white-space: nowrap; }
    #hp .hm-st-hd p { font-size: clamp(17px, 1.3vw, 20px); line-height: 1.45; color: #d3dbe9; max-width: 25em; }
    #hp .hm-st-stage { position: relative; margin-top: clamp(18px, 3vh, 34px); }
    {{-- the kerb --}}
    #hp .hm-st-stage::before { content: ""; position: absolute; inset: auto 0 0; height: var(--foot); background: linear-gradient(#0d1424, #04060c); border-top: 1px solid rgba(255, 255, 255, .11); }
    {{-- The room above the posters is for their light, which a scroller would cut. Beside theirs the street goes dark. --}}
    #hp .hm-st-run { --dusk: linear-gradient(to right, #000 calc(100% - var(--mine) - 62px), transparent calc(100% - var(--mine) - 14px)); position: relative; display: flex; align-items: flex-end; gap: var(--gap); list-style: none; overflow-x: auto; overflow-y: hidden; overscroll-behavior-x: contain; scrollbar-width: none; scroll-padding-inline: 24px calc(var(--mine) + 70px); margin: -170px 0 0; padding: 200px calc(var(--mine) + 64px) 0 clamp(20px, 2.4vw, 44px); -webkit-mask: var(--dusk); mask: var(--dusk); }
    #hp .hm-st-run::-webkit-scrollbar { display: none; }
    #hp .hm-st-one { --h: calc(var(--H) * var(--k)); position: relative; flex: none; width: calc(var(--h) * var(--r)); }
    #hp .hm-st-one[hidden] { display: none; }
    #hp .hm-st-one a { position: relative; display: block; color: inherit; text-decoration: none; }
    #hp .hm-st-pic { position: relative; z-index: 1; display: block; height: var(--h); transition: transform .35s cubic-bezier(.2, .9, .25, 1.25); transform-origin: 50% 100%; }
    #hp .hm-st-pic img { width: 100%; height: 100%; border-radius: 5px; background: #121826; box-shadow: 0 0 0 1px rgba(255, 255, 255, .14); }
    #hp .hm-st-one a:hover .hm-st-pic { transform: scale(1.035); }
    #hp .hm-st-one a:focus-visible { outline: 0; }
    #hp .hm-st-one a:focus-visible .hm-st-pic { outline: 3px solid #fff; outline-offset: 5px; border-radius: 6px; }
    #hp :is(.hm-st-glow, .hm-st-wet) { position: absolute; z-index: 0; pointer-events: none; }
    #hp .hm-st-glow { --halo: radial-gradient(50% 78% at 50% 78%, #000 40%, transparent); left: calc(var(--H) * -.32); top: calc(var(--H) * -.3); width: calc(100% + var(--H) * .64); max-width: none; height: calc(var(--h) + var(--H) * .3); -webkit-mask: var(--halo); mask: var(--halo); opacity: .85; mix-blend-mode: screen; transition: opacity .3s; }
    #hp .hm-st-one a:hover .hm-st-glow { opacity: 1; }
    #hp .hm-st-wet { left: 0; width: 100%; top: calc(var(--h) + 2px); height: calc(var(--foot) - 4px); opacity: .34; -webkit-mask: linear-gradient(#000, transparent 88%); mask: linear-gradient(#000, transparent 88%); }
    {{-- when, what and who, on the pavement --}}
    #hp .hm-st-say { position: relative; z-index: 2; display: block; height: var(--foot); padding-top: 18px; font-size: 15px; line-height: 1.35; color: #e3e9f3; text-shadow: 0 1px 10px #04060c, 0 0 3px #04060c; }
    #hp .hm-st-say>* { display: block; }
    #hp .hm-st-when { font-size: 16px; font-variation-settings: 'wght' 800; color: color-mix(in srgb, var(--l2) 45%, #fff); }
    #hp .hm-st-when i { font-style: normal; font-variation-settings: 'wght' 550; color: #e3e9f3; }
    #hp .hm-st-when i::before { content: "\00b7\00a0"; }
    #hp .hm-st-when.is-on span::before { content: ""; display: inline-block; width: 9px; height: 9px; margin-inline-end: 7px; border-radius: 50%; background: #5dffa0; box-shadow: 0 0 12px 3px #2fe07f; }
    #hp .hm-st-say strong { margin-top: 3px; font-size: 19px; line-height: 1.15; letter-spacing: -.015em; font-variation-settings: 'wght' 800; color: #fff; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
    #hp .hm-st-say small { margin-top: 4px; font-size: 15px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    {{-- the day, a blade sign in the visitor's own light --}}
    #hp .hm-st-day { position: relative; flex: none; height: calc(var(--H) + var(--foot)); font: 900 min(calc(var(--H) / var(--n) * 1.06), calc(var(--H) * .165))/.94 "Sign", var(--hp-display); font-variation-settings: 'wght' 900; color: #fff; text-align: center; text-shadow: 0 0 .06em #fff, 0 0 .34em var(--l2), 0 0 .9em var(--l1); }
    #hp .hm-st-say-day { height: var(--H); display: flex; flex-direction: column; justify-content: flex-end; }
    #hp .hm-st-say-day i { font-style: normal; display: block; }
    {{-- theirs: the brightest thing on the street --}}
    #hp .hm-st-stage .hm-st-mine { display: block; position: absolute; z-index: 4; right: var(--side); bottom: calc(var(--foot) - 20px); height: var(--M); aspect-ratio: 3/4; border-radius: 6px; overflow: visible; box-shadow: 0 0 0 3px #fff, 0 0 34px 2px color-mix(in srgb, var(--l2) 70%, #fff), 0 0 130px 10px color-mix(in srgb, var(--l1) 85%, transparent); transition: transform .3s; }
    #hp .hm-st-stage .hm-st-mine:hover { transform: scale(1.02); }
    #hp .hm-st-mine :is(img, .hm-sh) { border-radius: 5px; }
    #hp .hm-st-stage .hm-st-mine .hm-hold { bottom: 27cqw; height: 30cqw; }
    #hp .hm-st-stage .hm-st-mine .hm-ev { bottom: 7cqw; right: max(42cqw, 118px); font-size: 8cqw; line-height: 1; white-space: normal; }
    #hp .hm-st-go { position: absolute; z-index: 5; right: var(--side); bottom: 44px; display: flex; gap: 8px; }
    #hp .hm-st-go[hidden] { display: none; }
    #hp .hm-st-go button { width: 52px; height: 52px; display: grid; place-items: center; border-radius: 50%; border: 2px solid rgba(255, 255, 255, .69); background: rgba(4, 6, 12, .8); color: #fff; transition: background .15s, opacity .2s; }
    #hp .hm-st-go button:hover { background: rgba(255, 255, 255, .18); }
    #hp .hm-st-go button:disabled { opacity: .35; cursor: default; }
    #hp .hm-st-go svg { width: 20px; height: 20px; }
    {{-- The lights come on one after another. Dark only while the script says so. --}}
    #hp .is-dark :is(.hm-st-pic img, .hm-st-glow, .hm-st-wet) { filter: brightness(.13); }
    #hp .is-dark :is(.hm-st-glow, .hm-st-wet) { opacity: 0; }
    #hp .hm-st-day.is-dark { opacity: .14; text-shadow: none; }
    #hp .hm-st-stage .hm-st-mine.is-dark { filter: brightness(.16); box-shadow: 0 0 0 3px rgba(255, 255, 255, .2); }
    #hp .hm-clack :is(.hm-st-pic img, .hm-st-glow, .hm-st-wet),
    html.es-anim #hp :is(.hm-st-day, .hm-st-mine).hm-clack { animation: hm-clack .5s linear; }
    @@keyframes hm-clack { 0% { filter: brightness(.13); } 14% { filter: brightness(1.5); } 34% { filter: brightness(.45); } 52% { filter: brightness(1.25); } 100% { filter: none; } }
    @@media (max-width: 760px) {
        #hp .hm-street { --H: 318px; --gap: 22px; --foot: 158px; padding-block: 44px 66px; }
        #hp .hm-st-hd { flex-direction: column; align-items: flex-start; }
        #hp .hm-st-hd h2 { font-size: 42px; }
        #hp .hm-st-run { margin-top: -84px; padding: 90px var(--pad) 0; scroll-padding-inline: 24px; -webkit-mask: none; mask: none; }
        #hp .hm-st-stage::before { inset: calc(var(--H) + 6px) 0 0; height: auto; }
        #hp .hm-st-stage .hm-st-mine { position: relative; right: auto; bottom: auto; width: 74vw; height: auto; margin: 26px auto 0; }
        #hp .hm-st-go { display: none; }
    }
    @@media (prefers-reduced-motion: reduce) {
        #hp .hm-street * { transition: none; }
    }

    {{-- ---- 6. Prices and questions ---- --}}
    #hp .hm-cost { position: relative; padding-block: clamp(56px, 6vw, 92px) clamp(30px, 3vw, 48px); background: radial-gradient(70% 46% at 22% 22%, color-mix(in srgb, var(--l1) 38%, transparent), transparent), radial-gradient(50% 40% at 88% 30%, color-mix(in srgb, var(--l2) 24%, transparent), transparent), var(--night); }
    #hp .hm-sum { display: grid; grid-template-columns: minmax(0, 1.12fr) minmax(0, 1fr); gap: 40px clamp(40px, 6vw, 100px); align-items: center; }
    #hp .hm-lum { display: block; color: #fff; font-variation-settings: 'wght' 900; letter-spacing: -.075em; line-height: .84; text-shadow: 0 0 .05em rgba(255, 255, 255, .7), 0 0 .22em color-mix(in srgb, var(--l2) 80%, transparent), 0 0 .7em var(--l1); }
    #hp .hm-sum .hm-free .hm-lum { font-size: clamp(200px, 27vw, 400px); }
    #hp .hm-sum h3 { text-wrap: balance; font-size: clamp(25px, 2.4vw, 34px); line-height: 1.05; letter-spacing: -.035em; font-variation-settings: 'wght' 850; }
    #hp .hm-sum p { margin-top: 8px; font-size: 18px; line-height: 1.5; color: #d3dbe9; text-wrap: pretty; max-width: 31em; }
    #hp .hm-sum .hm-free h3 { margin-top: clamp(22px, 2.6vw, 38px); }
    #hp .hm-sum .hm-btn { margin-top: clamp(20px, 2vw, 30px); }
    #hp .hm-sum .hm-more { display: grid; gap: clamp(36px, 4vw, 60px); }
    #hp .hm-sum .hm-more>div { display: grid; grid-template-columns: clamp(130px, 14.5vw, 210px) minmax(0, 1fr); gap: 20px; align-items: center; }
    #hp .hm-sum .hm-more .hm-lum { font-size: clamp(84px, 9.4vw, 136px); }
    #hp .hm-faq { display: grid; grid-template-columns: 1fr 1fr; gap: 0 clamp(32px, 5vw, 80px); margin-top: clamp(48px, 5vw, 76px); align-items: start; }
    #hp .hm-faq details { border-top: 1px solid rgba(255, 255, 255, .32); }
    #hp .hm-faq summary { list-style: none; cursor: pointer; min-height: 62px; padding: 12px 0; display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 19px; line-height: 1.3; font-variation-settings: 'wght' 750; }
    #hp .hm-faq summary::-webkit-details-marker { display: none; }
    #hp .hm-faq summary::after { content: "+"; font-size: 28px; line-height: 1; font-variation-settings: 'wght' 400; }
    #hp .hm-faq [open] summary::after { content: "\2212"; }
    #hp .hm-faq details p { padding: 0 40px 20px 0; color: #d3dbe9; }
    @@media (max-width: 900px) {
        #hp .hm-sum,
        #hp .hm-faq { grid-template-columns: minmax(0, 1fr); }
    }
    @@media (max-width: 760px) {
        #hp .hm-sum .hm-free .hm-lum { font-size: 52vw; }
        #hp .hm-sum .hm-more>div { grid-template-columns: minmax(0, 1fr); gap: 16px; }
        #hp .hm-sum .hm-more .hm-lum { font-size: 104px; }
    }

    {{-- ---- 7. Leave the lights on ---- --}}
    #hp .hm-close { position: relative; overflow: hidden; height: min(820px, calc(100svh - var(--hm-top))); min-height: 600px; display: flex; flex-direction: column; align-items: center; }
    #hp .hm-close .hm-box { position: relative; z-index: 1; width: calc(100% - 2*var(--edge)); height: 36%; margin-top: 7vh; display: flex; align-items: center; justify-content: center; }
    #hp .hm-close .hm-sign { font-size: clamp(84px, 13vw, 130px); }
    #hp .hm-close .hm-claim { position: relative; z-index: 1; margin-top: auto; padding: 0 20px clamp(32px, 5.4vh, 56px); width: min(680px, 100%); }
    #hp .hm-close h2 { font-size: clamp(34px, 3.9vw, 56px); text-align: center; margin-bottom: 20px; }
    #hp .hm-close .hm-under { margin-top: 8px; }
    #hp .hm-close::after { content: ""; position: absolute; inset: auto 0 0; height: 58%; background: linear-gradient(transparent, rgba(4, 6, 12, .72) 50%, rgba(4, 6, 12, .9)); }
    #hp .hm-close::before { content: ""; position: absolute; z-index: 1; inset: 0 0 auto; height: 90px; background: linear-gradient(var(--night), transparent); }
    #hp .hm .hm-save { display: none; }
    #hp .hm-lit .hm-claim .hm-save { display: inline-flex; }
    @@media (max-width: 760px) {
        #hp .hm-close .hm-box { width: calc(100% - 28px); height: 32%; }
        #hp .hm-close .hm-under { flex-wrap: wrap; }
    }

    {{-- ---- The film ---- --}}
    #hp .hm-cinema { width: min(1100px, calc(100vw - 32px)); max-width: none; margin: auto; padding: 0; border: 0; border-radius: 16px; background: #04060c; color: #fff; overflow: hidden; }
    #hp .hm-cinema::backdrop { background: rgba(4, 6, 12, .86); }
    #hp .hm-cinema > div { aspect-ratio: 16/9; max-height: calc(100svh - 110px); width: 100%; }
    #hp .hm-cinema iframe { display: block; width: 100%; height: 100%; border: 0; }
    #hp .hm-cinema form { display: flex; justify-content: flex-end; padding: 6px 20px; }

    {{-- ---- What organizers say (home-quotes) ---- --}}
    #hp .hm-quotes-sec { --hp-ink: #fff; --hp-ink-2: #d3dbe9; --hp-ink-3: #b6c0d2; --hp-line: rgba(255, 255, 255, .22); --hp-blue: #a9c3ff; --hp-bg-2: rgba(255, 255, 255, .07); --hp-card-shadow: none; padding-block: clamp(56px, 6vw, 92px) clamp(36px, 4vw, 60px); }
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
    .hp-quote-initial { display: grid; place-items: center; background: linear-gradient(135deg, #4e81fa, #22d3ee); font-weight: 700; color: #fff; }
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
