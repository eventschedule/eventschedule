    {{-- ---- Custom: the brief for an agent (home-agent), and three pages one could write ---- --}}
    #hp .hm-agent { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.55fr); align-items: center; gap: 20px clamp(24px, 4vw, 64px); margin-bottom: 20px; padding: clamp(18px, 2vw, 28px); border-radius: 22px; background: #0b0f1a; color: #fff; }
    #hp .hm-agent h3 { font-size: clamp(26px, 2.3vw, 36px); line-height: 1.08; letter-spacing: -.03em; font-variation-settings: 'wght' 800; color: #fff; }
    #hp .hm-agent p { margin-top: 8px; font-size: 17px; line-height: 1.45; color: #d3dbe9; }
    #hp .hm-agent .hm-tl { display: inline; min-height: 0; color: #fff; }
    #hp .hm-agent :focus-visible { outline-color: #fff; }
    #hp .hm-agent-box { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 18px; border-radius: 16px; background: #1a2233; }
    #hp .hm-agent-box p { flex: 1 0 100%; margin: 0; font-size: 19px; color: #fff; font-variation-settings: 'wght' 650; }
    #hp .hm-wishes { flex: 1 1 auto; display: flex; flex-wrap: wrap; gap: 8px; }
    #hp .hm-wishes button { min-height: 46px; padding: 0 16px; border: 1px solid rgba(255, 255, 255, .34); border-radius: 12px; background: none; color: #fff; font-size: 17px; font-variation-settings: 'wght' 700; transition: background .2s, color .2s; }
    #hp .hm-wishes button:hover { background: rgba(255, 255, 255, .14); }
    #hp .hm-wishes button[aria-pressed=true] { background: #fff; color: #0b0f1a; }
    #hp .hm-agent-box .hm-btn { min-height: 46px; padding: 0 20px; border-radius: 12px; font-size: 17px; box-shadow: none; }

    {{-- a seventies record sleeve: four stripes come in along the top, turn round the record and go
         back out under the name (--ro the turn's outer edge, --rs a stripe, --rx where it turns);
         the events are its track list, each picture a sleeve with its record half out --}}
    #hp .hm-frame.hm-frame[data-skin=sleeve] { --calm: #f3e3c3; --card: transparent; --card2: rgba(43, 20, 10, .06); --ink: #2b140a; --ink2: #46210f; --ink3: #59301a; --line: rgba(43, 20, 10, .3); --line2: rgba(43, 20, 10, .62); --chip: rgba(43, 20, 10, .1); --chip2: rgba(43, 20, 10, .18); --btn: transparent; --btn2: #fff6e2; --well: #fff6e2; --f1: #eda93a; --s1: #b5321a; --s2: #e2672a; --s3: #eda93a; --s4: color-mix(in srgb, var(--l1) 72%, #1d3b39); --ground: #f3e3c3; --bar: #fff6e2; --ro: 15.4cqw; --rs: 1.25cqw; --rx: 80cqw; }
    #hp .hm-frame[data-skin=sleeve] .hm-calm { position: relative; counter-reset: track; padding-top: 0; background: #f3e3c3; }
    #hp .hm-frame[data-skin=sleeve] .hm-calm::before { content: ""; position: absolute; inset: 0 0 auto; height: calc(2 * var(--ro)); background:
        linear-gradient(var(--s4) var(--rs), var(--s3) 0 calc(2 * var(--rs)), var(--s2) 0 calc(3 * var(--rs)), var(--s1) 0 calc(4 * var(--rs)), #f3e3c3 0 calc(100% - 4 * var(--rs)), var(--s1) 0 calc(100% - 3 * var(--rs)), var(--s2) 0 calc(100% - 2 * var(--rs)), var(--s3) 0 calc(100% - var(--rs)), var(--s4) 0) 0 0 / var(--rx) 100% no-repeat,
        radial-gradient(circle at var(--rx) 50%, #f3e3c3 calc(var(--ro) - 4 * var(--rs)), var(--s1) 0 calc(var(--ro) - 3 * var(--rs)), var(--s2) 0 calc(var(--ro) - 2 * var(--rs)), var(--s3) 0 calc(var(--ro) - var(--rs)), var(--s4) 0 var(--ro), #f3e3c3 0); }
    {{-- the record, their initial on its label --}}
    #hp .hm-frame[data-skin=sleeve] .hm-calm::after { content: ""; position: absolute; top: calc(5.4 * var(--rs)); left: calc(var(--rx) - var(--ro) + 5.4 * var(--rs)); width: calc(2 * var(--ro) - 10.8 * var(--rs)); aspect-ratio: 1; border-radius: 50%; background: conic-gradient(from 24deg, rgba(255, 240, 214, .3), transparent 10% 40%, rgba(255, 240, 214, .22) 50%, transparent 60% 90%, rgba(255, 240, 214, .3)), repeating-radial-gradient(circle, #180b05 0 .2cqw, #381c0f .24cqw .3cqw); box-shadow: 0 1cqw 2.2cqw -.6cqw rgba(43, 20, 10, .7); }
    #hp .hm-frame[data-skin=sleeve] .hm-calm-top { position: static; display: grid; grid-template-columns: minmax(0, 1fr); gap: 26px; }
    #hp .hm-frame[data-skin=sleeve] .hm-calm-top > div:nth-child(2) { display: flex; flex-direction: column; justify-content: center; width: 50cqw; height: calc(2 * var(--ro)); }
    #hp .hm-frame[data-skin=sleeve] .hm-logo { position: absolute; z-index: 1; top: calc(var(--ro) - 3.5cqw); left: calc(var(--rx) - 3.5cqw); width: 7cqw; height: 7cqw; border-radius: 50%; background: radial-gradient(circle at 50% 82%, #180b05 .42cqw, transparent .47cqw), linear-gradient(var(--s3) 50%, var(--s2) 0); color: #2b140a; font-size: 2.7cqw; line-height: 1; align-items: start; padding-top: .8cqw; }
    #hp .hm-frame[data-skin=sleeve] :is(.hm-calm-name, .hm-calm h3, .hm-row-day b, .hm-row-say strong, .hm-row-name, .hm-logo, .hm-mail strong), #hp .hm-frame[data-skin=sleeve] .hm-row-time::before { font-family: Fraunces, Georgia, serif; font-weight: 900; font-variation-settings: 'wght' 900, 'SOFT' 100; }
    #hp .hm-frame[data-skin=sleeve] .hm-calm-name { font-size: clamp(30px, 5.4cqw, 78px); line-height: .94; letter-spacing: -.035em; }
    #hp .hm-frame[data-skin=sleeve] .hm-calm .hm-facts { position: relative; margin-top: 12px; }
    #hp .hm-frame[data-skin=sleeve] .hm-calm .hm-does { justify-content: flex-start; }
    #hp .hm-frame[data-skin=sleeve] .hm-calm h3 { font-size: 32px; }
    #hp .hm-frame[data-skin=sleeve] .hm-row { counter-increment: track; }
    #hp .hm-frame[data-skin=sleeve] .hm-row-card { grid-template-columns: 74px 148px minmax(0, 1fr) auto; min-height: 154px; padding-inline: 0 8px; border-radius: 0; border-top: 3px solid #2b140a; overflow: visible; }
    #hp .hm-frame[data-skin=sleeve] .hm-row-time { padding-top: 16px; }
    #hp .hm-frame[data-skin=sleeve] .hm-row-time::before { content: "A" counter(track) / ""; display: block; margin-bottom: 4px; font-size: 38px; line-height: 1; letter-spacing: -.04em; color: var(--s1); }
    #hp .hm-frame[data-skin=sleeve] .hm-row-pic { align-self: center; width: 116px; min-height: 0; aspect-ratio: 1; }
    #hp .hm-frame[data-skin=sleeve] .hm-row-pic::before { content: ""; position: absolute; inset: 4px -30px 4px auto; aspect-ratio: 1; border-radius: 50%; background: radial-gradient(circle, #f3e3c3 3px, var(--s2) 4px 19px, transparent 20px), repeating-radial-gradient(circle, #180b05 0 2px, #381c0f 2.4px 3px); transition: transform .35s cubic-bezier(.2, .9, .25, 1.2); }
    #hp .hm-frame[data-skin=sleeve] .hm-row:hover .hm-row-pic::before { transform: translateX(14px) rotate(50deg); }
    #hp .hm-frame[data-skin=sleeve] .hm-row-pic img { filter: sepia(.38) saturate(1.35) contrast(1.05); box-shadow: 0 6px 16px -6px rgba(43, 20, 10, .7); }
    #hp .hm-frame[data-skin=sleeve] .hm-row-say { padding-inline-start: 18px; }
    #hp .hm-frame[data-skin=sleeve] .hm-row-say :is(strong, .hm-row-name) { font-size: 27px; line-height: 1.05; }
    #hp .hm-frame[data-skin=sleeve] :is(.hm-row-act, .hm-does button, .hm-mail button, .hm-mail-box, .hm-soc button) { border-radius: 99px; }
    #hp .hm-frame[data-skin=sleeve] .hm-does button:not(.is-main) { border: 2px solid #2b140a; }
    #hp .hm-frame[data-skin=sleeve] .hm-mail { --ink: #f3e3c3; --ink3: #f0dcb4; border: 0; border-radius: 0; margin-inline: 0; padding: 34px max(var(--in), (100cqw - 60rem) / 2); margin-bottom: 0; background: #2b140a; color: var(--ink); }
    #hp .hm-frame[data-skin=sleeve] .hm-mail-box { color: #59301a; }
    #hp .hm-frame[data-skin=sleeve] .hm-row-card:hover { background: transparent; }

    {{-- a photocopied zine: black on white paper, marker, tape, one ink --}}
    #hp .hm-frame.hm-frame[data-skin=zine] { --calm: #f2f1ec; --card: #fff; --card2: #fff; --ink: #0a0a0a; --ink2: #1c1c1c; --ink3: #303030; --line: #0a0a0a; --line2: #0a0a0a; --chip: #0a0a0a; --btn: #fff; --btn2: var(--f1); --well: #fff; --ground: #f2f1ec; --bar: #fff; }
    #hp .hm-frame[data-skin=zine] .hm-calm { background: radial-gradient(rgba(0, 0, 0, .2) 1px, transparent 1.4px) 0 0 / 5px 5px, linear-gradient(100deg, rgba(0, 0, 0, .1), transparent 9% 88%, rgba(0, 0, 0, .13)), #f2f1ec; }
    #hp .hm-frame[data-skin=zine] :is(.hm-says, .hm-facts, .hm-row-day, .hm-row-time, .hm-row-say, .hm-does button, .hm-row-act) { font-family: Cousine, "Courier New", monospace; }
    #hp .hm-frame[data-skin=zine] :is(.hm-calm-name, .hm-calm h3, .hm-row-day b, .hm-row-say strong, .hm-row-name) { font-family: "Permanent Marker", "Red Hat Display", cursive; font-weight: 400; letter-spacing: 0; text-transform: uppercase; }
    #hp .hm-frame[data-skin=zine] .hm-calm-top { flex-wrap: wrap; }
    #hp .hm-frame[data-skin=zine] .hm-calm .hm-does { width: 100%; justify-content: flex-start; }
    #hp .hm-frame[data-skin=zine] .hm-calm-name { padding: .1em .3em; font-size: clamp(38px, 6.6cqw, 96px); line-height: 1; background: #0a0a0a; color: #fff; rotate: -2deg; margin-bottom: 16px; }
    #hp .hm-frame[data-skin=zine] .hm-calm-name .hm-hit { color: #fff; }
    #hp .hm-frame[data-skin=zine] .hm-logo { display: none; }
    #hp .hm-frame[data-skin=zine] .hm-calm h3 { width: fit-content; padding: 0 .35em; background: var(--f1); font-size: 32px; }
    #hp .hm-frame[data-skin=zine] .hm-row-card { overflow: visible; border-radius: 0; box-shadow: 0 0 0 3px #0a0a0a, 8px 8px 0 #0a0a0a; rotate: -.5deg; }
    #hp .hm-frame[data-skin=zine] .hm-row:nth-child(even) .hm-row-card { rotate: .7deg; }
    #hp .hm-frame[data-skin=zine] .hm-row-pic { box-shadow: 0 0 0 3px #0a0a0a; rotate: -3deg; margin-block: -8px; }
    #hp .hm-frame[data-skin=zine] .hm-row-pic::before { content: ""; position: absolute; z-index: 1; top: -13px; left: 28%; width: 74px; height: 26px; background: color-mix(in srgb, var(--f1) 78%, transparent); rotate: 5deg; }
    #hp .hm-frame[data-skin=zine] .hm-row-pic img { filter: grayscale(1) contrast(1.75) brightness(1.08); }
    #hp .hm-frame[data-skin=zine] .hm-chip-row { border-radius: 0; color: #fff; }
    #hp .hm-frame[data-skin=zine] button.hm-chip-row[data-hm-edit] { background: #0a0a0a; color: #fff; }
    #hp .hm-frame[data-skin=zine] :is(.hm-does button, .hm-row-act, .hm-soc button, .hm-mail, .hm-mail button, .hm-mail-box) { border: 2px solid #0a0a0a; border-radius: 0; }
    #hp .hm-frame[data-skin=zine] .hm-soc button { background: #fff; color: #0a0a0a; }

    {{-- a neon arcade: tubes and a floor of light lines, in their colours --}}
    #hp .hm-frame.hm-frame[data-skin=arcade] { --calm: #05030f; --card: rgba(8, 6, 24, .86); --card2: #15102e; --ink: #fff; --ink2: #e8ecff; --ink3: #c9d1f2; --line: color-mix(in srgb, var(--l1) 70%, #fff); --line2: color-mix(in srgb, var(--l2) 70%, #fff); --chip: rgba(255, 255, 255, .13); --chip2: rgba(255, 255, 255, .24); --btn: #0b0820; --btn2: #1c163c; --well: #0b0820; --ground: #05030f; --bar: #0b0820; }
    #hp .hm-frame[data-skin=arcade] .hm-calm { background: radial-gradient(60% 300px at 50% 0, color-mix(in srgb, var(--l1) 55%, transparent), transparent), repeating-linear-gradient(90deg, color-mix(in srgb, var(--l2) 26%, transparent) 0 1px, transparent 1px 64px), repeating-linear-gradient(color-mix(in srgb, var(--l2) 26%, transparent) 0 1px, transparent 1px 64px), #05030f; }
    #hp .hm-frame[data-skin=arcade] :is(.hm-calm-name, .hm-calm h3, .hm-row-day b, .hm-row-say strong, .hm-row-name, .hm-row-act) { font-family: Bungee, "Red Hat Display", sans-serif; font-weight: 400; letter-spacing: 0; }
    #hp .hm-frame[data-skin=arcade] .hm-calm-top { flex-direction: column; text-align: center; }
    #hp .hm-frame[data-skin=arcade] .hm-calm-name { margin-inline: auto; font-size: clamp(36px, 7cqw, 104px); line-height: 1; text-shadow: 0 0 .04em #fff, 0 0 .22em var(--l1), 0 0 .6em var(--l1), 0 .06em 0 color-mix(in srgb, var(--l2) 80%, #000); }
    #hp .hm-frame[data-skin=arcade] .hm-calm .hm-does { justify-content: center; }
    #hp .hm-frame[data-skin=arcade] .hm-logo { display: none; }
    #hp .hm-frame[data-skin=arcade] .hm-row-day b { color: color-mix(in srgb, var(--l2) 55%, #fff); text-shadow: 0 0 .35em var(--l2); }
    #hp .hm-frame[data-skin=arcade] .hm-row-card { border-radius: 8px; box-shadow: 0 0 0 2px color-mix(in srgb, var(--l1) 60%, #fff), 0 0 26px -2px var(--l1), inset 0 0 24px -8px var(--l1); }
    #hp .hm-frame[data-skin=arcade] .hm-row:nth-child(even) .hm-row-card { box-shadow: 0 0 0 2px color-mix(in srgb, var(--l2) 60%, #fff), 0 0 26px -2px var(--l2), inset 0 0 24px -8px var(--l2); }
    #hp .hm-frame[data-skin=arcade] .hm-row-pic img { filter: saturate(1.5) contrast(1.15); }
    #hp .hm-frame[data-skin=arcade] :is(.hm-does button, .hm-row-act, .hm-mail, .hm-mail button, .hm-mail-box, .hm-soc button) { border-radius: 6px; }

    html.es-anim #hp .hm-frame[data-skin].is-dressed .hm-calm > * { animation: hm-dress .5s cubic-bezier(.2, .9, .25, 1.1) backwards; }
    @@keyframes hm-dress {
        from { opacity: 0; transform: translateY(22px) scale(.985); }
    }
    @@media (max-width: 900px) {
        #hp .hm-agent { grid-template-columns: minmax(0, 1fr); }
        #hp .hm-agent-box .hm-btn { width: 100%; }
    }
    @@media (max-width: 640px) {
        {{-- the record over the name, which has the width to itself --}}
        #hp .hm-frame.hm-frame[data-skin=sleeve] { --ro: 27cqw; --rs: 2.4cqw; --rx: 66cqw; }
        #hp .hm-frame[data-skin=sleeve] .hm-calm-top { padding-top: calc(2 * var(--ro)); gap: 18px; }
        #hp .hm-frame[data-skin=sleeve] .hm-calm-top > div:nth-child(2) { width: auto; height: auto; padding-top: 22px; }
        #hp .hm-frame[data-skin=sleeve] .hm-calm-name { font-size: clamp(38px, 12cqw, 56px); }
        #hp .hm-frame[data-skin=sleeve] .hm-logo { top: calc(var(--ro) - 6cqw); left: calc(var(--rx) - 6cqw); width: 12cqw; height: 12cqw; padding-top: 1.4cqw; font-size: 4.6cqw; background: radial-gradient(circle at 50% 82%, #180b05 .8cqw, transparent .9cqw), linear-gradient(var(--s3) 50%, var(--s2) 0); }
        #hp .hm-frame[data-skin=sleeve] .hm-row-card { grid-template-columns: minmax(0, 1fr) 128px; min-height: 0; padding: 14px 0 6px; }
        #hp .hm-frame[data-skin=sleeve] .hm-row-time { padding: 0; }
        #hp .hm-frame[data-skin=sleeve] .hm-row-time::before { display: inline-block; margin: 0 .3em 0 0; font-size: 24px; }
        #hp .hm-frame[data-skin=sleeve] .hm-row-pic { align-self: start; width: 92px; min-height: 0; border-radius: 0; overflow: visible; }
        #hp .hm-frame[data-skin=sleeve] .hm-row-say { padding: 4px 0 0; }
        #hp .hm-frame[data-skin=sleeve] .hm-row-say :is(strong, .hm-row-name) { font-size: 23px; }
        #hp .hm-frame[data-skin=sleeve] .hm-mail { padding: 26px var(--in); }
        #hp .hm-frame[data-skin=zine] .hm-row-pic { margin-block: 0; }
    }
