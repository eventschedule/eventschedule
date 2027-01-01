{{-- "Build it here": the built header on the Events graphic page and its editor
     (resources/js/pages/graphic/GraphicHeader.vue, HeaderAdd.vue, HeaderItem.vue). --}}
<style {!! nonce_attr() !!}>
    .gfx-built { display: flex; flex-direction: column; align-items: flex-start; gap: 0.5rem; margin-top: 0.5rem; }
    .gfx-built-preview { display: block; width: 100%; padding: 0; overflow: hidden; border: 1px solid rgb(var(--ap-border-strong)); border-radius: 0.5rem; cursor: pointer; }
    .gfx-built-preview:hover { border-color: var(--brand-blue); }
    .gfx-built-preview:focus-visible { outline: 2px solid var(--brand-blue); outline-offset: 2px; }
    .gfx-built-preview img, .gfx-built-wait { display: block; width: 100%; }
    .gfx-built-wait { background: rgb(var(--ap-surface-hover)); }

    .gfx-editor { width: 100vw; max-width: none; height: 100dvh; max-height: none; margin: 0; padding: 0; border: 0; background: rgb(var(--ap-bg)); color: rgb(var(--ap-ink)); }
    .gfx-editor:focus, .gfx-editor:focus-visible { outline: none; }
    .gfx-editor::backdrop { background: rgba(0, 0, 0, 0.6); }
    .gfx-editor-page { max-width: 90rem; margin: 0 auto; }
    /* The bar and the header itself stay at the top while what is under them scrolls. */
    .gfx-editor-top { position: sticky; top: 0; z-index: 2; padding-bottom: 0.75rem; background: rgb(var(--ap-bg)); border-bottom: 1px solid rgb(var(--ap-border)); }
    .gfx-editor-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem 1rem; padding: 0.75rem 1.5rem; }
    .gfx-editor-bar h2 { font-size: 1.125rem; font-weight: 600; }
    .gfx-editor-acts { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
    .gfx-slim svg { display: none; width: 1.25rem; height: 1.25rem; }
    [dir="rtl"] .gfx-slim:first-child svg { transform: scaleX(-1); }
    .gfx-editor .page-tool { min-height: 2.75rem; }
    .gfx-editor .page-tool:disabled { opacity: 0.5; cursor: default; }
    .gfx-editor .page-tool.is-danger { color: #b91c1c; border-color: currentColor; }
    .dark .gfx-editor .page-tool.is-danger { color: #fca5a5; }
    .gfx-editor-done { min-height: 2.75rem; padding: 0 1.5rem; border-radius: 0.625rem; font-weight: 600; color: #fff; background: var(--brand-button-bg); }
    .gfx-editor-done:hover { background: var(--brand-button-bg-hover); }
    .gfx-editor button:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ap-focus-ring), 0 0 0 1px var(--brand-blue); }
    .gfx-editor-body { padding: 0.75rem 1.5rem 3rem; }

    /* On a phone the header keeps a size a finger can work on, and is moved along sideways. */
    .gfx-stagebox { margin: 0 1.5rem; overflow-x: auto; overscroll-behavior-x: contain; border-radius: 0.5rem; }
    /* As wide as the window, or less for a tall header, so that its controls are still seen under it. */
    .gfx-header-stage { position: relative; width: min(max(100%, 45rem), 42dvh / var(--gfx-tall)); margin: 0 auto; overflow: hidden; user-select: none; -webkit-user-select: none; }
    .gfx-header-stage img { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
    .gfx-handle { position: absolute; padding: 0; background-color: transparent; background-repeat: no-repeat; cursor: move; border-radius: 2px; outline: 1px dashed transparent; outline-offset: 1px; }
    .gfx-handle:hover { outline-color: #fff; box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.55); }
    .gfx-editor .gfx-handle.is-on { outline: 2px solid #2f6bff; box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.85); touch-action: none; z-index: 1; }
    /* What stands on a strip is still to be pressed while the strip is selected. */
    .gfx-editor .gfx-handle.is-strip.is-on { z-index: auto; }
    .gfx-handle.is-moved { opacity: 0.9; }
    .gfx-grip { position: absolute; right: -0.625rem; bottom: -0.625rem; width: 1.25rem; height: 1.25rem; border: 3px solid #fff; border-radius: 50%; background: #2f6bff; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.5); cursor: nwse-resize; touch-action: none; }
    /* Small to look at, and 44px to a finger, most of it outside the picture it belongs to. */
    .gfx-grip::before { content: ""; position: absolute; top: -0.625rem; left: -0.625rem; width: 2.75rem; height: 2.75rem; }
    .gfx-guide { position: absolute; z-index: 2; background: #ff2d8a; pointer-events: none; }
    .gfx-guide.is-x { top: 0; bottom: 0; width: 1px; }
    .gfx-guide.is-y { left: 0; right: 0; height: 1px; }

    .gfx-editor-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1rem; margin-top: 1rem; align-items: start; }
    .gfx-editor-card { display: flex; flex-direction: column; gap: 0.75rem; padding: 1.25rem; border: 1px solid rgb(var(--ap-border)); border-radius: 1rem; background: rgb(var(--ap-surface)); }
    .gfx-editor-card h3 { font-size: 0.75rem; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: rgb(var(--ap-ink-3)); }
    .gfx-editor-card .gfx-hint, .gfx-editor-card .gfx-field { margin: 0; }
    .gfx-editor-card .gfx-under { margin-top: 0.5rem; }
    .gfx-editor .gfx-hint { color: rgb(var(--ap-ink-2)); }
    .gfx-hint.is-touch { display: none; }
    @media (pointer: coarse) { .gfx-hint.is-touch { display: block; } .gfx-hint.is-mouse, #gfx-editor-keys { display: none !important; } }
    .gfx-clear { align-self: flex-start; }
    /* One height for what is typed in, and for what is pressed. */
    .gfx-editor-card input[type="text"], .gfx-editor-card input[type="number"], .gfx-editor-card select { width: 100%; min-height: 3.25rem; border: 1px solid rgb(var(--ap-border-strong)); border-radius: 0.5rem; background-color: rgb(var(--ap-surface)); font-size: 1rem !important; color: rgb(var(--ap-ink)); }
    .gfx-editor-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
    .gfx-logos { display: grid; grid-template-columns: repeat(auto-fill, minmax(4.75rem, 1fr)); gap: 0.5rem; max-height: 15rem; overflow-y: auto; margin: 0; padding: 2px; list-style: none; }
    .gfx-logos button { display: flex; flex-direction: column; align-items: center; gap: 0.25rem; width: 100%; padding: 0.375rem 0.25rem; border: 1px solid transparent; border-radius: 0.5rem; }
    .gfx-logos button:hover { border-color: var(--brand-blue); }
    .gfx-logos button:disabled { opacity: 0.45; }
    .gfx-logos button.is-waiting { animation: gfx-waiting 0.8s ease-in-out infinite alternate; }
    @keyframes gfx-waiting { to { opacity: 0.15; } }
    @media (prefers-reduced-motion: reduce) { .gfx-logos button.is-waiting { animation: none; } }
    .gfx-logo { position: relative; display: block; }
    .gfx-logo i { position: absolute; top: -0.25rem; inset-inline-end: -0.25rem; display: flex; padding: 0.1875rem; border-radius: 50%; color: #fff; background: var(--brand-button-bg); box-shadow: 0 0 0 2px rgb(var(--ap-surface)); }
    .gfx-logo svg { width: 0.75rem; height: 0.75rem; }
    .gfx-logos img { width: 3.25rem; height: 3.25rem; object-fit: contain; border-radius: 0.5rem; background: #fff; }
    .gfx-logos bdi { display: block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.75rem; color: rgb(var(--ap-ink-2)); }
    .gfx-range { display: block; }
    .gfx-range .gfx-label { display: flex; justify-content: space-between; margin-bottom: 0; }
    .gfx-range output { font-weight: 400; font-variant-numeric: tabular-nums; color: rgb(var(--ap-ink-2)); }
    .gfx-exact summary { display: flex; align-items: center; min-height: 2.75rem; font-size: 0.875rem; font-weight: 600; color: var(--brand-blue); cursor: pointer; }
    .gfx-exact summary::before { content: ""; width: 0.4375rem; height: 0.4375rem; margin-inline: 0.125rem 0.625rem; border: solid currentColor; border-width: 0 1.75px 1.75px 0; transform: rotate(45deg); transition: transform 0.2s; }
    .gfx-exact[open] summary::before { transform: rotate(-135deg); }
    .gfx-exact summary:focus-visible { outline: 2px solid var(--brand-blue); outline-offset: 2px; border-radius: 0.25rem; }
    .gfx-range input { width: 100%; height: 2.75rem; accent-color: var(--brand-blue); }
    .gfx-pair { display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: 0.75rem; }
    .gfx-numbers { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.75rem; }
    .gfx-warn { padding: 0.5rem 0.75rem; border: 1px solid #fcd34d; border-radius: 0.5rem; background: #fffbeb; color: #78350f; font-size: 0.875rem; }
    .dark .gfx-warn { border-color: #b45309; background: rgba(120, 53, 15, 0.25); color: #fde68a; }

    @media (max-width: 767px) {
        .gfx-editor-bar { padding: 0.625rem 1rem; }
        .gfx-editor-body { padding: 0.75rem 1rem 3rem; }
        .gfx-stagebox { margin: 0 1rem; }
        .gfx-editor-cols { grid-template-columns: minmax(0, 1fr); }
        /* What is selected is what is being worked on: it comes before the things to add. */
        .gfx-editor-cols.is-picked > :last-child { order: -1; }
        .gfx-editor-card { padding: 1rem; }
    }
    /* On a phone the title and the three buttons share one line, two of them as signs. */
    @media (max-width: 639.98px) {
        .gfx-editor-bar:not(.is-asking) { flex-wrap: nowrap; }
        .gfx-editor-bar:not(.is-asking) .gfx-editor-acts { flex: none; flex-wrap: nowrap; }
        .gfx-editor-bar h2 { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 1rem; }
        .gfx-editor-bar.is-asking h2 { display: none; }
        .gfx-slim svg { display: block; }
        .gfx-slim span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        .gfx-editor .gfx-slim { width: 2.75rem; padding: 0; justify-content: center; }
        .gfx-editor-done { padding: 0 1rem; }
    }
</style>
