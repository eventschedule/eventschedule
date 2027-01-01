{{-- "Choose the events" on the Events graphic page (resources/js/pages/graphic/GraphicPosters.vue), and
     what the page and its header's editor share: a color (ColorField.vue), a switch, the sizes. --}}
<style {!! nonce_attr() !!}>
    /* A field is 52px and what is pressed 44px at the least, here as in the rest of the portal. */
    .gfx-controls input[type="text"], .gfx-controls select { min-height: 3.25rem; }
    .gfx-opts .gfx-opt > span { display: inline-flex; align-items: center; min-height: 2.75rem; padding-inline: 1rem; }
    .gfx button.gfx-day { min-height: 2.75rem; }
    button.gfx-token { min-height: 2.75rem; padding: 0.25rem 0.75rem; font-size: 0.8125rem; }
    button.gfx-token:not([dir]) { font-family: inherit; }
    .gfx-tokens { gap: 0.375rem; }
    .gfx-controls .gfx-hint { color: rgb(var(--ap-ink-2)); }
    .gfx-hint.is-over { margin: 0 0 0.5rem; }
    /* While something is unsaved Save is the button to press, and the one solid one. */
    .gfx button.is-quiet { border: 1px solid rgb(var(--ap-border-strong)); background: rgb(var(--ap-surface)); box-shadow: none; color: rgb(var(--ap-ink)); }
    .gfx button.is-quiet:hover { border-color: var(--brand-blue); color: var(--brand-blue); }

    .gfx-toggle { display: flex; align-items: center; gap: 0.75rem; min-height: 2.75rem; font-size: 0.875rem; font-weight: 500; color: rgb(var(--ap-ink)); cursor: pointer; }
    .gfx-toggle i { position: relative; flex: none; width: 2.75rem; height: 1.5rem; border-radius: 9999px; background: rgb(var(--ap-ink-4)); transition: background-color 0.2s; }
    .gfx-toggle i::before { content: ""; position: absolute; top: 0.125rem; inset-inline-start: 0.125rem; width: 1.25rem; height: 1.25rem; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.35); transition: inset-inline-start 0.2s; }
    .gfx-toggle input:checked + i { background: var(--brand-button-bg); }
    .gfx-toggle input:checked + i::before { inset-inline-start: 1.375rem; }
    .gfx-toggle input:focus-visible + i { outline: 2px solid var(--brand-blue); outline-offset: 2px; }

    .gfx-color-row { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
    .gfx-color-well { flex: none; width: 3.25rem; height: 3.25rem; padding: 0.25rem; border: 1px solid rgb(var(--ap-border-strong)); border-radius: 0.5rem; background: rgb(var(--ap-surface)); cursor: pointer; }
    .gfx-color-well::-webkit-color-swatch-wrapper { padding: 0; }
    .gfx-color-well::-webkit-color-swatch { border: 1px solid rgba(127, 127, 127, 0.4); border-radius: 0.375rem; }
    /* No color chosen: the well is shown struck through, not as the color the picker would open at. */
    .gfx-color-well.is-none { background: linear-gradient(to top right, transparent calc(50% - 1px), #dc2626 calc(50% - 1px), #dc2626 calc(50% + 1px), transparent calc(50% + 1px)), rgb(var(--ap-surface)); }
    .gfx-color-well.is-none::-webkit-color-swatch { opacity: 0; }
    .gfx-color-well.is-none::-moz-color-swatch { opacity: 0; }
    .gfx-own-color { margin-top: 0.75rem; }
    .gfx-color .gfx-color-row .gfx-color-hex { width: 7.25rem; flex: none; }
    .gfx-color .gfx-color-row .event-link { min-height: 2.75rem; }
    .gfx-swatches { display: flex; flex-wrap: wrap; margin-inline-start: -0.375rem; }
    .gfx-swatch { display: flex; align-items: center; justify-content: center; width: 2.25rem; height: 2.75rem; border-radius: 0.5rem; }
    .gfx-swatch i { width: 1.5rem; height: 1.5rem; border-radius: 0.375rem; box-shadow: inset 0 0 0 1px rgba(127, 127, 127, 0.5); }
    .gfx-swatch:hover i { outline: 2px solid var(--brand-blue); outline-offset: 1px; }
    .gfx-swatch[aria-pressed="true"] i { outline: 2px solid rgb(var(--ap-ink)); outline-offset: 2px; }
    .gfx-swatch:focus-visible { outline: 2px solid var(--brand-blue); }

    .gfx-posters .gfx-inline { flex-wrap: wrap; gap: 0 1rem; }
    .gfx-posters-count { font-size: 0.875rem; color: rgb(var(--ap-ink-2)); font-variant-numeric: tabular-nums; transition: opacity 200ms; }
    .gfx-posters-count.is-busy { opacity: 0.45; }
    .gfx-posters-over { margin: 0.5rem 0 0; padding: 0.5rem 0.75rem; border: 1px solid #fcd34d; border-radius: 0.5rem; background: #fffbeb; color: #78350f; font-size: 0.875rem; }
    .dark .gfx-posters-over { border-color: #b45309; background: rgba(120, 53, 15, 0.25); color: #fde68a; }
    .gfx-poster-list { max-height: 24rem; overflow-y: auto; overscroll-behavior: contain; margin: 0.5rem 0 0; padding: 0; list-style: none; border: 1px solid rgb(var(--ap-border)); border-radius: 0.75rem; }
    .gfx-poster-list li + li { border-top: 1px solid rgb(var(--ap-border)); }
    .gfx-poster { display: flex; align-items: center; gap: 0.75rem; min-height: 3.75rem; padding: 0.375rem 0.75rem; cursor: pointer; }
    .gfx-poster:hover { background: rgb(var(--ap-surface-hover)); }
    .gfx-poster:focus-within { box-shadow: inset 0 0 0 2px var(--brand-blue); }
    .gfx-poster input { flex: none; width: 1.25rem; height: 1.25rem; border-radius: 0.3125rem; border-color: rgb(var(--ap-border-strong)); color: var(--brand-button-bg); }
    .dark .gfx-poster input:not(:checked) { background-color: rgb(var(--ap-surface)); }
    .gfx-poster img { flex: none; width: 2.5rem; height: 3rem; object-fit: cover; border-radius: 0.25rem; background: rgb(var(--ap-surface-hover)); }
    .gfx-poster.is-unticked img { filter: grayscale(1); opacity: 0.5; }
    .gfx-poster-text { min-width: 0; flex: 1; display: block; }
    .gfx-poster-name { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.9375rem; color: rgb(var(--ap-ink)); }
    .gfx-poster.is-unticked .gfx-poster-name { color: rgb(var(--ap-ink-2)); }
    .gfx-poster-when, .gfx-poster-why { display: block; font-size: 0.8125rem; color: rgb(var(--ap-ink-2)); }
    .gfx-poster-list .gfx-poster-cut { padding: 0.5rem 0.75rem; background: rgb(var(--ap-surface-hover)); font-size: 0.8125rem; font-weight: 600; color: rgb(var(--ap-ink)); }
    .gfx-poster.is-left img { opacity: 0.55; }
    .gfx-poster-why { color: #b45309; }
    .dark .gfx-poster-why { color: #fbbf24; }
    .gfx-poster-acts { display: flex; gap: 0.25rem 1.25rem; flex-wrap: wrap; margin-top: 0.25rem; }
    .gfx-poster-acts .event-link { min-height: 2.75rem; }

    /* On one column the small copy of the picture stands at the foot of the window, on the far side
       from the tick boxes, over the chat's button where there is one. The settings end above it. */
    body:has(#support-chat-widget) .gfx:not(.has-bar) button.gfx-peek { bottom: 5.75rem; }
    @media (max-width: 1279.98px) {
        .gfx-controls { padding-bottom: 6.5rem; }
        body:has(#support-chat-widget) .gfx-controls { padding-bottom: 11.25rem; }
    }
</style>
