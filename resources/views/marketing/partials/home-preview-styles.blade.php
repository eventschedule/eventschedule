    {{-- ---- 2. Your page: a schedule's page in a frame (home-page), and the flyer that makes it theirs ---- --}}
    #hp .hm [hidden] { display: none !important; }
    #hp .hm-page { position: relative; padding-block: clamp(26px, 3vw, 40px) clamp(44px, 4.6vw, 68px); scroll-margin-top: var(--hm-top); }
    #hp .hm-top { display: grid; grid-template: "says pick" "kinds lamps" / minmax(0, 1fr) auto; align-items: center; gap: 14px 32px; margin-bottom: clamp(16px, 1.6vw, 24px); scroll-margin-top: calc(var(--hm-top) + 16px); }
    #hp .hm-top h2 { grid-area: says; }
    #hp .hm-top .hm-pick { grid-area: pick; justify-self: end; }
    #hp .hm-top .hm-kinds { grid-area: kinds; }
    #hp .hm-top .hm-lamps { grid-area: lamps; justify-self: end; }
    #hp .hm-page h2 { font-size: clamp(36px, 4.2vw, 62px); }
    #hp .hm-top .hm-lamp i { box-shadow: 0 0 0 2px var(--on); }
    #hp .hm-top .hm-lamp[aria-pressed=true] i { box-shadow: 0 0 0 3px #fff, 0 0 0 6px var(--on); }
    .dark #hp .hm-top .hm-lamp[aria-pressed=true] i { box-shadow: 0 0 0 3px var(--night), 0 0 0 6px #fff; }
    {{-- the design of the page: the one switch in the section that changes all of it --}}
    #hp .hm-pick { flex: none; display: flex; padding: 5px; border-radius: 18px; background: #0b0f1a; }
    #hp .hm-pick button { min-width: 116px; min-height: 52px; padding: 0 24px; border: 0; border-radius: 14px; background: none; color: #fff; font-size: 19px; font-variation-settings: 'wght' 750; transition: background .2s, color .2s; }
    #hp .hm-pick button:hover { background: rgba(255, 255, 255, .14); }
    #hp .hm-pick button[aria-pressed=true] { background: #fff; color: #0b0f1a; }
    #hp .hm-field .hm-pick :focus-visible { outline-color: #fff; outline-offset: -5px; }
    #hp .hm-field .hm-pick [aria-pressed=true]:focus-visible { outline-color: #0b0f1a; }
    #hp .hm-kinds { display: flex; gap: 8px; }
    #hp .hm-kinds button { min-height: 46px; padding: 0 clamp(14px, 1.25vw, 18px); border-radius: 99px; border: 2px solid var(--on); background: none; color: var(--on); font-variation-settings: 'wght' 700; white-space: nowrap; cursor: pointer; transition: background .15s, color .15s; }
    #hp .hm-kinds button:hover { background: color-mix(in srgb, var(--on) 14%, transparent); }
    #hp .hm-kinds button[aria-pressed=true] { background: var(--on); color: #0b0f1a; }
    html:not(.dark) #hp .hm-kinds button[aria-pressed=true] { color: #fff; }

    {{-- a flyer on the page: what is happening to it, in the place of the examples' buttons --}}
    #hp .hm-aid { grid-area: kinds; display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 26px; }
    #hp .hm-aid p { font-size: 21px; line-height: 1.3; letter-spacing: -.015em; font-variation-settings: 'wght' 700; color: var(--on); }
    #hp .hm-aid div { display: flex; flex-wrap: wrap; gap: 0 22px; }
    #hp .hm-aid .hm-tl { font-size: 17px; color: var(--on); }
    #hp .hm-aid .hm-tl:focus-within { outline: 3px solid var(--on); outline-offset: 3px; border-radius: 6px; }
    #hp .hm-kept { margin-top: 16px; font-size: 16px; line-height: 1.45; color: var(--on2); }
    #hp .hm-btn[aria-busy=true] { opacity: .75; cursor: progress; }

    {{-- every word of it can be pressed, and is changed where it stands --}}
    #hp .hm-frame button[data-hm-edit] { border: 0; margin: 0; background: none; font-family: inherit; color: inherit; text-align: inherit; cursor: text; border-radius: 6px; outline: 2px dashed transparent; outline-offset: 5px; transition: outline-color .15s; }
    #hp .hm-frame button[data-hm-edit]:not(.hm-chip-row, .hm-hit) { padding: 0; }
    #hp .hm-frame button.hm-chip-row[data-hm-edit] { background: var(--chip); border-radius: 99px; color: var(--ink); }
    #hp .hm-frame button[data-hm-edit]:is(:hover, :focus-visible, .is-open) { outline-color: var(--ink); }
    #hp .hm-frame button.hm-row-time[data-hm-edit] { margin-top: 24px; }
    #hp .hm-frame button.gk-poster-name[data-hm-edit] { padding-bottom: .16em; }
    #hp .hm-frame .hm-row-name[data-hm-edit] { color: var(--ink); }
    #hp .hm-frame .hm-says[data-hm-edit] { color: var(--ink2); }
    #hp .hm-frame .gk-poster-when[data-hm-edit] { color: var(--po-when); }
    #hp .hm-frame .hm-row-day[data-hm-edit] { justify-self: start; }
    #hp .is-own [data-hm-edit].is-blank { border-bottom: 2px dashed var(--line2); border-radius: 0; }
    #hp .is-own .hm-chip-row.is-blank { border: 2px dashed var(--line2); border-radius: 99px; background: none; }
    #hp :is(.hm-box, .hm-calm-name) { position: relative; }
    #hp .hm-calm-name { width: fit-content; }
    #hp .hm-hit { position: absolute; inset: 0; padding: 0; }
    .flatpickr-calendar .flatpickr-monthDropdown-months { padding: 0 !important; background-image: none !important; }
    #hp .hm-ed { scroll-margin: calc(var(--hm-top) + 110px) 0 calc(var(--hm-dock-h, 0px) + 20px); position: absolute; z-index: 20; width: min(360px, calc(100% - 20px)); display: grid; gap: 10px; padding: 16px; border-radius: 18px; background: #fff; color: #0b0f1a; box-shadow: 0 30px 70px -14px rgba(2, 4, 10, .95), 0 0 0 1px rgba(11, 15, 26, .12); }
    html.es-anim #hp .hm-ed { animation: hm-ed .22s cubic-bezier(.2, .9, .25, 1.2); }
    @@keyframes hm-ed {
        from { opacity: 0; transform: translateY(-8px) scale(.96); }
    }
    #hp .hm-ed > div { display: flex; gap: 10px; }
    #hp .hm-ed > [data-hm-pane=place] { flex-direction: column; }
    #hp .hm-ed label { flex: 1; min-width: 0; }
    #hp .hm-ed label > span { display: block; margin-bottom: 4px; font-size: 15px; line-height: 1.35; color: #3b465a; }
    #hp .hm-ed input:not([type=hidden]) { width: 100%; min-width: 0; height: 50px; padding: 0 13px; border-radius: 12px; border: 2px solid #0b0f1a; background: #fff; color: #0b0f1a; font-size: 18px; font-variation-settings: 'wght' 650; color-scheme: light; }
    #hp .hm-ed input::placeholder { color: #5b667a; opacity: 1; font-variation-settings: 'wght' 400; }
    #hp .hm-ed input:focus { outline: 3px solid var(--l1); outline-offset: 1px; }
    #hp .hm-ed .hm-btn { min-height: 46px; padding: 0 20px; justify-self: end; border: 0; border-radius: 12px; box-shadow: none; background: #0b0f1a; color: #fff; font-size: 17px; }

    #hp .hm-desk { position: relative; }
    {{-- the frame, and its address bar --}}
    {{-- The page is light or dark as the site around it is, live: the inks of either, and the ground of
         the palette a schedule started here is given (LightsDesign::DAY; its own at night). --}}
    #hp .hm-frame { --ground: #eceef2; --bar: #fff; --ink: #0b0f1a; --ink2: #262e3f; --ink3: #3a4356; --line: rgba(11, 15, 26, .14); --line2: rgba(11, 15, 26, .55); --chip: rgba(11, 15, 26, .08); --chip2: rgba(11, 15, 26, .16); --btn: rgba(255, 255, 255, .86); --btn2: #fff; --well: #fff; --mail: #fff; --calm: color-mix(in srgb, var(--l1) 6%, #eceef2); --card: #fff; --card2: color-mix(in srgb, var(--l1) 12%, #fff); --wash: 42%; --bk: #fff; }
    .dark #hp .hm-frame { --ground: #04060c; --bar: #141a28; --ink: #fff; --ink2: #e6ebf5; --ink3: #d3dbe9; --line: rgba(255, 255, 255, .16); --line2: rgba(255, 255, 255, .5); --chip: rgba(255, 255, 255, .14); --chip2: rgba(255, 255, 255, .22); --btn: rgba(10, 15, 26, .82); --btn2: #1f2839; --well: #05070e; --mail: #0d1320; --calm: color-mix(in srgb, var(--l1) 5%, #0b1019); --card: color-mix(in srgb, var(--l1) 9%, #151b27); --card2: color-mix(in srgb, var(--l1) 18%, #1a2130); --wash: 38%; --bk: #0a0f1c; }
    #hp .hm-frame { --in: clamp(16px, 3vw, 56px); --W: calc(100cqw - 2 * var(--in)); container-type: inline-size; position: relative; border-radius: 22px; overflow: clip; background: var(--ground); color: var(--ink); box-shadow: 0 0 0 1px var(--line), 0 50px 90px -34px rgba(4, 8, 20, .75); }
    #hp .hm-adr { position: relative; z-index: 2; display: flex; align-items: center; justify-content: space-between; gap: 16px; min-height: 60px; padding: 7px 7px 7px 22px; background: var(--bar); font-size: 16px; color: var(--ink3); }
    #hp .hm-adr bdi { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #hp .hm-adr b { color: var(--ink); font-variation-settings: 'wght' 750; }
    #hp .hm-adr .hm-btn { flex: none; min-height: 46px; padding: 0 18px; font-size: 17px; border-radius: 15px; box-shadow: none; }

    {{-- Bold: the sign and what stands under it (designs/lights/schedule-styles) --}}
    #hp .hm-mast { position: relative; display: flex; flex-direction: column; align-items: center; padding: 0 var(--in) 40px; text-align: center; }
    #hp .hm-mast canvas.hm-gl { -webkit-mask: linear-gradient(#000 60%, transparent); mask: linear-gradient(#000 60%, transparent); }
    #hp .hm-mast > :not(canvas) { position: relative; }
    #hp .hm-mast .hm-box { width: 100%; height: clamp(130px, 27vh, 290px); margin: 18px 0 12px; display: flex; align-items: center; justify-content: center; }
    #hp .hm-mast .hm-sign { font-size: min(9vw, 110px); }
    html:not(.dark) #hp .hm-mast .hm-sign { color: var(--ink); text-shadow: 0 0 .3em var(--l2), 0 0 .9em var(--l1); }
    html:not(.dark) #hp .hm-mast.hm-lit .hm-sign { background: none; text-shadow: none; }
    html:not(.dark) #hp .hm-mast.hm-lit .hm-sign i { color: inherit; }
    #hp .hm-says { font-size: 20px; line-height: 1.45; color: var(--ink2); text-wrap: balance; }
    #hp .hm-does { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin-top: 20px; }
    #hp .hm-does button { display: inline-flex; align-items: center; justify-content: center; gap: 9px; min-height: 48px; padding: 0 20px; border-radius: 12px; border: 1px solid var(--line); background: var(--btn); color: var(--ink); font-size: 16px; font-variation-settings: 'wght' 700; transition: background .2s, transform .15s; }
    #hp .hm-does button:hover { background: var(--btn2); }
    #hp .hm-does button:active { transform: scale(.97); }
    #hp .hm-does svg { width: 20px; height: 20px; }
    #hp .hm-does .is-icon { width: 48px; padding: 0; }
    #hp .hm-does .is-main { border-color: transparent; background: var(--f1); color: #0b0f1a; }
    #hp .hm-does .is-main:hover { background: color-mix(in srgb, var(--f1) 80%, var(--ink)); }
    #hp .hm-does .is-main[aria-pressed=true] { background: var(--ink); color: var(--ground); }
    #hp .hm-soc { display: flex; justify-content: center; gap: 8px; margin-top: 18px; }
    #hp .hm-soc button { width: 44px; height: 44px; display: grid; place-items: center; padding: 0; border: 0; border-radius: 10px; background: var(--chip); color: var(--ink); transition: background .2s; }
    #hp .hm-soc button:hover { background: var(--chip2); }
    #hp .hm-soc svg { width: 20px; height: 20px; }
    #hp .hm-facts { margin-top: 16px; font-size: 16px; color: var(--ink3); }
    #hp .hm-facts span + span::before { content: "·"; margin-inline: .55em; }
    #hp .hm-facts span:first-child:empty + span::before { content: none; }

    @include('designs.lights.poster-styles')
    #hp .hm-frame .gk-posters { position: relative; padding: 0 var(--in) 52px; }
    #hp button.gk-poster { border: 0; padding: 0; background: none; font: inherit; }
    #hp .gk-poster :is(.gk-poster-when, .gk-poster-name) { font-variation-settings: 'wght' 800; }
    #hp .hm-chip-row { display: inline-flex; align-items: center; min-height: 28px; margin-top: 6px; padding: 0 11px; border-radius: 99px; background: var(--chip); color: var(--ink); font-size: 15px; font-variation-settings: 'wght' 700; }
    #hp .hm-bill { container-type: inline-size; position: relative; aspect-ratio: 3/4; padding: 0; text-align: left; color: #fff; background: #111; overflow: hidden; border-radius: 8px; }
    #hp .gk-poster-pic > .hm-bill { display: block; aspect-ratio: var(--r); }
    #hp .hm-bill img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    #hp .hm-bill > span { position: absolute; display: block; }
    html.es-anim #hp .hm-deal .hm-bill { animation: hm-deal .5s cubic-bezier(.2, .9, .25, 1.15) backwards; }
    html.es-anim #hp .hm-deal .gk-poster:nth-child(2) .hm-bill { animation-delay: .07s; }
    html.es-anim #hp .hm-deal .gk-poster:nth-child(3) .hm-bill { animation-delay: .14s; }
    @@keyframes hm-deal {
        from { opacity: 0; transform: rotate(-5deg) translateY(-80px) scale(1.1); }
    }
    #hp .hm-bill .hm-pay { right: 5cqw; bottom: 5cqw; min-height: 44px; padding: 0 16px; border-radius: 99px; display: grid; place-items: center; background: #fff; color: #0b0f1a; font-size: max(15px, 4.6cqw); font-variation-settings: 'wght' 800; white-space: nowrap; }
    #hp .hm-bill .hm-dt { font-size: max(15px, 5.2cqw); line-height: 1.15; font-variation-settings: 'wght' 800; letter-spacing: -.01em; }
    #hp .hm-bill .hm-ev { font-variation-settings: 'wght' 850; letter-spacing: -.035em; line-height: .95; }
    #hp .hm-bill .hm-hold { display: flex; align-items: flex-end; }
    {{-- one: a photograph lit in their colour --}}
    #hp .hm-b1 .hm-sh { inset: 0; background: linear-gradient(to top, color-mix(in srgb, var(--l1) 26%, #02040a) 6%, color-mix(in srgb, var(--l1) 46%, rgba(2, 4, 10, .78)) 34%, transparent 70%), linear-gradient(to bottom, rgba(2, 4, 10, .74), transparent 28%); }
    #hp .hm-b1 .hm-dt { left: 6cqw; top: 6cqw; }
    #hp .hm-b1 .hm-dt+.hm-dt { left: auto; right: 6cqw; }
    #hp .hm-b1 .hm-hold { left: 6cqw; right: 6cqw; bottom: 26cqw; height: 26cqw; }
    #hp .hm-b1 .hm-ev { left: 6cqw; right: 6cqw; bottom: 8cqw; font-size: 11.6cqw; }
    {{-- two: white paper --}}
    #hp .hm-b2 { background: #f6f3ec; color: #0b0f1a; }
    #hp .hm-b2 .hm-ph { inset: 5cqw 5cqw auto; height: 78cqw; }
    #hp .hm-b2 .hm-ph::after { content: ""; position: absolute; inset: 0; background: linear-gradient(160deg, color-mix(in srgb, var(--l1) 40%, rgba(2, 4, 10, .92)), rgba(2, 4, 10, .28) 58%, transparent 80%); }
    #hp .hm-b2 .hm-hold { left: 10cqw; top: 10cqw; width: 70cqw; height: 20cqw; color: #fff; align-items: flex-start; }
    #hp .hm-b2 .hm-ev { left: 5cqw; right: 5cqw; bottom: 18cqw; font-size: 12.4cqw; }
    #hp .hm-b2 .hm-dt { left: 5cqw; bottom: 6cqw; }
    {{-- three: their colour, one enormous date --}}
    #hp .hm-b3 { background: var(--l2); color: #0b0f1a; }
    #hp .hm-b3 .hm-ph { inset: 42% 0 0; }
    #hp .hm-b3 .hm-num { right: 5cqw; top: -3cqw; font-size: 42cqw; line-height: 1; letter-spacing: -.08em; font-variation-settings: 'wght' 900; }
    #hp .hm-b3 .hm-dt { left: 6cqw; top: 6cqw; }
    #hp .hm-b3 .hm-dt .hm-dt { position: static; }
    #hp .hm-b3 .hm-ev { left: 6cqw; right: 6cqw; top: 39cqw; font-size: 11.5cqw; white-space: nowrap; }
    #hp .hm-b3 .hm-sh { inset: 52% 0 0; background: linear-gradient(transparent, rgba(2, 4, 10, .86) 72%); }
    #hp .hm-b3 .hm-hold { left: 6cqw; bottom: 18cqw; width: 80cqw; height: 22cqw; color: #fff; }
    #hp .hm-b3 .hm-hr { left: 6cqw; bottom: 6cqw; color: #fff; font-size: max(15px, 5.2cqw); font-variation-settings: 'wght' 750; }
    {{-- a time to book --}}
    #hp .gk-poster-made.hm-bk { background: linear-gradient(160deg, color-mix(in srgb, var(--l1) 42%, var(--bk)), color-mix(in srgb, var(--l1) 12%, var(--bk))); }
    #hp .hm-bk strong { font-size: 14cqw; }
    #hp .hm-bk p { margin-top: 4cqw; font-family: inherit; font-size: max(15px, 5.4cqw); line-height: 1.35; color: var(--ink2); }
    #hp .hm-ti { flex: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 3cqw; margin-block: 6cqw 8cqw; }
    #hp .hm-ti button { min-height: 44px; padding: 0; border-radius: 10px; border: 2px solid var(--line2); background: var(--btn); color: var(--ink); font-size: max(17px, 7cqw); letter-spacing: -.02em; font-variation-settings: 'wght' 800; transition: background .15s, color .15s; }
    #hp .hm-ti button:hover { border-color: var(--ink); background: var(--btn2); }
    #hp .hm-ti button[aria-pressed=true] { background: var(--ink); color: var(--ground); border-color: var(--ink); }

    {{-- Calm: the classic page --}}
    #hp .hm-calm { padding: clamp(26px, 4vw, 56px) max(var(--in), (100cqw - 60rem) / 2) 44px; background: radial-gradient(90% 520px at 12% 0, color-mix(in srgb, var(--l1) var(--wash), transparent), transparent), radial-gradient(70% 420px at 100% 0, color-mix(in srgb, var(--l2) 24%, transparent), transparent), var(--calm); }
    #hp .hm-calm-top { display: flex; align-items: center; gap: 20px; }
    #hp .hm-calm-top > div:nth-child(2) { flex: 1; min-width: 0; }
    #hp .hm-logo { flex: none; width: 80px; height: 80px; display: grid; place-items: center; border-radius: 20px; background: linear-gradient(135deg, var(--f1), var(--f2)); color: #0b0f1a; font-size: 42px; line-height: 1; font-variation-settings: 'wght' 850; }
    #hp .hm-calm-name { font-size: clamp(28px, 3.2cqw, 46px); line-height: 1.08; letter-spacing: -.03em; font-variation-settings: 'wght' 800; overflow-wrap: anywhere; text-wrap: balance; }
    #hp .hm-calm .hm-facts { margin-top: 6px; }
    #hp .hm-calm .hm-does { flex: none; margin: 0; }
    #hp .hm-calm-about { display: flex; align-items: center; justify-content: space-between; gap: 14px 32px; margin-top: 24px; padding-bottom: 26px; border-bottom: 1px solid var(--line); }
    #hp .hm-calm .hm-says { font-size: 18px; }
    #hp .hm-calm .hm-soc { margin: 0; }
    #hp .hm-calm h3 { margin: 26px 0 0; font-size: 24px; letter-spacing: -.02em; font-variation-settings: 'wght' 750; }
    #hp .hm-row { width: 100%; display: grid; grid-template-columns: 130px minmax(0, 1fr); align-items: start; gap: 24px; padding: 22px 0 0; border: 0; background: none; color: var(--ink); text-align: start; font: inherit; }
    #hp .hm-row-day { display: flex; flex-direction: column; font-size: 16px; line-height: 1.3; color: var(--ink3); }
    #hp .hm-row-day b { font-size: 40px; line-height: 1.05; letter-spacing: -.03em; color: var(--ink); font-variation-settings: 'wght' 800; }
    #hp .hm-row-card { display: grid; grid-template-columns: 84px 170px minmax(0, 1fr) auto; align-items: center; gap: 22px; min-height: 148px; padding-inline: 22px; border-radius: 18px; overflow: hidden; background: var(--card); transition: background .2s; }
    #hp .hm-row:hover .hm-row-card { background: var(--card2); }
    #hp .hm-row-time { align-self: start; padding-top: 24px; font-size: 17px; font-variation-settings: 'wght' 750; }
    #hp .hm-row-pic { align-self: stretch; position: relative; }
    #hp .hm-row-pic img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    #hp .hm-row-say { padding-block: 18px; font-size: 16px; line-height: 1.4; color: var(--ink3); }
    #hp .hm-row-say > span:not(.hm-chip-row) { display: block; }
    #hp .hm-row-say strong { display: block; font-size: 22px; line-height: 1.2; letter-spacing: -.02em; color: var(--ink); font-variation-settings: 'wght' 750; overflow-wrap: anywhere; }
    #hp .hm-row-act { padding: 11px 18px; border-radius: 11px; background: var(--f1); color: #0b0f1a; font-size: 16px; font-variation-settings: 'wght' 750; }

    {{-- both: the list to join, and what a press did --}}
    #hp .hm-mail { position: relative; display: flex; align-items: center; gap: 14px; margin: 0 max(var(--in), (100cqw - 60rem) / 2) 52px; padding: 22px 24px; border-radius: 18px; border: 1px solid var(--line); background: var(--mail); }
    #hp .hm-frame[data-design=classic] { background: var(--calm); }
    #hp .hm-frame[data-design=classic] .hm-mail { background: var(--card); }
    #hp .hm-mail > div { flex: 1; min-width: 0; }
    #hp .hm-mail strong { font-size: 21px; letter-spacing: -.02em; font-variation-settings: 'wght' 750; }
    #hp .hm-mail p { font-size: 16px; color: var(--ink3); overflow-wrap: anywhere; }
    #hp .hm-mail-box { width: 230px; height: 48px; padding: 0 16px; display: flex; align-items: center; border-radius: 12px; border: 1px solid var(--line2); background: var(--well); color: var(--ink3); font-size: 16px; }
    #hp .hm-mail button { flex: none; min-height: 48px; padding: 0 20px; border: 0; border-radius: 12px; background: var(--f1); color: #0b0f1a; font-size: 16px; font-variation-settings: 'wght' 750; }
    #hp .hm-did { position: sticky; z-index: 5; bottom: calc(24px + var(--hm-dock-h, 0px)); display: block; width: fit-content; max-width: calc(100% - 28px); height: 0; margin-inline: auto; }
    #hp .hm-did span { display: block; padding: 13px 20px; border-radius: 14px; background: var(--ink); color: var(--ground); font-size: 17px; line-height: 1.35; font-variation-settings: 'wght' 650; box-shadow: 0 18px 40px -10px rgba(4, 8, 20, .9); transform: translateY(-100%); }

    {{-- their own flyer in it: whole, with nothing written over it, and alone on the bill --}}
    #hp .is-own .hm-b1 > :not(img, .hm-pay) { display: none; }
    #hp .is-own .hm-b1 { background: #0b101c; }
    #hp .is-own .hm-st-mine.hm-bill { aspect-ratio: clamp(.6, var(--own), .9); }
    #hp .is-own .hm-b1 img { object-fit: contain; }
    #hp .is-own .gk-posters { padding-top: 6px; }
    #hp .gk-poster-pic[data-hm-event] { padding: 0; border: 0; background: none; cursor: pointer; }
    #hp [data-hm-own] .hm-row-pic { min-height: 148px; padding: 0; border: 0; background: none; cursor: pointer; }
    #hp div.hm-row[data-hm-own] .hm-row-act { border: 0; font-family: inherit; }
    #hp .hm-row-name { font-size: 22px; line-height: 1.2; letter-spacing: -.02em; font-variation-settings: 'wght' 750; overflow-wrap: anywhere; }
    #hp [data-hm-own] .hm-row-say { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; }
    #hp [data-hm-own] .hm-row-say button:not(.hm-row-name) { font-size: 16px; }
    @@media (max-width: 47.99rem) {
        #hp .is-solo .gk-poster { grid-column: 1 / -1; }
    }
    @@media (min-width: 1141px) {
        #hp [data-hm-own] .hm-row-card { grid-template-columns: 124px 170px minmax(0, 1fr) auto; }
        #hp .is-own .hm-frame .hm-mast .hm-box { height: clamp(96px, 16vh, 170px); margin: 14px 0 8px; }
        #hp .is-own .hm-mast { padding-bottom: 26px; }
        #hp .is-own .hm-does { margin-top: 12px; }
    }
    {{-- while it is read: a beam over the picture, and the words still to come as light --}}
    #hp .is-reading [data-hm-edit]:not(.hm-hit) { min-width: 9em; min-height: 1.1em; border-color: transparent; border-radius: 7px; background: var(--chip2); color: transparent; pointer-events: none; }
    #hp .is-reading .hm-row-day[data-hm-edit] { min-width: 90px; min-height: 80px; }
    #hp .is-reading .hm-row-day[data-hm-edit] * { color: transparent; }
    html.es-anim #hp .is-reading [data-hm-edit]:not(.hm-hit) { animation: hm-wait 1.1s ease-in-out infinite alternate; }
    @@keyframes hm-wait {
        to { opacity: .4; }
    }
    {{-- and as they arrive: written in, one after another --}}
    html.es-anim #hp .is-written [data-hm-edit]:not(.hm-hit) { animation: hm-write .55s cubic-bezier(.3, .1, .3, 1) calc(var(--n, 0) * .16s) backwards; }
    @@keyframes hm-write {
        from { clip-path: inset(-10% 100% -10% 0); color: var(--ink); text-shadow: 0 0 .5em var(--l2); }
        to { clip-path: inset(-10% -10% -10% 0); }
    }
    #hp [data-hm-edit=title] { --n: 1; }
    #hp [data-hm-edit=date] { --n: 2; }
    #hp [data-hm-edit=time] { --n: 3; }
    #hp [data-hm-edit=place] { --n: 4; }
    #hp [data-hm-edit=price] { --n: 5; }
    html.es-anim #hp .is-reading [data-hm-own] :is(.gk-poster-pic, .hm-row-pic) { position: relative; overflow: hidden; border-radius: .5rem; }
    html.es-anim #hp .is-reading [data-hm-own] :is(.gk-poster-pic, .hm-row-pic)::after { content: ""; position: absolute; inset: 0; background: linear-gradient(transparent 62%, color-mix(in srgb, var(--l2) 70%, #fff) 98%, #fff); opacity: .72; animation: hm-beam 1.5s cubic-bezier(.45, .05, .55, .95) infinite; }
    @@keyframes hm-beam {
        from { transform: translateY(-100%); }
        to { transform: translateY(100%); }
    }

    #hp .hm-true { display: flex; justify-content: space-between; gap: 12px 40px; margin-top: clamp(22px, 2.2vw, 32px); font-size: 18px; line-height: 1.35; color: var(--on2); }
    #hp .hm-true p { max-width: 21em; text-wrap: balance; }
    #hp .hm-true b { color: var(--on); font-variation-settings: 'wght' 800; }

    {{-- ---- The flyer: the box in the first screen, and the whole window while one is held over it ---- --}}
    #hp .hm-drop { position: relative; display: flex; align-items: center; justify-content: center; gap: clamp(20px, 2.4vw, 40px); min-height: clamp(210px, 31vh, 310px); padding: 30px clamp(38px, 3.6vw, 60px); border-radius: 26px; background: radial-gradient(120% 130% at 0 0, color-mix(in srgb, var(--f2) 40%, #fff), transparent 60%), linear-gradient(115deg, var(--f1), var(--f2)); color: #0b0f1a; cursor: pointer; box-shadow: 0 0 80px -14px var(--l1); transition: transform .25s cubic-bezier(.2, .9, .25, 1.2), box-shadow .3s; }
    #hp .hm-drop::before { content: ""; position: absolute; inset: 11px; border: 3px dashed #0b0f1a; border-radius: 17px; pointer-events: none; }
    #hp .hm-drop:hover { transform: translateY(-4px); box-shadow: 0 0 110px -6px var(--l1); }
    #hp .hm-drop:has(:focus-visible) { outline: 4px solid #fff; outline-offset: 4px; }
    #hp .hm-drop-art { position: relative; flex: none; width: clamp(92px, 8.4vw, 138px); aspect-ratio: 3/4; }
    #hp .hm-drop-art i { position: absolute; inset: 0; border-radius: 9px; background: #0b0f1a; color: #fff; display: grid; place-items: center; transition: transform .35s cubic-bezier(.2, .9, .25, 1.3); }
    #hp .hm-drop-art i:nth-child(1) { transform: rotate(-13deg) translate(-13%, 5%); background: #fff; }
    #hp .hm-drop-art i:nth-child(2) { transform: rotate(9deg) translate(11%, 1%); background: color-mix(in srgb, var(--l1) 72%, #0b0f1a); }
    #hp .hm-drop-art i:nth-child(3) { transform: rotate(-2deg); }
    #hp .hm-drop:hover .hm-drop-art i:nth-child(1) { transform: rotate(-19deg) translate(-22%, 5%); }
    #hp .hm-drop:hover .hm-drop-art i:nth-child(2) { transform: rotate(15deg) translate(20%, 1%); }
    #hp .hm-drop-art svg { width: 46%; }
    #hp .hm-drop-say { min-width: 0; font-size: 18px; line-height: 1.35; }
    #hp .hm-drop-say > * { display: block; }
    #hp .hm-drop-say b { font-size: clamp(32px, 3.1vw, 54px); line-height: .98; letter-spacing: -.045em; font-variation-settings: 'wght' 880; text-wrap: balance; }
    #hp .hm-drop-say b + span { margin-top: 10px; max-width: 23em; }
    #hp .hm-drop-say em { width: fit-content; margin-top: 14px; padding: 11px 20px; border-radius: 13px; background: #0b0f1a; color: #fff; font-style: normal; font-variation-settings: 'wght' 700; }
    #hp .hm-drop-say strong { margin-top: 12px; font-variation-settings: 'wght' 800; }
    #hp .hm-by-hand { display: none; }
    @@media (hover: none) and (pointer: coarse) {
        #hp .hm-by-hand { display: inline; }
        #hp .hm-by-mouse { display: none; }
    }
    @@media (scripting: none) {
        #hp :is(.hm-drop, .hm-try) { display: none; }
    }
    #hp .hm-over { position: fixed; z-index: 90; inset: 0; display: grid; place-items: center; background: linear-gradient(115deg, var(--f1), var(--f2)); color: #0b0f1a; pointer-events: none; }
    #hp .hm-over::before { content: ""; position: absolute; inset: 26px; border: 6px dashed #0b0f1a; border-radius: 34px; }
    #hp .hm-over b { font-family: "Sign", var(--hp-display); font-size: min(21vw, 38vh); line-height: .86; letter-spacing: -.05em; text-transform: uppercase; font-variation-settings: 'wght' 900; }

    {{-- the ticket --}}
    #hp .hm-tk { position: fixed; z-index: 30; left: 50%; bottom: clamp(20px, 7vh, 72px); width: min(620px, calc(100vw - 28px)); transform: translateX(-50%); filter: drop-shadow(0 34px 44px rgba(4, 8, 20, .7)); }
    #hp .hm-tk[hidden] { display: none; }
    #hp .hm-tk .hm-in { display: grid; grid-template-columns: minmax(0, 1fr) 30%; color: #0b0f1a; }
    html.es-anim #hp .hm-tk .hm-in { animation: hm-print .7s cubic-bezier(.2, .9, .25, 1.12); }
    @@keyframes hm-print {
        from { transform: translateY(130%) rotate(7deg); }
    }
    #hp .hm-tk .hm-a,
    #hp .hm-tk .hm-z { min-height: 206px; position: relative; --m: radial-gradient(circle 11px at var(--e) 0, #0000 98%, #000), radial-gradient(circle 11px at var(--e) 100%, #0000 98%, #000); -webkit-mask: var(--m); mask: var(--m); -webkit-mask-composite: source-in; mask-composite: intersect; }
    #hp .hm-tk .hm-a { --e: 100%; border-radius: 16px 0 0 16px; background: radial-gradient(90% 130% at 8% 0, var(--l2), transparent 70%), linear-gradient(100deg, var(--l1), var(--l2)); padding: 22px 24px; display: flex; flex-direction: column; }
    #hp .hm-tk .hm-hold { height: 90px; display: flex; align-items: flex-start; margin: 6px 0 auto; }
    #hp .hm-tk small { font-size: 15px; font-variation-settings: 'wght' 700; }
    #hp .hm-tk .hm-z { --e: 0%; background: #fff; color: #0b0f1a; border: 0; border-left: 2px dashed #aab2c2; border-radius: 0 16px 16px 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; cursor: grab; touch-action: pan-y; font-size: 14px; font-variation-settings: 'wght' 700; padding: 12px; transform-origin: 0 100%; }
    #hp .hm-tk .hm-z svg { width: min(112px, 70%); height: auto; }
    #hp .hm-tk .hm-z:active { cursor: grabbing; }
    #hp .hm-tk .hm-z.hm-torn { transition: transform .8s cubic-bezier(.3, .1, .6, 1), opacity .8s; transform: translate(120%, 60%) rotate(38deg) !important; opacity: 0; pointer-events: none; }
    #hp .hm-tk .hm-say { margin-top: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px; background: #0b0f1a; color: #fff; border: 1px solid rgba(255, 255, 255, .2); border-radius: 14px; padding: 6px 6px 6px 18px; font-size: 16px; line-height: 1.3; }
    #hp .hm-tk .hm-say .hm-btn { min-height: 44px; padding: 0 16px; margin-left: auto; font-size: 16px; border-radius: 10px; box-shadow: none; }
    #hp .hm-tk .hm-say .hm-btn[hidden] { display: none; }
    #hp .hm-tk .hm-say button svg { width: 18px; height: 18px; display: block; }
    #hp .hm-tk .hm-say button { flex: none; height: 44px; padding: 0 13px; border-radius: 10px; border: 0; background: rgba(255, 255, 255, .18); color: #fff; cursor: pointer; font-variation-settings: 'wght' 700; }
    @@media (max-width: 1140px) {
        #hp .hm-calm-top { flex-wrap: wrap; }
        #hp .hm-calm .hm-does { width: 100%; justify-content: flex-start; }
        #hp .hm-row-card { grid-template-columns: 78px 130px minmax(0, 1fr); }
        #hp .hm-row-act { display: none; }
    }
    {{-- a tablet: the colours take a line of their own, and the posters stand two by two, or their words run into each other --}}
    @@media (min-width: 761px) and (max-width: 1040px) {
        #hp .hm-top { grid-template: "says pick" "kinds kinds" "lamps lamps" / minmax(0, 1fr) auto; }
        #hp .hm-top .hm-lamps { justify-self: start; }
        #hp .hm-frame .gk-posters.is-row { --H: min(400px, calc((var(--W) - 3rem) / 1.5)); }
    }
    @@media (max-width: 760px) {
        {{-- their flyer is what the screen is for: what else a page has comes back with their own --}}
        #hp .is-own :is(.hm-soc, [data-hm-ask]) { display: none; }
        #hp .is-own .hm-mast .hm-box { height: clamp(84px, 14vh, 120px); margin: 12px 0 6px; }
        #hp .is-own .hm-mast { padding-bottom: 20px; }
        #hp .is-own .hm-does { margin-top: 12px; }
        #hp .hm-aid { scroll-margin-top: calc(var(--hm-top) + 10px); }
        #hp .hm-page { padding: 20px 0 44px; }
        #hp .hm-page .hm-w { padding-inline: 12px; }
        #hp .hm-top { grid-template: "says" "pick" "kinds" "lamps" / minmax(0, 1fr); gap: 10px; margin-bottom: 12px; }
        #hp .hm-aid { padding-inline: 8px; }
        #hp .hm-aid p { font-size: 18px; }
        #hp .hm-kept { padding-inline: 8px; }
        #hp .hm-top .hm-pick { justify-self: stretch; }
        #hp .hm-top .hm-lamps { justify-self: start; }
        #hp .hm-page h2 { font-size: 34px; padding-inline: 8px; }
        #hp .hm-pick button { flex: 1; min-width: 0; }
        #hp .hm-kinds { gap: 6px; width: calc(100% + 24px); margin-inline: -12px; padding: 3px 20px; overflow-x: auto; scrollbar-width: none; }
        #hp .hm-kinds::-webkit-scrollbar { display: none; }
        #hp .hm-kinds button { min-height: 44px; padding: 0 14px; font-size: 16px; }
        #hp .hm-frame { --in: 14px; border-radius: 18px; }
        #hp .hm-adr { min-height: 58px; padding-left: 16px; font-size: 15px; }
        #hp .hm-adr .hm-btn { min-height: 44px; padding: 0 14px; font-size: 16px; }
        #hp .hm-adr .hm-btn svg { display: none; }
        #hp .hm-mast { padding-bottom: 28px; }
        #hp .hm-mast .hm-box { height: clamp(104px, 21vh, 170px); }
        #hp .hm-says { font-size: 18px; }
        #hp .hm-does { width: 100%; }
        #hp .hm-does .is-main { flex: 1; }
        #hp .hm-does [data-hm-ask] { order: 3; }
        #hp .hm-frame .gk-posters { padding-bottom: 36px; }
        #hp .hm-frame .gk-poster.is-booking { grid-column: auto; }
        #hp .hm-frame .is-solo .gk-poster { text-align: start; }
        #hp .hm-logo { width: 62px; height: 62px; border-radius: 16px; font-size: 32px; }
        #hp .hm-calm-top { gap: 14px; }
        #hp .hm-calm-about { flex-direction: column; align-items: flex-start; margin-top: 18px; padding-bottom: 20px; }
        #hp .hm-row { grid-template-columns: minmax(0, 1fr); gap: 8px; padding-top: 20px; }
        #hp .hm-row-day { flex-direction: row; align-items: baseline; gap: .35em; color: var(--ink); font-variation-settings: 'wght' 700; }
        #hp .hm-row-day b { font-size: inherit; letter-spacing: 0; order: 3; }
        #hp .hm-row-card { grid-template-columns: minmax(0, 1fr) 112px; gap: 2px 14px; min-height: 0; padding: 16px; }
        #hp .hm-frame button.hm-row-time[data-hm-edit] { margin-top: 0; }
        #hp .hm-row-time { grid-area: 1/1; padding: 0; font-size: 16px; }
        #hp .hm-row-say { grid-area: 2/1; padding: 0; }
        #hp .hm-row-pic { grid-area: 1/2/3/3; min-height: 92px; border-radius: 10px; overflow: hidden; }
        #hp .hm-mail { flex-wrap: wrap; margin-bottom: 36px; padding: 18px; }
        #hp .hm-mail > div, #hp .hm-mail-box, #hp .hm-mail button { flex: none; width: 100%; }
        #hp .hm-true { flex-direction: column; padding-inline: 8px; }
        #hp .hm-true p { max-width: none; text-wrap: pretty; }
        #hp .hm-tk { bottom: 14px; }
        #hp .hm-tk .hm-a,
        #hp .hm-tk .hm-z { min-height: 166px; }
        #hp .hm-tk .hm-a { padding: 16px 18px; }
        #hp .hm-tk .hm-hold { height: 70px; }
        #hp .hm-tk .hm-say { font-size: 15px; }
        #hp .hm-drop { min-height: 0; gap: 18px; padding: 24px 22px; border-radius: 20px; }
        #hp .hm-drop::before { inset: 8px; border-width: 2.5px; border-radius: 13px; }
        #hp .hm-drop-art { width: 58px; }
        #hp .hm-drop-say { font-size: 16px; }
        #hp .hm-drop-say b { font-size: clamp(27px, 8.2vw, 34px); }
        #hp .hm-drop-say b + span { margin-top: 5px; }
        #hp .hm-drop-say em { display: none; }
        #hp .hm-over::before { inset: 14px; border-width: 4px; }
    }
