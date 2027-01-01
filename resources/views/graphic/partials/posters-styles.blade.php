{{-- "Choose the events" on the Events graphic page (resources/js/pages/graphic/GraphicPosters.vue). --}}
<style {!! nonce_attr() !!}>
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
    .gfx-poster-when, .gfx-poster-why { display: block; font-size: 0.8125rem; color: rgb(var(--ap-ink-3)); }
    .gfx-poster-why { color: #b45309; }
    .dark .gfx-poster-why { color: #fbbf24; }
    .gfx-poster-acts { display: flex; gap: 0.25rem 1.25rem; flex-wrap: wrap; margin-top: 0.25rem; }
    .gfx-poster-acts .event-link { min-height: 2.75rem; }
</style>
