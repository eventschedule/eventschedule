    {{-- ---- 2. Your page: a schedule's page in a frame (home-page), and the flyer that makes it theirs ---- --}}
    #hp .hm [hidden] { display: none !important; }
    #hp .hm-page { position: relative; padding-block: clamp(26px, 3vw, 40px) clamp(56px, 9vw, 128px); scroll-margin-top: var(--hm-top); }
    #hp .hm-top { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: 24px; margin-bottom: 24px; scroll-margin-top: calc(var(--hm-top) + 16px); }
    {{-- the design of the page: the one switch in the section that changes all of it --}}
    #hp .hm-pick { flex: none; display: flex; padding: 4px; border-radius: 12px; background: #161c2a; }
    #hp .hm-pick button { min-height: 44px; padding: 0 24px; border: 0; border-radius: 9px; background: none; color: #fff; font-size: 16px; font-variation-settings: 'wght' 700; transition: background .2s, color .2s; }
    #hp .hm-pick button:hover { background: #2b3549; }
    #hp .hm-pick button[aria-pressed=true] { background: #fff; color: #05070d; }
    #hp .hm-pick :focus-visible { outline-color: #fff; outline-offset: -5px; }
    #hp .hm-pick [aria-pressed=true]:focus-visible { outline-color: #05070d; }
    #hp .hm-kinds { flex: 1 0 100%; display: flex; flex-wrap: wrap; gap: 8px; }
    #hp .hm-kinds button { min-height: 44px; padding: 0 20px; border-radius: 22px; border: 2px solid var(--edge2); background: none; color: var(--on); font-size: 16px; font-variation-settings: 'wght' 700; white-space: nowrap; transition: background .15s, color .15s; }
    #hp .hm-kinds button:hover { background: color-mix(in srgb, var(--on) 10%, transparent); }
    #hp .hm-kinds button[aria-pressed=true] { background: var(--on); border-color: var(--on); color: #05070d; }

    {{-- a flyer on the page: what is happening to it, in the place of the examples' buttons --}}
    #hp .hm-aid { flex: 1 0 100%; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 26px; }
    #hp .hm-aid p { font-size: 21px; line-height: 1.3; letter-spacing: -.015em; font-variation-settings: 'wght' 700; color: var(--on); }
    #hp .hm-aid div { display: flex; flex-wrap: wrap; align-items: center; gap: 0 22px; }
    #hp .hm-aid div:empty { display: none; }
    #hp .hm-aid .hm-btn { order: 1; min-height: 52px; font-size: 18px; }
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
    #hp .hm-frame .gk-poster-when button { color: var(--f1); }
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
    #hp .hm-ed .hm-btn { min-height: 46px; padding: 0 20px; justify-self: end; border: 0; border-radius: 12px; background: #05070d; color: #fff; font-size: 17px; }

    #hp .hm-desk { position: relative; }
    {{-- the frame, and its address bar --}}
    {{-- A dark page, whatever the site around it is: what a schedule started here is by itself. --}}
    #hp .hm-frame { --ground: #04060c; --bar: #161c2a; --ink: #fff; --ink2: #e6ebf5; --ink3: #c9d3e3; --line: #2b3549; --line2: #8896ad; --chip: rgba(255, 255, 255, .14); --chip2: rgba(255, 255, 255, .22); --btn: rgba(10, 15, 26, .82); --btn2: #1f2839; --well: #05070d; --card: color-mix(in srgb, var(--l1) 9%, #151b27); --card2: color-mix(in srgb, var(--l1) 18%, #1a2130); --calm: color-mix(in srgb, var(--l1) 5%, #0b1019); --wash: 38%; --bk: #1b2436; }
    #hp .hm-frame { --in: clamp(20px, 3.4vw, 48px); --W: calc(100cqw - 2 * var(--in)); container-type: inline-size; position: relative; border-radius: 20px; overflow: clip; background: var(--ground); color: var(--ink); box-shadow: 0 0 0 1px var(--line), 0 0 90px color-mix(in srgb, var(--f1) 22%, transparent); }
    #hp .hm-adr { position: relative; z-index: 2; padding: 13px 24px; background: var(--bar); font-size: 16px; color: var(--ink3); }
    #hp .hm-adr bdi { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #hp .hm-adr b { color: var(--ink); font-variation-settings: 'wght' 750; }

    {{-- Bold: the name at the start of the line, what it says under it, and what can be done at the end (designs/lights/schedule-styles) --}}
    #hp .hm-mast { position: relative; display: flex; align-items: end; justify-content: space-between; gap: 24px 40px; padding: 44px var(--in) 34px; }
    #hp .hm-mast canvas.hm-gl { -webkit-mask: linear-gradient(#000 60%, transparent); mask: linear-gradient(#000 60%, transparent); }
    #hp .hm-mast > :not(canvas) { position: relative; }
    #hp .hm-who { flex: 1; min-width: 0; }
    #hp .hm-mast .hm-box { max-width: 660px; height: clamp(104px, 11cqw, 132px); margin-bottom: 22px; display: flex; align-items: center; }
    #hp .hm-mast .hm-sign { font-size: min(15cqw, 110px); text-align: start; }
    #hp .hm-mast .hm-sign span { margin-inline: 0; }
    #hp .hm-says { font-size: 20px; line-height: 1.45; color: var(--ink2); text-wrap: balance; }
    #hp .hm-meet { flex: none; display: flex; flex-direction: column; align-items: flex-end; gap: 16px; }
    #hp .hm-does { display: flex; flex-wrap: wrap; gap: 10px; }
    #hp .hm-does button { display: inline-flex; align-items: center; justify-content: center; gap: 9px; min-height: 48px; padding: 0 22px; border-radius: 10px; border: 2px solid var(--line2); background: var(--btn); color: var(--ink); font-size: 17px; font-variation-settings: 'wght' 700; transition: background .2s; }
    #hp .hm-does button:hover { background: var(--btn2); }
    #hp .hm-does svg { width: 20px; height: 20px; }
    #hp .hm-does .is-icon { width: 48px; padding: 0; }
    #hp .hm-does .is-main { border-color: transparent; background: var(--f1); color: #05070d; }
    #hp .hm-does .is-main:hover { background: color-mix(in srgb, var(--f1) 80%, var(--ink)); }
    #hp .hm-does .is-main[aria-pressed=true] { background: var(--ink); color: var(--ground); }
    #hp .hm-soc { display: flex; gap: 8px; }
    #hp .hm-soc button { width: 44px; height: 44px; display: grid; place-items: center; padding: 0; border: 0; border-radius: 10px; background: var(--chip); color: var(--ink); transition: background .2s; }
    #hp .hm-soc button:hover { background: var(--chip2); }
    #hp .hm-soc svg { width: 20px; height: 20px; }
    #hp .hm-facts { margin-top: 6px; font-size: 16px; color: var(--ink3); }
    #hp .hm-facts span + span::before { content: "·"; margin-inline: .55em; }
    #hp .hm-facts span:first-child:empty + span::before { content: none; }

    @include('designs.lights.poster-styles')
    #hp .hm-frame .gk-posters { --po-when: var(--f1); position: relative; justify-content: flex-start; padding: 28px var(--in) 48px; }
    #hp button.gk-poster { border: 0; padding: 0; background: none; font: inherit; }
    #hp .gk-poster :is(.gk-poster-when, .gk-poster-name) { font-variation-settings: 'wght' 750; }
    #hp .gk-poster-when .hm-hour:not(:empty)::before { content: ", "; white-space: pre; }
    #hp .hm-chip-row { display: inline-flex; align-items: center; min-height: 28px; margin-top: 6px; padding: 0 11px; border-radius: 99px; background: var(--chip); color: var(--ink); font-size: 15px; font-variation-settings: 'wght' 700; }
    {{-- the examples' pictures are photographs: three in a row, with what can be booked --}}
    #hp .hm-frame .gk-posters.is-row { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 32px 24px; }
    #hp .is-row .gk-poster { width: 100%; }
    #hp .is-row .gk-poster-pic { height: auto; }
    #hp .is-row .gk-poster-pic img { width: 100%; aspect-ratio: 1.6; object-fit: cover; border-radius: 10px; }
    #hp .is-row .gk-poster-name { font-size: 25px; letter-spacing: -.02em; }
    #hp .is-row .gk-poster-where { font-size: 17px; }
    html.es-anim #hp .hm-deal .gk-poster { animation: hm-deal .45s cubic-bezier(.2, .9, .25, 1) backwards; }
    html.es-anim #hp .hm-deal .gk-poster:nth-child(2) { animation-delay: .06s; }
    html.es-anim #hp .hm-deal .gk-poster:nth-child(3) { animation-delay: .12s; }
    @@keyframes hm-deal {
        from { opacity: 0; transform: translateY(22px); }
    }
    #hp .gk-poster.is-booking { align-self: start; padding: 22px; border-radius: 12px; background: var(--bk); }
    #hp .is-booking strong { font-size: 25px; line-height: 1.15; letter-spacing: -.02em; font-variation-settings: 'wght' 750; }
    #hp .is-booking p { margin: 6px 0 18px; font-size: 16px; color: var(--ink3); }
    #hp .hm-ti { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    #hp .hm-ti button { min-height: 56px; padding: 0; border-radius: 9px; border: 2px solid var(--line2); background: none; color: var(--ink); font-size: 17px; font-variation-settings: 'wght' 700; transition: background .15s, color .15s; }
    #hp .hm-ti button:hover { background: #2b3549; }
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
    #hp .hm-mail { position: relative; display: flex; align-items: center; gap: 8px; padding: 24px var(--in); border-top: 1px solid var(--line); }
    #hp .hm-frame[data-design=classic] { background: var(--calm); }
    #hp .hm-frame[data-design=classic] .hm-mail { padding-inline: max(var(--in), (100cqw - 60rem) / 2); }
    #hp .hm-mail p { flex: 1; min-width: 0; font-size: 17px; color: var(--ink3); }
    #hp .hm-mail strong { color: var(--ink); font-variation-settings: 'wght' 700; }
    #hp .hm-mail-box { width: 247px; height: 48px; padding: 0 16px; display: flex; align-items: center; border-radius: 10px; border: 2px solid var(--line2); background: var(--well); color: var(--ink3); font-size: 17px; }
    #hp .hm-mail button { flex: none; min-height: 48px; padding: 0 20px; border: 0; border-radius: 10px; background: var(--ink); color: var(--ground); font-size: 17px; font-variation-settings: 'wght' 700; }
    #hp .hm-did { position: sticky; z-index: 5; bottom: calc(24px + var(--hm-dock-h, 0px)); display: block; width: fit-content; max-width: calc(100% - 28px); height: 0; margin-inline: auto; }
    #hp .hm-did span { display: block; padding: 13px 20px; border-radius: 14px; background: var(--ink); color: var(--ground); font-size: 17px; line-height: 1.35; font-variation-settings: 'wght' 650; box-shadow: 0 18px 40px -10px rgba(4, 8, 20, .9); transform: translateY(-100%); }

    {{-- their own flyer in it: whole, with nothing written over it, and alone on the bill --}}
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

    #hp .hm-true { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 24px 48px; margin-top: 40px; font-size: 18px; line-height: 1.5; color: var(--on2); }
    #hp .hm-true p { text-wrap: pretty; }
    #hp .hm-true b { color: var(--on); font-variation-settings: 'wght' 700; }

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
    #hp .hm-tk .hm-a { --e: 100%; border-radius: 16px 0 0 16px; background: linear-gradient(100deg, var(--f1), var(--f2)); padding: 22px 24px; display: flex; flex-direction: column; }
    #hp .hm-tk .hm-hold { height: 90px; display: flex; align-items: flex-start; margin: 6px 0 auto; }
    #hp .hm-tk small { font-size: 15px; font-variation-settings: 'wght' 700; }
    #hp .hm-tk .hm-z { --e: 0%; background: #fff; color: #0b0f1a; border: 0; border-left: 2px dashed #aab2c2; border-radius: 0 16px 16px 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; cursor: grab; touch-action: pan-y; font-size: 14px; font-variation-settings: 'wght' 700; padding: 12px; transform-origin: 0 100%; }
    #hp .hm-tk .hm-z svg { width: min(112px, 70%); height: auto; }
    #hp .hm-tk .hm-z:active { cursor: grabbing; }
    #hp .hm-tk .hm-z.hm-torn { transition: transform .8s cubic-bezier(.3, .1, .6, 1), opacity .8s; transform: translate(120%, 60%) rotate(38deg) !important; opacity: 0; pointer-events: none; }
    #hp .hm-tk .hm-say { margin-top: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px; background: #0b0f1a; color: #fff; border: 1px solid rgba(255, 255, 255, .2); border-radius: 14px; padding: 6px 6px 6px 18px; font-size: 16px; line-height: 1.3; }
    #hp .hm-tk .hm-say .hm-btn { min-height: 44px; padding: 0 16px; margin-left: auto; font-size: 16px; border-radius: 10px; }
    #hp .hm-tk .hm-say .hm-btn[hidden] { display: none; }
    #hp .hm-tk .hm-say button svg { width: 18px; height: 18px; display: block; }
    #hp .hm-tk .hm-say button { flex: none; height: 44px; padding: 0 13px; border-radius: 10px; border: 0; background: rgba(255, 255, 255, .18); color: #fff; cursor: pointer; font-variation-settings: 'wght' 700; }
    @@media (max-width: 1140px) {
        #hp .hm-calm-top { flex-wrap: wrap; }
        #hp .hm-calm .hm-does { width: 100%; justify-content: flex-start; }
        #hp .hm-row-card { grid-template-columns: 78px 130px minmax(0, 1fr); }
        #hp .hm-row-act { display: none; }
    }
    @@media (max-width: 1040px) {
        #hp .hm-frame .gk-posters.is-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        #hp .hm-mast { flex-direction: column; align-items: stretch; }
        #hp .hm-meet { flex-direction: row-reverse; flex-wrap: wrap; align-items: center; justify-content: space-between; }
        #hp .hm-mast .hm-box { height: clamp(96px, 17cqw, 132px); }
    }
    @@media (max-width: 760px) {
        {{-- their flyer is what the screen is for: what else a page has comes back with their own --}}
        #hp .is-own :is(.hm-soc, [data-hm-ask]) { display: none; }
        #hp .hm-aid { scroll-margin-top: calc(var(--hm-top) + 10px); padding-inline: 8px; }
        #hp .hm-aid p { font-size: 18px; }
        #hp .hm-aid > div:first-of-type { width: 100%; justify-content: space-between; }
        #hp .hm-aid .hm-btn { order: -1; flex: 1 0 100%; margin-bottom: 4px; }
        #hp .hm-kept { padding-inline: 8px; }
        #hp .hm-page { padding: 14px 0 56px; }
        #hp .hm-page .hm-w { padding-inline: 12px; }
        #hp .hm-top { gap: 14px; margin-bottom: 14px; }
        #hp .hm-page h2 { padding-inline: 8px; font-size: clamp(30px, 9vw, 36px); }
        #hp .hm-pick { flex: 1 0 100%; }
        #hp .hm-pick button { flex: 1; min-width: 0; padding: 0 8px; }
        #hp .hm-kinds { flex: none; flex-wrap: nowrap; width: calc(100% + 24px); margin-inline: -12px; padding: 3px 20px; overflow-x: auto; scrollbar-width: none; }
        #hp .hm-kinds::-webkit-scrollbar { display: none; }
        #hp .hm-kinds button { padding: 0 15px; }
        {{-- one row to swipe, so that the name lights up as near under its box as it can --}}
        #hp .hm-top:has(.hm-aid[hidden]) { flex-wrap: nowrap; align-items: center; gap: 10px; margin-inline: -12px; padding: 3px 12px; overflow-x: auto; scrollbar-width: none; }
        #hp .hm-top:has(.hm-aid[hidden])::-webkit-scrollbar { display: none; }
        #hp .hm-top:has(.hm-aid[hidden]) h2 { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        #hp .hm-top:has(.hm-aid[hidden]) .hm-pick { flex: none; }
        #hp .hm-top:has(.hm-aid[hidden]) .hm-pick button { padding: 0 14px; }
        #hp .hm-top:has(.hm-aid[hidden]) .hm-kinds { width: auto; margin: 0; padding: 0; overflow: visible; }
        #hp .hm-frame { --in: 16px; border-radius: 18px; }
        #hp .hm-adr { padding: 13px 16px; font-size: 15px; }
        #hp .hm-mast { gap: 18px; padding-block: 26px 22px; }
        #hp .hm-mast .hm-box { height: clamp(88px, 27cqw, 120px); margin-bottom: 16px; }
        #hp .hm-says { font-size: 18px; }
        #hp .hm-meet { flex-direction: column; align-items: flex-start; gap: 14px; }
        #hp .hm-does { width: 100%; }
        #hp .hm-does { gap: 8px; }
        #hp .hm-does button { flex: 1 1 auto; padding: 0 clamp(8px, 10vw - 28px, 14px); font-size: clamp(15px, 4.1vw, 16px); }
        #hp .hm-does .is-icon { flex: none; }
        #hp .hm-frame .gk-posters { padding-block: 14px 32px; }
        #hp .hm-frame .gk-posters.is-row { gap: 26px 16px; }
        #hp .is-row .gk-poster:first-child .gk-poster-name { font-size: 25px; }
        #hp .is-row .gk-poster:not(:first-child) .gk-poster-name { font-size: 20px; }
        #hp .is-row .gk-poster.is-booking { grid-column: 1 / -1; }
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
        #hp .hm-mail { flex-wrap: wrap; padding-block: 20px; }
        #hp .hm-mail p { flex: 1 0 100%; }
        #hp .hm-mail-box, #hp .hm-mail button { flex: none; width: 100%; }
        #hp .hm-page .hm-true { padding-inline: 8px; }
        #hp .hm-true { gap: 18px; }
        #hp .hm-tk { bottom: 14px; }
        #hp .hm-tk .hm-a,
        #hp .hm-tk .hm-z { min-height: 166px; }
        #hp .hm-tk .hm-a { padding: 16px 18px; }
        #hp .hm-tk .hm-hold { height: 70px; }
        #hp .hm-tk .hm-say { font-size: 15px; }
    }
